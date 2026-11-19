<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Review;
use App\Models\Role;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;

/** No charting library — plain numbers, matching how this admin section was scoped from the start. */
class ReportController extends Controller
{
    /**
     * Weekly signup counts for the last 12 weeks — a dedicated aggregate, not derived from the
     * capped 200-row admin user list, so it stays correct regardless of how many users exist.
     * Grouped in PHP rather than a DB-specific date-truncation function (sqlite's strftime vs
     * MySQL's DATE_FORMAT/YEARWEEK behave differently), matching this codebase's usual avoidance
     * of raw SQL that diverges between the two engines.
     */
    public function userGrowth()
    {
        $since = now()->subWeeks(11)->startOfWeek();

        $weeks = collect(range(0, 11))->map(fn ($i) => $since->copy()->addWeeks($i)->format('o-\WW'))->values();

        $counts = array_fill_keys($weeks->all(), 0);

        foreach (User::where('created_at', '>=', $since)->get(['created_at']) as $user) {
            $week = $user->created_at->format('o-\WW');
            if (array_key_exists($week, $counts)) {
                $counts[$week]++;
            }
        }

        return ApiResponse::ok($weeks->map(fn ($week) => ['week' => $week, 'count' => $counts[$week]]));
    }

    /** Top PMs by active-listing count and average rating. */
    public function pmPerformance()
    {
        $pmRoleId = Role::where('slug', 'property_manager')->value('id');

        $pms = User::whereHas('roles', fn ($q) => $q->where('roles.id', $pmRoleId))
            ->withCount(['listings as active_listings_count' => fn ($q) => $q->where('status', 'approved')])
            ->get(['id', 'name']);

        $ratings = Review::where('review_type', Review::TYPE_PROPERTY_MANAGER)
            ->where('status', 'approved')
            ->whereIn('reviewee_user_id', $pms->pluck('id'))
            ->select('reviewee_user_id', DB::raw('avg(overall_rating) as avg_rating'), DB::raw('count(*) as review_count'))
            ->groupBy('reviewee_user_id')
            ->get()
            ->keyBy('reviewee_user_id');

        return ApiResponse::ok(
            $pms->map(fn (User $pm) => [
                'id' => $pm->id,
                'name' => $pm->name,
                'active_listings_count' => $pm->active_listings_count,
                'average_rating' => isset($ratings[$pm->id]) ? round((float) $ratings[$pm->id]->avg_rating, 1) : null,
                'review_count' => $ratings[$pm->id]->review_count ?? 0,
            ])->sortByDesc('active_listings_count')->values()
        );
    }
}
