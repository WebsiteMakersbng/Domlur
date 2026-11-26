<?php

namespace App\Rules;

use App\Models\CatalogBanner;
use App\Models\CatalogCategory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A banner placement is one of the fixed strips, or the results page of an existing category ("cat:<slug>"). */
class BannerPlacement implements ValidationRule
{
    /** True for a placement the site can actually show: a fixed strip, or a category that exists. */
    public static function isValid(mixed $value): bool
    {
        if (! is_string($value) || strlen($value) > 30) {
            return false;
        }
        if (in_array($value, config('marketplace.banners.placements'), true)) {
            return true;
        }

        return CatalogBanner::isCategoryPlacement($value)
            && CatalogCategory::where('slug', substr($value, strlen(config('marketplace.banners.category_placement_prefix'))))->exists();
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::isValid($value)) {
            $fail('Choose where the banner should appear.');
        }
    }
}
