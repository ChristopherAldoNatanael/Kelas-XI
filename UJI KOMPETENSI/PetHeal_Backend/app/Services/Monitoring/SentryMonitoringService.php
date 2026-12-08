<?php

namespace App\Services\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sentry\State\Scope;
use Throwable;

/**
 * Sumber data tunggal untuk halaman Super Admin → System Monitoring.
 *
 * Semua angka berasal dari Sentry Web API (atau kondisi runtime aplikasi untuk
 * System Health). Tidak ada nilai contoh/dummy: bila Sentry belum
 * dikonfigurasi atau API gagal, metode mengembalikan `available = false`
 * beserta pesan yang bisa ditampilkan sebagai empty/error state.
 */
final class SentryMonitoringService
{
    /** Batas aman jumlah environment yang dihitung serentak. */
    private const MAX_ENVIRONMENT_BREAKDOWN = 4;

    public function __construct(private readonly SentryApiClient $api) {}

    public function client(): SentryApiClient
    {
        return $this->api;
    }

    public function isConfigured(): bool
    {
        return $this->api->isConfigured();
    }

    /**
     * Daftar environment yang boleh dipilih. Bila konfigurasi kosong, pakai
     * environment default agar UI tetap punya satu nilai valid.
     *
     * @return array<int, string>
     */
    public function environments(): array
    {
        $environments = (array) config('monitoring.sentry.environments', []);
        $environments = array_values(array_filter(array_map(
            static fn ($value) => trim((string) $value),
            $environments
        )));

        if ($environments === []) {
            $environments = [(string) config('monitoring.sentry.default_environment', 'production')];
        }

        return array_values(array_unique($environments));
    }

    public function resolveEnvironment(?string $environment): string
    {
        $environment = trim((string) $environment);
        $environments = $this->environments();

        if ($environment !== '' && in_array($environment, $environments, true)) {
            return $environment;
        }

        return $environments[0] ?? (string) config('monitoring.sentry.default_environment', 'production');
    }

    public function periods(): array
    {
        $periods = (array) config('monitoring.sentry.stats_periods', ['24h', '7d', '14d', '30d']);
        $periods = array_values(array_filter(array_map('strval', $periods)));

        return $periods !== [] ? $periods : ['24h'];
    }

    public function resolvePeriod(?string $period): string
    {
        $period = trim((string) $period);
        $periods = $this->periods();

        return in_array($period, $periods, true) ? $period : ($periods[0] ?? '24h');
    }

    /* ---------------------------------------------------------------------
     | Overview
     | ------------------------------------------------------------------ */

    /**
     * Ringkasan untuk halaman Overview.
     *
     * @return array<string, mixed>
     */
    public function overview(string $environment, string $period, bool $fresh = false): array
    {
        $trend = $this->eventTrend($environment, $period, $fresh);
        $scan = $this->issueScan($environment, $period, $fresh);
        $recent = $this->issuesPage(
            environment: $environment,
            query: 'is:unresolved',
            sort: 'date',
            period: $period,
            perPage: 5,
            cursor: null,
            fresh: $fresh
        );

        // Breakdown hanya berguna (dan hanya akurat) bila stats_v2 tersedia;
        // jangan menambah request gagal saat plan/scope tidak mendukungnya.
        $environmentBreakdown = ($trend['source'] === 'stats_v2' && count($this->environments()) > 1)
            ? $this->environmentBreakdown($period, $fresh)
            : [];

        $apiResult = $scan['result'] ?? $trend['result'] ?? null;

        return [
            'environment' => $environment,
            'period' => $period,
            'trend' => $trend,
            'issues' => $scan,
            'recent' => $recent,
            'environments' => $environmentBreakdown,
            'health' => $this->healthSummary($trend, $scan),
            'api' => $this->apiState($apiResult),
            'fetched_at' => $apiResult?->fetchedAt,
            'from_cache' => (bool) ($apiResult?->fromCache ?? false),
        ];
    }

    /**
     * Deret waktu event error.
     *
     * Sumber utama: Organization Stats V2 (kategori `error`, outcome
     * `accepted`). Bila endpoint tidak tersedia untuk plan/scopes yang
     * terpasang, dipakai endpoint statistik project (`stat=received`) yang
     * lebih lama tetapi stabil. Perbedaannya ditandai lewat `source` agar UI
     * memberi label yang jujur ("Error events" vs "Events received").
     *
     * @return array<string, mixed>
     */
    public function eventTrend(string $environment, string $period, bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return [
                'available' => false,
                'points' => [],
                'total' => 0,
                'previous_total' => null,
                'delta_percent' => null,
                'source' => null,
                'result' => SentryApiResult::notConfigured(),
            ];
        }

