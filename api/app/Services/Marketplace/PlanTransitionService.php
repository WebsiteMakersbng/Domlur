<?php

namespace App\Services\Marketplace;

use App\Models\CatalogBanner;
use App\Models\CatalogBannerRevision;
use App\Models\CatalogListing;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEntitlement;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Slice 9 — what happens to a vendor's live items when a LOWER-limit plan window starts.
 *
 * Before it starts, the vendor can see what would pause and choose what to keep (vendor_entitlement_keeps). When the window
 * starts, applyDueFor() pauses everything over the new limits, server-side and exactly once per window
 * (vendor_entitlements.transition_applied_at). With no selection, the OLDEST approved items are kept: earliest approval date
 * first, the lower id breaking ties. Paused items are not live, do not use a slot, stay editable and can be resumed
 * through the vendor controllers when capacity is free and they still meet the approval and schedule rules.
 */
class PlanTransitionService
{
    public const PAUSE_REASON = 'plan_downgrade';

    public function __construct(private EntitlementService $entitlements, private AuditLogger $audit)
    {
    }

    /** The earliest window that has not started yet (the one a downgrade would arrive with). */
    public function upcoming(Vendor $vendor): ?VendorEntitlement
    {
        return $vendor->entitlements()->where('status', 'active')->where('starts_at', '>', now())->orderBy('starts_at')->orderBy('id')->first();
    }

    // ---- ranking -----------------------------------------------------------

    /** Live listings, oldest approval first: published_at, then id. */
    public function liveListings(Vendor $vendor): Collection
    {
        return $vendor->listings()->where('status', 'published')->get(['id', 'title', 'published_at', 'created_at'])
            ->sortBy(fn ($l) => [($l->published_at ?? $l->created_at)->getTimestamp(), $l->id])->values();
    }

    /** Live banners (approved, not ended; a scheduled one holds a slot too), oldest approval first: approved_at, then id. */
    public function liveBanners(Vendor $vendor): Collection
    {
        return $this->entitlements->liveBanners($vendor)->get(['id', 'title', 'approved_at', 'created_at'])
            ->sortBy(fn ($b) => [($b->approved_at ?? $b->created_at)->getTimestamp(), $b->id])->values();
    }

    /**
     * Which ids survive a limit: the vendor's selection first (in oldest-first order, trimmed to the limit), then the
     * oldest remaining items fill any free slots. The same function feeds the preview and the real run.
     *
     * @param  Collection  $ranked  items in oldest-first order
     * @param  int[]  $selected
     * @return int[]
     */
    public function keepSet(Collection $ranked, int $limit, array $selected): array
    {
        $ids = $ranked->pluck('id')->all();
        $chosen = array_values(array_filter($ids, fn ($id) => in_array($id, $selected, true)));
        $keep = array_slice($chosen, 0, $limit);
        foreach ($ids as $id) {
            if (count($keep) >= $limit) {
                break;
            }
            if (! in_array($id, $keep, true)) {
                $keep[] = $id;
            }
        }

        return $keep;
    }

    private function selected(VendorEntitlement $e, string $type): array
    {
        return DB::table('vendor_entitlement_keeps')->where('entitlement_id', $e->id)->where('item_type', $type)->pluck('item_id')->map(fn ($i) => (int) $i)->all();
    }

    // ---- preview + selection (before the window starts) -------------------

    /** @return array<string,mixed>|null null when no lower-limit window is coming */
    public function preview(Vendor $vendor): ?array
    {
        $next = $this->upcoming($vendor);
        if (! $next) {
            return null;
        }
        $limits = $this->entitlements->limits($vendor);
        $listings = $this->liveListings($vendor);
        $banners = $this->liveBanners($vendor);
        $lowerListings = $next->listing_limit < $limits['listings'];
        $lowerBanners = $next->banner_limit < $limits['banners'];
        $overListings = $listings->count() > $next->listing_limit;
        $overBanners = $banners->count() > $next->banner_limit;
        if (! $lowerListings && ! $lowerBanners && ! $overListings && ! $overBanners) {
            return null;
        }

        $kind = function (Collection $ranked, int $limit, string $type) use ($next) {
            $keep = $this->keepSet($ranked, $limit, $this->selected($next, $type));
            $date = fn ($i) => ($type === 'listing' ? ($i->published_at ?? $i->created_at) : ($i->approved_at ?? $i->created_at))->toIso8601String();

            return [
                'limit' => $limit, 'live' => $ranked->count(), 'will_pause' => max(0, $ranked->count() - $limit),
                'items' => $ranked->map(fn ($i) => ['id' => $i->id, 'title' => $i->title, 'approved_at' => $date($i), 'will_keep' => in_array($i->id, $keep, true)])->values(),
                'selected' => $this->selected($next, $type),
            ];
        };

        return [
            'starts_at' => $next->starts_at->toIso8601String(),
            'ends_at' => $next->ends_at->toIso8601String(),
            'from' => $limits,
            'to' => ['listings' => $next->listing_limit, 'banners' => $next->banner_limit],
            'needs_choice' => $overListings || $overBanners,
            'selection_saved' => DB::table('vendor_entitlement_keeps')->where('entitlement_id', $next->id)->exists(),
            'listings' => $kind($listings, $next->listing_limit, 'listing'),
            'banners' => $kind($banners, $next->banner_limit, 'banner'),
            'fallback' => 'Anything you do not choose is decided automatically: the items approved longest ago are kept first, and the lower id wins a tie.',
        ];
    }

