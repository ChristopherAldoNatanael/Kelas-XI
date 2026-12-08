<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PatientActivationToken;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\HumanVerificationGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Aktivasi akun pasien yang dibuat dari kunjungan walk-in.
 *
 * Walk-in pasien baru membuat akun dengan email internal `@petheal.local`
 * sehingga pasien tidak bisa login dan riwayatnya berisiko terbelah saat ia
 * mendaftar sendiri (audit P2-14). Tautan ini membiarkan pasien mengganti
 * email akun itu dengan email aslinya dan membuat kata sandi sendiri —
 * booking, rekam medis, dan riwayat vaksinasi tetap menempel pada akun yang
 * sama.
 */
class PatientActivationController extends Controller
{
    public function show(string $token)
    {
        $activation = $this->findUsable($token);

        if (! $activation) {
            return view('auth.patient-activate-error');
        }

        return view('auth.patient-activate', app(HumanVerificationGate::class)
            ->viewData('patient_activate') + [
                'token' => $token,
                'activation' => $activation,
                'user' => $activation->user,
            ]);
    }

    public function activate(Request $request, string $token)
    {
        $activation = $this->findUsable($token);

        if (! $activation) {
            return view('auth.patient-activate-error');
        }

        $verification = app(HumanVerificationGate::class);
        $check = $verification->verify($request, 'patient_activate');

        if (! $check['ok']) {
            return back()
                ->withErrors(['captcha_answer' => $check['payload']['message'] ?? 'Verifikasi keamanan gagal.'])
                ->with($verification->viewData('patient_activate'));
        }

        $user = $activation->user;

        $validated = $request->validate([
            'email' => [
                'required', 'email', 'max:190',
                // Email baru tidak boleh dipakai akun lain. Abaikan akun ini
                // sendiri agar pasien boleh mempertahankan email yang sama.
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password' => [
                'required',
                'string',
                'max:72',
                'confirmed',
                new StrongPassword($user->name, $request->input('email')),
            ],
        ], [
            'email.unique' => 'Email ini sudah dipakai akun lain. Masuk dengan email tersebut, atau hubungi klinik.',
            'password.min' => 'Kata sandi minimal '.StrongPassword::MIN_LENGTH.' karakter.',
        ]);

        DB::transaction(function () use ($user, $activation, $validated) {
            $oldEmail = $user->email;

            // Atribut istimewa (email_verified_at, password_policy_version)
            // harus lewat forceFill(): fill() menolaknya pada model tersimpan
            // demi mencegah mass-assignment (audit C1).
            $user->forceFill([
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'password_policy_version' => StrongPassword::POLICY_VERSION,
                'email_verified_at' => now(),
            ])->save();

            $activation->update(['consumed_at' => now()]);

            AuditLog::create([
                'user_id' => $user->id,
                'clinic_id' => $activation->clinic_id,
                'action' => 'patient.account.activate',
                'model_type' => User::class,
                'model_id' => $user->id,
                'description' => "Akun pasien diaktifkan; email {$oldEmail} diganti {$user->email}.",
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);
        });

        return view('auth.patient-activate-done', ['email' => $user->email]);
    }

    private function findUsable(string $token): ?PatientActivationToken
    {
        $activation = PatientActivationToken::with(['user', 'clinic'])
            ->where('token_hash', PatientActivationToken::hashToken($token))
            ->first();

        return $activation && $activation->isUsable() && $activation->user ? $activation : null;
    }
}
