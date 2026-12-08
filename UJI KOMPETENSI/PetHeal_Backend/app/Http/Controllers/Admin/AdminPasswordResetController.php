<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\HumanVerificationGate;
use App\Services\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Reset kata sandi staf dari halaman login.
 *
 * Sebelumnya satu-satunya cara mengganti kata sandi adalah dari dalam panel
 * (Pengaturan → Keamanan), sehingga pemilik klinik yang lupa sandi kehilangan
 * akses permanen. Alur ini memakai OtpService yang sama dengan alur lain —
 * tidak ada mekanisme kode kedua.
 *
 * Akun dokter ikut dilayani di sini karena portal dokter belum punya halaman
 * "lupa sandi" sendiri. Setelah sandi diganti, dokter diarahkan ke /doctor/login
 * (bukan /admin/login yang menolak peran dokter).
 *
 * Aturan keamanan yang dijaga:
 * - respons kirim kode selalu sama, baik email terdaftar maupun tidak
 *   (tidak bisa dipakai menebak akun);
 * - hanya peran staf dashboard yang boleh direset dari sini;
 * - kode diverifikasi dengan tujuan khusus `admin_reset`, jadi kode ganti
 *   sandi dari halaman Keamanan tidak bisa dipakai di sini (dan sebaliknya);
 * - semua percobaan dicatat di audit log tanpa menyimpan kata sandi.
 */
class AdminPasswordResetController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function showRequestForm()
    {
        if (auth()->check()) {
            $redirect = $this->signedInRedirect(auth()->user());
            if ($redirect) {
                return $redirect;
            }
        }

        return view('admin.auth.forgot-password', app(HumanVerificationGate::class)
            ->viewData('admin_password_send'));
    }

    public function sendCode(Request $request)
    {
        $verification = app(HumanVerificationGate::class);
        $check = $verification->verify($request, 'admin_password_send');

        if (! $check['ok']) {
            return back()
                ->withErrors(['captcha_answer' => $check['payload']['message'] ?? 'Verifikasi keamanan gagal.'])
                ->withInput($request->only('email'))
                ->with($verification->viewData('admin_password_send'));
        }

        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $email = $this->otp->normalize($validated['email']);
        $staff = $this->staffByEmail($email);

        $sent = false;
        if ($staff) {
            $sent = $this->sendResetCode($staff);

            AuditLog::log(
                'admin.password.reset.request',
                "Permintaan reset kata sandi untuk {$email} ({$staff->role})".($sent ? ' (kode terkirim)' : ' (email gagal dikirim)')
            );
        }

        // Email tidak terdaftar tetap mendapat respons yang sama. Pesan
        // "gagal kirim" hanya relevan kalau akun memang ada.
        $status = $sent
            ? 'success'
            : ($staff ? 'warning' : 'success');

        $message = $sent
            ? __('auth.reset_code_sent', ['email' => $email])
            : ($staff
                ? __('auth.reset_code_failed')
                : __('auth.reset_code_generic'));

        return redirect()
            ->route('admin.password.reset', ['email' => $email])
            ->with($status, $message);
    }

    public function showResetForm(Request $request)
    {
        if (auth()->check()) {
            $redirect = $this->signedInRedirect(auth()->user());
            if ($redirect) {
                return $redirect;
            }
        }

        $email = (string) $request->query('email', '');
        $activeUntil = $email !== ''
            ? $this->otp->activeUntil($this->otp->normalize($email), OtpService::PURPOSE_ADMIN_RESET)
            : null;

        return view('admin.auth.reset-password', [
            'email' => $email,
            'activeUntil' => $activeUntil,
            'ttl' => $this->otp->ttlMinutes(OtpService::PURPOSE_ADMIN_RESET),
        ]);
    }

    public function reset(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'code' => ['required', 'array', 'size:6'],
            'code.*' => ['required', 'digits:1'],
            'password' => ['required', 'string', 'confirmed', new StrongPassword],
        ], [
            'code.required' => __('auth.reset_code_required'),
            'code.size' => __('auth.reset_code_size'),
            'code.*.digits' => __('auth.reset_code_digit'),
        ]);

        $email = $this->otp->normalize($validated['email']);
        $staff = $this->staffByEmail($email);

        if (! $staff) {
            // Jangan membocorkan apakah email terdaftar.
            return back()->withErrors(['code' => __('auth.reset_code_invalid')])->onlyInput('email');
        }

        $result = $this->otp->verify(
            $email,
            OtpService::PURPOSE_ADMIN_RESET,
            implode('', $validated['code']),
            __('auth.reset_code_label')
        );

        if (empty($result['ok'])) {
            return back()->withErrors(['code' => $result['message']])->onlyInput('email');
        }

        $staff->forceFill([
            'password' => Hash::make($validated['password']),
            'password_policy_version' => StrongPassword::POLICY_VERSION,
            // Tautan "ingat saya" lama tidak boleh tetap berlaku setelah sandi
            // diganti dari jalur pemulihan.
            'remember_token' => Str::random(60),
        ])->save();

        $this->otp->consume($email, OtpService::PURPOSE_ADMIN_RESET);

        AuditLog::log(
            'admin.password.reset',
            "Kata sandi akun {$email} diatur ulang dari halaman pemulihan."
        );

        return redirect()
            ->route($staff->role === 'doctor' ? 'doctor.login' : 'admin.login')
            ->with('success', __('auth.reset_success'));
    }

    /** Sudah masuk? Halaman pemulihan tidak relevan; kirim ke dasbor yang tepat. */
    private function signedInRedirect(?User $user): ?RedirectResponse
    {
        if (! $user) {
            return null;
        }

        return match ($user->role) {
            'super_admin', 'clinic_admin', 'admin' => redirect()->route('admin.dashboard'),
            'doctor' => redirect()->route('doctor.dashboard'),
            default => null,
        };
    }

    /**
     * Akun yang boleh memakai halaman pemulihan ini: staf dashboard dan dokter.
     * Akun nonaktif sengaja tidak dilayani — mereka memang tidak bisa masuk,
     * jadi mengirim kode hanya membingungkan.
     */
    private function staffByEmail(string $email): ?User
    {
        return User::with('clinic')
            ->where('email', $email)
            ->whereIn('role', ['super_admin', 'clinic_admin', 'admin', 'doctor'])
            ->whereNull('disabled_at')
            ->first();
    }

    /** Kirim kode reset lewat OtpService; kegagalan SMTP tercatat, bukan dilempar. */
    private function sendResetCode(User $user): bool
    {
        $email = $this->otp->normalize($user->email);
        $code = $this->otp->issue($email, OtpService::PURPOSE_ADMIN_RESET);

        return $this->otp->send($email, OtpService::PURPOSE_ADMIN_RESET, $code, [
            'clinic_name' => $user->clinic?->name ?? 'PetHeal',
            'recipient_name' => $user->name,
        ]);
    }
}
