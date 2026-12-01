<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ClinicRegistrationApprovedMail;
use App\Mail\ClinicRegistrationRejectedMail;
use App\Mail\NewClinicJoinRequestMail;
use App\Models\AuditLog;
use App\Models\Clinic;
use App\Models\ClinicJoinRequest;
use App\Models\Notification;
use App\Models\User;
use App\Services\OtpService;
use App\Services\PasswordOtpFlow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AdminAuthController extends Controller
{
    /** Email yang sedang menunggu kode verifikasi pendaftaran admin. */
    private const JOIN_EMAIL = 'admin_join_email';
    private const JOIN_SENT_AT = 'admin_join_otp_sent_at';

    /** Email yang permintaan klinik barunya sudah terkirim (halaman status). */
    private const JOIN_SUBMITTED = 'admin_join_submitted_email';

    /** Penanda kapan kode ganti sandi terakhir dikirim (untuk jeda kirim ulang). */
    private const PASSWORD_SENT_AT = 'admin_password_otp_sent_at';

    /** Email baru yang sedang menunggu verifikasi + waktu kirim kode. */
    private const EMAIL_CHANGE = 'admin_email_change_pending';
    /**
     * Show login form
     */
    public function showLoginForm(Request $request)
    {
        // Identitas perangkat untuk kunci percobaan salah (cookie, bukan data pribadi).
        app(\App\Services\DeviceLockout::class)->ensureWebDeviceCookie($request);

        if (Auth::check() && in_array(Auth::user()->role, ['super_admin', 'clinic_admin', 'admin'])) {
            return redirect()->route('admin.dashboard');
        }

        if (Auth::check() && Auth::user()->role === 'doctor' && Auth::user()->doctor) {
            return redirect()->route('doctor.dashboard');
        }

        // Verifikasi manusia: tampilkan provider yang sedang aktif. Bila cloud
        // gagal di percobaan sebelumnya, session menyimpan mode cadangannya.
        $gate = app(\App\Services\HumanVerificationGate::class);
        $mode = session('captchaMode') ?: $gate->provider();
        // Soal mandiri selalu disiapkan (murah, 5 menit TTL) supaya tautan
        // "verifikasi alternatif" di halaman langsung bisa dipakai walau
        // widget Cloudflare gagal dimuat di browser pengguna.
        $captcha = session('captcha') ?: app(\App\Services\CaptchaService::class)->issue('admin_login');

        return view('admin.auth.login', [
            'portal' => 'admin',
            'turnstileSiteKey' => config('services.turnstile.site_key'),
            'captchaMode' => $mode,
            'captcha' => $captcha,
            'captchaFallback' => session('captchaFallback')
                ?? (bool) config('services.turnstile.allow_native_fallback', true),
        ]);
    }

    /**
     * Process login — supports super_admin, clinic_admin, legacy admin and
     * dokter (akun dokter diarahkan ke portal /doctor, bukan dasbor admin).
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'string', 'max:254', new \App\Rules\StrictEmail],
            'password' => 'required|min:6',
            'remember' => 'nullable|boolean',
            'captcha_id' => 'nullable|string',
            'captcha_answer' => 'nullable',
        ]);

        $loginSecurity = app(\App\Services\LoginSecurityService::class);
        $verification = app(\App\Services\HumanVerificationGate::class);

        $email = \App\Rules\StrictEmail::normalize((string) $request->input('email'));

        // A3: akun ditahan sementara setelah gagal berulang.
        if ($loginSecurity->isLocked($email)) {
            $minutes = $loginSecurity->lockedUntilMinutes($email);

            return back()
                ->withErrors(['email' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$minutes} menit."])
                ->onlyInput('email');
        }

        // A1: captcha/Turnstile diminta setelah beberapa kegagalan (panel admin
        // adalah pintu paling berharga, jadi ambangnya lebih rendah).
        if ($loginSecurity->requiresCaptcha($email)) {
            $check = $verification->verify($request, 'admin_login');

            if (!$check['ok']) {
                $payload = $check['payload'] ?? [];

                return back()
                    ->withErrors(['captcha_answer' => $payload['message'] ?? 'Verifikasi keamanan gagal.'])
                    ->onlyInput('email')
                    ->with('captchaMode', ($payload['turnstile'] ?? false) ? 'turnstile' : 'native')
                    ->with('captcha', $payload['captcha'] ?? null)
                    ->with('captchaFallback', $payload['fallback'] ?? false);
            }
        }

        // Kunci perangkat: salah ke-3 = 1 menit, lalu menaik sampai 15 menit.
        $deviceLock = app(\App\Services\DeviceLockout::class);
        $deviceWait = $deviceLock->lockedSeconds($request);

        if ($deviceWait > 0) {
            return back()
                ->withErrors(['email' => 'Terlalu banyak percobaan dari perangkat ini. Coba lagi dalam ' . (int) ceil($deviceWait / 60) . ' menit.'])
                ->onlyInput('email')
                ->with('deviceLockedSeconds', $deviceWait);
        }

        $user = \App\Models\User::where('email', $email)
            ->whereIn('role', ['super_admin', 'clinic_admin', 'admin', 'doctor'])
            ->first();

        if ($user && Hash::check($request->input('password'), $user->password)) {
            // Staf yang dinonaktifkan pemilik klinik tidak boleh masuk, walau
            // kata sandinya benar. Pesannya membedakan "salah sandi" dari
            // "akses ditutup" agar tidak ada tebakan berulang (audit P0-4).
            if ($user->disabled_at !== null) {
                return back()->withErrors([
                    'email' => 'Akses akun ini sudah dinonaktifkan oleh pemilik klinik. Hubungi admin klinik Anda.',
                ])->onlyInput('email');
            }

            // PHASE 3 (F-03): suspended clinic stays suspended — refuse login
            // when the tenant's clinic is missing/inactive. super_admin exempt.
            if ($user->role !== 'super_admin') {
                $clinic = $user->clinic;
                if (!$user->clinic_id || !$clinic || !$clinic->is_active) {
                    return back()->withErrors([
                        'email' => __('auth.inactive_clinic'),
                    ])->onlyInput('email');
                }
            }

            // Akun dokter tanpa profil praktik tidak bisa memakai portal.
            if ($user->role === 'doctor' && !$user->doctor) {
                return back()->withErrors([
                    'email' => 'Akun dokter belum terhubung ke profil praktik. Hubungi admin klinik Anda.',
                ])->onlyInput('email');
            }

            // A7: verifikasi dua faktor sebelum sesi admin dibuka.
            // Auth::login() sengaja BELUM dipanggil; user hanya disimpan di
            // session sebagai "pending" sampai kode TOTP terverifikasi.
            if (in_array($user->role, ['super_admin', 'clinic_admin', 'admin'], true)) {
                $loginSecurity->clear($email);
                $deviceLock->clear($request);

                app(\App\Services\AdminTwoFactorService::class)
                    ->begin($request, $user, (bool) $request->boolean('remember'), app(\App\Services\TotpService::class));

                return $user->two_factor_confirmed_at === null
                    ? redirect()->route('admin.2fa.setup')
                    : redirect()->route('admin.2fa.challenge');
            }

            // PHASE 4: wire the remember-me checkbox (was dead UI — the
            // credential cookie was never set).
            Auth::login($user, (bool) $request->boolean('remember'));
            $request->session()->regenerate();

            $loginSecurity->clear($email);
            $deviceLock->clear($request);

            // A8: akun lama yang sandinya dibuat sebelum kebijakan baru
            // diarahkan ke halaman ubah sandi sebelum memakai panel.
            if ((int) $user->password_policy_version < \App\Rules\StrongPassword::POLICY_VERSION) {
                $request->session()->put('admin.password_rotation_required', true);

                return redirect()->route('admin.settings', ['tab' => 'keamanan'])
                    ->with('warning', 'Kata sandi Anda belum memenuhi kebijakan keamanan terbaru. Mohon diubah sekarang.');
            }

            // Waktu masuk terakhir dipakai halaman Staf untuk mendeteksi akun
            // yang dipakai bersama atau tidak pernah dipakai lagi (P3-3).
            // Ditulis tanpa menyentuh updated_at agar urutan data tidak berubah.
            \App\Models\User::whereKey($user->id)->update(['last_login_at' => now()]);

            return redirect()->intended(
                $user->role === 'doctor'
                    ? route('doctor.dashboard')
                    : route('admin.dashboard')
            );
        }

        // Pendaftar yang masih menunggu (atau sudah ditolak) harus tahu
        // statusnya. Tanpa ini pesan generik "kredensial salah" membuat orang
        // mendaftar ulang dan ditolak sebagai duplikat (audit P1-2).
        $joinRequest = \App\Models\ClinicJoinRequest::with('clinic')
            ->where('email', $email)
            ->latest('id')
            ->first();

        if ($joinRequest && $joinRequest->status === 'pending') {
            return back()->withErrors([
                'email' => __('auth.login_pending_request', [
                    'status' => __('auth.login_status_pending'),
                ]),
            ])->onlyInput('email');
        }

        if ($joinRequest && $joinRequest->status === 'rejected') {
            $reason = trim((string) $joinRequest->review_note);

            return back()->withErrors([
                'email' => __('auth.login_rejected_request', [
                    'reason' => $reason !== '' ? $reason : __('auth.login_status_rejected'),
                ]),
            ])->onlyInput('email');
        }

        // B5: catat kegagalan login admin dan minta captcha setelah ambang.
        $loginSecurity->recordFailure($request, $email, $user?->id, 'admin_invalid_credentials');

        // Kunci perangkat bila salah sandi berulang dari perangkat yang sama.
        $device = $deviceLock->recordFailure($request);

        if ($device['locked']) {
            return back()
                ->withErrors(['email' => 'Terlalu banyak percobaan dari perangkat ini. Coba lagi dalam ' . $device['minutes'] . ' menit.'])
                ->onlyInput('email')
                ->with('deviceLockedSeconds', $device['seconds']);
        }

        $captchaPayload = [];

        if ($loginSecurity->requiresCaptcha($email)) {
            $captchaPayload = $verification->provider() === \App\Services\HumanVerificationGate::PROVIDER_TURNSTILE
                ? ['captchaMode' => 'turnstile', 'captchaFallback' => (bool) config('services.turnstile.allow_native_fallback', true)]
                : ['captchaMode' => 'native', 'captcha' => app(\App\Services\CaptchaService::class)->issue('admin_login')];
        }

        return back()->withErrors([
            'email' => __('auth.invalid_credentials'),
        ])->onlyInput('email')->with($captchaPayload);
    }

    /**
     * Show join request form (replaces old register).
     *
     * Ketika ada email yang menunggu verifikasi, halaman yang sama menampilkan
     * langkah kode akses — bukan halaman ketiga yang terpisah.
     */
    public function showJoinRequestForm(Request $request, OtpService $otp)
    {
        if (Auth::check() && in_array(Auth::user()->role, ['super_admin', 'clinic_admin', 'admin'])) {
            return redirect()->route('admin.dashboard');
        }

        $clinics = Clinic::where('is_active', true)->orderBy('name')->get();
        $pending = $this->pendingJoinVerification($request, $otp);
        $submitted = $pending ? null : $this->submittedRegistration($request);
        $mode = in_array($request->query('mode'), [ClinicJoinRequest::TYPE_JOIN, ClinicJoinRequest::TYPE_NEW_CLINIC], true)
            ? (string) $request->query('mode')
            : ClinicJoinRequest::TYPE_JOIN;

        // A1: form pendaftaran mengirim OTP lewat email → wajib verifikasi manusia.
        $verification = app(\App\Services\HumanVerificationGate::class);

        return view('admin.auth.join-request', $verification->viewData('admin_register')
            + compact('clinics', 'pending', 'submitted', 'mode'));
    }

    /**
     * Langkah 1 pendaftaran admin: validasi data, buat kode, kirim ke email.
     * Belum ada ClinicJoinRequest yang dibuat di titik ini.
     *
     * Dua mode dalam satu form:
     * - join       : bergabung ke klinik yang sudah ada (alur lama);
     * - new_clinic : pemilik mendaftarkan klinik baru (dibuat saat disetujui).
     */
    public function requestJoinOtp(Request $request, OtpService $otp)
    {
        $verification = app(\App\Services\HumanVerificationGate::class);
        $check = $verification->verify($request, 'admin_register');

        if (!$check['ok']) {
            return back()
                ->withErrors(['captcha_answer' => $check['payload']['message'] ?? 'Verifikasi keamanan gagal.'])
                ->withInput($request->only('name', 'email', 'phone', 'registration_type'))
                ->with($verification->viewData('admin_register'));
        }

        $type = $request->input('registration_type') === ClinicJoinRequest::TYPE_NEW_CLINIC
            ? ClinicJoinRequest::TYPE_NEW_CLINIC
            : ClinicJoinRequest::TYPE_JOIN;

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email',
            'phone' => 'nullable|string|max:50',
            'password' => ['required', 'string', 'confirmed', new \App\Rules\StrongPassword()],
        ];

        if ($type === ClinicJoinRequest::TYPE_NEW_CLINIC) {
            $rules += [
                'clinic_name' => 'required|string|max:255',
                'clinic_slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
                'clinic_address' => 'required|string|max:1000',
                'clinic_phone' => 'required|string|max:50',
                'clinic_email' => 'nullable|email|max:255',
                'clinic_primary_color' => 'required|regex:/^#[0-9A-Fa-f]{6}$/',
                'clinic_description' => 'nullable|string|max:2000',
                // Diminta sejak awal supaya resume medis tidak terbit tanpa nomor
                // izin. Tetap opsional agar pendaftaran tidak terblokir.
                'clinic_license_number' => 'nullable|string|max:100',
                'clinic_license_expiry' => 'nullable|date',
            ];
        } else {
            $rules['clinic_id'] = 'required|exists:clinics,id';
        }

        $validated = $request->validate($rules);
        $email = $otp->normalize($validated['email']);

        if (User::where('email', $email)->exists()) {
            return back()->withErrors(['email' => __('auth.email_taken')])->withInput();
        }

        $alreadyPending = ClinicJoinRequest::where('email', $email)
            ->where('status', 'pending')
            ->exists();

        if ($alreadyPending) {
            return back()->withErrors([
                'email' => __('clinics.email_pending'),
            ])->withInput();
        }

        $clinic = null;
        $clinicPayload = null;

        if ($type === ClinicJoinRequest::TYPE_NEW_CLINIC) {
            $slug = $validated['clinic_slug'];

            if (Clinic::where('slug', $slug)->exists()
                || ClinicJoinRequest::newClinic()->where('requested_clinic_slug', $slug)->where('status', 'pending')->exists()) {
                return back()->withErrors(['clinic_slug' => __('clinics.slug_taken')])->withInput();
            }

            if ($this->newClinicAlreadyExists($validated['clinic_name'], $validated['clinic_phone'])) {
                return back()->withErrors(['clinic_name' => __('clinics.duplicate_clinic')])->withInput();
            }

            $clinicPayload = [
                'name' => $validated['clinic_name'],
                'slug' => $slug,
                'address' => $validated['clinic_address'],
                'phone' => $validated['clinic_phone'],
                'email' => $validated['clinic_email'] ?? null,
                'primary_color' => strtoupper($validated['clinic_primary_color']),
                'description' => $validated['clinic_description'] ?? null,
                'license_number' => $validated['clinic_license_number'] ?? null,
                'license_expiry' => $validated['clinic_license_expiry'] ?? null,
            ];
        } else {
            $clinic = Clinic::where('is_active', true)->find($validated['clinic_id']);
            if (!$clinic) {
                return back()->withErrors([
                    'clinic_id' => 'Klinik ini sedang tidak aktif. Pilih klinik lain atau hubungi super admin.',
                ])->withInput();
            }
        }

        $payload = [
            'type' => $type,
            'name' => $validated['name'],
            'email' => $email,
            'phone' => $validated['phone'] ?? null,
            'clinic_id' => $clinic?->id,
            'clinic' => $clinicPayload,
            // Password tidak pernah disimpan plaintext, termasuk di payload kode.
            'password_hash' => Hash::make($validated['password']),
        ];

        $code = $otp->issue($email, OtpService::PURPOSE_ADMIN_REGISTER, $payload);
        $sent = $otp->send($email, OtpService::PURPOSE_ADMIN_REGISTER, $code, [
            'clinic_name' => $clinic?->name ?? $clinicPayload['name'],
            'recipient_name' => $validated['name'],
        ]);

        $request->session()->put(self::JOIN_EMAIL, $email);
        $request->session()->put(self::JOIN_SENT_AT, now()->timestamp);

        return redirect()->route('admin.register')->with(
            $sent ? 'success' : 'warning',
            $sent
                ? 'Kode akses admin sudah dikirim ke ' . $email . '. Kode berlaku ' . $otp->ttlMinutes(OtpService::PURPOSE_ADMIN_REGISTER) . ' menit.'
                : 'Kode sudah dibuat, tetapi email gagal dikirim. Gunakan "Kirim ulang kode" beberapa saat lagi.'
        );
    }

    /**
     * Langkah 2 pendaftaran admin: verifikasi kode lalu buat permintaan join.
     * Akun admin tetap belum dibuat — super admin yang menyetujui.
     */
    public function verifyJoinOtp(Request $request, OtpService $otp)
    {
        $request->validate([
            'code' => ['required', 'array', 'size:6'],
            'code.*' => ['required', 'digits:1'],
        ], [
            'code.required' => 'Masukkan 6 digit kode akses dari email Anda.',
            'code.size' => 'Kode akses terdiri dari 6 digit.',
            'code.*.digits' => 'Setiap kotak hanya boleh berisi satu angka.',
        ]);

        $code = implode('', $request->input('code'));
        $email = (string) $request->session()->get(self::JOIN_EMAIL, '');

        if ($email === '') {
            return redirect()->route('admin.register')
                ->with('warning', 'Sesi verifikasi tidak ditemukan. Silakan isi formulir pendaftaran lagi.');
        }

        $result = $otp->verify($email, OtpService::PURPOSE_ADMIN_REGISTER, $code, 'Kode akses admin');

        if (!$result['ok']) {
            return back()->withErrors(['code' => $result['message']]);
        }

        $payload = $result['payload'];
        $type = $payload['type'] ?? ClinicJoinRequest::TYPE_JOIN;
        $clinicPayload = $payload['clinic'] ?? null;

        if (empty($payload['email']) || empty($payload['password_hash'])
            || ($type === ClinicJoinRequest::TYPE_NEW_CLINIC
                ? (empty($clinicPayload['name']) || empty($clinicPayload['slug']) || empty($clinicPayload['address']))
                : empty($payload['clinic_id']))) {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);

            return redirect()->route('admin.register')
                ->with('warning', 'Data pendaftaran tidak ditemukan. Silakan isi formulir lagi.');
        }

        if ($type === ClinicJoinRequest::TYPE_NEW_CLINIC) {
            return $this->verifyNewClinicOtp($request, $otp, $email, $payload, $clinicPayload);
        }

        $clinic = Clinic::find($payload['clinic_id']);
        if (!$clinic || !$clinic->is_active) {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);

            return redirect()->route('admin.register')
                ->with('warning', 'Klinik tujuan sudah tidak aktif. Silakan pilih klinik lain.');
        }

        // Email bisa saja terdaftar / request lain dibuat setelah kode dikirim.
        if (User::where('email', $email)->exists()) {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);

            return redirect()->route('admin.register')
                ->withErrors(['email' => __('auth.email_taken')]);
        }

        $alreadyPending = ClinicJoinRequest::where('email', $email)
            ->where('status', 'pending')
            ->exists();

        if ($alreadyPending) {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);

            return redirect()->route('admin.login')
                ->with('success', 'Email sudah terverifikasi dan permintaan Anda masih menunggu persetujuan super admin.');
        }

        $joinRequest = ClinicJoinRequest::create([
            'type' => ClinicJoinRequest::TYPE_JOIN,
            'clinic_id' => $clinic->id,
            'name' => $payload['name'] ?? '',
            'email' => $email,
            'phone' => $payload['phone'] ?? null,
            'password_hash' => $payload['password_hash'],
            'status' => 'pending',
        ]);
        $this->announceNewJoinRequest($joinRequest, $clinic->name);

        $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
        $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);
        $request->session()->regenerate();

        return redirect()->route('admin.login')->with(
            'success',
            'Email ' . $email . ' terverifikasi. Permintaan akses admin ' . $clinic->name . ' sudah dikirim ke super admin.'
        );
    }

    /**
     * Verifikasi kode untuk pendaftaran klinik baru, lalu simpan permintaan.
     * Belum ada Clinic/User yang dibuat — itu terjadi saat super admin approve.
     */
    private function verifyNewClinicOtp(Request $request, OtpService $otp, string $email, array $payload, array $clinicPayload)
    {
        $fail = function (string $sessionKey, string $message) use ($request, $otp, $email) {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);

            return redirect()->route('admin.register', ['mode' => ClinicJoinRequest::TYPE_NEW_CLINIC])
                ->withErrors([$sessionKey => $message]);
        };

        // Guardrail diulang setelah kode terbit: data bisa berubah di sela-sela.
        if (User::where('email', $email)->exists()) {
            return $fail('email', __('auth.email_taken'));
        }

        $alreadyPending = ClinicJoinRequest::where('email', $email)
            ->where('status', 'pending')
            ->exists();

        if ($alreadyPending) {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);
            $request->session()->put(self::JOIN_SUBMITTED, $email);

            return redirect()->route('admin.register')
                ->with('success', __('clinics.email_pending'));
        }

        $slug = $clinicPayload['slug'];
        if (Clinic::where('slug', $slug)->exists()
            || ClinicJoinRequest::newClinic()->where('requested_clinic_slug', $slug)->where('status', 'pending')->exists()) {
            return $fail('clinic_slug', __('clinics.slug_taken'));
        }

        if ($this->newClinicAlreadyExists($clinicPayload['name'], $clinicPayload['phone'])) {
            return $fail('clinic_name', __('clinics.duplicate_clinic'));
        }

        $joinRequest = ClinicJoinRequest::create([
            'type' => ClinicJoinRequest::TYPE_NEW_CLINIC,
            // Klinik belum ada; clinic_id diisi saat approve.
            'clinic_id' => null,
            'name' => $payload['name'] ?? '',
            'email' => $email,
            'phone' => $payload['phone'] ?? null,
            'password_hash' => $payload['password_hash'],
            'status' => 'pending',
            'requested_clinic_name' => $clinicPayload['name'],
            'requested_clinic_slug' => $slug,
            'requested_clinic_address' => $clinicPayload['address'],
            'requested_clinic_phone' => $clinicPayload['phone'],
            'requested_clinic_email' => $clinicPayload['email'] ?? null,
            'requested_primary_color' => $clinicPayload['primary_color'] ?? '#18C964',
            'requested_description' => $clinicPayload['description'] ?? null,
            'requested_license_number' => $clinicPayload['license_number'] ?? null,
            'requested_license_expiry' => $clinicPayload['license_expiry'] ?? null,
        ]);
        $this->announceNewJoinRequest($joinRequest, $clinicPayload['name']);

        $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
        $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);
        $request->session()->put(self::JOIN_SUBMITTED, $email);
        $request->session()->regenerate();

        return redirect()->route('admin.register')->with(
            'success',
            'Email ' . $email . ' terverifikasi. Permintaan pendaftaran klinik '
                . $clinicPayload['name'] . ' sudah dikirim ke super admin.'
        );
    }

    /** Klinik dengan nama + telepon yang sama sudah ada / sedang menunggu. */
    private function newClinicAlreadyExists(string $name, ?string $phone): bool
    {
        return Clinic::where('name', $name)->where('phone', $phone)->exists()
            || ClinicJoinRequest::newClinic()
                ->where('requested_clinic_name', $name)
                ->where('requested_clinic_phone', $phone)
                ->where('status', 'pending')
                ->exists();
    }

    /**
     * Status permintaan klinik baru setelah email diverifikasi. Ditampilkan di
     * halaman yang sama (/admin/register) supaya tidak ada halaman status kedua.
     *
     * @return array<string, mixed>|null
     */
    private function submittedRegistration(Request $request): ?array
    {
        $email = (string) $request->session()->get(self::JOIN_SUBMITTED, '');

        if ($email === '') {
            return null;
        }

        $joinRequest = ClinicJoinRequest::with('clinic')
            ->where('email', $email)
            ->latest('id')
            ->first();

        if (!$joinRequest) {
            $request->session()->forget(self::JOIN_SUBMITTED);

            return null;
        }

        return [
            'email' => $email,
            'name' => $joinRequest->name,
            'clinic_name' => $joinRequest->displayClinicName(),
            'clinic_color' => $joinRequest->displayClinicColor(),
            'status' => $joinRequest->status,
            'review_note' => $joinRequest->review_note,
            'is_new_clinic' => $joinRequest->isNewClinic(),
            'submitted_at' => $joinRequest->created_at,
        ];
    }

    /**
     * Kirim ulang kode pendaftaran memakai payload yang tersimpan, dengan jeda
     * 60 detik supaya kuota email tidak habis karena klik berulang.
     */
    public function resendJoinOtp(Request $request, OtpService $otp)
    {
        $email = (string) $request->session()->get(self::JOIN_EMAIL, '');

        if ($email === '') {
            return redirect()->route('admin.register')
                ->with('warning', 'Sesi verifikasi sudah berakhir. Silakan isi formulir pendaftaran lagi.');
        }

        $wait = $this->resendWait($request);
        if ($wait > 0) {
            return back()->with('warning', 'Tunggu ' . $wait . ' detik sebelum meminta kode baru.');
        }

        $payload = $otp->payload($email, OtpService::PURPOSE_ADMIN_REGISTER);
        if ($payload === []) {
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);

            return redirect()->route('admin.register')
                ->with('warning', 'Kode sebelumnya sudah tidak berlaku. Silakan isi formulir pendaftaran lagi.');
        }

        $clinic = Clinic::find($payload['clinic_id'] ?? null);
        $code = $otp->issue($email, OtpService::PURPOSE_ADMIN_REGISTER, $payload);
        $sent = $otp->send($email, OtpService::PURPOSE_ADMIN_REGISTER, $code, [
            'clinic_name' => $clinic?->name ?? ($payload['clinic']['name'] ?? 'PetHeal'),
            'recipient_name' => $payload['name'] ?? null,
        ]);

        $request->session()->put(self::JOIN_SENT_AT, now()->timestamp);

        return back()->with(
            $sent ? 'success' : 'warning',
            $sent
                ? 'Kode akses baru sudah dikirim ke ' . $email . '.'
                : 'Kode baru dibuat, tetapi email gagal dikirim. Coba lagi beberapa saat lagi.'
        );
    }

    /** Batalkan pendaftaran yang belum terverifikasi. */
    public function cancelJoinOtp(Request $request, OtpService $otp)
    {
        $email = (string) $request->session()->get(self::JOIN_EMAIL, '');

        if ($email !== '') {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_REGISTER);
        }

        $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT, self::JOIN_SUBMITTED]);

        return redirect()->route('admin.register')
            ->with('success', 'Pendaftaran dibatalkan. Data yang Anda isi tidak disimpan.');
    }

    /** @return array<string, mixed>|null */
    private function pendingJoinVerification(Request $request, OtpService $otp): ?array
    {
        $email = (string) $request->session()->get(self::JOIN_EMAIL, '');

        if ($email === '') {
            return null;
        }

        $expiresAt = $otp->activeUntil($email, OtpService::PURPOSE_ADMIN_REGISTER);
        $payload = $otp->payload($email, OtpService::PURPOSE_ADMIN_REGISTER);

        if (!$expiresAt || $payload === []) {
            $request->session()->forget([self::JOIN_EMAIL, self::JOIN_SENT_AT]);
            $request->session()->flash('warning', 'Sesi verifikasi berakhir. Silakan isi formulir pendaftaran lagi.');

            return null;
        }

        $clinic = Clinic::find($payload['clinic_id'] ?? null);

        return [
            'type' => $payload['type'] ?? ClinicJoinRequest::TYPE_JOIN,
            'email' => $email,
            'name' => $payload['name'] ?? null,
            'clinic_name' => $clinic?->name ?? ($payload['clinic']['name'] ?? 'PetHeal'),
            'clinic_color' => $clinic?->primary_color ?? ($payload['clinic']['primary_color'] ?? '#18C964'),
            'ttl' => $otp->ttlMinutes(OtpService::PURPOSE_ADMIN_REGISTER),
            'expires_at' => $expiresAt,
            'resend_wait' => $this->resendWait($request),
        ];
    }

    private function resendWait(Request $request): int
    {
        $sentAt = (int) $request->session()->get(self::JOIN_SENT_AT, 0);

        return max(0, 60 - (now()->timestamp - $sentAt));
    }

    /**
     * Daftar permintaan untuk super admin.
     *
     * Sengaja TIDAK difilter currentClinicId: permintaan klinik baru punya
     * clinic_id = null dan akan hilang kalau super admin sedang berada di
     * konteks salah satu klinik. Route ini sudah dibatasi middleware
     * super_admin, jadi seluruh permintaan memang milik super admin.
     */
    public function joinRequests(Request $request)
    {
        $type = (string) $request->query('type', 'all');

        $requests = ClinicJoinRequest::with(['clinic', 'reviewedBy'])
            ->when(
                in_array($type, [ClinicJoinRequest::TYPE_JOIN, ClinicJoinRequest::TYPE_NEW_CLINIC], true),
                fn ($q) => $q->where('type', $type)
            )
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'all' => ClinicJoinRequest::count(),
            ClinicJoinRequest::TYPE_JOIN => ClinicJoinRequest::where('type', ClinicJoinRequest::TYPE_JOIN)->count(),
            ClinicJoinRequest::TYPE_NEW_CLINIC => ClinicJoinRequest::where('type', ClinicJoinRequest::TYPE_NEW_CLINIC)->count(),
            'pending' => ClinicJoinRequest::where('status', 'pending')->count(),
        ];

        return view('admin.join-requests', compact('requests', 'type', 'counts'));
    }

    /**
     * Approve a pending request.
     *
     * `join`       : hanya membuat akun clinic_admin untuk klinik yang ada.
     * `new_clinic` : membuat Clinic + akun clinic_admin + audit log dalam satu
     *                transaksi. Slug/email dicek ulang di dalam lock supaya
     *                approval gagal dengan pesan jelas, bukan 500.
     */
    public function approveJoinRequest(Request $request, $id)
    {
        $wasRejected = false;

        // PHASE 5 (SA-02): approve + user create must be atomic under a row
        // lock — concurrent double-approvals previously raced past the
        // pending check (one side then hit users.email unique as a 500).
        $joinRequest = DB::transaction(function () use ($id, &$wasRejected) {
            $joinRequest = ClinicJoinRequest::where('status', 'pending')
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($joinRequest->isNewClinic()) {
                $slug = (string) $joinRequest->requested_clinic_slug;

                $slugTaken = $slug === ''
                    || Clinic::where('slug', $slug)->exists()
                    || ClinicJoinRequest::newClinic()
                        ->where('requested_clinic_slug', $slug)
                        ->where('status', 'pending')
                        ->where('id', '<>', $joinRequest->id)
                        ->exists();

                if ($slugTaken) {
                    throw ValidationException::withMessages([
                        'slug' => __('clinics.slug_taken_on_approve', ['slug' => $slug !== '' ? $slug : '—']),
                    ]);
                }

                if (User::where('email', $joinRequest->email)->exists()) {
                    throw ValidationException::withMessages([
                        'email' => __('clinics.email_taken_on_approve', ['email' => $joinRequest->email]),
                    ]);
                }

                $clinic = Clinic::create([
                    'name' => $joinRequest->requested_clinic_name,
                    'slug' => $slug,
                    'address' => $joinRequest->requested_clinic_address,
                    'phone' => $joinRequest->requested_clinic_phone,
                    'email' => $joinRequest->requested_clinic_email,
                    'primary_color' => $joinRequest->requested_primary_color ?: '#18C964',
                    'description' => $joinRequest->requested_description,
                    'license_number' => $joinRequest->requested_license_number,
                    'license_expiry' => $joinRequest->requested_license_expiry,
                    'is_active' => true,
                    // Klinik baru belum tayang di aplikasi sampai pemiliknya
                    // menyelesaikan persiapan dan menekan "Tayangkan" (P1-5).
                    'is_published' => false,
                ]);

                User::forceCreate([
                    'name' => $joinRequest->name,
                    'email' => $joinRequest->email,
                    'phone' => $joinRequest->phone,
                    'password' => $joinRequest->password_hash,
                    'password_policy_version' => \App\Rules\StrongPassword::POLICY_VERSION,
                    'role' => 'clinic_admin',
                    'clinic_id' => $clinic->id,
                    'email_verified_at' => now(),
                ]);

                $joinRequest->update([
                    'status' => 'approved',
                    'clinic_id' => $clinic->id,
                    'reviewed_by' => Auth::id(),
                    'reviewed_at' => now(),
                ]);

                // clinic_id ditulis eksplisit: super admin biasanya tidak punya
                // konteks klinik, jadi AuditLog::log() akan menyimpan null.
                AuditLog::create([
                    'user_id' => Auth::id(),
                    'clinic_id' => $clinic->id,
                    'action' => 'clinic.registration.approved',
                    'model_type' => Clinic::class,
                    'model_id' => $clinic->id,
                    'description' => 'Klinik baru ' . $clinic->name . ' (' . $clinic->slug . ') disetujui untuk ' . $joinRequest->email,
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);

                return $joinRequest->fresh(['clinic']);
            }

            // Permintaan "gabung klinik" hanya boleh disetujui PEMILIK klinik:
            // akses ke rekam medis & pembayaran tidak diberikan oleh pihak
            // ketiga (audit P0-3). Super admin tetap bisa menolak.
            if (!$joinRequest->hasOwnerConsent()) {
                throw ValidationException::withMessages([
                    'email' => 'Permintaan ini menunggu persetujuan pemilik klinik. Minta pemilik membuka Staf & Akses untuk menyetujui atau menolak.',
                ]);
            }

            // Check if email already taken by any user
            if (User::where('email', $joinRequest->email)->exists()) {
                // Auto-reject this request since email is taken
                $joinRequest->update([
                    'status' => 'rejected',
                    'reviewed_by' => Auth::id(),
                    'reviewed_at' => now(),
                    'review_note' => __('clinics.email_already_used'),
                ]);
                $wasRejected = true;

                return $joinRequest;
            }

            // Akun staf dibuat dengan hak minimum; pemilik bisa menaikkan
            // peran menjadi clinic_admin dari menu Staf & Akses.
            User::forceCreate([
                'name' => $joinRequest->name,
                'email' => $joinRequest->email,
                'phone' => $joinRequest->phone,
                'password' => $joinRequest->password_hash,
                'password_policy_version' => \App\Rules\StrongPassword::POLICY_VERSION,
                'role' => 'admin',
                'clinic_id' => $joinRequest->clinic_id,
                'email_verified_at' => now(),
            ]);

            $joinRequest->update([
                'status' => 'approved',
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
            ]);

            return $joinRequest->fresh();
        });

        if ($wasRejected || $joinRequest->status === 'rejected') {
            return back()->withErrors(['email' => __('clinics.email_already_used')]);
        }

        // Email keputusan dikirim untuk KEDUA jalur. Sebelumnya jalur "gabung
        // klinik" tidak memberi kabar sama sekali (audit P1-3), sehingga
        // pendaftar hanya bisa menebak kapan aksesnya aktif.
        $this->sendClinicDecisionMail($joinRequest, approved: true);

        if ($joinRequest->isNewClinic()) {
            return back()->with('success', __('clinics.new_clinic_approved_success', [
                'name' => $joinRequest->displayClinicName(),
            ]));
        }

        return back()->with('success', __('clinics.approved_success', ['name' => $joinRequest->name]));
    }

    /**
     * Reject a pending request. Klinik/akun tidak pernah dibuat di sini.
     */
    public function rejectJoinRequest(Request $request, $id)
    {
        $validated = $request->validate([
            'review_note' => 'nullable|string|max:1000',
        ]);

        $joinRequest = ClinicJoinRequest::where('status', 'pending')->where('id', $id)->firstOrFail();

        $joinRequest->update([
            'status' => 'rejected',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
            'review_note' => $validated['review_note'] ?? null,
        ]);

        $this->sendClinicDecisionMail($joinRequest, approved: false);

        return back()->with(
            'success',
            $joinRequest->isNewClinic()
                ? __('clinics.new_clinic_rejected_success', ['name' => $joinRequest->displayClinicName()])
                : __('clinics.rejected_success', ['name' => $joinRequest->name])
        );
    }

    /**
     * Email keputusan untuk kedua jalur (klinik baru maupun gabung klinik).
     * Kegagalan kirim email tidak membatalkan keputusan yang sudah tersimpan.
     */
    private function sendClinicDecisionMail(ClinicJoinRequest $joinRequest, bool $approved): void
    {
        try {
            $mailable = $approved
                ? new ClinicRegistrationApprovedMail(
                    clinicName: $joinRequest->displayClinicName(),
                    ownerName: $joinRequest->name,
                    loginUrl: route('admin.login'),
                )
                : new ClinicRegistrationRejectedMail(
                    clinicName: $joinRequest->displayClinicName(),
                    ownerName: $joinRequest->name,
                    reason: $joinRequest->review_note,
                );

            Mail::to($joinRequest->email)->send($mailable);
        } catch (\Throwable $e) {
            Log::warning('Email keputusan pendaftaran klinik gagal dikirim', [
                'request_id' => $joinRequest->id,
                'status' => $approved ? 'approved' : 'rejected',
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Switch active clinic (super_admin only)
     */
    public function switchClinic(Request $request)
    {
        $clinicId = $request->input('clinic_id');

        if (empty($clinicId)) {
            // System Overview — clear clinic context
            $request->session()->forget('current_clinic_id');
            return redirect()->route('admin.dashboard')->with('success', __('clinics.system_overview_switch'));
        }

        $request->validate([
            'clinic_id' => 'required|exists:clinics,id',
        ]);

        $request->session()->put('current_clinic_id', (int) $clinicId);

        // Preserve the schedule board flow after choosing a clinic from the
        // system-overview picker. Only a fixed internal destination is allowed.
        if ($request->input('return_to') === 'schedule') {
            return redirect()->route('admin.bookings.schedule')->with('success', __('clinics.switch_success'));
        }

        // Picker antrian: setelah klinik dipilih, kembali ke papan antrian
        // (bukan dashboard) supaya admin tidak kehilangan konteks.
        if ($request->input('return_to') === 'queue') {
            return redirect()->route('admin.queue.index')->with('success', __('clinics.switch_success'));
        }

        return redirect()->route('admin.dashboard')->with('success', __('clinics.switch_success'));
    }

    /**
     * Logout
     */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Tombol "Buka portal dokter" mengakhiri sesi admin lalu membuka
        // login dokter. Redirect hanya diterima untuk nilai yang dikenal.
        if ($request->input('redirect') === 'doctor.login') {
            return redirect()->route('doctor.login')
                ->with('success', 'Sesi admin ditutup. Silakan masuk dengan akun dokter.');
        }

        return redirect()->route('admin.login');
    }

    /**
     * Show settings page
     */
    public function settings(Request $request, OtpService $otp)
    {
        $clinic = currentClinic();

        // One page, three tabs: account, security, and clinic. The clinic
        // tab is only available when a clinic context is active.
        $activeTab = (string) $request->query('tab', 'akun');

        // Kode ganti sandi yang masih hidup menentukan apakah tab Keamanan
        // menampilkan tombol "kirim kode" atau form berisi kolom kode.
        $me = Auth::user();
        $passwordOtp = null;
        if ($me) {
            $expiresAt = $otp->activeUntil($otp->normalize($me->email), OtpService::PURPOSE_ADMIN_PASSWORD);
            if ($expiresAt) {
                $sentAt = (int) $request->session()->get(self::PASSWORD_SENT_AT, 0);
                $passwordOtp = [
                    'expires_at' => $expiresAt,
                    'ttl' => $otp->ttlMinutes(OtpService::PURPOSE_ADMIN_PASSWORD),
                    'resend_wait' => max(0, 60 - (now()->timestamp - $sentAt)),
                ];
            }
        }

        return view('admin.settings', [
            'clinic' => $clinic,
            'activeTab' => $activeTab,
            'passwordOtp' => $passwordOtp,
            'emailChange' => $request->session()->get(self::EMAIL_CHANGE),
            // Daftar sesi aktif untuk tab Keamanan (audit U-2).
            'sessions' => $this->activeSessions($request),
            // Libur klinik: ditampilkan di tab Klinik bersama form profil.
            'closures' => $clinic
                ? $clinic->closures()
                    ->where('end_date', '>=', today()->toDateString())
                    ->orderBy('start_date')
                    ->limit(10)
                    ->get()
                : collect(),
            'closureConflicts' => $clinic
                ? \App\Models\Booking::query()
                    ->where('clinic_id', $clinic->id)
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->whereIn('booking_date', $clinic->closures()
                        ->where('end_date', '>=', today()->toDateString())
                        ->get()
                        ->flatMap(fn ($closure) => \Carbon\CarbonPeriod::create($closure->start_date, $closure->end_date)
                            ->map(fn ($date) => $date->toDateString()))
                        ->all() ?: ['0000-00-00'])
                    ->count()
                : 0,
        ]);
    }

    /**
     * Daftar sesi login aktif milik pengguna saat ini.
     *
     * Hanya tersedia saat session driver = database; driver file tidak bisa
     * dipetakan ke user tanpa membaca seluruh berkas sesi.
     */
    private function activeSessions(Request $request)
    {
        if (config('session.driver') !== 'database' || !Auth::check()) {
            return collect();
        }

        $currentId = $request->session()->getId();

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', Auth::id())
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get()
            ->map(function ($row) use ($currentId) {
                $row->is_current = $row->id === $currentId;

                return $row;
            });
    }

    /** Keluarkan semua perangkat lain, pertahankan sesi yang sedang dipakai. */
    public function revokeOtherSessions(Request $request)
    {
        if (config('session.driver') !== 'database') {
            return back()->with('warning', 'Driver sesi aplikasi ini tidak menyimpan daftar perangkat.');
        }

        $deleted = DB::table(config('session.table', 'sessions'))
            ->where('user_id', Auth::id())
            ->where('id', '<>', $request->session()->getId())
            ->delete();

        AuditLog::log('admin.sessions.revoke', 'Mengeluarkan ' . $deleted . ' sesi lain pada akun ini.', null);

        return back()->with('success', $deleted . ' sesi lain dikeluarkan. Perangkat ini tetap masuk.');
    }

    /**
     * Update admin profile (nama + telepon).
     *
     * Email dipindahkan ke alur verifikasi terpisah: alamat email adalah
     * identitas login sekaligus tujuan kode OTP, jadi tidak boleh berubah
     * tanpa bukti kepemilikan alamat baru (audit web pemilik klinik U-1).
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:30',
        ]);

        $user->update([
            'name' => $request->input('name'),
            'phone' => $request->input('phone'),
        ]);

        AuditLog::log('admin.profile.update', 'Nama/telepon akun admin diperbarui.');

        return back()->with('success', __('auth.profile_updated'));
    }

    /**
     * Kirim kode verifikasi ke alamat email BARU.
     *
     * Kata sandi saat ini wajib diisi: perubahan email adalah langkah menuju
     * pengambilalihan akun bila sesi dipakai orang lain.
     */
    public function sendEmailChangeOtp(Request $request, OtpService $otp)
    {
        $admin = Auth::user();

        $validated = $request->validate([
            'new_email' => 'required|email|max:255|unique:users,email',
            'current_password' => 'required|string',
        ]);

        if (! Hash::check($validated['current_password'], $admin->password)) {
            return back()->withErrors(['current_password' => __('auth.password_incorrect')]);
        }

        $newEmail = $otp->normalize($validated['new_email']);

        if ($newEmail === $otp->normalize($admin->email)) {
            return back()->withErrors(['new_email' => __('admin.email_change_same')]);
        }

        $code = $otp->issue($newEmail, OtpService::PURPOSE_ADMIN_EMAIL_CHANGE, [
            'user_id' => $admin->id,
            'new_email' => $newEmail,
        ]);

        $sent = $otp->send($newEmail, OtpService::PURPOSE_ADMIN_EMAIL_CHANGE, $code, [
            'clinic_name' => currentClinic()?->name ?? 'PetHeal',
            'recipient_name' => $admin->name,
        ]);

        $request->session()->put(self::EMAIL_CHANGE, [
            'email' => $newEmail,
            'sent_at' => now()->timestamp,
            'ttl' => $otp->ttlMinutes(OtpService::PURPOSE_ADMIN_EMAIL_CHANGE),
        ]);

        AuditLog::log('admin.email.change.request', "Permintaan ubah email akun ke {$newEmail}");

        return back()->with(
            $sent ? 'success' : 'warning',
            $sent
                ? __('admin.email_change_code_sent', ['email' => $newEmail])
                : __('admin.email_change_code_failed')
        );
    }

    /** Verifikasi kode dan terapkan alamat email baru. */
    public function updateEmail(Request $request, OtpService $otp)
    {
        $admin = Auth::user();
        $pending = $request->session()->get(self::EMAIL_CHANGE);
        $pendingEmail = is_array($pending) ? (string) ($pending['email'] ?? '') : '';

        if ($pendingEmail === '') {
            return back()->withErrors(['code' => __('admin.email_change_no_pending')]);
        }

        $validated = $request->validate([
            'code' => ['required', 'array', 'size:6'],
            'code.*' => ['required', 'digits:1'],
        ], [
            'code.required' => __('auth.reset_code_required'),
            'code.size' => __('auth.reset_code_size'),
            'code.*.digits' => __('auth.reset_code_digit'),
        ]);

        $result = $otp->verify(
            $pendingEmail,
            OtpService::PURPOSE_ADMIN_EMAIL_CHANGE,
            implode('', $validated['code']),
            __('admin.email_change_code_label')
        );

        if (empty($result['ok'])) {
            return back()->withErrors(['code' => $result['message']]);
        }

        if ((int) ($result['payload']['user_id'] ?? 0) !== (int) $admin->id) {
            return back()->withErrors(['code' => __('admin.email_change_wrong_account')]);
        }

        if (User::where('email', $pendingEmail)->whereKeyNot($admin->id)->exists()) {
            $otp->consume($pendingEmail, OtpService::PURPOSE_ADMIN_EMAIL_CHANGE);
            $request->session()->forget(self::EMAIL_CHANGE);

            return back()->withErrors(['code' => __('auth.email_taken')]);
        }

        $oldEmail = $admin->email;
        $admin->forceFill([
            'email' => $pendingEmail,
            'email_verified_at' => now(),
        ])->save();

        $otp->consume($pendingEmail, OtpService::PURPOSE_ADMIN_EMAIL_CHANGE);
        $request->session()->forget(self::EMAIL_CHANGE);

        AuditLog::log(
            'admin.email.change',
            "Alamat email akun diubah dari {$oldEmail} menjadi {$pendingEmail} setelah verifikasi."
        );

        return back()->with('success', __('admin.email_change_success'));
    }

    /**
     * Batalkan perubahan email yang belum diverifikasi.
     */
    public function cancelEmailChange(Request $request, OtpService $otp)
    {
        $pending = $request->session()->get(self::EMAIL_CHANGE);
        $email = is_array($pending) ? (string) ($pending['email'] ?? '') : '';

        if ($email !== '') {
            $otp->consume($email, OtpService::PURPOSE_ADMIN_EMAIL_CHANGE);
        }

        $request->session()->forget(self::EMAIL_CHANGE);

        return back()->with('success', __('admin.email_change_cancelled'));
    }

    /**
     * Kirim kode verifikasi ganti sandi ke email akun admin yang sedang login.
     */
    public function sendPasswordOtp(Request $request, PasswordOtpFlow $flow)
    {
        $admin = Auth::user();

        if (!$admin) {
            return redirect()->route('admin.login');
        }

        $clinic = currentClinic();

        $result = $flow->start($admin, OtpService::PURPOSE_ADMIN_PASSWORD, [
            'admin_id' => $admin->id,
            'clinic_id' => $clinic?->id,
        ], $clinic?->name ?? 'PetHeal', $admin->name);

        $request->session()->put(self::PASSWORD_SENT_AT, now()->timestamp);

        return back()->with(
            $result['sent'] ? 'success' : 'error',
            $result['sent']
                ? __('admin.password_otp_sent', [
                    'email' => $result['email'],
                    'minutes' => $result['ttl'],
                ])
                : __('admin.password_otp_failed')
        );
    }

    /** Batalkan kode ganti sandi yang belum dipakai. */
    public function cancelPasswordOtp(Request $request, PasswordOtpFlow $flow)
    {
        $admin = Auth::user();

        if ($admin) {
            $flow->cancel($admin, OtpService::PURPOSE_ADMIN_PASSWORD);
        }

        $request->session()->forget(self::PASSWORD_SENT_AT);

        return back()->with('success', __('admin.password_otp_cancelled'));
    }

    /**
     * Update admin password — wajib kode verifikasi email.
     *
     * Urutan sengaja: cek password lama dulu (kesalahan ketik umum tidak
     * menghabiskan percobaan kode), baru verifikasi kode, baru simpan.
     */
    public function updatePassword(Request $request, PasswordOtpFlow $flow)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => ['required', 'string', 'confirmed', new \App\Rules\StrongPassword()],
            'code' => ['required', 'array', 'size:6'],
            'code.*' => ['required', 'digits:1'],
        ], [
            'code.required' => __('admin.password_code_required'),
            'code.size' => __('admin.password_code_size'),
            'code.*.digits' => __('admin.password_code_digit'),
        ]);

        $admin = Auth::user();

        if (!Hash::check($request->input('current_password'), $admin->password)) {
            return back()->withErrors(['current_password' => __('auth.password_incorrect')]);
        }

        $result = $flow->verify(
            $admin,
            OtpService::PURPOSE_ADMIN_PASSWORD,
            $request->input('code'),
            __('admin.password_code_label')
        );

        if (!$result['ok']) {
            return back()->withErrors(['code' => $result['message']]);
        }

        $admin->forceFill([
            'password' => Hash::make($request->input('new_password')),
            'password_policy_version' => \App\Rules\StrongPassword::POLICY_VERSION,
        ])->save();
        $request->session()->forget(self::PASSWORD_SENT_AT);
        $request->session()->forget('admin.password_rotation_required');
        $request->session()->regenerate();

        AuditLog::log(
            'admin.password.change',
            'Kata sandi akun admin diperbarui setelah verifikasi kode email.'
        );

        return back()->with('success', __('admin.password_updated'));
    }

    /**
     * Beri tahu semua super admin bahwa ada permintaan baru.
     *
     * Notifikasi dalam panel (lonceng) selalu dibuat; email hanya pelengkap dan
     * kegagalannya tidak membatalkan permintaan yang sudah tersimpan.
     */
    private function announceNewJoinRequest(ClinicJoinRequest $joinRequest, string $clinicName): void
    {
        $typeLabel = $joinRequest->isNewClinic()
            ? __('clinics.join_type_new')
            : __('clinics.join_type_join');

        $title = 'Permintaan akses admin baru';
        $body = $joinRequest->name . ' (' . $joinRequest->email . ') · ' . $clinicName . ' · ' . $typeLabel;

        $superAdmins = User::where('role', 'super_admin')->get(['id', 'email', 'name']);

        foreach ($superAdmins as $admin) {
            try {
                Notification::create([
                    'user_id' => $admin->id,
                    'clinic_id' => $joinRequest->clinic_id,
                    'title' => $title,
                    'body' => $body,
                    'type' => 'join.request',
                    'data' => ['url' => route('admin.join-requests')],
                ]);
            } catch (\Throwable $e) {
                Log::warning('Notifikasi join request gagal dibuat', [
                    'request_id' => $joinRequest->id,
                    'admin_id' => $admin->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        foreach ($superAdmins as $admin) {
            if (! filter_var($admin->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            try {
                Mail::to($admin->email)->send(new NewClinicJoinRequestMail(
                    requesterName: $joinRequest->name,
                    requesterEmail: $joinRequest->email,
                    clinicName: $clinicName,
                    requestType: $typeLabel,
                    reviewUrl: route('admin.join-requests'),
                ));
            } catch (\Throwable $e) {
                Log::warning('Email permintaan join gagal dikirim', [
                    'request_id' => $joinRequest->id,
                    'admin_id' => $admin->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}