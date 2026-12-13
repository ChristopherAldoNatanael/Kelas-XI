<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifikasi Cloudflare Turnstile (audit A1).
 *
 * Alur: klien (web/Android) menyelesaikan widget Turnstile → mendapat token
 * berumur pendek → token dikirim ke server → server memanggil `siteverify`.
 *
 * Keputusan penting:
 * - Token TIDAK dipercaya dari klien; selalu diverifikasi ke Cloudflare.
 * - `remoteip` dikirim bila tersedia agar token tidak bisa dipindah perangkat.
 * - Bila konfigurasi kosong → layanan dianggap nonaktif (dipakai captcha
 *   mandiri), bukan error.
 * - Bila Cloudflare tidak bisa dihubungi → hasil `unavailable`; pemanggil
 *   boleh memakai captcha mandiri sebagai fallback (lihat config).
 */
class TurnstileService
{
    public const REASON_DISABLED = 'disabled';

    public const REASON_MISSING = 'missing_token';

    public const REASON_INVALID = 'invalid_token';

    public const REASON_UNAVAILABLE = 'unavailable';

    /**
     * Token sudah pernah diverifikasi. Turnstile sendiri mengembalikan
     * `timeout-or-duplicate`, tetapi cache lokal membuat percobaan replay
     * ditolak tanpa memanggil Cloudflare lagi.
     */
    public const REASON_REPLAYED = 'replayed_token';

    /** Token diterbitkan untuk aksi/hostname lain (widget dipakai ulang). */
    public const REASON_ACTION_MISMATCH = 'action_mismatch';

    public const REASON_HOSTNAME_MISMATCH = 'hostname_mismatch';

    public function enabled(): bool
    {
        $siteKey = (string) config('services.turnstile.site_key');
        $secret = (string) config('services.turnstile.secret');

        if ($siteKey === '' || $secret === '') {
            return false;
        }

        // Kunci uji Cloudflare tidak memverifikasi apa pun DAN memunculkan
        // spanduk "hanya untuk pengujian" di widget. Tolak secara default agar
        // tidak pernah tampil ke pengguna akhir; hanya boleh bila admin sadar
        // mengaktifkannya untuk demo lokal.
        if ($this->looksLikeTestKey($siteKey) || $this->looksLikeTestKey($secret)) {
            if (! config('services.turnstile.allow_test_keys', false)) {
                Log::warning('Turnstile: kunci uji terpasang, verifikasi dialihkan ke captcha mandiri.', [
                    'env' => config('app.env'),
                ]);

                return false;
            }
        }

        return true;
    }

    /**
     * Kunci uji resmi Cloudflare selalu diawali 1x, 2x, atau 3x diikuti nol.
     * Contoh: 1x00000000000000000000AA, 2x0000000000000000000000000000000AA.
     */
    private function looksLikeTestKey(string $key): bool
    {
        return (bool) preg_match('/^[123]x0{10,}/i', trim($key));
    }

    /** Cache singkat saat Cloudflare tidak dapat dihubungi. */
    private const UNAVAILABLE_CACHE_KEY = 'turnstile:unavailable';

    private const UNAVAILABLE_CACHE_SECONDS = 60;

    public function siteKey(): ?string
    {
        return $this->enabled() ? (string) config('services.turnstile.site_key') : null;
    }

