<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ListingResource extends JsonResource
{
    private const TYPE_LABELS = [
        'flat' => 'Flat Available',
        'flatmate' => 'Flatmate Wanted',
        'room' => 'Room Available',
        'pg' => 'PG Available',
    ];

    private const FURNISHING_LABELS = [
        'unfurnished' => 'Unfurnished',
        'semi_furnished' => 'Semi Furnished',
        'furnished' => 'Furnished',
    ];

    public function __construct(
        $resource,
        private bool $full = false,
        private ?User $viewer = null,
        private ?bool $isFavoriteOverride = null,
        private ?bool $contactRevealedOverride = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $l = $this->resource;

        $isFavorite = $this->isFavoriteOverride ?? ($this->viewer && $l->relationLoaded('favoritedBy')
            ? $l->favoritedBy->contains($this->viewer->id)
            : false);

        $contactRevealed = $this->contactRevealedOverride ?? false;

        $out = [
            'id' => $l->id,
            'type' => $l->type,
            'type_label' => self::TYPE_LABELS[$l->type] ?? $l->type,
            'title' => $l->title,
            'slug' => $l->slug,
            'headline' => (self::TYPE_LABELS[$l->type] ?? '') . ' in ' . ($l->locality->name ?? ''),
            'locality' => $l->locality->name ?? null,
            'locality_id' => $l->locality_id,
            'city' => $l->city->name ?? null,

            'status' => $l->status,

            'rent' => $l->rent,
            'deposit' => $l->deposit,
            // The PM-set deposit if there is one, otherwise the standard
            // 3x-rent convention — for display where "—" would be misleading.
            'typical_deposit' => $l->typicalDeposit(),
            'deposit_is_estimated' => is_null($l->deposit),
            'maintenance' => $l->maintenance,
            'move_in_total' => $l->moveInTotal(),

            'bhk' => $l->bhk,
            'furnishing' => $l->furnishing,
            'furnishing_label' => self::FURNISHING_LABELS[$l->furnishing] ?? $l->furnishing,
            'meals_included' => $l->meals_included,
            'gender_preference' => $l->gender_preference,
            'preferred_tenant' => $l->preferred_tenant,
            'spots' => $l->spots,
            'available_from' => $l->available_from?->toDateString(),

            'photos' => $l->photos->map(fn ($p) => $this->photoUrl($p->path))->values(),
            'photo_count' => $l->photos->count(),
            'amenities' => $l->amenities->map(fn ($a) => ['name' => $a->name, 'slug' => $a->slug, 'icon' => $a->icon])->values(),
            'tags' => $this->tags($l),

            'posted_at' => $l->posted_at?->toIso8601String(),
            'bumped_at' => $l->bumped_at?->toIso8601String(),
            'recency_label' => $this->recencyLabel($l),
            'views' => $l->views,

            'poster' => [
                'id' => $l->owner->id ?? null,
                'name' => $l->owner->name ?? null,
                'masked_name' => $l->owner ? mb_substr($l->owner->name, 0, 2) . '**' : null,
            ],

            'is_favorite' => $isFavorite,
            'contact_revealed' => $contactRevealed,
            'contact' => $contactRevealed ? ($l->owner->phone ?? null) : null,
            'pg_sharing_options' => $l->type === 'pg'
                ? ($l->relationLoaded('pgSharingOptions')
                    ? $l->pgSharingOptions
                    : $l->pgSharingOptions()->orderBy('sharing')->get()
                )->map(fn ($o) => [
                    'sharing' => (int) $o->sharing,
                    'rent'    => (int) $o->rent,
                    'deposit' => $o->deposit !== null ? (int) $o->deposit : null,
                ])->values()
                : [],
        ];

        if ($this->full) {
            $out['description'] = $l->description;
            $out['lat'] = $l->lat;
            $out['lng'] = $l->lng;
            $out['metro_distance'] = $l->metro_distance;
            $out['bus_distance'] = $l->bus_distance;
            $out['grocery_distance'] = $l->grocery_distance;
            $out['hospital_distance'] = $l->hospital_distance;
        }

        return $out;
    }

    /** Seed photos are external CDN URLs; uploaded photos are relative local paths. */
    private function photoUrl(string $path): string
    {
        return str_starts_with($path, 'http') ? $path : \Storage::url($path);
    }

    private function tags($l): array
    {
        $tags = [];
        if ($l->gender_preference !== 'any') {
            $tags[] = ucfirst($l->gender_preference);
        }
        if ($l->preferred_tenant) {
            $tags[] = $l->preferred_tenant;
        }
        $tags[] = $l->type === 'flat' ? 'Entire Flat' : (max(1, $l->spots) . ' Spot' . ($l->spots > 1 ? 's' : ''));
        if ($l->bhk) {
            $tags[] = $l->bhk . ' BHK';
        }
        if ($l->furnishing === 'furnished') {
            $tags[] = 'Furnished';
        }
        if ($l->meals_included) {
            $tags[] = 'Meals Included';
        }
        foreach ($l->amenities as $a) {
            $tags[] = $a->name;
        }

        return $tags;
    }

    private function recencyLabel($l): string
    {
        $useBump = $l->bumped_at && $l->bumped_at->gt($l->posted_at);
        $verb = $useBump ? 'Bumped' : 'Posted';
        $ts = $useBump ? $l->bumped_at : $l->posted_at;
        if (! $ts) {
            return "{$verb} recently";
        }

        return "{$verb} {$ts->diffForHumans(null, true)} ago";
    }
}
