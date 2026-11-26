<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Staff-only — gated by the 'admin' middleware alias on its routes. Read-only: audit_logs is write-only elsewhere. */
class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $q = AuditLog::with('user:id,name')->latest('id');
        // Optional filter by action, e.g. "marketplace." for every marketplace action or "marketplace.plan_updated" for one.
        if ($request->filled('action')) {
            $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($request->string('action'))).'%';
            $q->whereRaw("action LIKE ? ESCAPE '!'", [$like]);
        }
        $logs = $q->limit(min(500, max(1, $request->integer('limit', 200))))->get();

        return ApiResponse::ok($logs->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'actor_name' => $log->user->name ?? 'System',
            'action' => $log->action,
            'auditable_type' => $log->auditable_type ? class_basename($log->auditable_type) : null,
            'auditable_id' => $log->auditable_id,
            'metadata' => $log->metadata,
            'created_at' => $log->created_at->toIso8601String(),
        ]));
    }
}
