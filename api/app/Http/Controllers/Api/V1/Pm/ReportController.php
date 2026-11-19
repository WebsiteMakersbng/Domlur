<?php

namespace App\Http\Controllers\Api\V1\Pm;

use App\Http\Controllers\Controller;
use App\Models\Lease;
use App\Models\Listing;
use App\Models\MaintenanceTicket;
use App\Models\PropertyApplication;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** No charting library — plain aggregate numbers, matching how AdminReports was scoped from the start. */
class ReportController extends Controller
{
    private function listingIds(Request $request): array
    {
        return Listing::where('owner_id', $request->user()->id)->pluck('id')->all();
    }

    public function occupancy(Request $request)
    {
        $listingIds = $this->listingIds($request);
        $totalListings = count($listingIds);
        $activeLeases = Lease::whereIn('listing_id', $listingIds)->where('status', 'active')->count();

        return ApiResponse::ok([
            'total_listings' => $totalListings,
            'active_leases' => $activeLeases,
            'occupancy_rate' => $totalListings > 0 ? round($activeLeases / $totalListings * 100, 1) : 0,
        ]);
    }

    public function maintenance(Request $request)
    {
        $listingIds = $this->listingIds($request);
        $tickets = MaintenanceTicket::whereIn('listing_id', $listingIds)->get(['status', 'category', 'urgency']);

        // (object) cast on each group: countBy() on an empty collection
        // json_encodes to `[]`, not `{}` — a PM with no tickets yet would send
        // clients a list where they expect a keyed map. Same trap that wedged
        // /me's notification_preferences; keep these shapes stable regardless
        // of whether any tickets exist.
        return ApiResponse::ok([
            'total' => $tickets->count(),
            'by_status' => (object) $tickets->countBy('status')->all(),
            'by_category' => (object) $tickets->countBy('category')->all(),
            'by_urgency' => (object) $tickets->countBy('urgency')->all(),
        ]);
    }

    /** Views/leads/applications per listing — sortable client-side off this flat list. */
    public function propertyPerformance(Request $request)
    {
        $listings = Listing::where('owner_id', $request->user()->id)
            ->withCount(['leads', 'reviews'])
            ->get(['id', 'title', 'views', 'status']);

        $applicationCounts = PropertyApplication::whereIn('listing_id', $listings->pluck('id'))
            ->selectRaw('listing_id, count(*) as count')
            ->groupBy('listing_id')
            ->pluck('count', 'listing_id');

        return ApiResponse::ok($listings->map(fn (Listing $l) => [
            'id' => $l->id,
            'title' => $l->title,
            'status' => $l->status,
            'views' => $l->views,
            'leads_count' => $l->leads_count,
            'applications_count' => $applicationCounts[$l->id] ?? 0,
            'reviews_count' => $l->reviews_count,
        ]));
    }
}
