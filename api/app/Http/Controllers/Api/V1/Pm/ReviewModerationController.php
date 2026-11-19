<?php

namespace App\Http\Controllers\Api\V1\Pm;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Approving/rejecting a review is the PM's own call — it's their listing, their reputation as a
 * property manager, or their technician being reviewed, not a platform-wide admin decision.
 * Scoped via ReviewPolicy::moderate() rather than a blanket route middleware, since which reviews
 * belong to which PM depends on the review's own type and target.
 */
class ReviewModerationController extends Controller
{
    public function pending(Request $request)
    {
        $pmId = $request->user()->id;

        $reviews = Review::with(['author:id,name', 'listing:id,title', 'reviewee:id,name'])
            ->where('status', 'pending')
            ->where(function ($q) use ($pmId) {
                $q->where(fn ($listing) => $listing->where('review_type', Review::TYPE_LISTING)
                        ->whereHas('listing', fn ($l) => $l->where('owner_id', $pmId)))
                    ->orWhere(fn ($pm) => $pm->where('review_type', Review::TYPE_PROPERTY_MANAGER)
                        ->where('reviewee_user_id', $pmId))
                    ->orWhere(fn ($tech) => $tech->where('review_type', Review::TYPE_TECHNICIAN)
                        ->whereHas('reviewee.technicianProfile', fn ($t) => $t->where('created_by', $pmId)));
            })
            ->latest()
            ->get();

        return ApiResponse::ok($reviews->map(fn (Review $r) => [
            'id' => $r->id,
            'review_type' => $r->review_type,
            'author_name' => $r->author->name ?? null,
            'listing_title' => $r->listing->title ?? null,
            'reviewee_name' => $r->reviewee->name ?? null,
            'overall_rating' => $r->overall_rating,
            'dimensions' => $r->dimensions,
            'body' => $r->body,
            'created_at' => $r->created_at->toIso8601String(),
        ]));
    }

    public function updateStatus(Request $request, Review $review)
    {
        $this->authorize('moderate', $review);

        $data = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $review->update($data);

        return ApiResponse::ok(['id' => $review->id, 'status' => $review->status]);
    }
}
