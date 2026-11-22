<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\VendorPresenter;
use App\Models\CatalogBanner;
use App\Models\Vendor;
use App\Rules\SafeBannerUrl;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\QuotaException;
use App\Services\Marketplace\QuotaGuard;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * A vendor's own banner campaigns. Status: draft -> pending -> approved | rejected (staff);
 * rejected -> draft (edit); pending|approved -> stopped (vendor ends it); staff can also stop.
 * Creatives live on the PRIVATE disk; a vendor previews through an owner-only route.
 */
class BannerController extends Controller
{
    use Concerns;

    public function __construct(private QuotaGuard $quota, private AuditLogger $audit)
    {
    }

    public function index(Request $request, Vendor $vendor)
    {
        return ApiResponse::ok($vendor->banners()->orderByDesc('id')->get()
            ->map(fn ($b) => VendorPresenter::banner($b, $this->previewRoute($vendor, $b), withFlags: true))->values());
    }

    public function show(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        return ApiResponse::ok(VendorPresenter::banner($banner, $this->previewRoute($vendor, $banner), withFlags: true));
    }

    public function store(Request $request, Vendor $vendor)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }

        $data = $request->validate($this->rules(creating: true));
        if ($bad = $this->extraChecks($request, $data['starts_at'], $data['ends_at'])) {
            return $bad;
        }

        $file = $request->file('image');
        $banner = $vendor->banners()->create([
            'title' => $data['title'],
            'alt_text' => $data['alt_text'],
            'target_url' => $data['target_url'],
            'placement' => $data['placement'] ?? CatalogBanner::PLACEMENT_HOME_TOP,
            'starts_at' => Carbon::parse($data['starts_at'])->utc(),
            'ends_at' => Carbon::parse($data['ends_at'])->utc(),
            'image_path' => $file->store("banners/{$vendor->id}", 'local'),
            'image_mime' => $file->getMimeType(),
            'status' => 'draft',
        ]);

        $this->audit->log('marketplace.banner_created', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner, $this->previewRoute($vendor, $banner), withFlags: true), message: 'Banner draft saved.', status: 201);
    }

    public function update(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! in_array($banner->status, ['draft', 'rejected'], true)) {
            return ApiResponse::error('locked', "A {$banner->status} banner cannot be edited.", 409);
        }

        $data = $request->validate($this->rules(creating: false));
        $starts = $data['starts_at'] ?? $banner->starts_at->toIso8601String();
        $ends = $data['ends_at'] ?? $banner->ends_at->toIso8601String();
        if ($bad = $this->extraChecks($request, $starts, $ends, hasImage: $request->hasFile('image'))) {
            return $bad;
        }

        $update = array_intersect_key($data, array_flip(['title', 'alt_text', 'target_url', 'placement']));
        $update['starts_at'] = Carbon::parse($starts)->utc();
        $update['ends_at'] = Carbon::parse($ends)->utc();
        if ($request->hasFile('image')) {
            Storage::disk('local')->delete($banner->image_path);
            $file = $request->file('image');
            $update['image_path'] = $file->store("banners/{$vendor->id}", 'local');
            $update['image_mime'] = $file->getMimeType();
        }
        if ($banner->status === 'rejected') {
            $update += ['status' => 'draft', 'review_reason' => null];
        }

        $banner->update($update);
        $this->audit->log('marketplace.banner_updated', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), $this->previewRoute($vendor, $banner), withFlags: true));
    }

    public function submit(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if ($banner->status !== 'draft') {
            return ApiResponse::error('invalid_state', "A {$banner->status} banner cannot be submitted.", 409);
        }
        if ($banner->ends_at->isPast()) {
            return ApiResponse::error('schedule_in_past', 'This banner\'s schedule has already ended; change the dates first.', 422);
        }

        try {
            $this->quota->withSlot($vendor, 'banners', function () use ($banner) {
                $banner->update(['status' => 'pending', 'submitted_at' => now(), 'review_reason' => null]);
            }, countPending: true);
        } catch (QuotaException $e) {
            return $this->quotaError($e);
        }

        $this->audit->log('marketplace.banner_submitted', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), $this->previewRoute($vendor, $banner)), message: 'Submitted for review.');
    }

    /** The vendor ends their own pending or running campaign (frees the slot). */
    public function withdraw(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! in_array($banner->status, ['pending', 'approved'], true)) {
            return ApiResponse::error('invalid_state', "A {$banner->status} banner cannot be withdrawn.", 409);
        }
        $banner->update(['status' => 'stopped', 'review_reason' => 'Ended by the vendor.']);
        $this->audit->log('marketplace.banner_withdrawn', $request->user(), $banner, ['vendor_id' => $vendor->id]);

        return ApiResponse::ok(VendorPresenter::banner($banner->fresh(), $this->previewRoute($vendor, $banner)));
    }

    public function destroy(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        if ($r = $this->suspendedResponse($vendor)) {
            return $r;
        }
        if (! in_array($banner->status, ['draft', 'rejected'], true)) {
            return ApiResponse::error('invalid_state', 'Only a draft or rejected banner can be deleted; withdraw a live one instead.', 409);
        }
        Storage::disk('local')->delete($banner->image_path);
        $banner->delete();
        $this->audit->log('marketplace.banner_deleted', $request->user(), null, ['vendor_id' => $vendor->id, 'banner_id' => $banner->id]);

        return ApiResponse::ok(['deleted' => true]);
    }

    /** Owner-only preview of the creative (never public until approved and showable). */
    public function image(Request $request, Vendor $vendor, CatalogBanner $banner)
    {
        return Storage::disk('local')->response($banner->image_path, null, [
            'Content-Type' => $banner->image_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function rules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $b = config('marketplace.banners');

        return [
            'title' => [$req, 'string', 'min:3', 'max:120'],
            'alt_text' => [$req, 'string', 'min:5', 'max:200'],
            'target_url' => [$req, new SafeBannerUrl],
            'placement' => ['sometimes', Rule::in($b['placements'])],
            'starts_at' => [$req, 'date'],
            'ends_at' => [$req, 'date'],
            'image' => [$creating ? 'required' : 'sometimes', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.$b['max_kb'],
                "dimensions:min_width={$b['min_width']},max_width={$b['max_width']}"],
        ];
    }

    /** Schedule sanity and the placement's aspect ratio (the strip is wide and short). */
    private function extraChecks(Request $request, string $starts, string $ends, bool $hasImage = true)
    {
        $s = Carbon::parse($starts);
        $e = Carbon::parse($ends);
        $fail = fn (string $field, string $msg) => ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
            'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.', 'fields' => [$field => [$msg]]],
        ]);

        if ($e->lessThanOrEqualTo($s)) {
            return $fail('ends_at', 'The end must be after the start.');
        }
        if ($e->isPast()) {
            return $fail('ends_at', 'The schedule must end in the future.');
        }
        if ($s->diffInDays($e) > 90) {
            return $fail('ends_at', 'A campaign can run for at most 90 days.');
        }
        if ($hasImage && $request->hasFile('image')) {
            [$w, $h] = @getimagesize($request->file('image')->getRealPath()) ?: [0, 0];
            $ratio = $h > 0 ? $w / $h : 0;
            $cfg = config('marketplace.banners');
            if ($ratio < $cfg['min_ratio'] || $ratio > $cfg['max_ratio']) {
                return $fail('image', "The image must be a wide strip (width between {$cfg['min_ratio']}x and {$cfg['max_ratio']}x its height, e.g. 970x90).");
            }
        }

        return null;
    }

    private function previewRoute(Vendor $vendor, CatalogBanner $banner): string
    {
        return "/vendor/businesses/{$vendor->id}/banners/{$banner->id}/image";
    }
}
