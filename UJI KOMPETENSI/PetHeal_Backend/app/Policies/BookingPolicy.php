<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

/**
 * Otorisasi booking (audit C3).
 *
 * Pemilik booking boleh melihat & membatalkan. Staf hanya boleh melihat
 * booking pada kliniknya sendiri — inilah yang mencegah admin klinik A
 * membaca jadwal pasien klinik B lewat ID.
 */
class BookingPolicy
{
    public function view(User $user, Booking $booking): bool
    {
        if ((int) $booking->user_id === (int) $user->id) {
            return true;
        }

        if ((int) ($booking->created_by_user_id ?? 0) === (int) $user->id) {
            return true;
        }

        return $this->staffOfSameClinic($user, $booking);
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return (int) $booking->user_id === (int) $user->id
            || $this->staffOfSameClinic($user, $booking);
    }

    public function update(User $user, Booking $booking): bool
    {
        return $this->staffOfSameClinic($user, $booking);
    }

    private function staffOfSameClinic(User $user, Booking $booking): bool
    {
        return in_array($user->role, ['super_admin', 'clinic_admin', 'admin', 'doctor'], true)
            && $booking->clinic_id !== null
            && (int) $user->clinic_id === (int) $booking->clinic_id;
    }
}
