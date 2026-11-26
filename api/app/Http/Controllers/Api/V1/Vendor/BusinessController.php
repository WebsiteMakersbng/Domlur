<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogCategory;
use App\Models\Locality;
use App\Models\Vendor;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\EntitlementService;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BusinessController extends Controller
{
    use Concerns;

    private const MAX_BUSINESSES_PER_USER = 3;

    public function __construct(private EntitlementService $entitlements, private AuditLogger $audit) {}

    /** Only the businesses this user belongs to. */
    public function index(Request $request)
    {
        $vendors = $request->user()->vendors()->with(['category', 'locality'])->orderBy('vendors.id')->get();

        return ApiResponse::ok($vendors->map(fn (Vendor $v) => VendorPresenter::vendor($v) + [
            'role' => $v->pivot->role,
            'plan_state' => $this->entitlements->state($v),
        ])->values());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'category' => ['required', 'string', Rule::exists('catalog_categories', 'slug')->whereNull('archived_at')],
            'locality_id' => ['required', 'integer', 'exists:localities,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{7,30}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'consent' => ['accepted'],
        ]);

        if (empty($data['phone']) && empty($data['email'])) {
            return $this->fieldError('phone', 'Add a phone number or an email so customers can reach you.');
        }
        if ($request->user()->vendors()->count() >= self::MAX_BUSINESSES_PER_USER) {
            return ApiResponse::error('too_many_businesses', 'You have reached the limit of businesses for one account.', 422);
        }

        $locality = Locality::findOrFail($data['locality_id']);
        $category = CatalogCategory::where('slug', $data['category'])->firstOrFail();

        $vendor = DB::transaction(function () use ($request, $data, $locality, $category) {
            $vendor = Vendor::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'category_id' => $category->id,
                'city_id' => $locality->city_id,
                'locality_id' => $locality->id,
                'description' => $data['description'] ?? null,
                'status' => Vendor::DRAFT,
            ]);
            $vendor->members()->attach($request->user()->id, ['role' => 'owner']);
            $vendor->contact()->create(['phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null, 'consent_at' => now()]);

            return $vendor;
        });

        $this->audit->log('marketplace.vendor_created', $request->user(), $vendor);

        return ApiResponse::ok($this->detail($vendor->load(['category', 'locality', 'contact'])), message: 'Business created.', status: 201);
    }

    public function show(Request $request, Vendor $vendor)
    {
        return ApiResponse::ok($this->detail($vendor->load(['category', 'locality', 'contact'])));
    }

    public function update(Request $request, Vendor $vendor)
    {
        if ($r = $this->ownerOnly($request) ?? $this->suspendedResponse($vendor)) {
            return $r;
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'locality_id' => ['sometimes', 'required', 'integer', 'exists:localities,id'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{7,30}$/'],
            'email' => ['nullable', 'email', 'max:150'],
        ]);

        $contactFields = array_intersect_key($data, ['phone' => 1, 'email' => 1]);
        $vendorFields = array_diff_key($data, $contactFields);
        if (isset($vendorFields['locality_id'])) {
            $vendorFields['city_id'] = Locality::findOrFail($vendorFields['locality_id'])->city_id;
        }

        // Check the resulting contact BEFORE writing anything, so a refused edit leaves the profile untouched.
        $current = $vendor->contact;
        $phone = array_key_exists('phone', $contactFields) ? $contactFields['phone'] : $current?->phone;
        $email = array_key_exists('email', $contactFields) ? $contactFields['email'] : $current?->email;
        if (! $phone && ! $email) {
            return $this->fieldError('phone', 'A phone number or an email is required.');
        }

        // The business name and description are public text. Once verified, a change to either is
        // staged for staff review and the public keeps seeing the approved version. Sending the
        // approved value again withdraws a staged change to that field.
        $staged = false;
        $pendingUpdate = null;
        if ($vendor->isVerified()) {
            $pending = $vendor->pending_profile ?? [];
            foreach (['name', 'description'] as $field) {
                if (array_key_exists($field, $vendorFields)) {
                    if (($vendorFields[$field] ?? null) !== $vendor->{$field}) {
                        $pending[$field] = $vendorFields[$field];
                    } else {
                        unset($pending[$field]);
                    }
                }
                unset($vendorFields[$field]);
            }
            if ($pending !== ($vendor->pending_profile ?? [])) {
                $pendingUpdate = $pending
                    ? ['pending_profile' => $pending, 'pending_profile_at' => now()]
                    : ['pending_profile' => null, 'pending_profile_at' => null];
            }
            $staged = (bool) $pending;
        }

        DB::transaction(function () use ($vendor, $vendorFields, $contactFields, $pendingUpdate) {
            if ($vendorFields || $pendingUpdate) {
                $vendor->update($vendorFields + ($pendingUpdate ?? []));
            }
            if ($contactFields) {
                $vendor->contact()->updateOrCreate(['vendor_id' => $vendor->id], $contactFields + ['consent_at' => $vendor->contact?->consent_at ?? now()]);
            }
        });

        $this->audit->log('marketplace.vendor_updated', $request->user(), $vendor, ['fields' => array_keys($data), 'staged' => $staged]);

        return ApiResponse::ok($this->detail($vendor->fresh(['category', 'locality', 'contact'])),
            message: $staged ? 'Your name or description change is waiting for review. The public keeps the approved version until then.' : null);
    }

    /** draft | rejected -> submitted. A reviewer then verifies or rejects (with a reason). */
    public function submit(Request $request, Vendor $vendor)
    {
        if ($r = $this->ownerOnly($request) ?? $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! in_array($vendor->status, [Vendor::DRAFT, Vendor::REJECTED], true)) {
            return ApiResponse::error('invalid_state', "A {$vendor->status} business cannot be submitted for verification.", 409);
        }

        $c = $vendor->contact;
        if (! $c || (! $c->phone && ! $c->email) || ! $c->consent_at) {
            return ApiResponse::error('profile_incomplete', 'Add a contact channel and consent before submitting.', 422);
        }

        $vendor->update(['status' => Vendor::SUBMITTED, 'status_reason' => null, 'submitted_at' => now()]);
        $this->audit->log('marketplace.vendor_submitted', $request->user(), $vendor);
        app(NotificationDispatcher::class)->notifyStaff('marketplace.vendors.review', 'New business to verify', "{$vendor->name} was submitted for verification.");

        return ApiResponse::ok($this->detail($vendor->fresh(['category', 'locality', 'contact'])), message: 'Submitted for verification.');
    }

    private function detail(Vendor $vendor): array
    {
        $counts = fn ($rel) => $rel->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return [
            'vendor' => VendorPresenter::vendor($vendor, withContact: true),
            'plan' => $this->entitlements->summary($vendor),
            'listing_counts' => $counts($vendor->listings()),
            'banner_counts' => $counts($vendor->banners()),
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'business';
        $slug = $base;
        while (Vendor::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }

    private function fieldError(string $field, string $message)
    {
        return ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
            'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.', 'fields' => [$field => [$message]]],
        ]);
    }
}
