<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceReport extends Model
{
    public const REASONS = [
        'spam' => 'Spam or duplicate',
        'wrong_info' => 'Wrong or misleading information',
        'scam' => 'Suspected scam or fraud',
        'unavailable' => 'No longer available',
        'inappropriate' => 'Inappropriate content',
        'contact_issue' => 'Contact details do not work',
        'other' => 'Something else',
    ];

    protected $fillable = [
        'listing_id', 'reporter_id', 'reason_code', 'details', 'status', 'open_key',
        'handled_by', 'handled_at', 'resolution_note',
    ];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public static function openKey(int $listingId, int $reporterId): string
    {
        return "$listingId:$reporterId";
    }

    public function listing()
    {
        return $this->belongsTo(CatalogListing::class, 'listing_id');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function handler()
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
