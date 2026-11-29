<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PatientActivationToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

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

        if (!$activation) {
            return view('auth.patient-activate-error');
        }

        return view('auth.patient-activate', [
            'token' => $token,
            'activation' => $activation,
            'user' => $activation->user,
        ]);
    }

    public function activate(Request $request, string $token)
    {
        $activation = $this->findUsable($token);

        if (!$activation) {
            return view('auth.patient-activate-error');
        }

        $user = $activation->user;

        $validated = $request->validate([
            'email' => [
                'required', 'email', 'max:190',
                // Email baru tidak boleh dipakai akun lain. Abaikan akun ini
                // sendiri agar pasien boleh mempertahankan email yang sama.
                \Illuminate\Validation\Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'email.unique' => 'Email ini sudah dipakai akun lain. Masuk dengan email tersebut, atau hubungi klinik.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        DB::transaction(function () use ($user, $activation, $validated) {
            $oldEmail = $user->email;

            $user->update([
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($validated['password']),
                'email_verified_at' => now(),
            ]);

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
