<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\SentryMonitoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * System Monitoring (Sentry) — khusus Super Admin.
 *
 * Proteksi ada di dua lapis:
 * 1. route middleware `super_admin` (EnsureSuperAdmin) untuk semua endpoint;
 * 2. controller ini tidak pernah memakai clinic scope karena datanya bersifat
 *    global (error aplikasi, bukan data klinik).
 *
 * Tidak ada endpoint yang mengembalikan Auth Token. Seluruh komunikasi ke
 * Sentry terjadi di server melalui SentryMonitoringService.
 */
class SystemMonitoringController extends Controller
{
    public function __construct(private readonly SentryMonitoringService $monitoring) {}

    public function index(Request $request): View
    {
        [$environment, $period, $fresh] = $this->context($request);

        $data = $this->monitoring->overview($environment, $period, $fresh);

        return view('admin.system-monitoring.index', [
            'data' => $data,
            'environment' => $environment,
            'period' => $period,
            'environments' => $this->monitoring->environments(),
            'periods' => $this->monitoring->periods(),
            'fresh' => $fresh,
            'configured' => $this->monitoring->isConfigured(),
            'sentryProjectUrl' => $this->monitoring->client()->projectUrl(),
            'setup' => $this->setupChecklist(),
        ]);
    }

    public function issues(Request $request): View
    {
        [$environment, $period, $fresh] = $this->context($request);

        $filters = [
            'status' => $this->allowed($request->query('status'), ['unresolved', 'resolved', 'ignored', 'all'], 'unresolved'),
            'level' => $this->allowed($request->query('level'), ['fatal', 'error', 'warning', 'info', 'debug', 'all'], 'all'),
            'platform' => $this->allowed($request->query('platform'), ['php', 'javascript', 'java', 'kotlin', 'other', 'all'], 'all'),
            'sort' => $this->allowed($request->query('sort'), ['date', 'new', 'freq', 'user', 'trends'], 'date'),
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 120),
            'cursor' => (string) $request->query('cursor', ''),
        ];

        $perPage = (int) config('monitoring.sentry.issue_page_size', 25);

        $page = $this->monitoring->issuesPage(
            environment: $environment,
            query: $this->buildQuery($filters),
            sort: $filters['sort'],
            period: $period,
            perPage: $perPage,
            cursor: $filters['cursor'] !== '' ? $filters['cursor'] : null,
            fresh: $fresh,
        );

