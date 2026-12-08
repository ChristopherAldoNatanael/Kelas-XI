<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\TurnstileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pemeriksaan keamanan instalasi (audit D1, D2, D3).
 *
 * Dijalankan sebelum demo/presentasi atau setelah deploy:
 *   php artisan petheal:security-check
 *
 * Keluar dengan kode 1 bila ada temuan FATAL, sehingga bisa dipakai di CI.
 */
class SecurityCheck extends Command
{
    protected $signature = 'petheal:security-check';

    protected $description = 'Periksa konfigurasi keamanan: debug mode, akun demo, masa token, CORS, 2FA';

    public function handle(): int
    {
        $fatal = 0;
        $warn = 0;

        $this->newLine();
        $this->line('  <options=bold>PetHeal · Pemeriksaan Keamanan</>');
        $this->line('  '.str_repeat('─', 62));

        // 1. Debug mode (D2)
        if (config('app.debug')) {
            $this->line('  <fg=red;options=bold>FATAL</>  APP_DEBUG masih aktif');
            $this->line('         Stack trace dan potongan query bisa terlihat pengguna.');
            $fatal++;
        } else {
            $this->ok('APP_DEBUG nonaktif');
        }

        // 2. APP_KEY
        if (blank(config('app.key'))) {
            $this->line('  <fg=red;options=bold>FATAL</>  APP_KEY kosong');
            $fatal++;
        } else {
            $this->ok('APP_KEY terpasang');
        }

        // 3. Akun demo (D1)
        $demo = User::whereIn('email', ['admin@petheal.com', 'demo@petheal.com'])->first();
        if ($demo) {
            $this->line('  <fg=red;options=bold>FATAL</>  Akun demo masih ada: '.$demo->email);
            $this->line('         Nonaktifkan atau ganti sandinya sebelum dipakai publik.');
            $fatal++;
        } else {
            $this->ok('Tidak ada akun demo bawaan');
        }

        // 4. Masa berlaku token (B2)
        $minutes = (int) config('sanctum.expiration');
        if ($minutes === 0) {
            $this->line('  <fg=yellow;options=bold>WARN </>  Token Sanctum tanpa kedaluwarsa');
            $warn++;
        } elseif ($minutes > 10080) {
            $this->line(sprintf('  <fg=yellow;options=bold>WARN </>  Token berlaku %d hari (disarankan ≤ 7 hari)', $minutes / 1440));
            $warn++;
        } else {
            $this->ok(sprintf('Masa token %d hari', max(1, (int) round($minutes / 1440))));
        }

        // 5. CORS (C2)
        $origins = config('cors.allowed_origins', []);
        if (in_array('*', $origins, true)) {
            $this->line('  <fg=yellow;options=bold>WARN </>  CORS masih wildcard (*)');
            $warn++;
        } else {
            $this->ok('CORS dibatasi ('.(count($origins) ?: 'tanpa origin browser').')');
        }

        // 6. Verifikasi manusia (A1)
        $humanVerification = (bool) config('security.human_verification_enabled', true);
        $turnstile = app(TurnstileService::class);
        $siteKey = trim((string) config('services.turnstile.site_key'));
        $secret = trim((string) config('services.turnstile.secret'));
        $usingTestKeys = $siteKey !== '' && (bool) preg_match('/^[123]x0{10,}/i', $siteKey)
            || $secret !== '' && (bool) preg_match('/^[123]x0{10,}/i', $secret);

        if (! $humanVerification) {
            if (app()->environment(['testing', 'local'])) {
                $this->line('  <fg=gray>INFO </>  Verifikasi manusia dimatikan (environment '.app()->environment().')');
            } else {
                $this->line('  <fg=red;options=bold>FATAL</>  HUMAN_VERIFICATION_ENABLED=false di environment '.app()->environment());
                $this->line('         Pendaftaran dan login bisa dibanjiri bot. Set true lalu jalankan config:clear.');
                $fatal++;
            }
        } elseif ($turnstile->enabled()) {
            $fallback = (bool) config('services.turnstile.allow_native_fallback', true);
            $this->ok('Verifikasi manusia: Cloudflare Turnstile'.($fallback ? ' (fallback mandiri aktif)' : ''));
        } elseif ($usingTestKeys) {
            $this->line('  <fg=yellow;options=bold>WARN </>  Kunci uji Turnstile terpasang; diganti captcha mandiri');
            $this->line('         Isi kunci produksi dari dashboard Cloudflare agar tidak ada spanduk "hanya untuk pengujian".');
            $warn++;
        } else {
            $this->line('  <fg=gray>INFO </>  Verifikasi manusia: captcha mandiri (Turnstile belum dikonfigurasi)');
        }

        // 7. Adopsi 2FA admin (A7)
        $admins = User::whereIn('role', ['super_admin', 'clinic_admin', 'admin'])->count();
        $withTwoFactor = User::whereIn('role', ['super_admin', 'clinic_admin', 'admin'])
            ->whereNotNull('two_factor_confirmed_at')
            ->count();

        if ($admins > 0 && $withTwoFactor < $admins) {
            $this->line(sprintf('  <fg=yellow;options=bold>WARN </>  %d dari %d akun admin belum mengaktifkan 2FA', $admins - $withTwoFactor, $admins));
            $warn++;
        } else {
            $this->ok('Semua akun admin memakai 2FA');
        }

        // 7. Sandi yang belum memenuhi kebijakan baru (A8)
        $outdated = User::where('password_policy_version', '<', StrongPassword::POLICY_VERSION)->count();
        if ($outdated > 0) {
            $this->line(sprintf('  <fg=yellow;options=bold>INFO </>  %d akun belum mengganti sandi ke kebijakan baru', $outdated));
        } else {
            $this->ok('Semua akun memakai kebijakan sandi terbaru');
        }

        // 8. Percobaan login gagal terakhir (B5) — bukti logging berjalan.
        $failed = DB::table('audit_logs')->where('action', 'auth.login_failed')->where('created_at', '>=', now()->subDay())->count();
        $this->line(sprintf('  <fg=gray>INFO </>  %d percobaan login gagal tercatat dalam 24 jam', $failed));

        $this->line('  '.str_repeat('─', 62));

        if ($fatal > 0) {
            $this->line("  <fg=red;options=bold>HASIL: {$fatal} fatal, {$warn} peringatan</>");
            $this->newLine();

            return self::FAILURE;
        }

        $this->line("  <fg=green;options=bold>HASIL: tidak ada temuan fatal, {$warn} peringatan</>");
        $this->newLine();

        return self::SUCCESS;
    }

    private function ok(string $message): void
    {
        $this->line('  <fg=green;options=bold>OK   </>  '.$message);
    }
}
