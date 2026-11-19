<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PmApplication;
use App\Models\Role;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Staff-only — gated by the 'admin' middleware alias on its routes. */
class PmApplicationController extends Controller
{
    public function index()
    {
        $applications = PmApplication::with('user:id,name,phone')->where('status', 'pending')->latest()->get();

        return ApiResponse::ok($applications->map(fn ($a) => [
            'id' => $a->id,
            'applicant_name' => $a->user->name ?? null,
            'applicant_phone' => $a->user->phone ?? null,
            'business_name' => $a->business_name,
            'business_details' => $a->business_details,
            'created_at' => $a->created_at->toIso8601String(),
        ]));
    }

    public function review(Request $request, PmApplication $pmApplication, AuditLogger $audit)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected']]);

        $pmApplication->update([
            'status' => $data['status'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        if ($data['status'] === 'approved') {
            $pmApplication->user->roles()->syncWithoutDetaching(Role::where('slug', Role::PROPERTY_MANAGER)->value('id'));
        }

        $audit->log('pm_application.'.$data['status'], $request->user(), $pmApplication);

        return ApiResponse::ok(['id' => $pmApplication->id, 'status' => $pmApplication->status]);
    }
}
