<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'firebase_uid',
        'password',
        'status',
        'notification_preferences',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'firebase_uid',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'notification_preferences' => 'array',
        ];
    }

    public function tenantProfile()
    {
        return $this->hasOne(TenantProfile::class);
    }

    public function listings()
    {
        return $this->hasMany(Listing::class, 'owner_id');
    }

    public function favorites()
    {
        return $this->belongsToMany(Listing::class, 'favorites')->withTimestamps();
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withTimestamps();
    }

    public function technicianProfile()
    {
        return $this->hasOne(TechnicianProfile::class);
    }

    public function pmApplications()
    {
        return $this->hasMany(PmApplication::class);
    }

    public function propertyApplications()
    {
        return $this->hasMany(PropertyApplication::class, 'user_id');
    }

    public function announcements()
    {
        return $this->hasMany(Announcement::class, 'posted_by');
    }

    /** Businesses this user may act for (the ONLY source of vendor access). */
    public function vendors()
    {
        return $this->belongsToMany(Vendor::class, 'vendor_members')->withPivot('role')->withTimestamps();
    }

    /** Memoized per-instance so repeated calls in one request don't re-query. */
    private ?\Illuminate\Support\Collection $roleSlugsCache = null;

    private function roleSlugs(): \Illuminate\Support\Collection
    {
        return $this->roleSlugsCache ??= $this->roles()->pluck('slug');
    }

    public function hasRole(string ...$slugs): bool
    {
        return $this->roleSlugs()->intersect($slugs)->isNotEmpty();
    }

    /**
     * Marketplace staff permissions derived from roles via config/permissions.php.
     * super_admin ('*') gets every known permission; unknown roles get none.
     *
     * @return array<int, string>
     */
    public function permissions(): array
    {
        $map = config('permissions.roles', []);
        $granted = [];
        foreach ($this->roleSlugs() as $slug) {
            foreach ($map[$slug] ?? [] as $permission) {
                if ($permission === '*') {
                    return config('permissions.known', []);
                }
                $granted[$permission] = true;
            }
        }

        return array_keys($granted);
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, config('permissions.known', []), true)
            && in_array($permission, $this->permissions(), true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN, Role::MODERATOR);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    public function isPropertyManager(): bool
    {
        return $this->hasRole(Role::PROPERTY_MANAGER);
    }

    public function isTenant(): bool
    {
        return $this->hasRole(Role::TENANT);
    }

    public function isTechnician(): bool
    {
        return $this->hasRole(Role::TECHNICIAN);
    }
}
