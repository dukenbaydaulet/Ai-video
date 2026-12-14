<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['name', 'phone', 'password'];
    protected $hidden = ['password'];
    protected $casts = ['is_admin' => 'boolean', 'password' => 'hashed'];
}
