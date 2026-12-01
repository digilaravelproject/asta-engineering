<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = [
        'admin_id', 'company_name', 'contact_person_name', 'email', 'mobile_number',
        'password', 'gst_number', 'billing_address', 'pincode', 'logo_path', 'is_active',
        'language', 'push_notifications', 'biometric_lock', 'dark_mode',
    ];

    protected $hidden = ['password'];

    protected $appends = ['logo_url'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'push_notifications' => 'boolean',
            'biometric_lock' => 'boolean',
            'dark_mode' => 'boolean',
        ];
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function sites()
    {
        return $this->hasMany(Site::class);
    }

    public function apiTokens()
    {
        return $this->hasMany(ApiToken::class);
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path) : null;
    }
}
