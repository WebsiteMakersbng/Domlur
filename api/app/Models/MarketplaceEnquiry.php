<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer's site visit request, price offer, or job application for a marketplace listing, answered by the business in its inbox. */
class MarketplaceEnquiry extends Model
{
    public const KINDS = ['visit', 'offer', 'apply'];

    public const SLOTS = ['morning', 'afternoon', 'evening'];

    public const EXPERIENCE_LEVELS = ['Fresher', 'Under 1 year', '1-3 years', '3-5 years', '5+ years'];

    public const AVAILABILITIES = ['Immediate', 'Within 15 days', 'Within 1 month', 'Flexible'];

    /** Statuses a business can answer with. "new" is only ever set on creation. */
    public const RESPONSES = ['accepted', 'declined', 'closed'];

    /** Open requests block a second one of the same kind for the same person and listing. */
    public const OPEN = ['new', 'accepted'];

    protected $fillable = [
        'listing_id', 'vendor_id', 'user_id', 'kind', 'preferred_date', 'time_slot', 'offer_amount',
        'applicant_experience', 'applicant_availability', 'note',
        'status', 'vendor_reply', 'responded_at', 'open_key',
    ];

    protected function casts(): array
    {
        return ['preferred_date' => 'date', 'responded_at' => 'datetime', 'offer_amount' => 'integer'];
    }

    public static function openKey(int $listingId, int $userId, string $kind): string
    {
        return "$listingId:$userId:$kind";
    }

    public function listing()
    {
        return $this->belongsTo(CatalogListing::class, 'listing_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
