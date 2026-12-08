<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\PetCaregiver;
use App\Models\User;
use App\Services\FCMService;
use App\Support\PetAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pengasuh hewan (caregiver) berbasis izin per hewan.
 *
 * Bukan role akun: satu akun tetap `user`, tetapi dapat memiliki izin pada
 * hewan tertentu. Semua perubahan dicatat di audit log dan pemilik dapat
 * mencabut akses kapan saja.
 */
class PetCaregiverController extends Controller
{
    private const MAX_CAREGIVERS = 5;

    private const INVITE_DAYS = 14;

    public function __construct(private readonly FCMService $fcm) {}

    /** Daftar pengasuh untuk satu hewan — hanya pemilik. */
    public function indexForPet(Request $request, int $petId)
    {
        $pet = $this->ownedPet($request, $petId);

        $links = PetCaregiver::with(['user:id,name,email'])
            ->where('pet_id', $pet->id)
            ->orderByRaw("FIELD(status, 'active', 'invited', 'declined', 'revoked')")
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'pet' => [
                    'id' => $pet->id,
                    'name' => $pet->name,
                    'species' => $pet->species,
                    'photo_url' => $pet->photo_url,
                ],
                'max_caregivers' => self::MAX_CAREGIVERS,
                'caregivers' => $links->map(fn (PetCaregiver $link) => $this->serialize($link))->all(),
            ],
        ]);
    }

    /** Undang pengasuh berdasarkan email akun PetHeal. */
    public function invite(Request $request, int $petId)
    {
        $pet = $this->ownedPet($request, $petId);

        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'permission' => ['required', Rule::in(array_keys(PetCaregiver::PERMISSIONS))],
        ], [
            'email.required' => 'Masukkan email akun pengasuh.',
            'email.email' => 'Format email belum benar.',
            'permission.required' => 'Pilih izin untuk pengasuh.',
        ]);

        $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($validated['email']))])->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Email tersebut belum terdaftar di PetHeal. Pengasuh perlu membuat akun terlebih dahulu.',
            ], 422);
        }

        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat mengundang diri sendiri.',
            ], 422);
        }

        $link = PetCaregiver::where('pet_id', $pet->id)->where('user_id', $user->id)->first();

        if ($link && $link->status === PetCaregiver::STATUS_ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'Orang ini sudah menjadi pengasuh aktif untuk hewan tersebut.',
            ], 409);
        }

        $activeCount = PetCaregiver::where('pet_id', $pet->id)
            ->whereIn('status', [PetCaregiver::STATUS_ACTIVE, PetCaregiver::STATUS_INVITED])
            ->count();

        if (! $link && $activeCount >= self::MAX_CAREGIVERS) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 5 pengasuh per hewan.',
            ], 422);
        }

        $link ??= new PetCaregiver(['pet_id' => $pet->id, 'user_id' => $user->id]);
        $link->fill([
            'invited_by' => $request->user()->id,
            'permission' => $validated['permission'],
            'status' => PetCaregiver::STATUS_INVITED,
            'accepted_at' => null,
            'revoked_at' => null,
            'expires_at' => now()->addDays(self::INVITE_DAYS),
        ])->save();

        AuditLog::log(
            'pet.caregiver.invite',
            "Mengundang {$user->name} sebagai pengasuh {$pet->name}.",
            $link,
            $request->user()->id
        );

        $link->load(['pet', 'inviter', 'user']);
        $this->fcm->sendCaregiverInvitation($link);

        return response()->json([
            'success' => true,
            'message' => 'Undangan pengasuh sudah dikirim.',
            'data' => $this->serialize($link),
        ], 201);
    }

    /** Kirim ulang undangan yang belum diterima. */
    public function resend(Request $request, int $petId, int $id)
    {
        $pet = $this->ownedPet($request, $petId);
        $link = PetCaregiver::with(['pet', 'user', 'inviter'])
            ->where('pet_id', $pet->id)
            ->findOrFail($id);

        if ($link->status !== PetCaregiver::STATUS_INVITED) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya undangan yang belum diterima dapat dikirim ulang.',
            ], 422);
        }

        $link->forceFill([
            'expires_at' => now()->addDays(self::INVITE_DAYS),
        ])->save();

        AuditLog::log(
            'pet.caregiver.resend',
            "Mengirim ulang undangan pengasuh {$link->user->name} untuk {$pet->name}.",
            $link,
            $request->user()->id
        );
        $this->fcm->sendCaregiverInvitation($link);

        return response()->json([
            'success' => true,
            'message' => 'Undangan dikirim ulang.',
            'data' => $this->serialize($link->refresh()->load(['pet', 'user', 'inviter'])),
        ]);
    }

    /** Ubah izin pengasuh — hanya pemilik. */
    public function updatePermission(Request $request, int $petId, int $id)
    {
        $pet = $this->ownedPet($request, $petId);
        $link = PetCaregiver::with(['pet', 'user', 'inviter'])
            ->where('pet_id', $pet->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'permission' => ['required', Rule::in(array_keys(PetCaregiver::PERMISSIONS))],
        ]);

        $link->forceFill(['permission' => $validated['permission']])->save();
        PetAccess::forget($link->user, $pet->id);

        AuditLog::log(
            'pet.caregiver.permission',
            "Mengubah izin {$link->user->name} untuk {$pet->name}.",
            $link,
            $request->user()->id
        );
        $this->fcm->sendCaregiverUpdate($link, 'permission_updated');

        return response()->json([
            'success' => true,
            'message' => 'Izin pengasuh diperbarui.',
            'data' => $this->serialize($link->refresh()->load(['pet', 'user', 'inviter'])),
        ]);
    }

    /** Cabut akses oleh pemilik. */
    public function revoke(Request $request, int $petId, int $id)
    {
        $pet = $this->ownedPet($request, $petId);
        $link = PetCaregiver::with(['pet', 'user', 'inviter'])
            ->where('pet_id', $pet->id)
            ->findOrFail($id);

        $link->forceFill([
            'status' => PetCaregiver::STATUS_REVOKED,
            'revoked_at' => now(),
        ])->save();
        PetAccess::forget($link->user, $pet->id);

        AuditLog::log(
            'pet.caregiver.revoke',
            "Mencabut akses {$link->user->name} untuk {$pet->name}.",
            $link,
            $request->user()->id
        );
        $this->fcm->sendCaregiverUpdate($link, 'revoked');

        return response()->json([
            'success' => true,
            'message' => 'Akses pengasuh sudah dicabut.',
        ]);
    }

    /** Daftar undangan masuk + hewan yang sedang dibantu. */
    public function invitations(Request $request)
    {
        $user = $request->user();

        $invitations = PetCaregiver::with(['pet.user', 'inviter'])
            ->where('user_id', $user->id)
            ->where('status', PetCaregiver::STATUS_INVITED)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('created_at')
            ->get();

        $active = PetCaregiver::with(['pet.user', 'inviter'])
            ->where('user_id', $user->id)
            ->where('status', PetCaregiver::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('accepted_at')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'invitations' => $invitations->map(fn (PetCaregiver $link) => $this->serializeForCaregiver($link))->all(),
                'active' => $active->map(fn (PetCaregiver $link) => $this->serializeForCaregiver($link))->all(),
            ],
        ]);
    }

    public function accept(Request $request, int $id)
    {
        $link = $this->incomingInvitation($request, $id);

        $link->forceFill([
            'status' => PetCaregiver::STATUS_ACTIVE,
            'accepted_at' => now(),
            'revoked_at' => null,
        ])->save();
        PetAccess::forget($request->user(), (int) $link->pet_id);

        $link->load(['pet', 'user', 'inviter']);
        AuditLog::log(
            'pet.caregiver.accept',
            "Menerima undangan pengasuh {$link->pet->name}.",
            $link,
            $request->user()->id
        );
        $this->fcm->sendCaregiverUpdate($link, 'accepted');

        return response()->json([
            'success' => true,
            'message' => "Anda sekarang dapat membantu {$link->pet->name}.",
        ]);
    }

    public function decline(Request $request, int $id)
    {
        $link = $this->incomingInvitation($request, $id);

        $link->forceFill([
            'status' => PetCaregiver::STATUS_DECLINED,
            'revoked_at' => now(),
        ])->save();

        $link->load(['pet', 'user', 'inviter']);
        AuditLog::log(
            'pet.caregiver.decline',
            "Menolak undangan pengasuh {$link->pet->name}.",
            $link,
            $request->user()->id
        );
        $this->fcm->sendCaregiverUpdate($link, 'declined');

        return response()->json([
            'success' => true,
            'message' => 'Undangan ditolak.',
        ]);
    }

    /** Pengasuh menghentikan aksesnya sendiri. */
    public function leave(Request $request, int $id)
    {
        $link = PetCaregiver::with(['pet', 'user', 'inviter'])
            ->where('user_id', $request->user()->id)
            ->where('status', PetCaregiver::STATUS_ACTIVE)
            ->findOrFail($id);

        $link->forceFill([
            'status' => PetCaregiver::STATUS_REVOKED,
            'revoked_at' => now(),
        ])->save();
        PetAccess::forget($request->user(), (int) $link->pet_id);

        AuditLog::log(
            'pet.caregiver.leave',
            "Menghentikan akses pengasuh {$link->pet->name}.",
            $link,
            $request->user()->id
        );
        if ($link->invited_by) {
            // Tindakan dilakukan pengasuh; pemilik yang perlu tahu akses berakhir.
            $this->fcm->sendCaregiverUpdate($link, 'left', (int) $link->invited_by);
        }

        return response()->json([
            'success' => true,
            'message' => 'Akses pengasuh sudah dihentikan.',
        ]);
    }

    private function ownedPet(Request $request, int $petId): Pet
    {
        $pet = Pet::where('user_id', $request->user()->id)->find($petId);

        if (! $pet) {
            abort(404);
        }

        return $pet;
    }

    private function incomingInvitation(Request $request, int $id): PetCaregiver
    {
        $link = PetCaregiver::with(['pet', 'user', 'inviter'])
            ->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->where('status', PetCaregiver::STATUS_INVITED)
            ->first();

        if (! $link) {
            abort(404);
        }

        if ($link->isExpired()) {
            abort(410, 'Undangan sudah kedaluwarsa.');
        }

        return $link;
    }

    /**
     * Ringkasan perawatan untuk pengasuh dengan izin `schedule_and_care`.
     * Hanya obat, jadwal kontrol, dan instruksi non-diagnostik yang dikirim.
     */
    public function careSummary(Request $request, int $petId)
    {
        if (! PetAccess::canReadCare($request->user(), $petId)) {
            abort(404);
        }

        $pet = Pet::with('user:id,name')->findOrFail($petId);

        $record = MedicalRecord::with(['clinic:id,name,phone', 'prescriptionItems', 'doctor:id,name'])
            ->where('pet_id', $petId)
            ->where('status', MedicalRecord::STATUS_FINAL)
            ->orderByDesc('finalized_at')
            ->orderByDesc('id')
            ->first();

        $prescriptions = $record?->prescriptionItems->map(fn ($item) => [
            'id' => $item->id,
            'medicine_name' => $item->medicine_name,
            'dose' => $item->dose,
            'frequency' => $item->frequency,
            'duration_days' => $item->duration_days,
            'instruction' => $item->instruction,
            'quantity' => $item->quantity !== null ? (float) $item->quantity : null,
            'unit' => $item->unit,
        ])->values()->all() ?? [];

        return response()->json([
            'success' => true,
            'data' => [
                'pet' => [
                    'id' => $pet->id,
                    'name' => $pet->name,
                    'species' => $pet->species,
                    'owner_name' => $pet->user?->name,
                ],
                'permission' => PetAccess::permissionFor($request->user(), $petId),
                'record_id' => $record?->id,
                'finalized_at' => $record?->finalized_at?->toIso8601String(),
                'next_visit_date' => $record?->next_visit_date,
                'next_visit_time' => $record?->next_visit_time,
                'doctor_name' => $record?->doctor?->name,
                'clinic' => $record?->clinic ? [
                    'id' => $record->clinic->id,
                    'name' => $record->clinic->name,
                    'phone' => $record->clinic->phone,
                ] : null,
                'prescriptions' => $prescriptions,
            ],
        ]);
    }

    private function serialize(PetCaregiver $link): array
    {
        return [
            'id' => $link->id,
            'permission' => $link->permission,
            'permission_label' => $link->permissionLabel(),
            'status' => $link->status,
            'status_label' => match ($link->status) {
                PetCaregiver::STATUS_ACTIVE => 'Aktif',
                PetCaregiver::STATUS_INVITED => 'Menunggu persetujuan',
                PetCaregiver::STATUS_REVOKED => 'Dicabut',
                PetCaregiver::STATUS_DECLINED => 'Ditolak',
                default => $link->status,
            },
            'accepted_at' => $link->accepted_at?->toIso8601String(),
            'revoked_at' => $link->revoked_at?->toIso8601String(),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'user' => [
                'id' => $link->user?->id,
                'name' => $link->user?->name,
                'email' => $link->user?->email,
            ],
        ];
    }

    private function serializeForCaregiver(PetCaregiver $link): array
    {
        return [
            'id' => $link->id,
            'permission' => $link->permission,
            'permission_label' => $link->permissionLabel(),
            'status' => $link->status,
            'status_label' => match ($link->status) {
                PetCaregiver::STATUS_ACTIVE => 'Aktif',
                PetCaregiver::STATUS_INVITED => 'Menunggu persetujuan',
                default => $link->status,
            },
            'accepted_at' => $link->accepted_at?->toIso8601String(),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'pet' => [
                'id' => $link->pet?->id,
                'name' => $link->pet?->name,
                'species' => $link->pet?->species,
                'breed' => $link->pet?->breed,
                'photo_url' => $link->pet?->photo_url,
            ],
            'owner' => [
                'id' => $link->pet?->user?->id,
                'name' => $link->pet?->user?->name,
            ],
            'invited_by' => [
                'id' => $link->inviter?->id,
                'name' => $link->inviter?->name,
            ],
        ];
    }
}
