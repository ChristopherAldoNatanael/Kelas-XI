<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ClinicRegistrationApprovedMail;
use App\Mail\ClinicRegistrationRejectedMail;
use App\Mail\StaffInviteMail;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicJoinRequest;
use App\Models\Doctor;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\HumanVerificationGate;
use App\Support\VerificationMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Manajemen staf klinik oleh pemilik klinik.
 *
 * Sebelum ini, satu-satunya cara menambah `clinic_admin` adalah lewat super
 * admin, dan tidak ada cara memberhentikan akses — mantan karyawan tetap bisa
 * membuka rekam medis (audit P0-4). Modul ini menutup lubang tersebut dengan
 * pola yang sama seperti undangan portal dokter:
 *
 *  - undangan ber-token 60 menit (hash disimpan, token asli hanya di email),
 *  - staf membuat sendiri kata sandinya,
 *  - akses bisa dinonaktifkan tanpa menghapus riwayat audit,
 *  - klinik wajib selalu punya minimal satu admin aktif.
 *
 * Semua aksi ditulis ke audit log dan hanya menyentuh staf klinik sendiri.
 */
class StaffController extends Controller
{
    private const INVITE_TTL_MINUTES = 60;

    public function index()
    {
        $clinic = $this->authorizedClinic();

        $staff = User::query()
            ->where('clinic_id', $clinic->id)
            ->whereIn('role', ['clinic_admin', 'admin'])
            ->orderByRaw("FIELD(role, 'clinic_admin', 'admin')")
            ->orderBy('name')
            ->get();

        $invitations = StaffInvitation::query()
            ->where('clinic_id', $clinic->id)
            ->whereNull('accepted_at')
            ->whereNull('cancelled_at')
            ->where('expires_at', '>', now())
            ->latest()
            ->get();

        // Dokter punya modulnya sendiri; hanya ditampilkan sebagai konteks
        // supaya pemilik tahu siapa saja yang benar-benar bisa masuk.
        $doctors = Doctor::query()
            ->where('clinic_id', $clinic->id)
            ->whereNotNull('user_id')
            ->with('user:id,name,email,last_login_at')
            ->orderBy('name')
            ->get();

        $activeAdminCount = $staff->where('role', 'clinic_admin')
            ->whereNull('disabled_at')
            ->count();

        // Permintaan "gabung klinik" yang menyangkut klinik ini: hanya pemilik
        // yang boleh menyetujui (audit P0-3). Klinik baru tetap lewat super admin
        // karena belum ada pemilik.
        $pendingJoinRequests = ClinicJoinRequest::query()
            ->where('clinic_id', $clinic->id)
            ->where('type', ClinicJoinRequest::TYPE_JOIN)
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->get();

        return view('admin.staff.index', [
            'clinic' => $clinic,
            'staff' => $staff,
            'invitations' => $invitations,
            'doctors' => $doctors,
            'activeAdminCount' => $activeAdminCount,
            'roles' => StaffInvitation::ASSIGNABLE_ROLES,
            'pendingJoinRequests' => $pendingJoinRequests,
        ]);
    }

