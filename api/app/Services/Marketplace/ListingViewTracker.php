<?php

namespace App\Services\Marketplace;

use App\Models\CatalogListing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Counts a public listing page load into a per-day counter. Aggregate only: nothing about the visitor is stored.
 * Not counted: HEAD requests, obvious crawlers/link previews, and a business's own members looking at their own listing.
 * A page load is not a unique visitor: reloads count again. Tracking must never break the public page, so failures are logged and swallowed.
 */
class ListingViewTracker
{
    private const BOTS = '/bot|crawl|spider|slurp|headless|preview|facebookexternalhit|curl|wget|python-requests/i';

    public function record(Request $request, CatalogListing $listing, ?User $viewer): void
    {
        if ($request->isMethod('HEAD') || preg_match(self::BOTS, (string) $request->userAgent())) {
            return;
        }
        if ($viewer && $listing->vendor?->hasMember($viewer)) {
            return;
        }

        try {
            // One atomic statement (INSERT … ON DUPLICATE KEY / ON CONFLICT … DO UPDATE): parallel views never lose a count.
            DB::table('catalog_listing_daily_views')->upsert(
                [['listing_id' => $listing->id, 'day' => now()->utc()->toDateString(), 'views' => 1]],
                ['listing_id', 'day'],
                ['views' => DB::raw('views + 1')],
            );
        } catch (\Throwable $e) {
            Log::warning('listing view not recorded: '.$e->getMessage());
        }
    }

    public static function startedOn(): ?string
    {
        return DB::table('marketplace_metric_starts')->where('metric', 'listing_views')->value('started_on');
    }
}
