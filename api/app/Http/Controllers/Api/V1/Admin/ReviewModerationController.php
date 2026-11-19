<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Every review submitted via ReviewController::store() lands as 'pending' and only ever becomes
 * publicly visible once approved. Read-only oversight for admin (gated by the 'admin' middleware
 * alias) — the actual approve/reject action belongs to the PM the review is about, not admin, so
 * it lives only in Pm\ReviewModerationController now.
 */
class ReviewModerationController extends Controller
{
    public function index(Request $request)
    {
        $reviews = Review::with(['author:id,name', 'listing:id,title', 'reviewee:id,name'])
            ->where('status', 'pending')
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
}
