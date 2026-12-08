<?php

namespace App\Policies;

use App\Models\MedicalRecord;
use App\Models\PetCaregiver;
use App\Models\User;

/**
 * Otorisasi rekam medis (audit C3).
 *
 * Data paling sensitif di aplikasi ini. Aturannya sengaja konservatif:
 * - pemilik hewan boleh MELIHAT (tidak boleh mengubah);
 * - pengasuh dengan izin "schedule_and_care" boleh melihat;
 * - hanya staf klinik pemilik rekam medis yang boleh MENGUBAH;
 * - super_admin tidak otomatis boleh mengubah isi medis (alasan audit).
 */
class MedicalRecordPolicy
{
    public function view(User $user, MedicalRecord $record): bool
    {
        $ownerId = $record->pet?->user_id;

        if ($ownerId !== null && (int) $ownerId === (int) $user->id) {
            return true;
        }

        if ($this->caregiverMayView($user, $record)) {
            return true;
        }

        return $this->staffOfSameClinic($user, $record);
    }

    public function update(User $user, MedicalRecord $record): bool
    {
        return $this->staffOfSameClinic($user, $record);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['clinic_admin', 'admin', 'doctor'], true);
    }

    private function caregiverMayView(User $user, MedicalRecord $record): bool
    {
        $petId = $record->pet_id;

        if (! $petId) {
            return false;
        }

        return PetCaregiver::query()
            ->where('pet_id', $petId)
            ->where('user_id', $user->id)
            ->where('status', PetCaregiver::STATUS_ACTIVE)
            ->where('permission', PetCaregiver::PERMISSION_CARE)
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    private function staffOfSameClinic(User $user, MedicalRecord $record): bool
    {
        return in_array($user->role, ['clinic_admin', 'admin', 'doctor'], true)
            && $record->clinic_id !== null
            && (int) $user->clinic_id === (int) $record->clinic_id;
    }
}
