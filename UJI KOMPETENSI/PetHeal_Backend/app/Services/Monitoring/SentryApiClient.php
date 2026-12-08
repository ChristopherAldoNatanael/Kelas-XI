<?php

namespace App\Services\Monitoring;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien tipis untuk Sentry Web API.
 *
 * Kenapa lewat backend: Auth Token Sentry punya izin BACA seluruh event
 * organisasi. Token itu tidak boleh pernah sampai ke browser, APK, atau view.
 * Semua request dashboard melewati klien ini dengan middleware super_admin.
 *
 * Karakteristik:
 * - timeout & connect-timeout eksplisit (Sentry lambat tidak boleh menggantung
 *   halaman admin);
 * - cache singkat (config `monitoring.sentry.cache_ttl`) untuk menekan rate
 *   limit;
 * - setiap kegagalan dikembalikan sebagai SentryApiResult, bukan exception;
 * - pagination cursor Sentry (`Link` header) diteruskan ke pemanggil.
 *
 * @see https://docs.sentry.io/api/
 */
final class SentryApiClient
{
    private const USER_AGENT = 'PetHeal-SystemMonitoring/1.0';

    public function isConfigured(): bool
    {
        if (! (bool) config('monitoring.sentry.enabled', true)) {
            return false;
        }

        return $this->token() !== ''
            && $this->organization() !== ''
            && $this->project() !== '';
    }

    public function organization(): string
    {
        return trim((string) config('monitoring.sentry.organization'));
    }

    public function project(): string
    {
        return trim((string) config('monitoring.sentry.project'));
    }

    public function apiBase(): string
    {
        return rtrim((string) config('monitoring.sentry.api_base', 'https://sentry.io/api/0'), '/');
    }

    /**
     * URL halaman Sentry untuk organisasi/project ini (untuk tautan "Buka di
     * Sentry" dan "Buat Auth Token"). Diturunkan dari api_base sehingga
     * self-hosted ikut benar.
     */
    public function webUrl(string $path = ''): string
    {
        $base = preg_replace('#/api/0/?$#', '', $this->apiBase()) ?? 'https://sentry.io';
        $path = ltrim($path, '/');

        return $path === '' ? $base : $base.'/'.$path;
    }

    public function projectUrl(): string
    {
        if ($this->organization() === '' || $this->project() === '') {
            return $this->webUrl();
        }

        return $this->webUrl('organizations/'.rawurlencode($this->organization())
            .'/issues/?project='.rawurlencode($this->project()));
    }

