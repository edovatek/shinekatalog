<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, MustVerifyEmail, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'platform_role',
        'account_status',
        'terms_version',
        'privacy_version',
        'legal_accepted_at',
        'legal_acceptance_ip',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'legal_accepted_at' => 'datetime',
        ];
    }

    public function stores()
    {
        return $this->hasMany(Store::class, 'owner_id');
    }

    public function administeredStores()
    {
        return $this->belongsToMany(Store::class, 'store_members')->withPivot(['role','invited_by','joined_at'])->withTimestamps();
    }

    public function isSuperadmin(): bool
    {
        return $this->platform_role === 'superadmin';
    }
}