    /**
     * Pemilik menyetujui permintaan gabung klinik.
     *
     * Akun dibuat sebagai `admin` (staf operasional), bukan `clinic_admin`:
     * permintaan datang dari orang luar, jadi akses awalnya dibuat seminimal
     * mungkin. Pemilik bisa menaikkan perannya kapan saja dari tabel staf.
     */
    public function approveJoinRequest($id)
    {
        $clinic = $this->authorizedClinic();

        $joinRequest = DB::transaction(function () use ($clinic, $id) {
            $joinRequest = ClinicJoinRequest::query()
                ->where('clinic_id', $clinic->id)
                ->where('type', ClinicJoinRequest::TYPE_JOIN)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->findOrFail($id);

            if (User::where('email', $joinRequest->email)->exists()) {
                $joinRequest->update([
                    'status' => 'rejected',
                    'reviewed_by' => auth()->id(),
                    'reviewed_at' => now(),
                    'owner_note' => 'Email sudah dipakai akun lain.',
                ]);

                throw ValidationException::withMessages([
                    'email' => 'Email ini sudah dipakai akun lain. Permintaan otomatis ditolak.',
                ]);
            }

            User::forceCreate([
                'name' => $joinRequest->name,
                'email' => $joinRequest->email,
                'phone' => $joinRequest->phone,
                'password' => $joinRequest->password_hash,
                'role' => 'admin',
                'clinic_id' => $clinic->id,
                'email_verified_at' => now(),
                // Sandi dibuat saat pendaftaran (sudah melewati StrongPassword),
                // jadi jangan paksa rotasi tepat setelah disetujui.
                'password_policy_version' => StrongPassword::POLICY_VERSION,
            ]);

            $joinRequest->update([
                'status' => 'approved',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'owner_approved_at' => now(),
                'owner_approved_by' => auth()->id(),
            ]);

            return $joinRequest;
        });

        try {
            VerificationMailer::send(
                $joinRequest->email,
                new ClinicRegistrationApprovedMail(
                    clinicName: $clinic->name,
                    ownerName: $joinRequest->name,
                    loginUrl: route('admin.login'),
                ),
                ['join_request_id' => $joinRequest->id, 'tujuan' => 'owner_approved_join']
            );
        } catch (\Throwable $e) {
            Log::warning('Email persetujuan gabung gagal dikirim', [
                'join_request_id' => $joinRequest->id,
                'error' => $e->getMessage(),
            ]);
        }

        AuditLog::log(
            'clinic.join_request.owner_approved',
            "Pemilik klinik menyetujui permintaan gabung {$joinRequest->name} ({$joinRequest->email}) sebagai staf.",
            $joinRequest
        );

        return back()->with('success', "Permintaan {$joinRequest->name} disetujui. Akun dibuat sebagai staf operasional — perannya bisa diubah di tabel staf.");
    }

