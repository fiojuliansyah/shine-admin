<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, LogsActivity;

    protected $fillable = [
        'name',
        'email',
        'password',
        'site_id',
        'leader_id',
        'nik',
        'phone',
        'employee_nik',
        'department_id',
        'is_employee',
        'profile_qr'
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable();
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /** PT yang boleh dilihat akun Direksi di Dashboard Direksi. */
    public function directorCompanies()
    {
        return $this->belongsToMany(Company::class, 'director_companies')->withTimestamps();
    }

    /**
     * ID PT yang boleh dilihat di Dashboard Direksi; null = semua PT
     * (App Administrator & pengguna dashboard admin).
     */
    public function directorCompanyIds(): ?array
    {
        if ($this->hasRole('App Administrator') || $this->can('view-desktop')) {
            return null;
        }

        return $this->directorCompanies()->pluck('companies.id')->map(fn ($id) => (int) $id)->all();
    }

    public const INACTIVE_MESSAGE = 'Akun Anda dinonaktifkan. Silakan hubungi HRD / admin.';

    /** Akun boleh login? (kolom kosong / belum di-migrate dianggap aktif) */
    public function isActiveAccount(): bool
    {
        return $this->is_active !== false;
    }

    public function profile()
    {
        return $this->hasOne(Profile::class)->withDefault();
    }

    /** Karyawan yang sudah resign (lihat Profile::isResigned). */
    public function scopeResigned($query)
    {
        return $query->whereHas('profile', Profile::resignedConstraint());
    }

    /** Karyawan yang masih aktif (belum resign / belum punya profil). */
    public function scopeActiveEmployee($query)
    {
        return $query->whereDoesntHave('profile', Profile::resignedConstraint());
    }

    public function salarySetting()
    {
        return $this->hasOne(SalarySetting::class);
    }

    public function leader()
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    // Relasi bawahan (subordinates)
    public function subordinates()
    {
        return $this->hasMany(User::class, 'leader_id');
    }
    
    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    // pivot supervisor
    public function sites_leader()
    {
        return $this->belongsToMany(Site::class, 'user_has_sites', 'user_id', 'site_id')
            ->withTimestamps();
    }

    public function document()
    {
        return $this->hasMany(Document::class);
    }

    public function notificationSettings()
    {
        return $this->hasOne(UserNotification::class);
    }

    public function applicants()
    {
        return $this->hasMany(Applicant::class);
    }

    public function generates()
    {
        return $this->hasMany(Generate::class, 'user_id');
    }

    public function latestGenerate()
    {
        return $this->hasOne(Generate::class, 'user_id')->latestOfMany();
    }
}
