<?php

namespace App\Models;

use App\Models\Concerns\HasRoles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class ServiceAccount extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles;

    protected $fillable = [
        'name',
        'client_id',
        'client_secret',
        'roles',
    ];

    protected $hidden = [
        'client_secret',
    ];

    protected function roleString(): ?string
    {
        return $this->roles;
    }
}