    /** Pemilik menolak permintaan gabung klinik, dengan alasan. */
    public function rejectJoinRequest(Request $request, $id)
    {
        $clinic = $this->authorizedClinic();

        $validated = $request->validate([
            'owner_note' => 'nullable|string|max:500',
        ]);

        $joinRequest = ClinicJoinRequest::query()
            ->where('clinic_id', $clinic->id)
            ->where('type', ClinicJoinRequest::TYPE_JOIN)
            ->where('status', 'pending')
            ->findOrFail($id);

        $joinRequest->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'owner_note' => $validated['owner_note'] ?? null,
        ]);

        try {
            VerificationMailer::send(
                $joinRequest->email,
                new ClinicRegistrationRejectedMail(
                    clinicName: $clinic->name,
                    ownerName: $joinRequest->name,
                    reason: $validated['owner_note'] ?? null,
                ),
                ['join_request_id' => $joinRequest->id, 'tujuan' => 'owner_rejected_join']
            );
        } catch (\Throwable $e) {
            Log::warning('Email penolakan gabung gagal dikirim', [
                'join_request_id' => $joinRequest->id,
                'error' => $e->getMessage(),
            ]);
        }

        AuditLog::log(
            'clinic.join_request.owner_rejected',
            "Pemilik klinik menolak permintaan gabung {$joinRequest->email}.",
            $joinRequest
        );

        return back()->with('success', 'Permintaan ditolak dan pendaftar diberi tahu.');
    }

    public function store(Request $request)
    {
        $clinic = $this->authorizedClinic();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180'],
            // Pemilik klinik tidak boleh membuat super admin dari sini.
            'role' => ['required', Rule::in(array_keys(StaffInvitation::ASSIGNABLE_ROLES))],
        ]);

        $email = strtolower(trim($validated['email']));

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah dipakai akun lain. Gunakan alamat email yang berbeda.',
            ]);
        }

        $existing = StaffInvitation::query()
            ->where('clinic_id', $clinic->id)
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->whereNull('cancelled_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($existing) {
            return back()->with('warning', 'Email ini sudah punya undangan aktif. Pakai tombol "Kirim ulang" pada daftar undangan.')
                ->withInput();
        }

        $token = StaffInvitation::newToken();

        $invitation = StaffInvitation::create([
            'clinic_id' => $clinic->id,
            'email' => $email,
            'name' => trim($validated['name']),
            'role' => $validated['role'],
            'token_hash' => StaffInvitation::hashToken($token),
            'invited_by' => auth()->id(),
            'expires_at' => now()->addMinutes(self::INVITE_TTL_MINUTES),
        ]);

        $sent = $this->sendInvite($invitation, $token);

        AuditLog::log(
            'staff.invite',
            "Undangan staf {$invitation->name} ({$email}) sebagai {$invitation->role} "
                .($sent ? 'dikirim.' : 'dibuat tetapi email gagal dikirim.'),
            $invitation
        );

        return back()->with(
            $sent ? 'success' : 'warning',
            $sent
                ? "Undangan dikirim ke {$email}. Tautan berlaku ".self::INVITE_TTL_MINUTES.' menit dan hanya sekali pakai.'
                : 'Undangan tersimpan, tetapi email gagal dikirim. Coba "Kirim ulang" beberapa saat lagi.'
        );
    }

    public function resend($id)
    {
        $clinic = $this->authorizedClinic();

        $invitation = StaffInvitation::query()
            ->where('clinic_id', $clinic->id)
            ->whereNull('accepted_at')
            ->whereNull('cancelled_at')
            ->findOrFail($id);

        $token = StaffInvitation::newToken();
        $invitation->update([
            'token_hash' => StaffInvitation::hashToken($token),
            'expires_at' => now()->addMinutes(self::INVITE_TTL_MINUTES),
        ]);

        $sent = $this->sendInvite($invitation, $token);

        AuditLog::log('staff.invite.resend', "Undangan staf {$invitation->email} dikirim ulang.", $invitation);

        return back()->with(
            $sent ? 'success' : 'warning',
            $sent ? 'Undangan dikirim ulang. Tautan lama otomatis tidak berlaku.' : 'Email gagal dikirim. Coba lagi beberapa saat.'
        );
    }

    public function cancel($id)
    {
        $clinic = $this->authorizedClinic();

        $invitation = StaffInvitation::query()
            ->where('clinic_id', $clinic->id)
            ->whereNull('accepted_at')
            ->findOrFail($id);

        $invitation->update(['cancelled_at' => now()]);

        AuditLog::log('staff.invite.cancel', "Undangan staf {$invitation->email} dibatalkan.", $invitation);

        return back()->with('success', 'Undangan dibatalkan. Tautan di email tidak bisa dipakai lagi.');
    }

    public function updateRole(Request $request, $id)
    {
        $clinic = $this->authorizedClinic();

        $validated = $request->validate([
            'role' => ['required', Rule::in(array_keys(StaffInvitation::ASSIGNABLE_ROLES))],
        ]);

        $staff = $this->staffInClinic($clinic->id, $id);

        if ($staff->id === auth()->id()) {
            return back()->with('error', 'Anda tidak bisa mengubah peran akun Anda sendiri.');
        }

        if ($staff->role === 'clinic_admin'
            && $validated['role'] !== 'clinic_admin'
            && $this->activeAdminCount($clinic->id) <= 1) {
            return back()->with('error', 'Klinik harus punya minimal satu admin aktif. Angkat staf lain menjadi admin terlebih dahulu.');
        }

        $before = $staff->role;
        $staff->forceFill(['role' => $validated['role']])->save();

        AuditLog::log(
            'staff.role.update',
            "Peran {$staff->name} diubah dari {$before} menjadi {$validated['role']}.",
            $staff
        );

        return back()->with('success', "Peran {$staff->name} diperbarui.");
    }

    /**
     * Nonaktifkan / aktifkan akses staf.
     *
     * Nonaktif != hapus: riwayat audit, booking, dan rekam medis tetap utuh.
     * Sesi login yang sedang berjalan langsung dicabut agar akses berhenti
     * pada request berikutnya, bukan setelah token kedaluwarsa.
     */
    public function toggle($id)
    {
        $clinic = $this->authorizedClinic();
        $staff = $this->staffInClinic($clinic->id, $id);

        if ($staff->id === auth()->id()) {
            return back()->with('error', 'Anda tidak bisa menonaktifkan akun Anda sendiri.');
        }

        if ($staff->disabled_at === null) {
            if ($staff->role === 'clinic_admin' && $this->activeAdminCount($clinic->id) <= 1) {
                return back()->with('error', 'Klinik harus punya minimal satu admin aktif. Nonaktifkan staf ini setelah menambah admin lain.');
            }

            $staff->forceFill(['disabled_at' => now()])->save();
            $this->revokeAccess($staff);
            $message = "Akses {$staff->name} dinonaktifkan dan sesi aktifnya dicabut.";
            $action = 'staff.disable';
        } else {
            $staff->forceFill(['disabled_at' => null])->save();
            $message = "Akses {$staff->name} diaktifkan kembali.";
            $action = 'staff.enable';
        }

        AuditLog::log($action, $message, $staff);

        return back()->with('success', $message);
    }

    public function revokeSessions($id)
    {
        $clinic = $this->authorizedClinic();
        $staff = $this->staffInClinic($clinic->id, $id);

        $this->revokeAccess($staff);
        AuditLog::log('staff.sessions.revoke', "Semua sesi {$staff->name} dicabut.", $staff);

        return back()->with('success', "Semua sesi {$staff->name} dicabut. Staf harus login ulang.");
    }

    /**
     * Hapus akun staf secara permanen.
     *
     * Hanya untuk akun yang benar-benar tidak punya jejak yang wajib disimpan.
     * Bila ragu, gunakan "Nonaktifkan" — riwayat tetap utuh.
     */
    public function destroy($id)
    {
        $clinic = $this->authorizedClinic();
        $staff = $this->staffInClinic($clinic->id, $id);

        if ($staff->id === auth()->id()) {
            return back()->with('error', 'Anda tidak bisa menghapus akun Anda sendiri.');
        }

        if ($staff->role === 'clinic_admin' && $this->activeAdminCount($clinic->id) <= 1) {
            return back()->with('error', 'Klinik harus punya minimal satu admin aktif.');
        }

        $hasHistory = AuditLog::where('user_id', $staff->id)->exists();

        if ($hasHistory) {
            $staff->forceFill(['disabled_at' => now()])->save();
            $this->revokeAccess($staff);
            AuditLog::log('staff.archive', "Akun {$staff->name} tidak dihapus karena punya jejak audit; akses dinonaktifkan.", $staff);

            return back()->with('warning', "Akun {$staff->name} punya riwayat audit, jadi tidak dihapus permanen. Aksesnya sudah dinonaktifkan dan sesinya dicabut.");
        }

        $name = $staff->name;
        $this->revokeAccess($staff);

        DB::transaction(function () use ($staff) {
            $staff->tokens()->delete();
            $staff->delete();
        });

        AuditLog::log('staff.delete', "Akun staf {$name} dihapus permanen.", null);

        return back()->with('success', "Akun {$name} dihapus.");
    }

    /** Hanya pemilik klinik (clinic_admin) yang mengelola staf kliniknya. */
    private function authorizedClinic(): Clinic
    {
        $user = auth()->user();

        // Super admin mengelola klinik lewat halaman Klinik, bukan halaman
        // staf per klinik. Pesan jelas lebih baik daripada 403 tanpa konteks.
        abort_unless($user && $user->role === 'clinic_admin', 403, 'Hanya pemilik klinik yang dapat mengelola staf.');

        $clinic = currentClinic();

        abort_unless($clinic, 403, 'Akun ini belum terhubung ke klinik.');

        return $clinic;
    }

    private function staffInClinic(int $clinicId, $id): User
    {
        return User::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('role', ['clinic_admin', 'admin'])
            ->findOrFail($id);
    }

    private function activeAdminCount(int $clinicId): int
    {
        return User::query()
            ->where('clinic_id', $clinicId)
            ->where('role', 'clinic_admin')
            ->whereNull('disabled_at')
            ->count();
    }

    private function revokeAccess(User $staff): void
    {
        $staff->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $staff->id)
                ->delete();
        }
    }

    private function sendInvite(StaffInvitation $invitation, string $token): bool
    {
        $url = route('admin.staff.activate.form', ['token' => $token]);

        return VerificationMailer::send(
            $invitation->email,
            new StaffInviteMail(
                activationUrl: $url,
                clinicName: $invitation->clinic?->name ?? 'PetHeal',
                recipientName: $invitation->name,
                roleLabel: StaffInvitation::ASSIGNABLE_ROLES[$invitation->role] ?? 'Staf klinik',
                validMinutes: self::INVITE_TTL_MINUTES,
                invitedByName: auth()->user()?->name,
            ),
            ['invitation_id' => $invitation->id, 'tujuan' => 'undangan_staf']
        );
    }

    /**
     * Halaman aktivasi publik untuk staf yang diundang.
     *
     * Token dipakai SEKALI: begitu kata sandi dibuat, token dihapus sehingga
     * tautan di email tidak bisa membuat akun kedua.
     */
    public function showActivation(string $token)
    {
        $invitation = $this->findInvitation($token);

        if (! $invitation instanceof StaffInvitation) {
            return $invitation;
        }

        return view('admin.auth.staff-activate', app(HumanVerificationGate::class)
            ->viewData('staff_activate') + compact('invitation', 'token'));
    }

    public function activate(Request $request, string $token)
    {
        $verification = app(HumanVerificationGate::class);
        $check = $verification->verify($request, 'staff_activate');

        if (! $check['ok']) {
            return back()->withErrors([
                'captcha_answer' => $check['payload']['message'] ?? 'Verifikasi keamanan gagal.',
            ])->with($verification->viewData('staff_activate'));
        }

        $invitation = $this->findInvitation($token);

        if (! $invitation instanceof StaffInvitation) {
            return $invitation;
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'max:72', 'confirmed', new StrongPassword],
        ]);

        if (User::where('email', $invitation->email)->exists()) {
            $invitation->update(['cancelled_at' => now()]);

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Email ini sudah dipakai akun lain. Minta pemilik klinik mengirim undangan baru dengan email berbeda.']);
        }

        $user = DB::transaction(function () use ($invitation, $validated) {
            $user = User::forceCreate([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'password' => Hash::make($validated['password']),
                'password_policy_version' => StrongPassword::POLICY_VERSION,
                'role' => $invitation->role,
                'clinic_id' => $invitation->clinic_id,
                'email_verified_at' => now(),
            ]);

            $invitation->update([
                'accepted_at' => now(),
                'token_hash' => StaffInvitation::hashToken('used:'.$invitation->id.':'.now()->timestamp),
            ]);

            return $user;
        });

        AuditLog::create([
            'user_id' => $user->id,
            'clinic_id' => $user->clinic_id,
            'action' => 'staff.activate',
            'model_type' => User::class,
            'model_id' => $user->id,
            'description' => "Akun staf {$user->name} ({$user->email}) aktif dari undangan.",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->route('admin.login')
            ->with('status', 'Akun Anda sudah aktif. Silakan masuk dengan email dan kata sandi yang baru dibuat.');
    }

    /** @return StaffInvitation|RedirectResponse */
    private function findInvitation(string $token)
    {
        $invitation = StaffInvitation::with('clinic')
            ->where('token_hash', StaffInvitation::hashToken($token))
            ->first();

        if (! $invitation || $invitation->accepted_at !== null) {
            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Tautan undangan ini sudah dipakai. Minta pemilik klinik mengirim undangan baru.']);
        }

        if ($invitation->cancelled_at !== null) {
            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Tautan undangan ini sudah dibatalkan oleh klinik.']);
        }

        if ($invitation->expires_at === null || $invitation->expires_at->isPast()) {
            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Tautan undangan sudah kedaluwarsa. Minta pemilik klinik mengirim ulang undangan.']);
        }

        if (! $invitation->clinic || ! $invitation->clinic->is_active) {
            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Klinik untuk undangan ini sedang tidak aktif.']);
        }

        return $invitation;
    }
}
