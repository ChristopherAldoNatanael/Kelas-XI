<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu perangkat yang pernah dipakai untuk masuk ke akun.
 *
 * Baris TIDAK dihapus saat pengguna keluar; `revoked_at` diisi supaya riwayat
 * keamanan tetap bisa ditelusuri. Bila perangkat yang sama masuk lagi,
 * `revoked_at` dikosongkan dan `token_id` diganti ke token yang baru.
 */
class AuthDevice extends Model
{
    public const PLATFORM_ANDROID = 'android';

    public const PLATFORM_WEB = 'web';

    public const PLATFORM_IOS = 'ios';

    protected $fillable = [
        'user_id',
        'token_id',
        'device_key',
        'name',
        'platform',
        'app_version',
        'ip_address',
        'user_agent',
        'is_trusted',
        'last_seen_at',
        'revoked_at',
    ];

    protected $casts = [
        'is_trusted' => 'boolean',
        'last_seen_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    protected $hidden = [
        'user_agent',
        'device_key',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    /** Sesi dianggap aktif bila belum dicabut dan masih terlihat 30 hari terakhir. */
    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }

    public function scopeRecent($query, int $days = 30)
    {
        return $query->where(function ($q) use ($days) {
            $q->whereNull('last_seen_at')->orWhere('last_seen_at', '>=', now()->subDays($days));
        });
    }
}
