<?php

namespace App\Models;

use App\Traits\HasPhotoUrl;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPhotoUrl, Notifiable;

    protected $appends = ['photo_url'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    /**
     * Audit C1 — atribut istimewa.
     *
     * Semuanya tetap ada di sini supaya pembuatan akun (registrasi, undangan
     * staf, approval klinik) tidak perlu diubah dan tetap terbaca. Yang
     * dilindungi adalah jalur PEMBARUAN: `fill()` menolak atribut istimewa
     * saat model sudah ada, sehingga satu `$user->update($request->all())`
     * tidak bisa menaikkan hak akses. Perubahan sah memakai forceFill().
     */
    protected $fillable = [
        'firebase_uid',
        'name',
        'email',
        'password',
        'role',
        'phone',
        // Kolom rekening lama (`refund_*`) tidak lagi mass-assignable: satu-
        // satunya jalur adalah `user_refund_accounts` lewat RefundAccountManager.
        'photo',
        'clinic_id',
        'email_verified_at',
        'disabled_at',
        'last_login_at',
    ];

    /** Atribut yang hanya boleh berubah lewat forceFill() pada model tersimpan. */
    private const PRIVILEGED_ATTRIBUTES = [
        'role',
        'clinic_id',
        'disabled_at',
        'email_verified_at',
        'password_policy_version',
        'refund_bank_code',
        'refund_account_verified_name',
        'refund_account_verified_at',
        'refund_account_status',
        'refund_account_provider',
        'refund_account_provider_ref',
        'two_factor_secret',
        'two_factor_confirmed_at',
    ];

    /**
     * Mass-assignment guard (audit C1).
     *
     * Saat akun BARU dibuat, atribut istimewa diizinkan (data berasal dari
     * kode, bukan dari request). Saat akun sudah ada, atribut itu dibuang
     * kecuali penulis kode memanggil forceFill() secara eksplisit.
     */
    public function fill(array $attributes)
    {
        // `forceFill()` membungkus pemanggilan dengan Model::unguarded() dan
        // tetap lewat method ini. Tanpa cek isUnguarded(), atribut istimewa
        // akan dibuang diam-diam — termasuk sandi 2FA dan status nonaktif.
        if ($this->exists && ! static::isUnguarded()) {
            $attributes = array_diff_key($attributes, array_flip(self::PRIVILEGED_ATTRIBUTES));
        }

        return parent::fill($attributes);
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        // Sisa kolom rekening plaintext dari versi lama. Sudah dikosongkan
        // migrasi 2026_12_12_000001, tetap disembunyikan sebagai pengaman.
        'refund_account_number',
        'refund_account_holder',
        'refund_bank_name',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Diisi saat pendaftaran email lolos verifikasi kode OTP.
            'email_verified_at' => 'datetime',
            // Staf yang dinonaktifkan tetap ada (riwayat audit utuh) tetapi
            // tidak bisa login dan sesinya ditolak middleware AdminAuth.
            'disabled_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** Rekening pengembalian dana milik pengguna (banyak rekening). */
    public function refundAccounts(): HasMany
    {
        return $this->hasMany(UserRefundAccount::class);
    }

    /** Staf nonaktif harus ditolak di setiap titik masuk. */
    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    public function scopeActiveStaff($query)
    {
        return $query
            ->whereIn('role', ['super_admin', 'clinic_admin', 'admin'])
            ->whereNull('disabled_at');
    }

    /**
     * Get the clinic this user belongs to
     */
    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }

    /**
     * Check if user is admin (legacy)
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'super_admin', 'clinic_admin']);
    }

    /**
     * Check if user is super admin
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    /**
     * Check if user is clinic admin
     */
    public function isClinicAdmin(): bool
    {
        return $this->role === 'clinic_admin';
    }

    /**
     * Check if user is doctor
     */
    public function isDoctor(): bool
    {
        return $this->role === 'doctor';
    }

    /**
     * Get user's pets
     */
    public function pets()
    {
        return $this->hasMany(Pet::class);
    }

    /**
     * Get user's bookings
     */
    /** Percakapan sebagai pemilik hewan (bukan sebagai dokter). */
    public function chatConversations()
    {
        return $this->hasMany(ChatConversation::class, 'owner_id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Permintaan layanan (pengajuan layanan yang belum ada di katalog).
     */
    public function serviceRequests()
    {
        return $this->hasMany(ServiceRequest::class);
    }

    /**
     * Profil dokter yang terhubung ke akun ini (khusus role doctor).
     */
    /**
     * Profil dokter milik akun staf (NULL untuk pasien/pemilik hewan).
     *
     * @return HasOne<Doctor, $this>
     */
    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    /**
     * Get user's device tokens for FCM
     */
    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }
}
