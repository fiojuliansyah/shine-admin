<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tiket bantuan/laporan masalah dari admin (dengan screenshot), ditangani App Administrator.
 */
class SupportTicket extends Model
{
    protected $guarded = [];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    public const CATEGORIES = [
        'bug' => 'Bug / Error',
        'feature' => 'Permintaan Fitur',
        'question' => 'Pertanyaan',
        'other' => 'Lainnya',
    ];

    /** Status progress => [label, kelas badge] */
    public const STATUSES = [
        'new' => ['Baru', 'bg-info-transparent text-info'],
        'in_progress' => ['Diproses', 'bg-primary-transparent text-primary'],
        'waiting' => ['Menunggu Info', 'bg-warning-transparent text-warning'],
        'resolved' => ['Selesai', 'bg-success-transparent text-success'],
        'closed' => ['Ditutup', 'bg-secondary-transparent text-secondary'],
    ];

    /** Status bug => [label, kelas badge] */
    public const BUG_STATUSES = [
        'unverified' => ['Belum Diverifikasi', 'bg-secondary-transparent text-secondary'],
        'confirmed' => ['Bug Terkonfirmasi', 'bg-danger-transparent text-danger'],
        'cannot_reproduce' => ['Tidak Bisa Direproduksi', 'bg-warning-transparent text-warning'],
        'not_bug' => ['Bukan Bug', 'bg-info-transparent text-info'],
        'fixed' => ['Sudah Diperbaiki', 'bg-success-transparent text-success'],
    ];

    public const MAX_ATTACHMENTS = 5;

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function attachments()
    {
        return $this->hasMany(SupportTicketAttachment::class);
    }

    public function updates()
    {
        return $this->hasMany(SupportTicketUpdate::class)->latest('id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst((string) $this->status);
    }

    public function getStatusBadgeAttribute(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-light text-dark';
    }

    public function getBugStatusLabelAttribute(): string
    {
        return self::BUG_STATUSES[$this->bug_status][0] ?? ucfirst((string) $this->bug_status);
    }

    public function getBugStatusBadgeAttribute(): string
    {
        return self::BUG_STATUSES[$this->bug_status][1] ?? 'bg-light text-dark';
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    /** Kode tiket berurutan per hari: TCK-20261214-0001 */
    public static function nextCode(): string
    {
        $prefix = 'TCK-' . now()->format('Ymd') . '-';
        $last = static::where('code', 'like', $prefix . '%')->orderByDesc('code')->value('code');
        $number = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
