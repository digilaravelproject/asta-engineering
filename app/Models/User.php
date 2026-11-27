<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'enterprise_name',
        'employee_license_code',
        'email',
        'phone',
        'profile_image_path',
        'language',
        'push_notifications',
        'biometric_lock',
        'password',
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
            'push_notifications' => 'boolean',
            'biometric_lock' => 'boolean',
        ];
    }

    public function apiTokens()
    {
        return $this->hasMany(ApiToken::class);
    }

    public function customers()
    {
        return $this->hasMany(Customer::class, 'admin_id');
    }

    public function staff()
    {
        return $this->hasMany(Staff::class, 'admin_id');
    }

    public function adminNotifications()
    {
        return $this->hasMany(AdminNotification::class, 'admin_id');
    }

    public function checkpoints()
    {
        return $this->hasMany(Checkpoint::class, 'admin_id');
    }
}