        $interval = $this->intervalFor($period);
        $result = $this->api->get('/organizations/'.rawurlencode($this->api->organization()).'/stats_v2/', [
            'field' => ['sum(quantity)'],
            'category' => 'error',
            'outcome' => 'accepted',
            'project' => [$this->api->project()],
            'environment' => [$environment],
            'statsPeriod' => $period,
            'interval' => $interval,
            'groupBy' => ['project'],
        ], $fresh);

        if ($result->success) {
            $points = $this->normalizeStatsV2($result->data());
            if ($points !== []) {
                $total = array_sum(array_column($points, 'value'));
                $previousTotal = $this->previousWindowTotal($environment, $period, $fresh);

                return [
                    'available' => true,
                    'points' => $points,
                    'total' => $total,
                    'previous_total' => $previousTotal,
                    'delta_percent' => $this->deltaPercent($total, $previousTotal),
                    'source' => 'stats_v2',
                    'result' => $result,
                ];
            }
        }

        // Fallback: statistik project (semua event yang diterima).
        $fallback = $this->api->get($this->projectPath('/stats/'), [
            'stat' => 'received',
            'resolution' => $this->resolutionSeconds($period),
            'statsPeriod' => $period,
        ], $fresh);

        if ($fallback->success) {
            $points = $this->normalizeProjectStats($fallback->data());
            $total = array_sum(array_column($points, 'value'));

            return [
                'available' => $points !== [],
                'points' => $points,
                'total' => $total,
                'previous_total' => null,
                'delta_percent' => null,
                'source' => 'project_stats',
                'result' => $fallback,
                // Alasan fallback dipakai; ditampilkan sebagai catatan kecil.
                'note' => 'Statistik error per kategori tidak tersedia untuk konfigurasi ini; grafik memakai jumlah event diterima.',
            ];
        }

