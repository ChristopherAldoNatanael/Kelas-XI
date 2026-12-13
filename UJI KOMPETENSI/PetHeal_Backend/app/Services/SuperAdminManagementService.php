<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan akun `super_admin` dari panel web.
 *
 * Sebelumnya akun super admin hanya bisa dibuat lewat seeder/CLI. Modul ini
 * memindahkannya ke web dengan tiga prinsip:
 *
 *  1. **Tidak ada kata sandi yang dipilih manusia.** Sandi awal selalu dibuat
 *     server secara acak, ditampilkan sekali kepada pelaku, dan wajib diganti
 *     saat login pertama (`password_policy_version = 0`). Tidak ada sandi yang
 *     masuk ke request body, log, atau pesan validasi.
 *  2. **Setiap aksi butuh langkah tambahan yang masih segar.** Halaman ini
 *     terkunci lagi setiap `superadmin.reauth_ttl_minutes`, dan membukanya
 *     butuh sandi *dan* kode TOTP akun yang sedang dipakai.
 *  3. **Selalu tersisa satu akun yang bisa dipakai.** Menonaktifkan akun
 *     terakhir, atau menonaktifkan diri sendiri, ditolak di dalam transaksi
 *     dengan `lockForUpdate()` sehingga dua admin tidak bisa saling
 *     menonaktifkan pada saat yang sama.
 *
 * Semua aksi (berhasil maupun ditolak) ditulis ke `audit_logs` dan ke kanal
 * log `security`. Kata sandi, secret TOTP, dan token sesi tidak pernah ikut
 * dicatat.
 */
class SuperAdminManagementService
{
    /** Penanda sesi "langkah tambahan" sudah diverifikasi. */
    public const SESSION_KEY = 'superadmin.management';

    public function __construct(private readonly TotpService $totp) {}

    // ---------------------------------------------------------------------
    // Langkah tambahan (step-up authentication)
    // ---------------------------------------------------------------------

    /**
     * Data sesi langkah tambahan bila masih berlaku untuk pengguna ini.
     *
     * Fingerprint mengikat sesi ke akun + user agent + APP_KEY, sehingga sesi
     * yang dicuri dari peramban lain tidak langsung bisa dipakai.
     *
     * @return array{user_id:int,at:int,fingerprint:string}|null
     */
    public function unlocked(Request $request): ?array
    {
        $user = $request->user();
        $data = $request->session()->get(self::SESSION_KEY);

        if (! $user || ! is_array($data)) {
            return null;
        }

        if ((int) ($data['user_id'] ?? 0) !== (int) $user->id) {
            return null;
        }

        if (! hash_equals($this->fingerprint($request, $user), (string) ($data['fingerprint'] ?? ''))) {
            return null;
        }

        if ((int) ($data['at'] ?? 0) < now()->subSeconds($this->ttlSeconds())->timestamp) {
            return null;
        }

        return [
            'user_id' => (int) $data['user_id'],
            'at' => (int) $data['at'],
            'fingerprint' => (string) $data['fingerprint'],
        ];
    }

    public function isUnlocked(Request $request): bool
    {
        return $this->unlocked($request) !== null;
    }

    public function secondsLeft(Request $request): int
    {
        $data = $this->unlocked($request);

        if (! $data) {
            return 0;
        }

        return max(0, ($data['at'] + $this->ttlSeconds()) - now()->timestamp);
    }

    public function markUnlocked(Request $request, User $user): void
    {
        // ID sesi baru setiap kali kunci dibuka: token sesi sebelum verifikasi
        // tidak bisa dipakai ulang (session fixation).
        $request->session()->regenerate();

        $request->session()->put(self::SESSION_KEY, $this->sessionPayload($request, $user));
    }

    /**
     * Isi sesi yang menandai langkah tambahan sudah sah.
     *
     * Publik karena dipakai juga oleh pengujian untuk meniru sesi yang sudah
     * dibuka; perhitungan fingerprint tetap privat.
     *
     * @return array{user_id:int,at:int,fingerprint:string}
     */
    public function sessionPayload(Request $request, User $user): array
    {
        return [
            'user_id' => (int) $user->id,
            'at' => now()->timestamp,
            'fingerprint' => $this->fingerprint($request, $user),
        ];
    }

