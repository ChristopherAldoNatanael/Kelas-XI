<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicExperienceReview extends Model
{
    protected $table = 'clinic_experience_reviews';

    protected $fillable = [
        'clinic_id',
        'user_id',
        'booking_id',
        'rating',
        'review',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }
}