    /**
     * GET ke Sentry API dengan cache.
     *
     * @param  array<string, mixed>  $query
     */
    public function get(string $path, array $query = [], bool $fresh = false): SentryApiResult
    {
        if (! $this->isConfigured()) {
            return SentryApiResult::notConfigured();
        }

        $path = '/'.ltrim($path, '/');
        $query = $this->normalizeQuery($query);
        $cacheKey = $this->cacheKey($path, $query);
        $ttl = (int) config('monitoring.sentry.cache_ttl', 60);

        if (! $fresh && $ttl > 0) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && array_key_exists('data', $cached)) {
                return SentryApiResult::ok(
                    (array) $cached['data'],
                    true,
                    $cached['next_cursor'] ?? null,
                    (int) ($cached['fetched_at'] ?? now()->getTimestamp()),
                    isset($cached['total']) ? (int) $cached['total'] : null,
                    $cached['prev_cursor'] ?? null
                );
            }
        }

        try {
            $queryString = $this->buildQueryString($query);
            $url = $this->apiBase().$path.($queryString !== '' ? '?'.$queryString : '');
            $response = $this->request()->get($url);
        } catch (ConnectionException $e) {
            Log::warning('Sentry API tidak dapat dihubungi.', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return SentryApiResult::failure(
                SentryApiResult::STATUS_UNREACHABLE,
                'Sentry API tidak dapat dihubungi. Periksa koneksi server atau SENTRY_API_BASE.'
            );
        }

        $result = $this->interpret($response, $path);
        if (! $result->success) {
            return $result;
        }

        if ($ttl > 0) {
            Cache::put($cacheKey, [
                'data' => $result->data,
                'next_cursor' => $result->nextCursor,
                'prev_cursor' => $result->prevCursor,
                'total' => $result->total,
                'fetched_at' => now()->getTimestamp(),
            ], $ttl);
        }

        return SentryApiResult::ok(
            $result->data(),
            false,
            $result->nextCursor,
            now()->getTimestamp(),
            $result->total,
            $result->prevCursor
        );
    }

    /**
     * Ambil beberapa halaman sekaligus (maksimum $maxPages).
     *
     * Dipakai hanya untuk menghitung ringkasan status issue ketika Sentry
     * tidak menyediakan total. Jumlah halaman dibatasi agar satu kunjungan
     * dashboard tidak menghabiskan rate limit.
     *
     * @param  array<string, mixed>  $query
     * @return array{items: array<int, array<string, mixed>>, truncated: bool, result: SentryApiResult}
     */
    public function paginate(string $path, array $query = [], int $maxPages = 5, int $maxItems = 500, bool $fresh = false): array
    {
        $items = [];
        $cursor = null;
        $firstResult = null;
        $pages = 0;
        $truncated = false;

        do {
            $pageQuery = $query;
            if ($cursor !== null) {
                $pageQuery['cursor'] = $cursor;
            }

            $result = $this->get($path, $pageQuery, $fresh);
            $firstResult ??= $result;

            if (! $result->success) {
                return ['items' => $items, 'truncated' => $truncated, 'result' => $result];
            }

            foreach ($result->data() as $row) {
                if (is_array($row)) {
                    $items[] = $row;
                }
                if (count($items) >= $maxItems) {
                    $truncated = true;
                    break 2;
                }
            }

            $cursor = $result->nextCursor;
            $pages++;
            if ($pages >= $maxPages && $cursor !== null) {
                $truncated = true;
            }
        } while ($cursor !== null && $pages < $maxPages);

        return ['items' => $items, 'truncated' => $truncated, 'result' => $firstResult];
    }

    /**
     * Hapus cache monitoring (dipakai tombol "Sinkronkan sekarang").
     */
    public function forget(string $path, array $query = []): void
    {
        Cache::forget($this->cacheKey('/'.ltrim($path, '/'), $this->normalizeQuery($query)));
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->token())
            ->withHeaders([
                'Accept' => 'application/json',
                'User-Agent' => self::USER_AGENT,
            ])
            ->timeout(max(1, (int) config('monitoring.sentry.timeout', 6)))
            ->connectTimeout(max(1, (int) config('monitoring.sentry.connect_timeout', 3)));
    }

    private function interpret(Response $response, string $path): SentryApiResult
    {
        $status = $response->status();

        if ($response->successful()) {
            $body = $response->json();

            [$nextCursor, $prevCursor] = $this->cursors($response);
            $hits = $response->header('X-Hits');

            return new SentryApiResult(
                true,
                SentryApiResult::STATUS_OK,
                is_array($body) ? $body : [],
                null,
                $status,
                null,
                false,
                $nextCursor,
                $prevCursor,
                now()->getTimestamp(),
                is_numeric($hits) ? (int) $hits : null
            );
        }

        $detail = $this->errorDetail($response);

        return match (true) {
            $status === 401 => SentryApiResult::failure(
                SentryApiResult::STATUS_UNAUTHORIZED,
                'Token Sentry ditolak (401). Periksa SENTRY_AUTH_TOKEN — token mungkin kedaluwarsa atau salah salin.',
                $status
            ),
            $status === 403 => SentryApiResult::failure(
                SentryApiResult::STATUS_FORBIDDEN,
                'Token Sentry tidak memiliki scope yang cukup (403). Butuh event:read, project:read, dan org:read.',
                $status
            ),
            $status === 404 => SentryApiResult::failure(
                SentryApiResult::STATUS_NOT_FOUND,
                'Organisasi atau project Sentry tidak ditemukan (404). Periksa SENTRY_ORG dan SENTRY_PROJECT.',
                $status
            ),
            $status === 429 => SentryApiResult::failure(
                SentryApiResult::STATUS_RATE_LIMITED,
                'Rate limit Sentry tercapai (429). Data mungkin sedikit tertunda.',
                $status,
                $this->retryAfter($response)
            ),
            $status >= 500 => SentryApiResult::failure(
                SentryApiResult::STATUS_SERVER_ERROR,
                'Sentry API sedang bermasalah (HTTP '.$status.'). Coba lagi beberapa saat.',
                $status
            ),
            default => SentryApiResult::failure(
                SentryApiResult::STATUS_SERVER_ERROR,
                'Permintaan ke Sentry gagal (HTTP '.$status.')'.($detail !== null ? ': '.$detail : '.'),
                $status
            ),
        };
    }

    private function errorDetail(Response $response): ?string
    {
        $body = $response->json();
        if (! is_array($body)) {
            return null;
        }

        foreach (['detail', 'error', 'message'] as $key) {
            if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                // Pesan dari Sentry tidak memuat data aplikasi, tetapi tetap
                // dipotong agar tidak membanjiri UI.
                return mb_substr($body[$key], 0, 180);
            }
        }

        return null;
    }

    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        return is_numeric($header) ? (int) $header : null;
    }

    /**
     * @return array{0: ?string, 1: ?string} [next, prev]
     */
    private function cursors(Response $response): array
    {
        $link = $response->header('Link');
        if (! is_string($link) || $link === '') {
            return [null, null];
        }

        $next = null;
        $prev = null;

        // Format: <url>; rel="next"; results="true"; cursor="0:0:1"
        foreach (explode(',', $link) as $part) {
            if (str_contains($part, 'results="false"')) {
                continue;
            }
            if (preg_match('/cursor="([^"]+)"/', $part, $matches) !== 1) {
                continue;
            }
            if (str_contains($part, 'rel="next"')) {
                $next = $matches[1];
            } elseif (str_contains($part, 'rel="prev"') || str_contains($part, 'rel="previous"')) {
                $prev = $matches[1];
            }
        }

        return [$next, $prev];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function normalizeQuery(array $query): array
    {
        $query = array_filter(
            $query,
            static fn ($value) => $value !== null && $value !== '' && $value !== []
        );

        ksort($query);

        return $query;
    }

    /**
     * Sentry mengharapkan parameter berulang (`field=a&field=b`), bukan
     * `field[]=a`. Karena itu query string dibangun manual, bukan oleh
     * http_build_query bawaan.
     *
     * @param  array<string, mixed>  $query
     */
    private function buildQueryString(array $query): string
    {
        $parts = [];
        foreach ($query as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $item) {
                    if ($item === null || $item === '') {
                        continue;
                    }
                    $parts[] = rawurlencode((string) $key).'='.rawurlencode((string) $item);
                }

                continue;
            }

            $parts[] = rawurlencode((string) $key).'='.rawurlencode((string) $value);
        }

        return implode('&', $parts);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function cacheKey(string $path, array $query): string
    {
        return (string) config('monitoring.sentry.cache_prefix', 'sentry-monitoring')
            .':'.sha1($this->organization().'|'.$this->project().'|'.$path.'|'.json_encode($query));
    }

    private function token(): string
    {
        return trim((string) config('monitoring.sentry.auth_token'));
    }
}