        return [
            'available' => false,
            'points' => [],
            'total' => 0,
            'previous_total' => null,
            'delta_percent' => null,
            'source' => null,
            'result' => $fallback,
        ];
    }

    /**
     * Satu pemindaian issue (semua status) untuk menghitung jumlah per status,
     * platform, level, dan pengguna terdampak. Hasil dibatasi
     * `monitoring.sentry.issue_scan_limit` agar tidak menghabiskan rate limit.
     *
     * @return array<string, mixed>
     */
    public function issueScan(string $environment, string $period, bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return [
                'available' => false,
                'unresolved' => null,
                'resolved' => null,
                'ignored' => null,
                'users' => 0,
                'platforms' => [],
                'levels' => [],
                'scanned' => 0,
                'truncated' => false,
                'result' => SentryApiResult::notConfigured(),
            ];
        }

        $pageSize = 100;
        $scanLimit = max($pageSize, (int) config('monitoring.sentry.issue_scan_limit', 500));
        $maxPages = (int) ceil($scanLimit / $pageSize);

        $scan = $this->api->paginate($this->projectPath('/issues/'), [
            'query' => '',
            'statsPeriod' => $period,
            'environment' => $environment,
            'sort' => 'date',
            'limit' => $pageSize,
        ], $maxPages, $scanLimit, $fresh);

        if (! $scan['result']->success) {
            return [
                'available' => false,
                'unresolved' => null,
                'resolved' => null,
                'ignored' => null,
                'users' => 0,
                'platforms' => [],
                'levels' => [],
                'scanned' => 0,
                'truncated' => false,
                'result' => $scan['result'],
            ];
        }

        $counts = ['unresolved' => 0, 'resolved' => 0, 'ignored' => 0];
        $platforms = [];
        $levels = [];
        $users = 0;

        foreach ($scan['items'] as $issue) {
            $status = strtolower((string) ($issue['status'] ?? 'unresolved'));
            if ($status === 'muted') {
                $status = 'ignored';
            }
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            }

            $platform = (string) ($issue['platform'] ?? 'other');
            $platforms[$platform] = ($platforms[$platform] ?? 0) + 1;

            $level = strtolower((string) ($issue['level'] ?? 'error'));
            $levels[$level] = ($levels[$level] ?? 0) + 1;

            $users += (int) ($issue['userCount'] ?? 0);
        }

        arsort($platforms);
        arsort($levels);

        return [
            'available' => true,
            'unresolved' => $counts['unresolved'],
            'resolved' => $counts['resolved'],
            'ignored' => $counts['ignored'],
            'users' => $users,
            'platforms' => $platforms,
            'levels' => $levels,
            'scanned' => count($scan['items']),
            'truncated' => (bool) $scan['truncated'],
            'result' => $scan['result'],
        ];
    }

    /**
     * Halaman daftar issue dengan filter, pencarian, sort, dan cursor.
     *
     * @return array{items: array<int, array<string, mixed>>, result: SentryApiResult}
     */
    public function issuesPage(
        string $environment,
        string $query,
        string $sort,
        string $period,
        int $perPage,
        ?string $cursor,
        bool $fresh = false,
    ): array {
        if (! $this->isConfigured()) {
            return ['items' => [], 'result' => SentryApiResult::notConfigured()];
        }

        $result = $this->api->get($this->projectPath('/issues/'), [
            'query' => $query,
            'statsPeriod' => $period,
            'environment' => $environment,
            'sort' => $this->normalizeSort($sort),
            'limit' => max(1, min(100, $perPage)),
            'cursor' => $cursor,
        ], $fresh);

        return [
            'items' => array_values(array_filter(array_map(
                fn ($row) => is_array($row) ? $this->normalizeIssue($row) : null,
                $result->data()
            ))),
            'result' => $result,
        ];
    }

    /**
     * Detail satu issue + event terbaru (stack trace & tag aman).
     *
     * @return array<string, mixed>
     */
    public function issueDetail(string $issueId, bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return [
                'available' => false,
                'issue' => null,
                'event' => null,
                'result' => SentryApiResult::notConfigured(),
            ];
        }

        $issueResult = $this->api->get('/issues/'.rawurlencode($issueId).'/', [], $fresh);
        if (! $issueResult->success) {
            return [
                'available' => false,
                'issue' => null,
                'event' => null,
                'result' => $issueResult,
            ];
        }

        $eventResult = $this->api->get('/issues/'.rawurlencode($issueId).'/events/latest/', [], $fresh);

        return [
            'available' => true,
            'issue' => $this->normalizeIssue($issueResult->data()),
            'event' => $eventResult->success ? $this->normalizeEvent($eventResult->data()) : null,
            'result' => $issueResult,
            'event_result' => $eventResult,
        ];
    }

    /* ---------------------------------------------------------------------
     | Performance
     | ------------------------------------------------------------------ */

    /**
     * Transaksi terlambat / paling sering.
     *
     * Sentry sedang memigrasikan dataset `transactions` ke `spans`
     * (`is_transaction:true`). Implementasi mencoba `spans` lebih dulu, lalu
     * jatuh ke `transactions` untuk project yang belum menerima span.
     *
     * @return array<string, mixed>
     */
    public function performance(string $environment, string $period, bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return [
                'available' => false,
                'rows' => [],
                'result' => SentryApiResult::notConfigured(),
                'dataset' => null,
            ];
        }

        $spans = $this->api->get('/organizations/'.rawurlencode($this->api->organization()).'/events/', [
            'dataset' => 'spans',
            'field' => ['transaction', 'count(span.duration)', 'p95(span.duration)', 'avg(span.duration)'],
            'query' => 'is_transaction:true',
            'project' => [$this->api->project()],
            'environment' => [$environment],
            'statsPeriod' => $period,
            'sort' => '-count(span.duration)',
            'per_page' => 15,
        ], $fresh);

        if ($spans->success) {
            $rows = $this->normalizePerformanceRows($spans->data(), 'spans');
            if ($rows !== [] || ($spans->data()['data'] ?? []) === []) {
                return [
                    'available' => true,
                    'rows' => $rows,
                    'result' => $spans,
                    'dataset' => 'spans',
                ];
            }
        }

        $transactions = $this->api->get('/organizations/'.rawurlencode($this->api->organization()).'/events/', [
            'dataset' => 'transactions',
            'field' => ['transaction', 'count()', 'percentile(transaction.duration,0.95)', 'avg(transaction.duration)'],
            'query' => 'event.type:transaction',
            'project' => [$this->api->project()],
            'environment' => [$environment],
            'statsPeriod' => $period,
            'sort' => '-count',
            'per_page' => 15,
        ], $fresh);

        if ($transactions->success) {
            return [
                'available' => true,
                'rows' => $this->normalizePerformanceRows($transactions->data(), 'transactions'),
                'result' => $transactions,
                'dataset' => 'transactions',
            ];
        }

        return [
            'available' => false,
            'rows' => [],
            'result' => $transactions->status !== SentryApiResult::STATUS_OK ? $transactions : $spans,
            'dataset' => null,
        ];
    }

    /* ---------------------------------------------------------------------
     | Releases
     | ------------------------------------------------------------------ */

    /**
     * @return array{available: bool, items: array<int, array<string, mixed>>, result: SentryApiResult}
     */
    public function releases(bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return ['available' => false, 'items' => [], 'result' => SentryApiResult::notConfigured()];
        }

        $result = $this->api->get($this->projectPath('/releases/'), [
            'per_page' => 20,
            'sort' => 'date',
        ], $fresh);

        if (! $result->success) {
            return ['available' => false, 'items' => [], 'result' => $result];
        }

        $items = [];
        foreach ($result->data() as $release) {
            if (! is_array($release)) {
                continue;
            }

            $version = (string) ($release['version'] ?? '—');
            $items[] = [
                'version' => $version,
                'date_created' => $release['dateCreated'] ?? null,
                'date_released' => $release['dateReleased'] ?? null,
                'new_groups' => (int) ($release['newGroups'] ?? 0),
                'commit_count' => (int) ($release['commitCount'] ?? 0),
                'last_event' => $release['lastEvent'] ?? null,
                'url' => $this->api->webUrl(
                    'organizations/'.rawurlencode($this->api->organization())
                    .'/releases/'.rawurlencode($version).'/'
                ),
            ];
        }

        return ['available' => true, 'items' => $items, 'result' => $result];
    }

    /**
     * Release health (crash-free sessions) dari endpoint sessions.
     *
     * @return array<string, mixed>
     */
    public function releaseHealth(string $environment, string $period, bool $fresh = false): array
    {
        if (! $this->isConfigured()) {
            return ['available' => false, 'crash_free_sessions' => null, 'crash_free_users' => null, 'sessions' => 0, 'result' => SentryApiResult::notConfigured()];
        }

        $result = $this->api->get('/organizations/'.rawurlencode($this->api->organization()).'/sessions/', [
            'field' => ['sum(session)', 'sum(session_crashed)', 'sum(session_abnormal)', 'count_unique(user)'],
            'project' => [$this->api->project()],
            'environment' => [$environment],
            'statsPeriod' => $period,
            'interval' => $this->intervalFor($period),
        ], $fresh);

        if (! $result->success) {
            return ['available' => false, 'crash_free_sessions' => null, 'crash_free_users' => null, 'sessions' => 0, 'result' => $result];
        }

        $data = $result->data();
        $group = $data['groups'][0] ?? null;
        if (! is_array($group)) {
            return ['available' => false, 'crash_free_sessions' => null, 'crash_free_users' => null, 'sessions' => 0, 'result' => $result];
        }

        $totals = is_array($group['totals'] ?? null) ? $group['totals'] : [];
        $sessions = $this->firstNumeric($totals, ['sum(session)']);
        $crashed = $this->firstNumeric($totals, ['sum(session_crashed)']);
        $abnormal = $this->firstNumeric($totals, ['sum(session_abnormal)']);

        $crashFree = ($sessions !== null && $sessions > 0)
            ? max(0.0, min(100.0, (1 - (($crashed ?? 0) + ($abnormal ?? 0)) / $sessions) * 100))
            : null;

        return [
            'available' => $sessions !== null && $sessions > 0,
            'crash_free_sessions' => $crashFree,
            'crash_free_users' => null,
            'sessions' => (int) ($sessions ?? 0),
            'crashed' => (int) ($crashed ?? 0),
            'abnormal' => (int) ($abnormal ?? 0),
            'result' => $result,
        ];
    }

    /* ---------------------------------------------------------------------
     | Health
     | ------------------------------------------------------------------ */

    /**
     * Kesehatan runtime aplikasi (bukan Sentry). Semua pemeriksaan dibungkus
     * try/catch: satu komponen gagal tidak boleh mematikan halaman.
     *
     * @return array<int, array{key: string, label: string, ok: bool, value: string, note: ?string}>
     */
    public function localHealth(): array
    {
        $checks = [];

        try {
            DB::select('select 1');
            $checks[] = $this->check('database', 'Database MySQL', true, 'Terhubung', DB::connection()->getDatabaseName());
        } catch (Throwable $e) {
            $checks[] = $this->check('database', 'Database MySQL', false, 'Gagal', $this->safeMessage($e));
        }

        try {
            $key = 'monitoring:health:'.now()->getTimestamp();
            Cache::put($key, 'ok', 10);
            $ok = Cache::get($key) === 'ok';
            Cache::forget($key);
            $checks[] = $this->check('cache', 'Cache store', $ok, $ok ? 'Berfungsi' : 'Tidak mengembalikan nilai', (string) config('cache.default'));
        } catch (Throwable $e) {
            $checks[] = $this->check('cache', 'Cache store', false, 'Gagal', $this->safeMessage($e));
        }

        try {
            $pending = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
            $failed = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
            $checks[] = $this->check(
                'queue',
                'Antrean & job gagal',
                $failed === 0,
                $pending.' menunggu · '.$failed.' gagal',
                'Driver: '.(string) config('queue.default')
            );
        } catch (Throwable $e) {
            $checks[] = $this->check('queue', 'Antrean & job gagal', false, 'Tidak dapat dibaca', $this->safeMessage($e));
        }

        $storageWritable = is_writable(storage_path('logs')) && is_writable(storage_path('framework'));
        $checks[] = $this->check(
            'storage',
            'Penyimpanan aplikasi',
            $storageWritable,
            $storageWritable ? 'Dapat ditulis' : 'Tidak dapat ditulis',
            'storage/logs & storage/framework'
        );

        $logPath = storage_path('logs/laravel.log');
        if (is_file($logPath)) {
            $size = @filesize($logPath);
            $modified = @filemtime($logPath);
            $checks[] = $this->check(
                'logs',
                'Log aplikasi',
                true,
                $size !== false ? $this->humanBytes((int) $size) : 'Tidak diketahui',
                $modified !== false ? 'Terakhir ditulis '.CarbonImmutable::createFromTimestamp($modified)->diffForHumans() : null
            );
        } else {
            $checks[] = $this->check('logs', 'Log aplikasi', true, 'Belum ada berkas', 'laravel.log belum dibuat');
        }

        $checks[] = $this->check(
            'sentry_sdk',
            'SDK Sentry backend',
            filled(config('sentry.dsn')),
            filled(config('sentry.dsn')) ? 'DSN terpasang' : 'DSN kosong',
            filled(config('sentry.dsn'))
                ? 'Environment: '.(string) (config('sentry.environment') ?: config('app.env'))
                : 'Isi SENTRY_LARAVEL_DSN untuk mulai mengirim error'
        );

        return $checks;
    }

    /**
     * @return array<string, mixed>
     */
    public function runtimeInfo(): array
    {
        return [
            'environment' => (string) config('app.env'),
            'debug' => (bool) config('app.debug'),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'timezone' => (string) config('app.timezone'),
            'url' => (string) config('app.url'),
            'maintenance' => app()->isDownForMaintenance(),
            'sdk' => [
                'backend_dsn' => filled(config('sentry.dsn')),
                'frontend_dsn' => filled(config('monitoring.sentry.frontend.dsn')),
                'api' => $this->isConfigured(),
                'release' => config('monitoring.sentry.release'),
                'traces_sample_rate' => config('sentry.traces_sample_rate'),
            ],
        ];
    }

    /**
     * Ringkasan indikator kesehatan. Semua nilai diturunkan dari data nyata;
     * bila data tidak ada, status menjadi `unknown` (bukan "sehat" palsu).
     *
     * @param  array<string, mixed>  $trend
     * @param  array<string, mixed>  $scan
     * @return array{status: string, label: string, reasons: array<int, string>}
     */
    public function healthSummary(array $trend, array $scan): array
    {
        $reasons = [];

        if (! ($trend['available'] ?? false) && ! ($scan['available'] ?? false)) {
            return [
                'status' => 'unknown',
                'label' => 'Belum ada data',
                'reasons' => ['Sentry API belum mengembalikan data untuk filter ini.'],
            ];
        }

        $delta = $trend['delta_percent'] ?? null;
        if ($delta !== null) {
            $reasons[] = $delta > 0
                ? 'Error naik '.number_format(abs($delta), 1, ',', '.').'% dibanding periode sebelumnya.'
                : 'Error turun '.number_format(abs($delta), 1, ',', '.').'% dibanding periode sebelumnya.';
        }

        $unresolved = $scan['unresolved'] ?? null;
        if ($unresolved !== null) {
            $reasons[] = number_format((int) $unresolved, 0, ',', '.').' issue belum diselesaikan.';
        }

        $critical = (int) ($scan['levels']['fatal'] ?? 0) + (int) ($scan['levels']['critical'] ?? 0);
        if ($critical > 0) {
            $reasons[] = $critical.' issue berkategori fatal/critical.';
        }

        $status = 'healthy';
        if (($delta !== null && $delta >= 25) || $critical > 0) {
            $status = 'degraded';
        }
        if ($delta !== null && $delta >= 100) {
            $status = 'critical';
        }

        return [
            'status' => $status,
            'label' => match ($status) {
                'healthy' => 'Stabil',
                'degraded' => 'Perlu perhatian',
                default => 'Kritis',
            },
            'reasons' => $reasons !== [] ? $reasons : ['Tidak ada lonjakan error pada periode ini.'],
        ];
    }

    /**
     * Kirim exception uji nyata ke Sentry memakai SDK backend.
     *
     * @return array{ok: bool, event_id: ?string, message: string}
     */
    public function sendTestEvent(): array
    {
        if (! function_exists('Sentry\\captureException')) {
            return ['ok' => false, 'event_id' => null, 'message' => 'SDK Sentry tidak terpasang pada proses PHP ini.'];
        }

        if (! filled(config('sentry.dsn'))) {
            return ['ok' => false, 'event_id' => null, 'message' => 'SENTRY_LARAVEL_DSN belum diisi, event tidak dikirim.'];
        }

        try {
            $eventId = null;

            // Fingerprint tetap + tag: setiap uji masuk ke SATU issue yang sama,
            // bukan membuat issue baru setiap kali tombol ditekan. Tag membuat
            // event uji mudah difilter/dibersihkan di Sentry.
            \Sentry\withScope(function (Scope $scope) use (&$eventId): void {
                $scope->setTag('source', 'system-monitoring-test');
                $scope->setFingerprint(['petheal-system-monitoring-test']);

                $eventId = \Sentry\captureException(new \RuntimeException(
                    'PetHeal System Monitoring test event ('.now()->toIso8601String().')'
                ));
            });

            \Sentry\flush(3);

            return [
                'ok' => true,
                'event_id' => is_string($eventId) ? $eventId : null,
                'message' => 'Event uji dikirim ke Sentry (issue uji yang sama, bukan issue baru).',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'event_id' => null, 'message' => 'Gagal mengirim event uji: '.$this->safeMessage($e)];
        }
    }

    /* ---------------------------------------------------------------------
     | Internals
     | ------------------------------------------------------------------ */

    private function projectPath(string $suffix = ''): string
    {
        return '/projects/'
            .rawurlencode($this->api->organization())
            .'/'.rawurlencode($this->api->project())
            .$suffix;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{t: int, value: int}>
     */
    private function normalizeStatsV2(array $payload): array
    {
        $intervals = $payload['intervals'] ?? [];
        $groups = $payload['groups'] ?? [];

        if (! is_array($groups) || $groups === []) {
            return [];
        }

        $series = null;
        foreach ($groups as $group) {
            if (! is_array($group)) {
                continue;
            }
            if (isset($group['series']) && is_array($group['series'])) {
                $series = $group['series']['sum(quantity)'] ?? reset($group['series']);
                if (is_array($series)) {
                    break;
                }
            }
        }

        if (! is_array($series) || ! is_array($intervals)) {
            return [];
        }

        $points = [];
        foreach (array_values($series) as $index => $value) {
            $timestamp = $intervals[$index] ?? null;
            if ($timestamp === null) {
                continue;
            }
            $points[] = [
                't' => (int) CarbonImmutable::parse((string) $timestamp)->getTimestamp(),
                'value' => (int) $value,
            ];
        }

        return $points;
    }

    /**
     * @param  array<mixed>  $payload
     * @return array<int, array{t: int, value: int}>
     */
    private function normalizeProjectStats(array $payload): array
    {
        $points = [];
        foreach ($payload as $row) {
            if (! is_array($row) || count($row) < 2) {
                continue;
            }
            $points[] = ['t' => (int) $row[0], 'value' => (int) $row[1]];
        }

        return $points;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    /**
     * Label ramah untuk kolom Platform. Nilai mentah Sentry tetap dipakai
     * pada filter, jadi `java`/`kotlin` tetap bisa disaring.
     */
    private function platformLabel(string $platform): string
    {
        return match (strtolower($platform)) {
            'java', 'kotlin', 'android' => 'Android',
            default => $platform !== '' ? $platform : 'other',
        };
    }

    private function normalizeIssue(array $row): array
    {
        $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];

        return [
            'id' => (string) ($row['id'] ?? ''),
            'short_id' => (string) ($row['shortId'] ?? ''),
            'title' => (string) ($metadata['title'] ?? $row['title'] ?? 'Tanpa judul'),
            'subtitle' => (string) ($metadata['value'] ?? ''),
            'culprit' => (string) ($row['culprit'] ?? ''),
            'level' => strtolower((string) ($row['level'] ?? 'error')),
            'status' => strtolower((string) ($row['status'] ?? 'unresolved')),
            'platform' => (string) ($row['platform'] ?? 'other'),
            'platform_label' => $this->platformLabel((string) ($row['platform'] ?? 'other')),
            'count' => (int) (is_numeric($row['count'] ?? null) ? $row['count'] : 0),
            'user_count' => (int) ($row['userCount'] ?? 0),
            'first_seen' => $row['firstSeen'] ?? null,
            'last_seen' => $row['lastSeen'] ?? null,
            'permalink' => $this->safeUrl($row['permalink'] ?? null),
            'is_unhandled' => (bool) ($row['isUnhandled'] ?? false),
            'release' => $this->extractRelease($row),
            'type' => (string) ($metadata['type'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    /**
     * Hanya izinkan URL http(s) dari payload Sentry agar tautan tidak bisa
     * menjadi `javascript:` bila data upstream berubah.
     */
    private function safeUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        return preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }

    private function extractRelease(array $row): ?string
    {
        if (isset($row['firstRelease']['version'])) {
            return (string) $row['firstRelease']['version'];
        }
        if (isset($row['lastRelease']['version'])) {
            return (string) $row['lastRelease']['version'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function normalizeEvent(array $event): array
    {
        $exception = null;
        $request = null;
        $tags = [];
        $breadcrumbs = [];

        foreach ((array) ($event['entries'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $type = (string) ($entry['type'] ?? '');
            $data = is_array($entry['data'] ?? null) ? $entry['data'] : [];

            if ($type === 'exception' && $exception === null) {
                $values = is_array($data['values'] ?? null) ? $data['values'] : [];
                $first = $values[0] ?? null;
                if (is_array($first)) {
                    $frames = [];
                    $rawFrames = $first['stacktrace']['frames'] ?? [];
                    foreach (array_slice((array) $rawFrames, -20) as $frame) {
                        if (! is_array($frame)) {
                            continue;
                        }
                        $frames[] = [
                            'filename' => (string) ($frame['filename'] ?? $frame['abs_path'] ?? '[internal]'),
                            'function' => (string) ($frame['function'] ?? ''),
                            'line' => $frame['lineNo'] ?? null,
                            'in_app' => (bool) ($frame['inApp'] ?? false),
                        ];
                    }
                    $exception = [
                        'type' => (string) ($first['type'] ?? 'Error'),
                        'value' => (string) ($first['value'] ?? ''),
                        'frames' => $frames,
                    ];
                }
            }

            if ($type === 'request' && $request === null) {
                $url = (string) ($data['url'] ?? '');
                $request = [
                    'url' => (string) (strtok($url, '?') ?: ''),
                    'method' => (string) ($data['method'] ?? ''),
                ];
            }

            if ($type === 'breadcrumbs') {
                foreach ((array) ($data['values'] ?? []) as $crumb) {
                    if (! is_array($crumb)) {
                        continue;
                    }
                    $breadcrumbs[] = [
                        'category' => (string) ($crumb['category'] ?? ''),
                        'level' => (string) ($crumb['level'] ?? 'info'),
                        'message' => mb_substr((string) ($crumb['message'] ?? ''), 0, 200),
                        'timestamp' => $crumb['timestamp'] ?? null,
                    ];
                }
            }
        }

        // Tag: hanya kunci yang aman untuk ditampilkan. Nilai tag sudah
        // disaring oleh SentrySanitizer saat SDK mengirim event PetHeal, tetapi
        // event dari platform lain (Android) belum tentu.
        $allowedTags = [
            'environment', 'release', 'browser', 'os', 'runtime', 'server_name',
            'url', 'platform', 'transaction', 'http.status_code', 'level',
            'logger', 'handled', 'mechanism', 'sentry:release', 'sentry:user',
            'device', 'device.family',
        ];
        foreach ((array) ($event['tags'] ?? []) as $tag) {
            if (! is_array($tag)) {
                continue;
            }
            $key = (string) ($tag['key'] ?? '');
            if ($key === '' || ! in_array($key, $allowedTags, true)) {
                continue;
            }
            $tags[$key] = is_scalar($tag['value'] ?? null) ? (string) $tag['value'] : '';
        }

        return [
            'event_id' => (string) ($event['eventID'] ?? ''),
            'timestamp' => $event['dateCreated'] ?? null,
            'message' => (string) ($event['message'] ?? ''),
            'platform' => (string) ($event['platform'] ?? ''),
            'release' => isset($event['release']['version']) ? (string) $event['release']['version'] : null,
            'environment' => $tags['environment'] ?? '',
            'exception' => $exception,
            'request' => $request,
            'tags' => $tags,
            'breadcrumbs' => array_slice($breadcrumbs, -10),
            'user_count' => (int) ($event['userCount'] ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function normalizePerformanceRows(array $payload, string $dataset): array
    {
        $rows = [];
        foreach ((array) ($payload['data'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = $row['transaction'] ?? $row['span.description'] ?? $row['title'] ?? null;
            if (! is_string($name) || $name === '') {
                continue;
            }

            $count = $row['count(span.duration)']
                ?? $row['count(transaction.duration)']
                ?? $row['count()']
                ?? null;
            $p95 = $row['p95(span.duration)']
                ?? $row['percentile(transaction.duration,0.95)']
                ?? $row['p95(transaction.duration)']
                ?? null;
            $avg = $row['avg(span.duration)']
                ?? $row['avg(transaction.duration)']
                ?? null;

            $rows[] = [
                'name' => $name,
                'count' => is_numeric($count) ? (int) $count : null,
                'p95_ms' => is_numeric($p95) ? (float) $p95 : null,
                'avg_ms' => is_numeric($avg) ? (float) $avg : null,
                'failure_rate' => is_numeric($row['failure_rate()'] ?? null) ? (float) $row['failure_rate()'] : null,
                'dataset' => $dataset,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array{name: string, total: ?int, available: bool}>
     */
    private function environmentBreakdown(string $period, bool $fresh): array
    {
        $environments = array_slice($this->environments(), 0, self::MAX_ENVIRONMENT_BREAKDOWN);
        if (count($environments) <= 1) {
            return [];
        }

        $breakdown = [];
        foreach ($environments as $environment) {
            $result = $this->api->get('/organizations/'.rawurlencode($this->api->organization()).'/stats_v2/', [
                'field' => ['sum(quantity)'],
                'category' => 'error',
                'outcome' => 'accepted',
                'project' => [$this->api->project()],
                'environment' => [$environment],
                'statsPeriod' => $period,
                'interval' => $this->intervalFor($period),
                'groupBy' => ['project'],
            ], $fresh);

            $total = null;
            if ($result->success) {
                $points = $this->normalizeStatsV2($result->data());
                $total = array_sum(array_column($points, 'value'));
            }

            $breakdown[] = [
                'name' => $environment,
                'total' => $total,
                'available' => $result->success,
            ];
        }

        return $breakdown;
    }

    private function previousWindowTotal(string $environment, string $period, bool $fresh): ?int
    {
        $now = CarbonImmutable::now();
        $seconds = $this->periodSeconds($period);

        $result = $this->api->get('/organizations/'.rawurlencode($this->api->organization()).'/stats_v2/', [
            'field' => ['sum(quantity)'],
            'category' => 'error',
            'outcome' => 'accepted',
            'project' => [$this->api->project()],
            'environment' => [$environment],
            'start' => $now->subSeconds($seconds * 2)->toIso8601String(),
            'end' => $now->subSeconds($seconds)->toIso8601String(),
            'interval' => $this->intervalFor($period),
            'groupBy' => ['project'],
        ], $fresh);

        if (! $result->success) {
            return null;
        }

        $points = $this->normalizeStatsV2($result->data());
        if ($points === []) {
            return 0;
        }

        return array_sum(array_column($points, 'value'));
    }

    private function deltaPercent(int $current, ?int $previous): ?float
    {
        if ($previous === null) {
            return null;
        }
        if ($previous === 0) {
            return $current > 0 ? null : 0.0;
        }

        return (($current - $previous) / $previous) * 100;
    }

    private function periodSeconds(string $period): int
    {
        if (preg_match('/^(\d+)([hdw])$/', $period, $m) === 1) {
            $value = (int) $m[1];

            return match ($m[2]) {
                'h' => $value * 3600,
                'd' => $value * 86400,
                'w' => $value * 604800,
                default => 86400,
            };
        }

        return 86400;
    }

    private function intervalFor(string $period): string
    {
        return match ($period) {
            '24h' => '1h',
            '7d' => '3h',
            '14d' => '6h',
            '30d' => '1d',
            default => '1h',
        };
    }

    private function resolutionSeconds(string $period): int
    {
        return match ($this->intervalFor($period)) {
            '1h' => 3600,
            '3h' => 10800,
            '6h' => 21600,
            '1d' => 86400,
            default => 3600,
        };
    }

    private function normalizeSort(string $sort): string
    {
        return in_array($sort, ['date', 'new', 'freq', 'user', 'trends', 'recommended'], true) ? $sort : 'date';
    }

    /**
     * @param  array<string, mixed>  $totals
     * @param  array<int, string>  $keys
     */
    private function firstNumeric(array $totals, array $keys): ?float
    {
        foreach ($keys as $key) {
            if (isset($totals[$key]) && is_numeric($totals[$key])) {
                return (float) $totals[$key];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function apiState(?SentryApiResult $result): array
    {
        return [
            'configured' => $this->isConfigured(),
            'ok' => (bool) ($result?->success ?? false),
            'status' => $result?->status ?? SentryApiResult::STATUS_NOT_CONFIGURED,
            'message' => $result?->message,
            'status_code' => $result?->statusCode,
            'retry_after' => $result?->retryAfter,
            'configuration_problem' => $result?->isConfigurationProblem() ?? true,
        ];
    }

    /**
     * @return array{key: string, label: string, ok: bool, value: string, note: ?string}
     */
    private function check(string $key, string $label, bool $ok, string $value, ?string $note = null): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'ok' => $ok,
            'value' => $value,
            'note' => $note,
        ];
    }

    private function safeMessage(Throwable $e): string
    {
        // Pesan exception database bisa memuat host/user; tampilkan kode kelas
        // saja untuk UI, detail lengkap tetap di log server.
        return class_basename($e);
    }

    private function humanBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return number_format($bytes / 1048576, 1, ',', '.').' MB';
    }
}
