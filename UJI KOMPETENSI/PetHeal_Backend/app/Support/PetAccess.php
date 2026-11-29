<?php

namespace App\Support;

use App\Models\PetCaregiver;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satu tempat untuk menjawab: hewan siapa yang boleh dilihat user ini?
 *
 * Jangan menyalin query caregiver ke banyak controller. Semua endpoint hewan,
 * booking, dan panduan perawatan memakai kelas ini agar aturan izin tidak
 * berbeda antar layar.
 */
final class PetAccess
{
    /** @var array<int, array<int, string>> */
    private static array $permissionCache = [];

    /** @return array<int, int> */
    public static function ownedPetIds(User $user): array
    {
        return DB::table('pets')
            ->where('user_id', $user->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array<int, int> */
    public static function caregiverPetIds(User $user, ?string $permission = null): array
    {
        $query = PetCaregiver::query()
            ->where('user_id', $user->id)
            ->where('status', PetCaregiver::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });

        if ($permission !== null) {
            $query->where('permission', $permission);
        }

        return $query->pluck('pet_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, int> */
    public static function accessiblePetIds(User $user): array
    {
        return array_values(array_unique(array_merge(
            self::ownedPetIds($user),
            self::caregiverPetIds($user)
        )));
    }

    /**
     * Izin aktif user pada satu hewan: null bila bukan caregiver.
     */
    public static function permissionFor(User $user, int $petId): ?string
    {
        $key = $user->id . ':' . $petId;
        if (array_key_exists($key, self::$permissionCache)) {
            return self::$permissionCache[$key];
        }

        $permission = PetCaregiver::query()
            ->where('user_id', $user->id)
            ->where('pet_id', $petId)
            ->where('status', PetCaregiver::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->value('permission');

        return self::$permissionCache[$key] = $permission;
    }

    public static function isOwner(User $user, int $petId): bool
    {
        return DB::table('pets')
            ->where('id', $petId)
            ->where('user_id', $user->id)
            ->exists();
    }

    public static function canView(User $user, int $petId): bool
    {
        return self::isOwner($user, $petId)
            || self::permissionFor($user, $petId) !== null;
    }

    public static function canCheckIn(User $user, int $petId): bool
    {
        return self::canView($user, $petId);
    }

    public static function canReadCare(User $user, int $petId): bool
    {
        if (self::isOwner($user, $petId)) {
            return true;
        }

        return self::permissionFor($user, $petId) === PetCaregiver::PERMISSION_CARE;
    }

    /** Dipakai setelah transaksi untuk menghapus cache request yang lama. */
    public static function forget(User $user, int $petId): void
    {
        unset(self::$permissionCache[$user->id . ':' . $petId]);
    }
}
