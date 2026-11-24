<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\CatalogListing;
use App\Models\MarketplaceReport;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Report this listing". Signed-in customers only, only for a listing the public can currently see, and one open report
 * per person per listing. A report never changes the listing: staff with marketplace.reports.handle triage it, and
 * taking content down stays a separate permission (marketplace.content.stop).
 */
class ListingReportController extends Controller
{
    public function __construct(private AuditLogger $audit)
    {
    }

    public function reasons()
    {
        return ApiResponse::ok(collect(MarketplaceReport::REASONS)->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values());
    }

    public function store(Request $request, string $slug)
    {
        $data = $request->validate([
            'reason_code' => ['required', 'string', Rule::in(array_keys(MarketplaceReport::REASONS))],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:reason_code,other'],
        ]);

        $listing = CatalogListing::eligible()->where('slug', $slug)->first();
        if (! $listing) {
            return ApiResponse::error('listing_not_found', 'That listing is not available.', 404);
        }

        $user = $request->user();
        if ($listing->vendor?->hasMember($user)) {
            return ApiResponse::error('own_listing', 'You cannot report your own business.', 403);
        }

        try {
            $report = MarketplaceReport::create([
                'listing_id' => $listing->id, 'reporter_id' => $user->id,
                'reason_code' => $data['reason_code'], 'details' => isset($data['details']) ? trim($data['details']) : null,
                'status' => 'open', 'open_key' => MarketplaceReport::openKey($listing->id, $user->id),
            ]);
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('already_reported', 'You have already reported this listing. Our team will review it.', 409);
        }

        // Audit stores ids and the reason code only: free text may contain contact details and stays in the report row.
        $this->audit->log('marketplace.report_created', $user, $report, ['listing_id' => $listing->id, 'reason_code' => $report->reason_code]);

        return ApiResponse::ok(['id' => $report->id, 'status' => 'open'], null, 'Thanks, we will review this listing.', 201);
    }
}
