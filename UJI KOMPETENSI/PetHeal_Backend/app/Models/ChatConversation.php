<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Percakapan pemilik dengan dokter.
 *
 * `owner_id` adalah akun pemilik hewan, `doctor_id` adalah baris dokter.
 * Jangan menukar keduanya: portal dokter memakai `doctor_id`, aplikasi
 * pemilik memakai `owner_id`.
 */
class ChatConversation extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'clinic_id',
        'owner_id',
        'doctor_id',
        'pet_id',
        'booking_id',
        'status',
        'last_message_at',
        'last_message_preview',
        'owner_last_read_message_id',
        'doctor_last_read_message_id',
        'owner_read_at',
        'doctor_read_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'owner_read_at' => 'datetime',
        'doctor_read_at' => 'datetime',
    ];

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id')->orderBy('id');
    }

    /** Pesan terakhir untuk ringkasan kotak masuk. */
    public function lastMessage()
    {
        return $this->hasOne(ChatMessage::class, 'conversation_id')->latestOfMany();
    }

    public function scopeForDoctor($query, int $doctorId)
    {
        return $query->where('doctor_id', $doctorId);
    }

    public function scopeForOwner($query, int $ownerId)
    {
        return $query->where('owner_id', $ownerId);
    }
}
