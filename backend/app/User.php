<?php

namespace App;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'department_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'login_otp_hash',
        'password_reset_otp_hash',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'two_factor_secret' => 'encrypted',
        'two_factor_enabled_at' => 'datetime',
        'two_factor_recovery_codes' => 'encrypted:array',
        'login_otp_expires_at' => 'datetime',
        'login_otp_attempts' => 'integer',
        'password_reset_otp_expires_at' => 'datetime',
        'password_reset_attempts' => 'integer',
    ];

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isDepartmentAdmin(): bool
    {
        return $this->role === 'department_admin';
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function departments()
    {
        return $this->belongsToMany(Department::class, 'department_user')->withTimestamps();
    }

    public function revisions()
    {
        return $this->hasMany(ContentRevision::class, 'user_id');
    }

    public function reviewedRevisions()
    {
        return $this->hasMany(ContentRevision::class, 'reviewer_id');
    }

    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }
}
