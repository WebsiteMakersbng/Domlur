<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Public-safe site config only — secrets belong in .env, never here. */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];
}