    public function lock(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * Verifikasi sandi + kode TOTP untuk membuka halaman.
     *
     * @return array{ok:bool, reason:?string}
     */
    public function verifyStepUp(User $user, string $password, string $code): array
    {
        if ($user->disabled_at !== null) {
            return ['ok' => false, 'reason' => 'disabled'];
        }

        if ($user->role !== 'super_admin') {
            return ['ok' => false, 'reason' => 'role'];
        }

        // Verifikasi sandi selalu dijalankan walau akun belum punya 2FA, supaya
        // waktu respons tidak membocorkan status 2FA akun tersebut.
        $passwordOk = Hash::check($password, (string) $user->password);

        if (! $passwordOk) {
            return ['ok' => false, 'reason' => 'password'];
        }

        if ($user->two_factor_confirmed_at === null || ! $user->two_factor_secret) {
            return ['ok' => false, 'reason' => 'no_2fa'];
        }

        if ($code === '' || ! preg_match('/^\d{6}$/', $code)) {
            return ['ok' => false, 'reason' => 'totp'];
        }

        if (! $this->totp->verify((string) $user->two_factor_secret, $code)) {
            return ['ok' => false, 'reason' => 'totp'];
        }

        return ['ok' => true, 'reason' => null];
    }

    // ---------------------------------------------------------------------
    // Aksi pengelolaan
    // ---------------------------------------------------------------------

    /**
     * Buat akun super admin baru.
     *
     * Sandi dibuat server (acak, kuat) dan dikembalikan SEKALI ke pemanggil
     * untuk ditampilkan; tidak pernah disimpan dalam bentuk terbaca.
     *
     * @param  array{name:string,email:string,phone:?string}  $data
     * @return array{user:User,password:string}
     */
    public function create(User $actor, array $data): array
    {
        $this->assertActor($actor);

        $password = $this->generatePassword();

        $user = DB::transaction(function () use ($actor, $data, $password) {
            // Kunci baris super admin yang ada supaya dua permintaan paralel
            // tidak sama-sama lolos batas jumlah akun.
            $existing = User::query()
                ->where('role', 'super_admin')
                ->lockForUpdate()
                ->get();

            if ($existing->count() >= $this->maxAccounts()) {
                throw ValidationException::withMessages([
                    'email' => __('admin.super_admins.validation.max_accounts', ['max' => $this->maxAccounts()]),
                ]);
            }

            if ($existing->contains(fn (User $row) => strcasecmp((string) $row->email, $data['email']) === 0)) {
                throw ValidationException::withMessages([
                    'email' => __('admin.super_admins.validation.email_taken'),
                ]);
            }

            $user = User::forceCreate([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($password),
                'role' => 'super_admin',
                'clinic_id' => null,
                'firebase_uid' => null,
                'email_verified_at' => now(),
                // 0 = wajib ganti sandi pada login pertama (lihat
                // AdminTwoFactorController::afterLogin()).
                'password_policy_version' => 0,
                // 2FA belum ada: login pertama masuk ke halaman setup QR.
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
            ]);

            $this->audit(
                actor: $actor,
                action: 'super_admin.account.create',
                result: 'allowed',
                description: 'Membuat akun super admin baru (2FA wajib saat login pertama).',
                target: $user,
                metadata: ['email' => $user->email],
            );

            return $user;
        });

        Log::channel('security')->warning('super_admin.account.create', [
            'actor_id' => $actor->id,
            'target_id' => $user->id,
            'target_email' => $user->email,
            'ip' => request()->ip(),
        ]);

        return ['user' => $user, 'password' => $password];
    }

    /**
     * Reset kata sandi super admin lain menjadi sandi acak baru.
     *
     * Tidak boleh untuk akun sendiri: sandi sendiri diganti lewat
     * Pengaturan → Keamanan yang memakai kode OTP ke email.
     *
     * @return string sandi baru (ditampilkan sekali)
     */
    public function resetPassword(User $actor, User $target): string
    {
        $this->assertOtherTarget($actor, $target);

        $password = $this->generatePassword();

        DB::transaction(function () use ($actor, $target, $password) {
            $target->forceFill([
                'password' => Hash::make($password),
                'password_policy_version' => 0,
                'remember_token' => Str::random(60),
            ])->save();

            $revoked = $this->revokeSessions($target);

            $this->audit(
                actor: $actor,
                action: 'super_admin.account.password_reset',
                result: 'allowed',
                description: 'Menyetel ulang kata sandi super admin. Sesi lama dikeluarkan.',
                target: $target,
                metadata: ['sessions_revoked' => $revoked],
            );
        });

        Log::channel('security')->warning('super_admin.account.password_reset', [
            'actor_id' => $actor->id,
            'target_id' => $target->id,
            'target_email' => $target->email,
            'ip' => request()->ip(),
        ]);

        return $password;
    }

    /**
     * Hapus ikatan 2FA super admin lain (mis. ponsel hilang).
     *
     * Akun kembali ke halaman setup QR pada login berikutnya. Sesi aktif target
     * dikeluarkan supaya perangkat yang mungkin masih memegang sesi lama tidak
     * tetap punya akses.
     */
    public function resetTwoFactor(User $actor, User $target): void
    {
        $this->assertOtherTarget($actor, $target);

        DB::transaction(function () use ($actor, $target) {
            $target->forceFill([
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'remember_token' => Str::random(60),
            ])->save();

            $revoked = $this->revokeSessions($target);

            $this->audit(
                actor: $actor,
                action: 'super_admin.account.2fa_reset',
                result: 'allowed',
                description: 'Menyetel ulang 2FA super admin. Wajib daftar ulang authenticator saat login.',
                target: $target,
                metadata: ['sessions_revoked' => $revoked],
            );
        });

        Log::channel('security')->warning('super_admin.account.2fa_reset', [
            'actor_id' => $actor->id,
            'target_id' => $target->id,
            'ip' => request()->ip(),
        ]);
    }

    /**
     * Nonaktifkan / aktifkan akun super admin.
     *
     * Aturan yang ditegakkan di dalam transaksi:
     *  - tidak bisa menonaktifkan akun sendiri,
     *  - selalu tersisa minimal satu super admin aktif,
     *  - sesi + remember-me target dicabut saat dinonaktifkan.
     */
    public function toggleDisabled(User $actor, User $target): bool
    {
        $this->assertOtherTarget($actor, $target);

        return DB::transaction(function () use ($actor, $target) {
            $locked = User::query()
                ->where('role', 'super_admin')
                ->lockForUpdate()
                ->get();

            /** @var User|null $fresh */
            $fresh = $locked->firstWhere('id', $target->id);

            if (! $fresh) {
                abort(404);
            }

            $disable = $fresh->disabled_at === null;

            if ($disable) {
                $activeOthers = $locked
                    ->where('disabled_at', null)
                    ->where('id', '<>', $fresh->id);

                if ($activeOthers->isEmpty()) {
                    throw ValidationException::withMessages([
                        'target' => __('admin.super_admins.validation.last_active'),
                    ]);
                }
            }

            $fresh->forceFill([
                'disabled_at' => $disable ? now() : null,
                'remember_token' => $disable ? Str::random(60) : $fresh->remember_token,
            ])->save();

            $revoked = $disable ? $this->revokeSessions($fresh) : 0;

            $this->audit(
                actor: $actor,
                action: $disable ? 'super_admin.account.disabled' : 'super_admin.account.enabled',
                result: 'allowed',
                description: $disable
                    ? 'Menonaktifkan akun super admin dan mengeluarkan sesinya.'
                    : 'Mengaktifkan kembali akun super admin.',
                target: $fresh,
                metadata: ['sessions_revoked' => $revoked],
            );

            Log::channel('security')->warning(
                $disable ? 'super_admin.account.disabled' : 'super_admin.account.enabled',
                [
                    'actor_id' => $actor->id,
                    'target_id' => $fresh->id,
                    'ip' => request()->ip(),
                ]
            );

            return $disable;
        });
    }

    /**
     * Catat percobaan yang ditolak (sandi/TOTP salah, IP di luar daftar, dsb).
     *
     * Dipakai middleware dan controller supaya setiap penolakan meninggalkan
     * jejak yang bisa ditelusuri, bukan hanya respons 403 tanpa bukti.
     */
    public function logDenied(?User $actor, string $action, string $reason, array $metadata = []): void
    {
        $this->audit(
            actor: $actor,
            action: $action,
            result: 'denied',
            description: 'Akses pengelolaan super admin ditolak: '.$reason,
            target: null,
            metadata: $metadata,
        );

        Log::channel('security')->warning($action, [
            'actor_id' => $actor?->id,
            'reason' => $reason,
            'ip' => request()->ip(),
        ]);
    }

    /** Catat pembukaan kunci halaman yang berhasil. */
    public function logUnlocked(User $actor): void
    {
        $this->audit(
            actor: $actor,
            action: 'super_admin.management.unlocked',
            result: 'allowed',
            description: 'Membuka halaman pengelolaan super admin dengan sandi + TOTP.',
            target: null,
            metadata: ['ttl_minutes' => (int) config('superadmin.reauth_ttl_minutes', 15)],
        );
    }

    /** Catat penutupan kunci secara manual. */
    public function logLocked(User $actor): void
    {
        $this->audit(
            actor: $actor,
            action: 'super_admin.management.locked',
            result: 'allowed',
            description: 'Mengunci kembali halaman pengelolaan super admin.',
            target: null,
        );
    }

    // ---------------------------------------------------------------------
    // Data tampilan
    // ---------------------------------------------------------------------

    /**
     * @return array{total:int,active:int,needs_2fa:int,disabled:int}
     */
    public function statistics(): array
    {
        $rows = User::query()->where('role', 'super_admin')->get([
            'id', 'disabled_at', 'two_factor_confirmed_at',
        ]);

        return [
            'total' => $rows->count(),
            'active' => $rows->where('disabled_at', null)->count(),
            'needs_2fa' => $rows->where('two_factor_confirmed_at', null)->count(),
            'disabled' => $rows->whereNotNull('disabled_at')->count(),
        ];
    }

    // ---------------------------------------------------------------------
    // Internal
    // ---------------------------------------------------------------------

    private function assertActor(User $actor): void
    {
        abort_unless(
            $actor->role === 'super_admin'
            && $actor->disabled_at === null
            && $actor->two_factor_confirmed_at !== null,
            403,
            'Akun ini tidak berwenang mengelola super admin.'
        );
    }

    private function assertOtherTarget(User $actor, User $target): void
    {
        $this->assertActor($actor);

        abort_unless($target->role === 'super_admin', 404);

        if ((int) $target->id === (int) $actor->id) {
            throw ValidationException::withMessages([
                'target' => __('admin.super_admins.validation.self_action'),
            ]);
        }
    }

    /**
     * Cabut semua sesi aktif milik satu akun (driver database).
     *
     * Driver lain (file/redis) tidak menyimpan `user_id` per sesi; dalam kondisi
     * itu `remember_token` yang dirotasi tetap mematikan cookie "ingat saya",
     * dan sesi lama berakhir sendiri saat TTL habis.
     */
    private function revokeSessions(User $target): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return (int) DB::table(config('session.table', 'sessions'))
            ->where('user_id', $target->id)
            ->delete();
    }

