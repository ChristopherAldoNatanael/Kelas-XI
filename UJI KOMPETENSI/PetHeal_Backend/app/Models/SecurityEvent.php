<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan aktivitas keamanan yang ditulis SERVER saat ada kejadian mencurigakan
 * atau penting pada akun (login perangkat baru, banyak IP, percobaan masuk
 * gagal berulang, sesi dicabut, sandi diubah).
 *
 * Bukan pengganti `audit_logs` (yang mencatat semua aksi), melainkan ringkasan
 * yang layak dibaca pengguna akhir di aplikasi.
 */
class SecurityEvent extends Model
{
    public const SEVERITY_INFO = 'info';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_CRITICAL = 'critical';

    public const TYPE_NEW_DEVICE = 'new_device_login';

    public const TYPE_MULTIPLE_IPS = 'multiple_ips';

    public const TYPE_FAILED_LOGINS = 'failed_login_burst';

    public const TYPE_SESSIONS_REVOKED = 'sessions_revoked';

    public const TYPE_DEVICE_REVOKED = 'device_revoked';

    public const TYPE_PASSWORD_CHANGED = 'password_changed';

    public const TYPE_REFUND_ACCOUNT_UPDATED = 'refund_account_updated';

    protected $fillable = [
        'user_id',
        'type',
        'severity',
        'title',
        'description',
        'ip_address',
        'device_name',
        'metadata',
        'read_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }
}
