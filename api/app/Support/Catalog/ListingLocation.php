<?php

namespace App\Support\Catalog;

use App\Models\CatalogListing;
use App\Models\Locality;

/**
 * A service's optional exact pin and the approximate area the public sees instead.
 *
 * The exact point is a Premium detail: only a viewer with an active customer pass gets it. Everyone else gets a circle
 * whose centre is a stable, keyed offset 250-600 m from the pin (so the pin is inside the circle but not at its centre),
 * or the locality centre when there is no pin.
 */
class ListingLocation
{
    /** How far a pin may be from its locality / city centre. */
    public const MAX_KM = 50;

    public const PIN_RADIUS_M = 800;

    public const AREA_RADIUS_M = 1500;

    /** Great-circle distance in metres. */
    public static function distanceM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /**
     * The centre a pin is checked against: the locality's own point, else the mean of the city's located localities.
     *
     * @return array{0: float, 1: float}|null
     */
    public static function centre(?int $localityId, ?int $cityId): ?array
    {
        if ($localityId && ($l = Locality::find($localityId)) && $l->lat !== null && $l->lng !== null) {
            return [(float) $l->lat, (float) $l->lng];
        }
        if ($cityId) {
            $row = Locality::where('city_id', $cityId)->whereNotNull('lat')->whereNotNull('lng')
                ->selectRaw('AVG(lat) as lat, AVG(lng) as lng, COUNT(*) as n')->first();
            if ($row && (int) $row->n > 0) {
                return [(float) $row->lat, (float) $row->lng];
            }
        }

        return null;
    }

    /** The public circle: {lat, lng, radius_m}, or null when neither a pin nor a located locality exists. */
    public static function approx(CatalogListing $l): ?array
    {
        if ($l->lat !== null && $l->lng !== null) {
            [$lat, $lng] = self::offset($l->id, (float) $l->lat, (float) $l->lng);

            return ['lat' => round($lat, 3), 'lng' => round($lng, 3), 'radius_m' => self::PIN_RADIUS_M];
        }
        $loc = $l->locality;
        if ($loc && $loc->lat !== null && $loc->lng !== null) {
            return ['lat' => (float) $loc->lat, 'lng' => (float) $loc->lng, 'radius_m' => self::AREA_RADIUS_M];
        }

        return null;
    }

    /**
     * A deterministic point 250-600 m from the pin. Keyed with the app key so the offset cannot be recomputed (and the
     * pin recovered) from the public listing id alone. Rounding to 3 decimals moves it by at most ~80 m, so the pin
     * always stays well inside the 800 m circle and never at its centre.
     *
     * @return array{0: float, 1: float}
     */
    private static function offset(int $id, float $lat, float $lng): array
    {
        $h = hash_hmac('sha256', "listing-location:{$id}", (string) config('app.key'));
        $u1 = hexdec(substr($h, 0, 8)) / 0xFFFFFFFF;
        $u2 = hexdec(substr($h, 8, 8)) / 0xFFFFFFFF;
        $distance = 250 + $u1 * 350;
        $bearing = $u2 * 2 * M_PI;
        $dLat = $distance * cos($bearing) / 111320;
        $dLng = $distance * sin($bearing) / (111320 * max(0.01, cos(deg2rad($lat))));

        return [$lat + $dLat, $lng + $dLng];
    }
}