    /**
     * Sandi acak 24 karakter yang pasti lolos StrongPassword.
     *
     * Karakter ambigu (0/O, 1/l/I) dihindari agar tidak salah ketik saat sandi
     * dibacakan/ditempel ke akun baru.
     */
    private function generatePassword(): string
    {
        $length = max(16, (int) config('superadmin.min_password_length', 20));
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%^&*()-_=+[]{}?';

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        $pool = $upper.$lower.$digits.$symbols;

        while (count($chars) < $length) {
            $chars[] = $pool[random_int(0, strlen($pool) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    private function ttlSeconds(): int
    {
        return max(1, (int) config('superadmin.reauth_ttl_minutes', 15)) * 60;
    }

    private function maxAccounts(): int
    {
        return max(1, (int) config('superadmin.max_accounts', 10));
    }

    private function fingerprint(Request $request, User $user): string
    {
        return hash('sha256', implode('|', [
            (string) $user->id,
            (string) ($request->userAgent() ?? ''),
            (string) config('app.key'),
        ]));
    }

    private function audit(
        ?User $actor,
        string $action,
        string $result,
        string $description,
        ?User $target = null,
        array $metadata = [],
    ): void {
        AuditLog::create([
            'user_id' => $actor?->id,
            'clinic_id' => null,
            'action' => mb_substr($action, 0, 255),
            'model_type' => $target ? User::class : null,
            'model_id' => $target?->getKey(),
            'description' => mb_substr($description, 0, 255),
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            'result' => in_array($result, ['allowed', 'denied', 'failed'], true) ? $result : 'failed',
            'reason' => $result === 'denied' ? mb_substr($description, 0, 120) : null,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }
}
