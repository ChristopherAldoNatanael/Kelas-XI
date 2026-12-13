<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

/**
 * Rekening pengembalian dana milik pengguna.
 *
 * Nomor rekening dienkripsi di database lewat cast `encrypted`; nilai penuh
 * tidak pernah dikirim ke API (selalu disamarkan) dan tidak pernah dicatat di
 * log. Status tidak pernah berarti "rekening terverifikasi bank" kecuali
 * `legacy_verified` yang menandai verifikasi eksternal lama.
 */
class UserRefundAccount extends Model
{
    public const STATUS_FORMAT_VALID = 'format_valid_unverified';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_ADMIN_CONFIRMED = 'admin_confirmed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_DISABLED = 'disabled';

    public const STATUS_LEGACY_VERIFIED = 'legacy_verified';

    /**
     * Status yang membuat rekening tidak boleh lagi dipakai sebagai tujuan
     * transfer. Satu daftar ini dipakai `isUsable()` dan scope `usable()` supaya
     * panel admin, API, dan laporan tidak pernah berbeda pendapat.
     */
    public const BLOCKED_STATUSES = [self::STATUS_REJECTED, self::STATUS_DISABLED];

    public const STATUS_LABELS = [
        self::STATUS_FORMAT_VALID => 'Format sesuai, belum diverifikasi bank',
        self::STATUS_PENDING_REVIEW => 'Menunggu peninjauan admin',
        self::STATUS_ADMIN_CONFIRMED => 'Dikonfirmasi admin klinik',
        self::STATUS_REJECTED => 'Ditolak admin',
        self::STATUS_DISABLED => 'Dinonaktifkan',
        self::STATUS_LEGACY_VERIFIED => 'Terverifikasi penyedia lama',
    ];

    protected $fillable = [
        'user_id',
        'bank_id',
        'account_number',
        'account_number_hash',
        'account_holder_name',
        'verification_status',
        'is_primary',
        'ownership_confirmed_at',
        'last_validated_at',
        'reviewed_at',
        'reviewed_by',
        'review_note',
    ];

    protected $hidden = [
        'account_number',
        'account_number_hash',
    ];

    protected $casts = [
        'account_number' => 'encrypted',
        'is_primary' => 'boolean',
        'ownership_confirmed_at' => 'datetime',
        'last_validated_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Bank, $this> */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /**
     * Nomor tersamar: semua digit kecuali empat terakhir diganti titik.
     * Nomor yang sangat pendek disamarkan seluruhnya.
     *
     * Ciphertext yang tidak bisa didekripsi (mis. APP_KEY berganti atau data
     * lama) tidak boleh menjatuhkan seluruh daftar admin; tampilkan penanda
     * netral dan biarkan baris lain tetap bisa ditinjau.
     */
    public function maskedNumber(): string
    {
        $number = $this->readAccountNumber();

        if ($number === null || $number === '') {
            return '••••';
        }

        if (strlen($number) <= 4) {
            return str_repeat('•', strlen($number));
        }

        return str_repeat('•', max(4, strlen($number) - 4)).substr($number, -4);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->verification_status] ?? 'Status tidak diketahui';
    }

    public function isUsable(): bool
    {
        return ! in_array($this->verification_status, self::BLOCKED_STATUSES, true);
    }

    /** Hanya rekening yang masih boleh menerima transfer refund. */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->whereNotIn('verification_status', self::BLOCKED_STATUSES);
    }

    /**
     * Hanya untuk proses refund oleh admin; tidak pernah masuk API pengguna.
     * Mengembalikan string kosong bila ciphertext tidak terbaca, supaya satu
     * baris rusak tidak membuat halaman detail booking error 500.
     */
    public function revealAccountNumber(): string
    {
        return $this->readAccountNumber() ?? '';
    }

    /** Null berarti ciphertext tidak terbaca, bukan nomor kosong. */
    private function readAccountNumber(): ?string
    {
        $raw = $this->getRawOriginal('account_number');

        if ($raw === null) {
            return null;
        }

        try {
            return Crypt::decryptString((string) $raw);
        } catch (DecryptException) {
            return null;
        }
    }
}
