<?php

namespace App\Policies;

use App\Models\Pet;
use App\Models\PetCaregiver;
use App\Models\User;

/**
 * Otorisasi hewan (audit C3).
 *
 * Sebelumnya setiap controller menulis ulang pengecekan "apakah hewan ini
 * milik user ini?". Policy ini menjadi satu tempat aturan itu, sehingga
 * endpoint baru tidak bisa lupa memeriksa.
 *
 * Aturan:
 * - pemilik (pet.user_id) selalu boleh;
 * - pengasuh dengan status aktif dan belum kedaluwarsa boleh melihat;
 * - staf klinik dari klinik yang sama boleh melihat (bukan mengubah).
 */
class PetPolicy
{
    public function view(User $user, Pet $pet): bool
    {
        if ((int) $pet->user_id === (int) $user->id) {
            return true;
        }

        if ($this->staffOfSameClinic($user, $pet)) {
            return true;
        }

        return $this->isActiveCaregiver($user, $pet);
    }

    public function update(User $user, Pet $pet): bool
    {
        return (int) $pet->user_id === (int) $user->id;
    }

    public function delete(User $user, Pet $pet): bool
    {
        return (int) $pet->user_id === (int) $user->id;
    }

    private function isActiveCaregiver(User $user, Pet $pet): bool
    {
        return PetCaregiver::query()
            ->where('pet_id', $pet->id)
            ->where('user_id', $user->id)
            ->where('status', PetCaregiver::STATUS_ACTIVE)
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    private function staffOfSameClinic(User $user, Pet $pet): bool
    {
        return in_array($user->role, ['super_admin', 'clinic_admin', 'admin', 'doctor'], true)
            && $pet->clinic_id !== null
            && (int) $user->clinic_id === (int) $pet->clinic_id;
    }
}
