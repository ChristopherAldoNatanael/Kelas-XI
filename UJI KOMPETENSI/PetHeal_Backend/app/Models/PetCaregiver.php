<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Relasi izin pengasuh hewan.
 *
 * Status:
 * - invited  : menunggu persetujuan pemilik akun pengasuh
 * - active   : berlaku
 * - revoked  : dicabut pemilik atau dihentikan pengasuh
 * - declined : undangan ditolak
 */
class PetCaregiver extends Model
{
    public const STATUS_INVITED = 'invited';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_DECLINED = 'declined';

    public const PERMISSION_SCHEDULE = 'schedule_only';

    public const PERMISSION_CARE = 'schedule_and_care';

    public const PERMISSIONS = [
        self::PERMISSION_SCHEDULE => 'Jadwal & check-in',
        self::PERMISSION_CARE => 'Jadwal, check-in & panduan perawatan',
    ];

    protected $fillable = [
        'pet_id',
        'user_id',
        'invited_by',
        'permission',
        'status',
        'accepted_at',
        'revoked_at',
        'expires_at',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
        'revoked_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function pet()
    {
        return $this->belongsTo(Pet::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function inviter()
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function permissionLabel(): string
    {
        return self::PERMISSIONS[$this->permission]
            ?? self::PERMISSIONS[self::PERMISSION_SCHEDULE];
    }

    public function canCare(): bool
    {
        return $this->permission === self::PERMISSION_CARE;
    }
}
