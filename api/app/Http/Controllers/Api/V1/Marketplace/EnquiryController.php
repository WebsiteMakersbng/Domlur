<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnquiryPresenter;
use App\Models\CatalogListing;
use App\Models\MarketplaceEnquiry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Marketplace\ContactLeakDetector;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Book site visit", "Make an offer", and "Apply for job" on a public marketplace listing. Free for any signed-in
 * customer (no pass needed): the request goes to the business's Enquiries inbox and the business answers there.
 * No contact detail is exchanged, and notes that carry one are refused, so this can never become a way around the
 * paid contact reveal.
 */
class EnquiryController extends Controller
{
    public const LEAK_MESSAGE = "Please don't share phone numbers, emails or links here.";

    /** The attribute that holds a listing's headline price, in the same order the web app reads it (catalogDisplay.ts). */
    private const PRICE_KEYS = ['monthly_rent', 'price', 'monthly_salary', 'monthly_fee', 'starting_price', 'price_for_two'];

    /** Visit dates are calendar days where the listings are (Bengaluru), not UTC, so "today" matches the customer's today. */
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(private NotificationDispatcher $notifications, private AuditLogger $audit) {}

    public function index(Request $request)
    {
        $page = MarketplaceEnquiry::where('user_id', $request->user()->id)
            ->with('listing.category')->orderByDesc('id')
            ->paginate(min(50, max(1, $request->integer('per_page', 20))));

        return ApiResponse::ok($page->getCollection()->map(fn ($e) => EnquiryPresenter::enquiry($e))->values(),
            meta: ['page' => $page->currentPage(), 'total' => $page->total(), 'total_pages' => $page->lastPage()]);
    }

    public function store(Request $request, string $slug)
    {
        $today = now(self::TIMEZONE)->startOfDay();
        $data = $request->validate([
            'kind' => ['required', 'string', Rule::in(MarketplaceEnquiry::KINDS)],
            'preferred_date' => ['exclude_unless:kind,visit', 'required', 'date_format:Y-m-d',
                'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays(60)->toDateString()],
            'time_slot' => ['exclude_unless:kind,visit', 'required', 'string', Rule::in(MarketplaceEnquiry::SLOTS)],
            'offer_amount' => ['exclude_unless:kind,offer', 'required', 'integer', 'min:1', 'max:1000000000'],
            'experience' => ['exclude_unless:kind,apply', 'required', 'string', Rule::in(MarketplaceEnquiry::EXPERIENCE_LEVELS)],
            'availability' => ['exclude_unless:kind,apply', 'required', 'string', Rule::in(MarketplaceEnquiry::AVAILABILITIES)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'preferred_date.after_or_equal' => 'Choose a date from today up to 60 days ahead.',
            'preferred_date.before_or_equal' => 'Choose a date from today up to 60 days ahead.',
            'offer_amount.min' => 'Enter an amount of at least ₹1.',
        ]);

        $listing = CatalogListing::eligible()->with(['vendor', 'category'])->where('slug', $slug)->first();
        if (! $listing) {
            return ApiResponse::error('listing_not_found', 'That listing is not available.', 404);
        }
        if (! $listing->vendor) {
            return ApiResponse::error('enquiries_unavailable', 'This listing does not take requests.', 422);
        }

        $isJob = $listing->category?->slug === 'jobs';
        if ($isJob && $data['kind'] !== 'apply') {
            return ApiResponse::error('enquiry_kind_invalid', 'Job listings take applications rather than visit requests or offers.', 422);
        }
        if (! $isJob && $data['kind'] === 'apply') {
            return ApiResponse::error('enquiry_kind_invalid', 'Job applications are only available for listings in Jobs.', 422);
        }

        /** @var User $user */
        $user = $request->user();
        if ($listing->vendor->hasMember($user)) {
            return ApiResponse::error('own_listing', 'You cannot send a request to your own business.', 403);
        }
        if ($data['kind'] === 'offer' && self::price($listing) === null) {
            return ApiResponse::error('offer_unavailable', 'This listing has no price, so it does not take offers.', 422);
        }

        $note = isset($data['note']) ? trim($data['note']) : '';
        if ($note !== '' && ContactLeakDetector::scan($note)) {
            return ApiResponse::error('contact_details_not_allowed', self::LEAK_MESSAGE, 422);
        }

        try {
            $enquiry = MarketplaceEnquiry::create([
                'listing_id' => $listing->id, 'vendor_id' => $listing->vendor_id, 'user_id' => $user->id,
                'kind' => $data['kind'],
                'preferred_date' => $data['preferred_date'] ?? null,
                'time_slot' => $data['time_slot'] ?? null,
                'offer_amount' => $data['offer_amount'] ?? null,
                'applicant_experience' => $data['experience'] ?? null,
                'applicant_availability' => $data['availability'] ?? null,
                'note' => $note !== '' ? $note : null,
                'status' => 'new',
                'open_key' => MarketplaceEnquiry::openKey($listing->id, $user->id, $data['kind']),
            ]);
        } catch (UniqueConstraintViolationException) {
            $message = match ($data['kind']) {
                'visit' => 'You already have an open visit request for this listing. The business will reply in your requests.',
                'apply' => 'You have already applied for this job. The hiring team will reply in your requests.',
                default => 'You already have an open offer for this listing. The business will reply in your requests.',
            };

            return ApiResponse::error('enquiry_already_open', $message, 409);
        }

        // Ids only: the note is free text and stays in the request row.
        $this->audit->log('marketplace.enquiry_created', $user, $enquiry, ['listing_id' => $listing->id, 'vendor_id' => $listing->vendor_id, 'kind' => $enquiry->kind]);

        [$title, $message] = match ($enquiry->kind) {
            'visit' => ['New site visit request', "A customer would like to visit “{$listing->title}” on {$enquiry->preferred_date->format('j M Y')} ({$enquiry->time_slot}). Reply from Enquiries in your business portal."],
            'apply' => ['New job application', "A candidate applied for “{$listing->title}” ({$enquiry->applicant_experience}, available: {$enquiry->applicant_availability}). Reply from Enquiries in your business portal."],
            default => ['New offer', 'A customer offered ₹'.number_format($enquiry->offer_amount)." for “{$listing->title}”. Reply from Enquiries in your business portal."],
        };
        $listing->vendor->members->each(fn (User $m) => $this->notifications->notify($m, 'marketplace', $title, $message));

        $enquiry->setRelation('listing', $listing);
        $sent = match ($enquiry->kind) {
            'visit' => 'Visit request sent. The business will reply in your requests.',
            'apply' => 'Application sent. The hiring team will reply in your requests.',
            default => 'Offer sent. The business will reply in your requests.',
        };

        return ApiResponse::ok(EnquiryPresenter::enquiry($enquiry), null, $sent, 201);
    }

    /** The listing's headline price in rupees, or null when it has none (the same rule the listing page uses). */
    public static function price(CatalogListing $listing): ?float
    {
        $attributes = $listing->attributes ?? [];
        foreach (self::PRICE_KEYS as $key) {
            if (array_key_exists($key, $attributes)) {
                $value = $attributes[$key];

                return is_numeric($value) && $value > 0 ? (float) $value : null;
            }
        }

        return null;
    }
}
