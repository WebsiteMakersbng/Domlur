<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $listings = $user->favorites()->with(['locality', 'city', 'owner', 'photos', 'amenities'])->get();

        return ApiResponse::ok($listings->map(fn ($l) => new ListingResource($l, viewer: $user, isFavoriteOverride: true)));
    }

    public function store(Request $request, Listing $listing)
    {
        $request->user()->favorites()->syncWithoutDetaching([$listing->id]);

        return ApiResponse::ok(['is_favorite' => true], message: 'Saved.');
    }

    public function destroy(Request $request, Listing $listing)
    {
        $request->user()->favorites()->detach($listing->id);

        return ApiResponse::ok(['is_favorite' => false], message: 'Removed from saved.');
    }
}
