<?php

namespace App\Models;

use App\Traits\HasPhotoUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $name
 * @property string|null $specialization
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $photo
 * @property array|string|null $available_days
 * @property string|null $start_time
 * @property string|null $end_time
 * @property bool $is_active
 * @property string|null $available_time
 * @property string|null $photo_url
 */
class Doctor extends Model
{
    use HasPhotoUrl;

    protected $fillable = [
        'user_id',
        'invite_token',
        'invite_token_expires_at',
        'name',
        'specialization',
        'str_number',
        'str_expiry',
        'sip_number',
        'sip_expiry',
        'credential_status',
        'credential_verified_at',
        'phone',
        'email',
        'photo',
        'signature_path',
        'available_days',
        'start_time',
        'end_time',
        'is_active',
        'clinic_id',
    ];

    /**
     * Token undangan portal tidak pernah dikirim ke klien. Nilainya sudah
     * di-hash di database, tetapi tetap tidak ada gunanya diekspos lewat API
     * publik (mis. daftar dokter yang tampil di aplikasi pemilik).
     */
    protected $hidden = [
        'invite_token',
        'invite_token_expires_at',
    ];

    protected $casts = [
        'available_days' => 'array',
        'is_active' => 'boolean',
        'invite_token_expires_at' => 'datetime',
        'str_expiry' => 'date:Y-m-d',
        'sip_expiry' => 'date:Y-m-d',
        'credential_verified_at' => 'datetime',
    ];

    protected $appends = ['available_time', 'photo_url', 'average_rating'];

    /**
     * Return a human-readable time range string, e.g. "08:00 - 17:00"
     * This maps to the Android Doctor.availableTime field.
     */
    public function getAvailableTimeAttribute(): ?string
    {
        if ($this->start_time && $this->end_time) {
            return $this->start_time.' - '.$this->end_time;
        }

        return null;
    }

    /**
     * Override available_days in JSON to return a comma-separated string
     * so Android's Doctor.availableDays: String? works correctly.
     */
    public function toArray(): array
    {
        $array = parent::toArray();
        // Normalise available_days → comma-separated string for Android
        if (isset($array['available_days']) && is_array($array['available_days'])) {
            $array['available_days'] = implode(', ', array_map('strtolower', $array['available_days']));
        }

        return $array;
    }

    /**
     * Get the clinic this doctor belongs to
     */
    /** @return BelongsTo<Clinic, $this> */
    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    /**
     * Akun login portal dokter (null selama dokter masih dikelola admin saja).
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get bookings for this doctor
     */
    public function chatConversations()
    {
        return $this->hasMany(ChatConversation::class, 'doctor_id');
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Get medical records created by this doctor
     */
    public function medicalRecords()
    {
        return $this->hasMany(MedicalRecord::class);
    }

    public function credentials()
    {
        return $this->hasMany(ProfessionalCredential::class);
    }

    public function paramedics()
    {
        return $this->hasMany(Paramedic::class, 'supervising_doctor_id');
    }

    /**
     * Get reviews for this doctor
     */
    public function reviews()
    {
        return $this->hasMany(DoctorReview::class);
    }

    /**
     * Pengecualian jadwal per tanggal (cuti / jam khusus).
     */
    public function scheduleExceptions()
    {
        return $this->hasMany(DoctorScheduleException::class);
    }

    /**
     * Get average rating.
     * PHASE 3 (MH-01): prefer the preloaded `withAvg` value when present so
     * serializing a list does not fire one AVG query per row. Falls back to
     * a live query for single-model contexts without the aggregate.
     */
    public function getAverageRatingAttribute(): ?float
    {
        if (array_key_exists('reviews_avg_rating', $this->attributes)
            && $this->attributes['reviews_avg_rating'] !== null) {
            return round((float) $this->attributes['reviews_avg_rating'], 1);
        }

        $avg = $this->reviews()->avg('rating');

        return $avg ? round($avg, 1) : null;
    }
}
