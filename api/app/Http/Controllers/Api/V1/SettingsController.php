<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/**
 * Public-safe site config only (banners, announcement text, hero copy) —
 * legacy's equivalent endpoint also stored the Razorpay key and Google
 * client ID here, readable via an unauthenticated GET. Those stay in
 * .env/config instead; this table and controller only ever handle values
 * that are fine for anyone to read.
 */
class SettingsController extends Controller
{
    public function index()
    {
        return ApiResponse::ok(Setting::pluck('value', 'key'));
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'announcement_text' => ['nullable', 'string', 'max:500'],
            'announcement_active' => ['nullable', 'boolean'],
            'hero_title' => ['nullable', 'string', 'max:200'],
            'hero_subtitle' => ['nullable', 'string', 'max:300'],
        ]);

        foreach ($data as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? (int) $value : $value]);
        }

        return ApiResponse::ok(Setting::pluck('value', 'key'), message: 'Settings saved.');
    }
}