        return view('admin.system-monitoring.issues', [
            'items' => $page['items'],
            'result' => $page['result'],
            'filters' => $filters,
            'environment' => $environment,
            'period' => $period,
            'environments' => $this->monitoring->environments(),
            'periods' => $this->monitoring->periods(),
            'fresh' => $fresh,
            'configured' => $this->monitoring->isConfigured(),
            'perPage' => $perPage,
            'setup' => $this->setupChecklist(),
            'sentryProjectUrl' => $this->monitoring->client()->projectUrl(),
        ]);
    }

    public function show(Request $request, string $issue): View
    {
        [$environment, $period, $fresh] = $this->context($request);

        $detail = $this->monitoring->issueDetail($issue, $fresh);

        return view('admin.system-monitoring.issue', [
            'detail' => $detail,
            'issueId' => $issue,
            'environment' => $environment,
            'period' => $period,
            'environments' => $this->monitoring->environments(),
            'periods' => $this->monitoring->periods(),
            'fresh' => $fresh,
            'configured' => $this->monitoring->isConfigured(),
            'setup' => $this->setupChecklist(),
            'sentryProjectUrl' => $this->monitoring->client()->projectUrl(),
        ]);
    }

    public function performance(Request $request): View
    {
        [$environment, $period, $fresh] = $this->context($request);

        $performance = $this->monitoring->performance($environment, $period, $fresh);
        $health = $this->monitoring->releaseHealth($environment, $period, $fresh);

        return view('admin.system-monitoring.performance', [
            'performance' => $performance,
            'releaseHealth' => $health,
            'environment' => $environment,
            'period' => $period,
            'environments' => $this->monitoring->environments(),
            'periods' => $this->monitoring->periods(),
            'fresh' => $fresh,
            'configured' => $this->monitoring->isConfigured(),
            'sentryProjectUrl' => $this->monitoring->client()->projectUrl(),
            'tracesSampleRate' => config('sentry.traces_sample_rate'),
            'setup' => $this->setupChecklist(),
        ]);
    }

    public function releases(Request $request): View
    {
        [$environment, $period, $fresh] = $this->context($request);

        return view('admin.system-monitoring.releases', [
            'releases' => $this->monitoring->releases($fresh),
            'releaseHealth' => $this->monitoring->releaseHealth($environment, $period, $fresh),
            'environment' => $environment,
            'period' => $period,
            'environments' => $this->monitoring->environments(),
            'periods' => $this->monitoring->periods(),
            'fresh' => $fresh,
            'configured' => $this->monitoring->isConfigured(),
            'sentryProjectUrl' => $this->monitoring->client()->projectUrl(),
            'configuredRelease' => config('monitoring.sentry.release'),
            'setup' => $this->setupChecklist(),
        ]);
    }

    public function health(Request $request): View
    {
        [$environment, $period, $fresh] = $this->context($request);

        return view('admin.system-monitoring.health', [
            'checks' => $this->monitoring->localHealth(),
            'runtime' => $this->monitoring->runtimeInfo(),
            'setup' => $this->setupChecklist(),
            'configured' => $this->monitoring->isConfigured(),
            'environment' => $environment,
            'period' => $period,
            'environments' => $this->monitoring->environments(),
            'periods' => $this->monitoring->periods(),
            'sentryProjectUrl' => $this->monitoring->client()->projectUrl(),
        ]);
    }

    /**
     * Kirim exception uji ke Sentry memakai SDK sungguhan.
     */
    public function testEvent(Request $request): RedirectResponse
    {
        $result = $this->monitoring->sendTestEvent();

        return redirect()
            ->route('admin.system-monitoring.index')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    /* --------------------------------------------------------------------- */

    /**
     * @return array{0: string, 1: string, 2: bool}
     */
    private function context(Request $request): array
    {
        return [
            $this->monitoring->resolveEnvironment($request->query('environment')),
            $this->monitoring->resolvePeriod($request->query('period')),
            $request->boolean('refresh'),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function buildQuery(array $filters): string
    {
        $parts = [];

        $parts[] = match ($filters['status']) {
            'resolved' => 'is:resolved',
            'ignored' => 'is:ignored',
            'all' => '',
            default => 'is:unresolved',
        };

        if ($filters['level'] !== 'all') {
            $parts[] = 'level:'.$filters['level'];
        }

        if ($filters['platform'] !== 'all') {
            $parts[] = 'platform:'.$filters['platform'];
        }

        if ($filters['q'] !== '') {
            // Kutip ganda dihilangkan agar input pengguna tidak merusak sintaks
            // pencarian Sentry. Bukan vektor SQL: query ini hanya dikirim ke
            // Sentry sebagai parameter URL.
            $parts[] = trim(str_replace(['"', "\r", "\n"], ' ', $filters['q']));
        }

        return trim(implode(' ', array_filter($parts, static fn ($part) => $part !== '')));
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function allowed(mixed $value, array $allowed, string $default): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * Status konfigurasi yang ditampilkan di empty state.
     *
     * @return array<int, array{key: string, label: string, ok: bool, hint: string}>
     */
    private function setupChecklist(): array
    {
        $org = (string) config('monitoring.sentry.organization');
        $project = (string) config('monitoring.sentry.project');

        return [
            [
                'key' => 'backend_dsn',
                'label' => 'SENTRY_LARAVEL_DSN',
                'ok' => filled(config('sentry.dsn')),
                'hint' => 'DSN project untuk mengirim error backend Laravel.',
            ],
            [
                'key' => 'frontend_dsn',
                'label' => 'SENTRY_FRONTEND_DSN',
                'ok' => filled(config('monitoring.sentry.frontend.dsn')),
                'hint' => 'DSN untuk error JavaScript di browser (boleh sama dengan backend).',
            ],
            [
                'key' => 'auth_token',
                'label' => 'SENTRY_AUTH_TOKEN',
                'ok' => filled(config('monitoring.sentry.auth_token')),
                'hint' => 'Personal Token dari User settings → Personal Tokens (scope event:read, project:read, org:read). Rahasia, server-side saja.',
            ],
            [
                'key' => 'org',
                'label' => 'SENTRY_ORG',
                'ok' => $org !== '',
                'hint' => 'Slug organisasi Sentry.',
            ],
            [
                'key' => 'project',
                'label' => 'SENTRY_PROJECT',
                'ok' => $project !== '',
                'hint' => 'Slug project Sentry (mis. petheal-backend).',
            ],
        ];
    }
}