    /**
     * Save what to keep. Only currently-live items of THIS business can be named, and no more than the new limit.
     *
     * @param  int[]  $listingIds
     * @param  int[]  $bannerIds
     *
     * @throws QuotaException
     */
    public function saveSelection(Vendor $vendor, User $actor, array $listingIds, array $bannerIds): void
    {
        DB::transaction(function () use ($vendor, $actor, $listingIds, $bannerIds) {
            $locked = Vendor::whereKey($vendor->id)->lockForUpdate()->firstOrFail();
            $next = $this->upcoming($locked);
            if (! $next) {
                throw new QuotaException('no_upcoming_change', 'There is no plan change coming up.', 409);
            }
            $listingIds = array_values(array_unique(array_map('intval', $listingIds)));
            $bannerIds = array_values(array_unique(array_map('intval', $bannerIds)));
            $liveL = $this->liveListings($locked)->pluck('id')->all();
            $liveB = $this->liveBanners($locked)->pluck('id')->all();
            if (array_diff($listingIds, $liveL) || array_diff($bannerIds, $liveB)) {
                throw new QuotaException('invalid_selection', 'You can only keep services and banners that are live right now.', 422);
            }
            if (count($listingIds) > $next->listing_limit) {
                throw new QuotaException('selection_too_large', "The new plan allows {$next->listing_limit} live services; you chose ".count($listingIds).'.', 422);
            }
            if (count($bannerIds) > $next->banner_limit) {
                throw new QuotaException('selection_too_large', "The new plan allows {$next->banner_limit} live banners; you chose ".count($bannerIds).'.', 422);
            }

            DB::table('vendor_entitlement_keeps')->where('entitlement_id', $next->id)->delete();
            $now = now();
            $rows = array_merge(
                array_map(fn ($id) => ['entitlement_id' => $next->id, 'item_type' => 'listing', 'item_id' => $id, 'created_at' => $now, 'updated_at' => $now], $listingIds),
                array_map(fn ($id) => ['entitlement_id' => $next->id, 'item_type' => 'banner', 'item_id' => $id, 'created_at' => $now, 'updated_at' => $now], $bannerIds),
            );
            $rows && DB::table('vendor_entitlement_keeps')->insert($rows);
            $this->audit->log('marketplace.plan_transition_selection_saved', $actor, $locked, [
                'entitlement_id' => $next->id, 'listing_ids' => $listingIds, 'banner_ids' => $bannerIds,
            ]);
        });
    }

    public function clearSelection(Vendor $vendor, User $actor): void
    {
        $next = $this->upcoming($vendor);
        if (! $next) {
            throw new QuotaException('no_upcoming_change', 'There is no plan change coming up.', 409);
        }
        DB::table('vendor_entitlement_keeps')->where('entitlement_id', $next->id)->delete();
        $this->audit->log('marketplace.plan_transition_selection_cleared', $actor, $vendor, ['entitlement_id' => $next->id]);
    }

    // ---- applying when the window starts ----------------------------------

    /** Cheap guard for hot paths: is there a started window whose limits have not been applied yet? */
    public function hasDue(Vendor $vendor): bool
    {
        return $vendor->entitlements()->where('status', 'active')->where('starts_at', '<=', now())->whereNull('transition_applied_at')->exists();
    }

    /** Vendors with a started, un-applied window (for the scheduled command). */
    public function dueVendorIds(): array
    {
        return VendorEntitlement::where('status', 'active')->where('starts_at', '<=', now())->whereNull('transition_applied_at')->distinct()->pluck('vendor_id')->all();
    }

