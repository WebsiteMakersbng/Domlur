<?php

namespace App\Http\Resources;

use App\Models\CatalogCategory;
use App\Models\CatalogFieldDefinition;
use App\Models\CatalogListing;
use App\Support\Catalog\ListingLocation;
use App\Support\Catalog\ListingPhoto;
use App\Support\Catalog\ListingVideo;
use Illuminate\Support\Collection;

/**
 * The ONLY place a catalog record is turned into public JSON. Every field is
 * listed explicitly (an allowlist): nothing is ever serialised from the model
 * wholesale, so a column added later cannot leak. There is intentionally no
 * contact, owner or internal-status field here.
 */
class CatalogPresenter
{
    public static function category(CatalogCategory $c, int $count): array
    {
        return [
            'slug' => $c->slug,
            'name' => $c->name,
            'description' => $c->description,
            'icon' => $c->icon,
            'listing_count' => $count,
        ];
    }

    public static function field(CatalogFieldDefinition $f): array
    {
        return [
            'key' => $f->key,
            'label' => $f->label,
            'type' => $f->type,
            'options' => $f->options,
            'step' => $f->step ?? 'details',
            'show_when' => $f->show_when,
            'unit' => $f->unit,
        ];
    }

    /**
     * @param  Collection<int, CatalogFieldDefinition>  $fields  active fields of the listing's category
     * @param  bool  $exactLocation  the viewer holds an active customer pass (detail only); cards never carry the pin
     */
    public static function listing(CatalogListing $l, $fields, bool $detail = false, bool $exactLocation = false): array
    {
        $out = [
            'id' => $l->id,
            'slug' => $l->slug,
            'title' => $l->title,
            'summary' => $l->summary,
            'category' => ['slug' => $l->category->slug, 'name' => $l->category->name],
            'city' => $l->city ? ['slug' => $l->city->slug, 'name' => $l->city->name] : null,
            'locality' => $l->locality ? ['id' => $l->locality->id, 'slug' => $l->locality->slug, 'name' => $l->locality->name] : null,
            'attributes' => self::attributes($l->attributes ?? [], $fields),
            'published_at' => $l->published_at?->toIso8601String(),
            'refreshed_at' => ($l->refreshed_at ?? $l->published_at)?->toIso8601String(),
        ];

        if ($l->photo_path) {
            $out['photo_url'] = ListingPhoto::url("/marketplace/listings/{$l->slug}/photo", $l->photo_path);
            $out['photo_urls'] = ListingPhoto::urls("/marketplace/listings/{$l->slug}/photo", $l->photoGallery());
        }
        if ($l->video_path) {
            $out['video_url'] = ListingVideo::url("/marketplace/listings/{$l->slug}/video", $l->video_path);
        }

        if ($detail) {
            $out['description'] = $l->description;
            $out['location'] = self::location($l, $exactLocation);
        }

        return $out;
    }

    /** The approximate area for everyone; the exact pin only when $exact (an active customer pass). */
    public static function location(CatalogListing $l, bool $exact): ?array
    {
        $approx = ListingLocation::approx($l);
        if (! $approx) {
            return null;
        }
        $hasPin = $l->lat !== null && $l->lng !== null;

        return [
            'approx' => $approx,
            'exact' => $exact && $hasPin ? ['lat' => (float) $l->lat, 'lng' => (float) $l->lng] : null,
            // Locked = there is an exact pin this viewer may not see. Without a pin there is nothing to unlock.
            'locked' => $hasPin && ! $exact,
        ];
    }

    /** @param iterable<CatalogFieldDefinition> $fields */
    public static function attributes(array $values, iterable $fields): array
    {
        $attributes = [];
        foreach ($fields as $f) {
            if (array_key_exists($f->key, $values)) {
                $attributes[] = ['key' => $f->key, 'label' => $f->label, 'type' => $f->type, 'value' => $values[$f->key]];
            }
        }

        return $attributes;
    }
}
