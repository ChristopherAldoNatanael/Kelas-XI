<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\AdminTwoFactorService;
use App\Services\LoginSecurityService;
use App\Services\QrCodeService;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Langkah kedua login admin (audit A7).
 *
 * Dua keadaan:
 *  - setup     : akun admin belum punya 2FA → tampilkan secret + URI otpauth
 *                untuk didaftarkan ke aplikasi authenticator, lalu minta kode.
 *  - challenge : 2FA sudah aktif → cukup minta kode 6 digit.
 *
 * Tidak ada jalur bypass: sebelum langkah ini selesai, Auth::login() tidak
 * pernah dipanggil oleh AdminAuthController.
 */
class AdminTwoFactorController extends Controller
{
    public function __construct(
        private readonly AdminTwoFactorService $twoFactor,
        private readonly TotpService $totp,
        private readonly LoginSecurityService $loginSecurity,
        private readonly QrCodeService $qrCode,
    ) {}

    public function setup(Request $request)
    {
        $pending = $this->twoFactor->pending($request);

        if (! $pending) {
            return redirect()->route('admin.login')->withErrors([
                'email' => 'Sesi verifikasi berakhir. Silakan masuk ulang.',
            ]);
        }

        if ($pending['user']->two_factor_confirmed_at !== null) {
            return redirect()->route('admin.2fa.challenge');
        }

        // Nama yang muncul di aplikasi authenticator. Manual maupun hasil pindai
        // QR sama-sama memakai label ini, jadi admin tidak perlu menebak apa
        // yang harus diketik pada kolom "Account".
        $issuer = $this->issuerFor($pending['user']);
        $otpauth = $this->totp->provisioningUri($issuer, (string) $pending['user']->email, $pending['secret']);

        return view('admin.auth.two-factor', [
            'mode' => 'setup',
            'secret' => $this->spaced($pending['secret']),
            // Tombol salin memakai kunci tanpa spasi: beberapa aplikasi
            // authenticator memperlakukan spasi sebagai karakter tambahan.
            'secretRaw' => $pending['secret'],
            'otpauth' => $otpauth,
            'qr' => $this->qrCode->pngDataUri($otpauth),
            'issuer' => $issuer,
            'account' => $pending['user']->email,
            'isSuperAdmin' => $pending['user']->role === 'super_admin',
        ]);
    }

    public function confirmSetup(Request $request)
    {
        $pending = $this->twoFactor->pending($request);

        if (! $pending) {
            return redirect()->route('admin.login')->withErrors([
                'email' => 'Sesi verifikasi berakhir. Silakan masuk ulang.',
            ]);
        }

        $request->validate(['code' => 'required|string']);

        if (! $this->totp->verify($pending['secret'], (string) $request->input('code'))) {
            $this->logFailure($request, $pending['user']->id, '2fa_setup_failed');

            return back()->withErrors(['code' => 'Kode tidak cocok. Pastikan kunci diketik tanpa spasi (atau pindai QR), jam perangkat memakai waktu otomatis, lalu coba lagi.']);
        }

        $pending['user']->forceFill([
            'two_factor_secret' => $pending['secret'],
            'two_factor_confirmed_at' => now(),
        ])->save();

        AuditLog::create([
            'user_id' => $pending['user']->id,
            'action' => 'auth.2fa_enabled',
            'description' => 'Autentikasi dua faktor diaktifkan',
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);

        $this->loginSecurity->clear((string) $pending['user']->email);
        $this->twoFactor->complete($request, $pending['user'], $pending['remember']);

        return $this->afterLogin($request, $pending['user']);
    }

    /** Nama akun yang tampil di aplikasi authenticator. */
    private function issuerFor(User $user): string
    {
        return $user->role === 'super_admin' ? 'PetHeal Superadmin' : 'PetHeal Admin';
    }

    public function challenge(Request $request)
    {
        $pending = $this->twoFactor->pending($request);

        if (! $pending) {
            return redirect()->route('admin.login')->withErrors([
                'email' => 'Sesi verifikasi berakhir. Silakan masuk ulang.',
            ]);
        }

        if ($pending['user']->two_factor_confirmed_at === null) {
            return redirect()->route('admin.2fa.setup');
        }

        return view('admin.auth.two-factor', [
            'mode' => 'challenge',
            'secret' => null,
            'otpauth' => null,
            'account' => $pending['user']->email,
        ]);
    }

    public function confirmChallenge(Request $request)
    {
        $pending = $this->twoFactor->pending($request);

        if (! $pending) {
            return redirect()->route('admin.login')->withErrors([
                'email' => 'Sesi verifikasi berakhir. Silakan masuk ulang.',
            ]);
        }

        $request->validate(['code' => 'required|string']);

        $secret = (string) $pending['user']->two_factor_secret;

        if (! $this->totp->verify($secret, (string) $request->input('code'))) {
            $this->logFailure($request, $pending['user']->id, '2fa_failed');

            return back()->withErrors(['code' => 'Kode tidak valid atau sudah dipakai. Tunggu kode berikutnya.']);
        }

        $this->loginSecurity->clear((string) $pending['user']->email);
        $this->twoFactor->complete($request, $pending['user'], $pending['remember']);

        return $this->afterLogin($request, $pending['user']);
    }

    public function logout(Request $request)
    {
        $this->twoFactor->clear($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /** Arahkan ke panel, atau ke ubah sandi bila kebijakan belum dipenuhi (A8). */
    private function afterLogin(Request $request, $user)
    {
        if ((int) $user->password_policy_version < StrongPassword::POLICY_VERSION) {
            return redirect()->route('admin.settings', ['tab' => 'keamanan'])
                ->with('warning', 'Kata sandi Anda belum memenuhi kebijakan keamanan terbaru. Mohon diubah sekarang.');
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    private function logFailure(Request $request, int $userId, string $action): void
    {
        AuditLog::create([
            'user_id' => $userId,
            'action' => 'auth.'.$action,
            'description' => 'Verifikasi dua faktor gagal',
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);
    }

    private function spaced(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }
}
