<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Not a true polymorphic model — `review_type` plus two nullable FKs
 * (listing_id, reviewee_user_id) is simpler than morphTo() here, and
 * handles telling "reviewed as PM" apart from "reviewed as technician"
 * when a user holds both roles, which pure polymorphism can't.
 */
class Review extends Model
{
    public const TYPE_LISTING = 'listing';
    public const TYPE_PROPERTY_MANAGER = 'property_manager';
    public const TYPE_TECHNICIAN = 'technician';

    protected $fillable = [
        'review_type', 'listing_id', 'reviewee_user_id', 'author_id',
        'overall_rating', 'dimensions', 'body', 'status',
    ];

    protected function casts(): array
    {
        return ['dimensions' => 'array'];
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }

    public function reviewee()
    {
        return $this->belongsTo(User::class, 'reviewee_user_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
