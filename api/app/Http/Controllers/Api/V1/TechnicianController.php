<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceTicket;
use App\Models\Review;
use App\Models\Role;
use App\Models\TechnicianProfile;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * A property_manager action, not staff-only — technicians are created by
 * and scoped to the PM who owns them, same "invite by phone" pattern as
 * ListingTenantController.
 */
class TechnicianController extends Controller
{
    /** Curated for the "assign a technician" dropdown to be meaningful — not
     *  a DB enum, so adding one later is a one-line change here, no migration. */
    public const TYPES = [
        'plumber', 'electrician', 'carpenter', 'appliance_repair', 'painter',
        'pest_control', 'cleaning', 'hvac', 'general_maintenance', 'other',
    ];

    public function store(Request $request)
    {
        if (! $request->user()->isPropertyManager() && ! $request->user()->isAdmin()) {
            return ApiResponse::error('forbidden', 'Only a property manager may create a technician account.', 403);
        }

        // A real email + password, not the old placeholder-email/no-password
        // shape — that was built for the since-removed phone+OTP auth path
        // and left every technician created this way with no way to sign in
        // under Firebase-or-password auth (no real email for Google to match,
        // no password set at all).
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
            'type' => ['required', 'in:'.implode(',', self::TYPES)],
        ]);

        $phone = preg_replace('/\D+/', '', $data['phone']);
        $phone = strlen($phone) > 10 ? substr($phone, -10) : $phone;

        $user = User::create([
            'name' => $data['name'],
            'phone' => $phone,
            'email' => $data['email'],
            'password' => $data['password'],
            'status' => 'active',
        ]);

        $user->roles()->attach(Role::whereIn('slug', [Role::USER, Role::TECHNICIAN])->pluck('id'));

        $profile = TechnicianProfile::create([
            'user_id' => $user->id,
            'created_by' => $request->user()->id,
            'status' => 'active',
            'type' => $data['type'],
        ]);

        return ApiResponse::ok($this->present($profile->load('user')), message: 'Technician created.', status: 201);
    }

    public function index(Request $request)
    {
        $query = TechnicianProfile::with('user:id,name,phone');
        if (! $request->user()->isAdmin()) {
            $query->where('created_by', $request->user()->id);
        }

        return ApiResponse::ok($query->latest()->get()->map($this->present(...)));
    }

    /** Backs the "type" dropdown on the create-technician form in both clients. */
    public function types()
    {
        return ApiResponse::ok(self::TYPES);
    }

    public function updateStatus(Request $request, TechnicianProfile $technicianProfile)
    {
        $this->authorize('update', $technicianProfile);

        $data = $request->validate(['status' => ['required', 'in:active,disabled']]);
        $technicianProfile->update($data);

        return ApiResponse::ok($this->present($technicianProfile->load('user')));
    }

    private function present(TechnicianProfile $t): array
    {
        return [
            'id' => $t->id,
            'user_id' => $t->user_id,
            'name' => $t->user->name ?? null,
            'phone' => $t->user->phone ?? null,
            'type' => $t->type,
            'status' => $t->status,
            'jobs_completed_count' => MaintenanceTicket::where('assigned_to', $t->user_id)
                ->whereIn('status', ['completed', 'closed'])
                ->count(),
            'average_rating' => $this->averageRating($t->user_id),
        ];
    }

    private function averageRating(int $userId): ?float
    {
        $avg = Review::where('review_type', Review::TYPE_TECHNICIAN)
            ->where('reviewee_user_id', $userId)
            ->where('status', 'approved')
            ->avg('overall_rating');

        return $avg ? round($avg, 1) : null;
    }
}
