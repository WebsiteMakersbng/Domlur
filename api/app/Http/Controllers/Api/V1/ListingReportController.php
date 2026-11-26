<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingReport;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Report this ad" for property listings. Signed-in visitors only, only for a listing they can see, never their own, and
 * one open report per person per listing. A report never changes the listing; admins triage it and take a listing down
 * through the existing moderation status endpoint.
 */
class ListingReportController extends Controller
{
    public function __construct(private AuditLogger $audit)
    {
    }

    public function reasons()
    {
        return ApiResponse::ok(collect(ListingReport::REASONS)->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values());
    }

    public function store(Request $request, Listing $listing)
    {
        $data = $request->validate([
            'reason_code' => ['required', 'string', Rule::in(array_keys(ListingReport::REASONS))],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:reason_code,other'],
        ]);
        $user = $request->user();
        if ($listing->status !== 'approved') {
            return ApiResponse::error('listing_not_found', 'That listing is not available.', 404);
        }
        if ($listing->owner_id === $user->id) {
            return ApiResponse::error('own_listing', 'You cannot report your own listing.', 403);
        }

        try {
            $report = ListingReport::create([
                'listing_id' => $listing->id, 'reporter_id' => $user->id, 'reason_code' => $data['reason_code'],
                'details' => isset($data['details']) ? trim($data['details']) : null,
                'status' => 'open', 'open_key' => "{$listing->id}:{$user->id}",
            ]);
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('already_reported', 'You have already reported this listing. Our team will review it.', 409);
        }

        // Ids and the reason code only: free text may hold contact details and stays in the report row.
        $this->audit->log('listing.report_created', $user, $report, ['listing_id' => $listing->id, 'reason_code' => $report->reason_code]);

        return ApiResponse::ok(['id' => $report->id, 'status' => 'open'], null, 'Thanks, we will review this listing.', 201);
    }

    /** Admin queue: open reports first, newest first. */
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), ['open', 'resolved', 'dismissed'], true) ? $request->query('status') : 'open';
        $rows = ListingReport::with(['listing:id,title,status', 'reporter:id,name'])
            ->where('status', $status)->latest()->limit(100)->get()
            ->map(fn (ListingReport $r) => [
                'id' => $r->id, 'reason_code' => $r->reason_code, 'reason' => ListingReport::REASONS[$r->reason_code] ?? $r->reason_code,
                'details' => $r->details, 'status' => $r->status, 'created_at' => $r->created_at?->toIso8601String(),
                'listing' => $r->listing ? ['id' => $r->listing->id, 'title' => $r->listing->title, 'status' => $r->listing->status] : null,
                'reporter' => $r->reporter?->name,
            ]);

        return ApiResponse::ok($rows);
    }

    public function handle(Request $request, ListingReport $report)
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(['resolved', 'dismissed'])]]);
        if ($report->status !== 'open') {
            return ApiResponse::error('already_handled', 'This report has already been handled.', 409);
        }
        $report->update(['status' => $data['outcome'], 'open_key' => null, 'handled_by' => $request->user()->id, 'handled_at' => now()]);
        $this->audit->log('listing.report_'.$data['outcome'], $request->user(), $report, ['listing_id' => $report->listing_id]);

        return ApiResponse::ok(['id' => $report->id, 'status' => $report->status]);
    }
}
