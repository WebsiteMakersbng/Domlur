<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public const SUPER_ADMIN = 'super_admin';
    public const MODERATOR = 'moderator';
    public const PROPERTY_MANAGER = 'property_manager';
    public const TENANT = 'tenant';
    public const TECHNICIAN = 'technician';
    public const USER = 'user';
    public const SUPPORT = 'support';
    public const BILLING = 'billing';

    protected $fillable = ['slug', 'display_name'];

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_roles');
    }
}
