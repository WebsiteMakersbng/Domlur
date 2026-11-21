<?php

namespace App\Http\Resources;

use App\Models\CatalogCategory;
use App\Models\CatalogFieldDefinition;
use App\Models\CatalogListing;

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
        ];
    }

    /** @param  \Illuminate\Support\Collection<int, CatalogFieldDefinition>  $fields active fields of the listing's category */
    public static function listing(CatalogListing $l, $fields, bool $detail = false): array
    {
        $values = $l->attributes ?? [];
        $attributes = [];
        foreach ($fields as $f) {
            if (array_key_exists($f->key, $values)) {
                $attributes[] = ['key' => $f->key, 'label' => $f->label, 'type' => $f->type, 'value' => $values[$f->key]];
            }
        }

        $out = [
            'id' => $l->id,
            'slug' => $l->slug,
            'title' => $l->title,
            'summary' => $l->summary,
            'category' => ['slug' => $l->category->slug, 'name' => $l->category->name],
            'city' => $l->city ? ['slug' => $l->city->slug, 'name' => $l->city->name] : null,
            'locality' => $l->locality ? ['id' => $l->locality->id, 'slug' => $l->locality->slug, 'name' => $l->locality->name] : null,
            'attributes' => $attributes,
            'published_at' => $l->published_at?->toIso8601String(),
            'refreshed_at' => ($l->refreshed_at ?? $l->published_at)?->toIso8601String(),
        ];

        if ($detail) {
            $out['description'] = $l->description;
        }

        return $out;
    }
}
