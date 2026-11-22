<?php

namespace App\Http\Controllers\Api\V1\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\CatalogBanner;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Public sponsored banners. Only a banner that is approved, inside its schedule and owned by a
 * verified vendor with an active plan is returned or streamed — the same CatalogBanner::showable()
 * scope for both, so an unapproved or expired creative cannot be fetched by guessing its id.
 */
class BannerController extends Controller
{
    public function index(Request $request)
    {
        $placement = in_array($request->input('placement'), config('marketplace.banners.placements'), true) ? $request->input('placement') : CatalogBanner::PLACEMENT_HOME_TOP;

        $banners = CatalogBanner::showable()->with('vendor')->where('placement', $placement)->orderBy('starts_at')->limit(3)->get();

        return ApiResponse::ok($banners->map(fn (CatalogBanner $b) => [
            'id' => $b->id,
            'title' => $b->title,
            'alt_text' => $b->alt_text,
            'target_url' => $b->target_url,
            'image_url' => "/marketplace/banners/{$b->id}/image",
            'sponsored' => true,
            'advertiser' => $b->vendor->name,
        ])->values());
    }

    public function image(int $id)
    {
        $banner = CatalogBanner::showable()->find($id);
        if (! $banner) {
            return ApiResponse::error('not_found', 'Not found.', 404);
        }

        return Storage::disk('local')->response($banner->image_path, null, [
            'Content-Type' => $banner->image_mime,
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
