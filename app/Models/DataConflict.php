<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Baris import yang bentrok dengan akun yang sudah ada; diselesaikan di menu Validasi Data.
 *
 * type:
 *  - email_nik_split : email milik akun A, NIK Karyawan milik akun B
 *  - email_taken     : email milik akun lain dengan NIK Karyawan berbeda (nama & NIK KTP berbeda)
 *  - invalid         : error format (kolom wajib kosong, NIK KTP bukan 16 digit, NIK/email ganda di file, ...)
 *                      payload = ['data' => baris mentah, 'errors' => [...]]
 */
class DataConflict extends Model
{
    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'resolved_at' => 'datetime',
    ];

    public const TYPES = [
        'invalid' => 'Data tidak valid',
        'email_nik_split' => 'Email & NIK di dua akun berbeda',
        'email_taken' => 'Email dipakai akun lain',
    ];

    public const STATUSES = [
        'pending' => ['Perlu Ditinjau', 'bg-warning-transparent text-warning'],
        'resolved' => ['Selesai', 'bg-success-transparent text-success'],
        'ignored' => ['Diabaikan', 'bg-secondary-transparent text-secondary'],
    ];

    public const RESOLUTIONS = [
        'apply_email_user' => 'Diterapkan ke akun pemilik email',
        'apply_nik_user' => 'Diterapkan ke akun pemilik NIK',
        'apply_new' => 'Dibuat akun baru',
        'merge' => 'Akun digabung',
        'release_nik' => 'NIK dilepas dari akun lain',
        'revalidate' => 'Diperbaiki & diimport',
        'ignore' => 'Diabaikan',
    ];

    public function emailUser()
    {
        return $this->belongsTo(User::class, 'email_user_id');
    }

    public function nikUser()
    {
        return $this->belongsTo(User::class, 'nik_user_id');
    }

    public function resolver()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-light text-dark';
    }
}
