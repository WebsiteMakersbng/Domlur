<?php

namespace App\Http\Resources;

use App\Models\CatalogBanner;
use App\Models\CatalogListing;
use App\Models\Vendor;
use App\Services\Marketplace\ContactLeakDetector;
use App\Support\Catalog\ListingPhoto;
use App\Support\Catalog\ListingVideo;

/**
 * Presenters for the vendor portal and the staff queues. Like CatalogPresenter, every
 * field is listed explicitly. The private contact is included ONLY when the caller
 * passes $withContact (the owning vendor, or staff holding marketplace.vendors.review).
 */
class VendorPresenter
{
    public static function vendor(Vendor $v, bool $withContact = false): array
    {
        $out = [
            'id' => $v->id,
            'name' => $v->name,
            'slug' => $v->slug,
            'description' => $v->description,
            'category' => $v->relationLoaded('category') && $v->category ? ['slug' => $v->category->slug, 'name' => $v->category->name] : null,
            'locality' => $v->relationLoaded('locality') && $v->locality ? ['id' => $v->locality->id, 'name' => $v->locality->name] : null,
            'status' => $v->status,
            'status_reason' => $v->status_reason,
            'submitted_at' => $v->submitted_at?->toIso8601String(),
            'reviewed_at' => $v->reviewed_at?->toIso8601String(),
            'suspended_at' => $v->suspended_at?->toIso8601String(),
        ];

        if ($withContact) {
            $c = $v->contact;
            $out['pending_profile'] = $v->pending_profile;
            $out['pending_profile_at'] = $v->pending_profile_at?->toIso8601String();
            $out['contact'] = $c ? ['phone' => $c->phone, 'email' => $c->email, 'consent_at' => $c->consent_at?->toIso8601String()] : null;
        }

        return $out;
    }

    public static function listing(CatalogListing $l, bool $withFlags = false, bool $staff = false): array
    {
        $out = [
            'id' => $l->id,
            'slug' => $l->slug,
            'title' => $l->title,
            'summary' => $l->summary,
            'description' => $l->description,
            'category' => $l->relationLoaded('category') && $l->category ? ['slug' => $l->category->slug, 'name' => $l->category->name] : null,
            'locality_id' => $l->locality_id,
            // The exact pin, for the owner and staff only (the public sees an approximate area, see CatalogPresenter).
            'lat' => $l->lat,
            'lng' => $l->lng,
            'attributes' => $l->attributes ?? (object) [],
            'photo_url' => ListingPhoto::url(
                $staff ? "/admin/marketplace/listings/{$l->id}/photo" : "/vendor/businesses/{$l->vendor_id}/listings/{$l->id}/photo",
                $l->photo_path,
            ),
            'video_url' => ListingVideo::url(
                $staff ? "/admin/marketplace/listings/{$l->id}/video" : "/vendor/businesses/{$l->vendor_id}/listings/{$l->id}/video",
                $l->video_path,
            ),
            'photo_urls' => ListingPhoto::urls(
                $staff ? "/admin/marketplace/listings/{$l->id}/photo" : "/vendor/businesses/{$l->vendor_id}/listings/{$l->id}/photo",
                $l->photoGallery(),
            ),
            'status' => $l->status,
            'review_reason' => $l->review_reason,
            'submitted_at' => $l->submitted_at?->toIso8601String(),
            'published_at' => $l->published_at?->toIso8601String(),
            'has_pending_revision' => $l->relationLoaded('revisions') ? $l->revisions->where('status', 'pending')->isNotEmpty() : null,
            // Why staff turned down the latest change to a live listing (the live version stays as it was).
            'revision_review_reason' => $l->relationLoaded('revisions') && $l->status === 'published'
                && ($latest = $l->revisions->sortByDesc('id')->first()) && $latest->status === 'rejected' ? $latest->review_reason : null,
            'paused' => $l->status === 'paused' ? ['reason' => $l->pause_reason, 'at' => $l->paused_at?->toIso8601String(), 'edited' => (bool) $l->edited_while_paused] : null,
        ];
        if ($withFlags) {
            $out['flags'] = ContactLeakDetector::scan($l->title, $l->summary, $l->description, $l->attributes);
        }

        return $out;
    }

    public static function banner(CatalogBanner $b, string $imageRoute, bool $withFlags = false): array
    {
        $out = [
            'id' => $b->id,
            'title' => $b->title,
            'alt_text' => $b->alt_text,
            'target_url' => $b->target_url,
            'placement' => $b->placement,
            'starts_at' => $b->starts_at?->toIso8601String(),
            'ends_at' => $b->ends_at?->toIso8601String(),
            'status' => $b->status,
            'review_reason' => $b->review_reason,
            'submitted_at' => $b->submitted_at?->toIso8601String(),
            'image_url' => $imageRoute,
            'paused' => $b->status === 'paused' ? ['reason' => $b->pause_reason, 'at' => $b->paused_at?->toIso8601String(), 'edited' => (bool) $b->edited_while_paused] : null,
        ];
        if ($withFlags) {
            $out['flags'] = ContactLeakDetector::scan($b->title, $b->alt_text);
        }
        // A staged edit of a live banner (pending) or one staff sent back (rejected, with the reason).
        if ($b->relationLoaded('latestRevision') && ($r = $b->latestRevision) && in_array($r->status, ['pending', 'rejected'], true)) {
            $out['revision'] = [
                'id' => $r->id, 'status' => $r->status, 'title' => $r->title, 'alt_text' => $r->alt_text, 'target_url' => $r->target_url,
                'starts_at' => $r->starts_at?->toIso8601String(), 'ends_at' => $r->ends_at?->toIso8601String(),
                'review_reason' => $r->review_reason, 'submitted_at' => $r->submitted_at?->toIso8601String(),
                'image_url' => $r->image_path ? preg_replace('#/image$#', '/revision/image', $imageRoute) : $imageRoute,
            ] + ($withFlags ? ['flags' => ContactLeakDetector::scan($r->title, $r->alt_text)] : []);
        }

        return $out;
    }
}
