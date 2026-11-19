<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PmApplication;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Any authenticated user submits this; review lives in Admin\PmApplicationController. */
class PmApplicationSubmitController extends Controller
{
    public function store(Request $request)
    {
        if (PmApplication::where('user_id', $request->user()->id)->where('status', 'pending')->exists()) {
            return ApiResponse::error('already_pending', 'You already have a pending application.', 422);
        }

        $data = $request->validate([
            'business_name' => ['nullable', 'string', 'max:150'],
            'business_details' => ['nullable', 'string', 'max:2000'],
        ]);

        $application = PmApplication::create($data + ['user_id' => $request->user()->id, 'status' => 'pending']);

        return ApiResponse::ok(['id' => $application->id], message: 'Application submitted for review.', status: 201);
    }
}
