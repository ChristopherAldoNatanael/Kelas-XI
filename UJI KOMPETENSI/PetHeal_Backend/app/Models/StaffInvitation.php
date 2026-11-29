<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Undangan akun staf klinik (resepsionis / admin kedua).
 *
 * Pemilik klinik mengundang lewat email. Tautan membawa token acak yang
 * hash-nya disimpan di sini, berlaku 60 menit, dan hangus setelah dipakai —
 * pola yang sama dengan undangan portal dokter, supaya pemilik klinik tidak
 * lagi bergantung pada super admin untuk menambah atau memberi akses staf.
 */
class StaffInvitation extends Model
{
    /** Peran staf yang boleh diberikan pemilik klinik. */
    public const ASSIGNABLE_ROLES = [
        'clinic_admin' => 'Admin klinik (akses penuh)',
        'admin' => 'Staf operasional (tanpa pengaturan sensitif)',
    ];

    protected $fillable = [
        'clinic_id',
        'email',
        'name',
        'role',
        'token_hash',
        'invited_by',
        'expires_at',
        'accepted_at',
        'cancelled_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'accepted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }

    public function inviter()
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null
            && $this->cancelled_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->accepted_at === null
            && $this->cancelled_at === null
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    public function status(): string
    {
        if ($this->accepted_at) {
            return 'accepted';
        }

        if ($this->cancelled_at) {
            return 'cancelled';
        }

        return $this->isExpired() ? 'expired' : 'pending';
    }

    /** Token asli hanya ada di email; yang tersimpan hanya hash. */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function newToken(): string
    {
        return Str::random(64);
    }
}
