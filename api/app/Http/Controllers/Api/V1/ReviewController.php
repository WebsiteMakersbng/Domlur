<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /** Rating sub-dimensions differ per reviewable type — enforced here rather than in the DB. */
    private const DIMENSIONS = [
        Review::TYPE_LISTING => ['cleanliness', 'amenities', 'location'],
        Review::TYPE_PROPERTY_MANAGER => ['responsiveness', 'support'],
        Review::TYPE_TECHNICIAN => ['work_quality', 'resolution_speed'],
    ];

    /** Public — approved reviews only: site-wide testimonials, one listing, or one PM/technician. */
    public function index(Request $request)
    {
        $query = Review::with('author:id,name')->where('status', 'approved');

        $type = $request->input('review_type', Review::TYPE_LISTING);
        $query->where('review_type', $type);

        if ($listingId = $request->integer('listing_id')) {
            $query->where('listing_id', $listingId);
        } elseif ($revieweeId = $request->integer('reviewee_user_id')) {
            $query->where('reviewee_user_id', $revieweeId);
        } elseif ($type === Review::TYPE_LISTING) {
            $query->whereNull('listing_id'); // site-wide testimonial
        }

        return ApiResponse::ok($query->latest()->limit(30)->get()->map($this->present(...)));
    }

    /** Aggregate rating — nothing computed this before; every review sat individually with no summary anywhere. */
    public function summary(Request $request)
    {
        $type = $request->input('review_type', Review::TYPE_LISTING);
        $query = Review::where('status', 'approved')->where('review_type', $type);

        if ($listingId = $request->integer('listing_id')) {
            $query->where('listing_id', $listingId);
        } elseif ($revieweeId = $request->integer('reviewee_user_id')) {
            $query->where('reviewee_user_id', $revieweeId);
        }

        $reviews = $query->get();
        $count = $reviews->count();

        $dimensionAverages = [];
        foreach (self::DIMENSIONS[$type] ?? [] as $key) {
            $values = $reviews->pluck("dimensions.{$key}")->filter(fn ($v) => $v !== null);
            $dimensionAverages[$key] = $values->isEmpty() ? null : round($values->avg(), 1);
        }

        return ApiResponse::ok([
            'count' => $count,
            'average' => $count ? round($reviews->avg('overall_rating'), 1) : null,
            'dimension_averages' => $dimensionAverages,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'review_type' => ['required', 'in:listing,property_manager,technician'],
            'listing_id' => ['required_if:review_type,listing', 'nullable', 'exists:listings,id'],
            'reviewee_user_id' => ['required_if:review_type,property_manager,technician', 'nullable', 'exists:users,id'],
            'overall_rating' => ['required', 'integer', 'min:1', 'max:5'],
            'dimensions' => ['nullable', 'array'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);

        $allowedDimensionKeys = self::DIMENSIONS[$data['review_type']];
        $dimensions = array_intersect_key($data['dimensions'] ?? [], array_flip($allowedDimensionKeys));

        $review = Review::create([
            'review_type' => $data['review_type'],
            'listing_id' => $data['listing_id'] ?? null,
            'reviewee_user_id' => $data['reviewee_user_id'] ?? null,
            'author_id' => $request->user()->id,
            'overall_rating' => $data['overall_rating'],
            'dimensions' => $dimensions ?: null,
            'body' => $data['body'] ?? null,
            'status' => 'pending',
        ]);

        return ApiResponse::ok(['id' => $review->id], message: 'Thanks for the feedback — it will appear once reviewed.', status: 201);
    }

    private function present(Review $r): array
    {
        return [
            'id' => $r->id,
            'review_type' => $r->review_type,
            'author_name' => $r->author->name ?? 'Domlur.com user',
            'overall_rating' => $r->overall_rating,
            'dimensions' => $r->dimensions,
            'body' => $r->body,
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