    /**
     * Apply every due window, for every business. Called on the PUBLIC read paths so a lower-limit window is in force the moment it
     * starts even when the scheduler is idle and the vendor never opens the dashboard. Same code, same selection and fallback as
     * the scheduled command and the vendor portal, and idempotent: a window is applied once, so whichever caller gets there first
     * decides and the others find it already stamped.
     *
     * @return int number of items paused by this call
     */
    public function applyAllDue(): int
    {
        $ids = $this->dueVendorIds();
        if (! $ids) {
            return 0;
        }
        $paused = 0;
        foreach (Vendor::whereIn('id', $ids)->get() as $vendor) {
            try {
                $r = $this->applyDueFor($vendor);
                $paused += count($r['listings']) + count($r['banners']);
            } catch (\Throwable $e) {
                // One business failing must not stop the others. Its window stays unapplied, and Vendor::publiclyActive() keeps
                // that business off the public site until it is (fail closed: never serve items above a limit that has begun).
                Log::error("plan transition failed for vendor {$vendor->id}: ".$e->getMessage());
            }
        }

        return $paused;
    }

    /**
     * Apply the limits of the window that is running NOW, once. Safe to call from anywhere and concurrently: the vendor row
     * is locked and the window is stamped inside the same transaction.
     *
     * @return array{listings:int[],banners:int[]} ids that were paused (empty when nothing to do)
     */
    public function applyDueFor(Vendor $vendor): array
    {
        $none = ['listings' => [], 'banners' => []];
        if (! $this->hasDue($vendor)) {
            return $none;
        }

        $paused = DB::transaction(function () use ($vendor, $none) {
            $locked = Vendor::whereKey($vendor->id)->lockForUpdate()->firstOrFail();
            // Windows that started and were skipped over (e.g. a gap, or a short window) are stamped without pausing anything.
            $unapplied = $locked->entitlements()->where('status', 'active')->where('starts_at', '<=', now())->whereNull('transition_applied_at')->get();
            if ($unapplied->isEmpty()) {
                return $none;
            }
            $current = $this->entitlements->current($locked);
            $result = $none;
            if ($current && $unapplied->contains('id', $current->id)) {
                $result = $this->enforce($locked, $current);
            }
            VendorEntitlement::whereIn('id', $unapplied->pluck('id'))->update(['transition_applied_at' => now()]);

            return $result;
        });

        if ($paused['listings'] || $paused['banners']) {
            $this->audit->log('marketplace.plan_transition_applied', null, $vendor, ['paused_listing_ids' => $paused['listings'], 'paused_banner_ids' => $paused['banners']]);
            $n = count($paused['listings']) + count($paused['banners']);
            $dispatcher = app(NotificationDispatcher::class);
            $vendor->members()->get()->each(fn (User $u) => $dispatcher->notify($u, 'marketplace', 'Plan change: some items are paused',
                "Your new plan has lower limits, so {$n} item(s) were paused. You can still edit them and resume them when a slot is free."));
        }

        return $paused;
    }

    private function enforce(Vendor $vendor, VendorEntitlement $window): array
    {
        $out = ['listings' => [], 'banners' => []];

        $listings = $this->liveListings($vendor);
        if ($listings->count() > $window->listing_limit) {
            $keep = $this->keepSet($listings, $window->listing_limit, $this->selected($window, 'listing'));
            $out['listings'] = $listings->pluck('id')->diff($keep)->values()->all();
            foreach ($out['listings'] as $id) {
                CatalogListing::whereKey($id)->where('status', 'published')->update([
                    'status' => 'paused', 'paused_at' => now(), 'pause_reason' => self::PAUSE_REASON, 'edited_while_paused' => false,
                ]);
                // A change waiting on a live listing cannot be approved while it is paused.
                DB::table('catalog_listing_revisions')->where('listing_id', $id)->where('status', 'pending')
                    ->update(['status' => 'rejected', 'review_reason' => 'Listing paused by a plan change.', 'updated_at' => now()]);
            }
        }

        $banners = $this->liveBanners($vendor);
        if ($banners->count() > $window->banner_limit) {
            $keep = $this->keepSet($banners, $window->banner_limit, $this->selected($window, 'banner'));
            $out['banners'] = $banners->pluck('id')->diff($keep)->values()->all();
            foreach ($out['banners'] as $id) {
                CatalogBanner::whereKey($id)->where('status', 'approved')->update([
                    'status' => 'paused', 'paused_at' => now(), 'pause_reason' => self::PAUSE_REASON, 'edited_while_paused' => false,
                ]);
                CatalogBannerRevision::where('banner_id', $id)->where('status', 'pending')->get()->each(function (CatalogBannerRevision $r) {
                    $r->image_path && Storage::disk('local')->delete($r->image_path);
                    $r->update(['status' => 'withdrawn', 'pending_for' => null, 'image_path' => null, 'image_mime' => null, 'review_reason' => 'Banner paused by a plan change.']);
                });
            }
        }

        return $out;
    }
}
