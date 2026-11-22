<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\CatalogListing;
use App\Services\Marketplace\Billing\BillingException;
use App\Services\Marketplace\Billing\CustomerEntitlementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The ONLY place a business's private contact leaves the server for a customer. Every request, including a repeat,
 * re-checks (1) the caller is signed in, (2) the listing is eligible right now (published, live, vendor verified and
 * inside a paid window) and (3) the caller holds an active customer pass. Nothing here is ever cacheable.
 *
 * This is the marketplace flow (/marketplace/listings/{slug}/…). The property contact flow
 * (POST /listings/{id}/reveal-contact) is a different product and is untouched.
 */
class ContactRevealController extends Controller
{
    public function __construct(private CustomerEntitlementService $access)
    {
    }

    /** Spend one distinct unlock (free if this listing is already unlocked in the current period) and return the contact. */
    public function reveal(Request $request, string $slug): JsonResponse
    {
        $listing = $this->eligible($slug);
        if (! $listing) {
            return $this->private(ApiResponse::error('listing_not_found', 'That listing is not available.', 404));
        }
        $contact = $listing->vendor?->contact;
        if (! $contact || (! $contact->phone && ! $contact->email)) {
            // Checked BEFORE charging: nothing is spent on a listing that has no contact to show.
            return $this->private(ApiResponse::error('contact_unavailable', 'This business has no contact details to show.', 409));
        }

        try {
            $quota = $this->access->consumeReveal($request->user(), $listing);
        } catch (BillingException $e) {
            return $this->private(ApiResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->extra ?: null));
        }

        return $this->private(ApiResponse::ok($this->payload($listing, $contact, $quota)));
    }

    /**
     * Re-open a contact that is ALREADY unlocked in the current period. Never charges and never unlocks:
     * a listing that is not unlocked answers 409 not_revealed so a page view can never spend an unlock.
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $listing = $this->eligible($slug);
        if (! $listing) {
            return $this->private(ApiResponse::error('listing_not_found', 'That listing is not available.', 404));
        }
        $revealed = $this->access->alreadyRevealed($request->user(), $listing);
        if ($revealed === null) {
            return $this->private(ApiResponse::error('plan_required', 'You need an active customer plan to reveal contact details.', 402));
        }
        if (! $revealed) {
            return $this->private(ApiResponse::error('not_revealed', 'This contact has not been unlocked in your current plan period.', 409));
        }
        $contact = $listing->vendor?->contact;
        if (! $contact) {
            return $this->private(ApiResponse::error('contact_unavailable', 'This business has no contact details to show.', 409));
        }
        $summary = $this->access->summary($request->user())['reveals'];

        return $this->private(ApiResponse::ok($this->payload($listing, $contact, $summary + ['charged' => false])));
    }

    private function eligible(string $slug): ?CatalogListing
    {
        return CatalogListing::eligible()->with(['vendor.contact'])->where('slug', $slug)->first();
    }

    private function payload(CatalogListing $listing, $contact, array $quota): array
    {
        return [
            'listing' => ['slug' => $listing->slug, 'title' => $listing->title],
            'business' => ['name' => $listing->vendor->name],
            'contact' => ['phone' => $contact->phone, 'email' => $contact->email],
            'quota' => ['limit' => $quota['limit'], 'used' => $quota['used'], 'remaining' => $quota['remaining'], 'charged' => $quota['charged']],
        ];
    }

    /** Private contact data must never be stored by a browser cache, CDN or proxy, and differs per caller. */
    private function private(JsonResponse $response): JsonResponse
    {
        return $response->withHeaders(['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Vary' => 'Authorization, Cookie']);
    }
}
