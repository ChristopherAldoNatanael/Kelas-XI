<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Libur / tutup sementara satu klinik pada rentang tanggal tertentu.
 *
 * Dibuat sebagai data klinik (bukan cuti per dokter) supaya:
 *  - semua dokter otomatis tidak praktik pada rentang itu,
 *  - endpoint slot Android dan papan jadwal memakai jawaban yang sama,
 *  - admin bisa melihat booking yang bentrok lalu membatalkannya sekaligus.
 */
class ClinicClosure extends Model
{
    protected $fillable = [
        'clinic_id',
        'start_date',
        'end_date',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function covers(string $date): bool
    {
        return $this->start_date->toDateString() <= $date
            && $this->end_date->toDateString() >= $date;
    }

    public function scopeCurrentOrUpcoming($query)
    {
        return $query->where('end_date', '>=', today()->toDateString())
            ->orderBy('start_date');
    }
}
