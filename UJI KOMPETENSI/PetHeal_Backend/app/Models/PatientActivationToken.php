<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Token satu kali untuk mengaktifkan akun pasien yang dibuat dari walk-in.
 *
 * Hanya hash token yang disimpan; tautan asli dikirim/dibagikan staf klinik.
 * Setelah pasien mengisi email asli + kata sandi, token hangus.
 */
class PatientActivationToken extends Model
{
    protected $fillable = [
        'user_id',
        'clinic_id',
        'token_hash',
        'expires_at',
        'consumed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function newToken(): string
    {
        return Str::random(64);
    }

    public function isUsable(): bool
    {
        return $this->consumed_at === null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }
}
