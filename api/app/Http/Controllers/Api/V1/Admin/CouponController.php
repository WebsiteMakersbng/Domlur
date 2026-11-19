<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Staff-only — gated by the 'admin' middleware alias on its routes. */
class CouponController extends Controller
{
    public function index()
    {
        return ApiResponse::ok(Coupon::latest()->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:coupons,code'],
            'type' => ['required', 'in:percentage,fixed'],
            'value' => ['required', 'numeric', 'min:0'],
            'expires_at' => ['nullable', 'date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
        ]);

        $coupon = Coupon::create($data + ['status' => 'active']);

        return ApiResponse::ok($coupon, status: 201);
    }

    public function update(Request $request, Coupon $coupon)
    {
        $data = $request->validate([
            'value' => ['sometimes', 'numeric', 'min:0'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        $coupon->update($data);

        return ApiResponse::ok($coupon);
    }

    public function destroy(Coupon $coupon)
    {
        $coupon->delete();

        return ApiResponse::ok(['deleted' => true]);
    }
}
