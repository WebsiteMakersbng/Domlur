<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Services\Marketplace\ListingViewTracker;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A business's own listing performance. Ownership comes from the vendor.member middleware (another business is a 404) and every
 * query is pinned to THIS vendor's listing ids. Aggregate counts only: no customer ids, names or contact details are returned.
 *
 *  - views: public listing page loads (counted from the day tracking began; earlier days are reported as not recorded).
 *  - contact_reveals: customers who unlocked this business's contact (once per customer per pass period). It does NOT show
 *    that anyone called, messaged or booked.
 */
class PerformanceController extends Controller
{
    private const MAX_DAYS = 366;

    public function show(Request $request, Vendor $vendor)
    {
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'], 'UTC')->startOfDay() : $today;
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'], 'UTC')->startOfDay() : $to->subDays(29);
        if ($from->gt($to)) {
            return ApiResponse::error('invalid_range', 'The start date must be on or before the end date.', 422);
        }
        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            return ApiResponse::error('range_too_long', 'Choose a range of at most '.self::MAX_DAYS.' days.', 422);
        }

        $listings = $vendor->listings()->select('id', 'title', 'status')->get()->keyBy('id');
        $ids = $listings->keys()->all();
        $startedOn = ListingViewTracker::startedOn();

        $views = $ids ? DB::table('catalog_listing_daily_views')->whereIn('listing_id', $ids)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('listing_id, day, views')->get() : collect();

        $reveals = $ids ? DB::table('customer_contact_reveals')->whereIn('catalog_listing_id', $ids)
            ->where('revealed_at', '>=', $from->toDateTimeString())->where('revealed_at', '<', $to->addDay()->toDateTimeString())
            ->selectRaw('catalog_listing_id as listing_id, date(revealed_at) as day, count(*) as c')->groupBy('catalog_listing_id', DB::raw('date(revealed_at)'))->get() : collect();

        $viewsByDay = $views->groupBy(fn ($r) => substr((string) $r->day, 0, 10))->map(fn ($g) => (int) $g->sum('views'));
        $revealsByDay = $reveals->groupBy(fn ($r) => substr((string) $r->day, 0, 10))->map(fn ($g) => (int) $g->sum('c'));
        $viewsByListing = $views->groupBy('listing_id')->map(fn ($g) => (int) $g->sum('views'));
        $revealsByListing = $reveals->groupBy('listing_id')->map(fn ($g) => (int) $g->sum('c'));

        $series = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $key = $d->toDateString();
            $tracked = $startedOn !== null && $key >= $startedOn;
            $series[] = ['date' => $key, 'views' => $tracked ? (int) ($viewsByDay[$key] ?? 0) : null, 'contact_reveals' => (int) ($revealsByDay[$key] ?? 0)];
        }

        $rows = $listings->filter(fn ($l) => $l->status === 'published' || isset($viewsByListing[$l->id]) || isset($revealsByListing[$l->id]))
            ->map(fn ($l) => [
                'id' => $l->id, 'title' => $l->title, 'status' => $l->status,
                'views' => (int) ($viewsByListing[$l->id] ?? 0), 'contact_reveals' => (int) ($revealsByListing[$l->id] ?? 0),
            ])->sortBy([['views', 'desc'], ['contact_reveals', 'desc'], ['title', 'asc']])->values();

        return ApiResponse::ok([
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'totals' => ['views' => (int) $viewsByDay->sum(), 'contact_reveals' => (int) $revealsByDay->sum()],
            'views_tracking' => [
                'started_on' => $startedOn,
                // True when part (or all) of the chosen range is before views were recorded.
                'range_has_untracked_days' => $startedOn === null || $from->toDateString() < $startedOn,
                'range_fully_untracked' => $startedOn === null || $to->toDateString() < $startedOn,
            ],
            'by_day' => $series,
            'by_listing' => $rows,
            'notes' => [
                'views' => 'Public page loads of a listing. Reloads count again; your own team\'s visits and crawlers are excluded.',
                'contact_reveals' => 'Customers who unlocked your contact details (once per customer per pass period). This does not mean they called, messaged or booked.',
            ],
        ]);
    }
}
