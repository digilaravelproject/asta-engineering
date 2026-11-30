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
        'dark_mode',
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
            'dark_mode' => 'boolean',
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

    public function authenticationData(string $role = 'admin'): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'enterprise_name' => $this->enterprise_name,
            'employee_license_code' => $this->employee_license_code,
            'email' => $this->email,
            'phone' => $this->phone,
            'profile_image_path' => $this->profile_image_path,
            'language' => $this->language,
            'push_notifications' => $this->push_notifications,
            'biometric_lock' => $this->biometric_lock,
            'email_verified_at' => $this->email_verified_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'role' => $role,
        ];
    }
}
