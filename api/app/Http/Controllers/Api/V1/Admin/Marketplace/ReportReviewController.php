<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceReport;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Marketplace Reports queue (marketplace.reports.handle). Staff can resolve or dismiss a report, with a written note.
 * This permission cannot take a listing down: that stays with marketplace.content.stop, and the queue links to the listing.
 * Reporter identity is a name only (no phone or email); the vendor's private contact is never returned here.
 */
class ReportReviewController extends Controller
{
    use Concerns;

    public function __construct(private AuditLogger $audit)
    {
    }

    public function index(Request $request)
    {
        $status = $request->query('status', 'open');
        abort_unless(in_array($status, ['open', 'resolved', 'dismissed', 'all'], true), 422, 'Unknown status.');

        $rows = MarketplaceReport::with(['listing.vendor', 'listing.category', 'reporter:id,name'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy($status === 'open' ? 'created_at' : 'handled_at', $status === 'open' ? 'asc' : 'desc')
            ->limit(200)->get();

        // How many open reports each listing has, so staff see repeat offenders first-hand.
        $openCounts = MarketplaceReport::where('status', 'open')->whereIn('listing_id', $rows->pluck('listing_id'))
            ->selectRaw('listing_id, count(*) as c')->groupBy('listing_id')->pluck('c', 'listing_id');

        return ApiResponse::ok($rows->map(fn ($r) => $this->present($r, (int) ($openCounts[$r->listing_id] ?? 0)))->values());
    }

    public function resolve(Request $request, MarketplaceReport $report)
    {
        return $this->close($request, $report, 'resolved');
    }

    public function dismiss(Request $request, MarketplaceReport $report)
    {
        return $this->close($request, $report, 'dismissed');
    }

    private function close(Request $request, MarketplaceReport $report, string $to)
    {
        $note = $this->reason($request);
        $changed = MarketplaceReport::whereKey($report->id)->where('status', 'open')->update([
            'status' => $to, 'open_key' => null, 'handled_by' => $request->user()->id, 'handled_at' => now(), 'resolution_note' => $note,
        ]);
        if (! $changed) {
            return $this->invalidState('That report has already been handled.');
        }
        $report->refresh();
        $this->audit->log("marketplace.report_$to", $request->user(), $report, ['listing_id' => $report->listing_id, 'reason_code' => $report->reason_code, 'note' => $note]);

        return ApiResponse::ok($this->present($report->load(['listing.vendor', 'listing.category', 'reporter:id,name']), 0));
    }

    private function present(MarketplaceReport $r, int $openForListing): array
    {
        $l = $r->listing;

        return [
            'id' => $r->id, 'status' => $r->status,
            'reason_code' => $r->reason_code, 'reason' => MarketplaceReport::REASONS[$r->reason_code] ?? $r->reason_code,
            'details' => $r->details, 'created_at' => $r->created_at?->toIso8601String(), 'age_hours' => $this->ageHours($r->created_at),
            'reporter' => $r->reporter ? ['id' => $r->reporter->id, 'name' => $r->reporter->name] : null,
            'listing' => $l ? [
                'id' => $l->id, 'title' => $l->title, 'slug' => $l->slug, 'status' => $l->status, 'category' => $l->category?->name,
                'category_slug' => $l->category?->slug,
                'vendor' => $l->vendor ? ['id' => $l->vendor->id, 'name' => $l->vendor->name, 'status' => $l->vendor->status] : null,
                'open_reports' => $openForListing,
            ] : null,
            'handled_at' => $r->handled_at?->toIso8601String(), 'resolution_note' => $r->resolution_note,
        ];
    }
}
