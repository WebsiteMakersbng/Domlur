<?php

namespace App\Http\Resources;

use App\Models\MarketplaceEnquiry;

/**
 * Allowlisted JSON for site visit requests and offers. The customer view never names the business (its name stays behind the
 * contact pass); the business view names the customer by first name only, never their email or phone.
 */
class EnquiryPresenter
{
    public static function enquiry(MarketplaceEnquiry $e): array
    {
        return [
            'id' => $e->id,
            'kind' => $e->kind,
            'status' => $e->status,
            'preferred_date' => $e->preferred_date?->toDateString(),
            'time_slot' => $e->time_slot,
            'offer_amount' => $e->offer_amount,
            'experience' => $e->applicant_experience,
            'availability' => $e->applicant_availability,
            'note' => $e->note,
            'vendor_reply' => $e->vendor_reply,
            'responded_at' => $e->responded_at?->toIso8601String(),
            'created_at' => $e->created_at?->toIso8601String(),
            'listing' => $e->listing ? [
                'id' => $e->listing->id,
                'title' => $e->listing->title,
                'slug' => $e->listing->slug,
                'category_slug' => $e->listing->category?->slug,
            ] : null,
        ];
    }

    public static function forVendor(MarketplaceEnquiry $e): array
    {
        return self::enquiry($e) + ['customer' => ['first_name' => self::firstName($e->user?->name)]];
    }

    public static function firstName(?string $name): string
    {
        $first = trim(strtok(trim((string) $name), " \t") ?: '');

        return $first !== '' ? mb_substr($first, 0, 40) : 'A customer';
    }
}