    /**
     * Verifikasi token ke Cloudflare siteverify.
     *
     * @param  array<int, string>  $allowedActions  aksi widget yang sah untuk aksi ini
     * @param  array<int, string>  $allowedHostnames  hostname yang sah (kosong = tidak diperiksa)
     * @return array{ok:bool,reason:?string}
     */
    public function verify(
        ?string $token,
        ?string $ip = null,
        array $allowedActions = [],
        array $allowedHostnames = []
    ): array {
        if (! $this->enabled()) {
            return ['ok' => false, 'reason' => self::REASON_DISABLED];
        }

        $token = trim((string) $token);

        if ($token === '' || strlen($token) > 2048) {
            return ['ok' => false, 'reason' => self::REASON_MISSING];
        }

        // Token Turnstile hanya boleh dipakai sekali. Cache 5 menit (umur token
        // Cloudflare) menolak token yang diputar ulang dari tab lama atau
        // permintaan yang di-replay, tanpa membebani siteverify.
        $replayKey = 'turnstile:used:'.hash('sha256', $token);

        if (Cache::has($replayKey)) {
            Log::info('Turnstile menolak token yang sudah dipakai', ['reason' => 'replay']);

            return ['ok' => false, 'reason' => self::REASON_REPLAYED];
        }

        // Cloudflare baru saja tidak dapat dihubungi: jangan menunggu timeout
        // lagi pada setiap percobaan. Langsung kembalikan UNAVAILABLE supaya
        // pemanggil memakai captcha mandiri (jeda maksimum hanya sekali).
        if (Cache::get(self::UNAVAILABLE_CACHE_KEY) === true) {
            return ['ok' => false, 'reason' => self::REASON_UNAVAILABLE];
        }

        $payload = [
            'secret' => (string) config('services.turnstile.secret'),
            'response' => $token,
        ];

        if ($ip !== null && $ip !== '') {
            $payload['remoteip'] = $ip;
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('services.turnstile.timeout', 2))
                ->post((string) config('services.turnstile.verify_url'), $payload);
        } catch (\Throwable $e) {
            // Jaringan/hosting bermasalah — jangan sampai semua pengguna
            // kehilangan akses. Pemanggil yang memutuskan fallback.
            Cache::put(self::UNAVAILABLE_CACHE_KEY, true, self::UNAVAILABLE_CACHE_SECONDS);
            Log::warning('Turnstile tidak dapat dihubungi: '.$e->getMessage());

            return ['ok' => false, 'reason' => self::REASON_UNAVAILABLE];
        }

        if (! $response->successful()) {
            Cache::put(self::UNAVAILABLE_CACHE_KEY, true, self::UNAVAILABLE_CACHE_SECONDS);
            Log::warning('Turnstile membalas HTTP '.$response->status());

            return ['ok' => false, 'reason' => self::REASON_UNAVAILABLE];
        }

        $body = $response->json();

        if (($body['success'] ?? false) === true) {
            Cache::forget(self::UNAVAILABLE_CACHE_KEY);

            // Aksi & hostname hanya diperiksa bila Cloudflare mengembalikannya.
            // Token tanpa field itu (mis. respons versi lama) tetap diterima
            // supaya tidak ada pengguna yang terkunci, tetapi token yang JELAS
            // diterbitkan untuk form lain ditolak.
            $action = isset($body['action']) ? (string) $body['action'] : '';
            $normalisedActions = array_values(array_filter(array_map('strval', $allowedActions), fn ($a) => $a !== ''));

            if ($action !== '' && $normalisedActions !== [] && ! in_array($action, $normalisedActions, true)) {
                Log::warning('Turnstile: aksi token tidak cocok', ['action' => $action]);

                return ['ok' => false, 'reason' => self::REASON_ACTION_MISMATCH];
            }

            $hostname = isset($body['hostname']) ? (string) $body['hostname'] : '';
            $normalisedHosts = array_values(array_filter(array_map('strval', $allowedHostnames), fn ($h) => $h !== ''));

            if ($hostname !== '' && $normalisedHosts !== [] && ! in_array($hostname, $normalisedHosts, true)) {
                Log::warning('Turnstile: hostname token tidak cocok', ['hostname' => $hostname]);

                return ['ok' => false, 'reason' => self::REASON_HOSTNAME_MISMATCH];
            }

            // Tandai terpakai SETELAH Cloudflare menyetujui, agar kegagalan
            // jaringan tidak membuang token yang masih sah.
            Cache::put($replayKey, true, 300);

            return ['ok' => true, 'reason' => null];
        }

        // Kode error Cloudflare dicatat untuk investigasi (mis. timeout-or-duplicate
        // berarti token sudah dipakai — tanda percobaan replay).
        $codes = $body['error-codes'] ?? [];
        Log::info('Turnstile menolak token', ['codes' => $codes]);

        if (in_array('internal-error', $codes, true)) {
            Cache::put(self::UNAVAILABLE_CACHE_KEY, true, self::UNAVAILABLE_CACHE_SECONDS);

            return ['ok' => false, 'reason' => self::REASON_UNAVAILABLE];
        }

        return ['ok' => false, 'reason' => self::REASON_INVALID];
    }
}
