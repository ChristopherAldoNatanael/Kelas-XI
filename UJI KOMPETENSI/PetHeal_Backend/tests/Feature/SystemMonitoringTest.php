<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use App\Support\Monitoring\SentrySanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Sentry\Event;
use Tests\TestCase;

/**
 * System Monitoring (Sentry) — akses peran, render halaman, dan penanganan
 * kegagalan API.
 *
 * Fokus test ini bukan "Sentry mengirim data" (itu butuh kredensial nyata),
 * melainkan kontrak yang bisa dijamin di repo:
 * - hanya super_admin yang boleh membuka /admin/system-monitoring*;
 * - halaman tetap 200 dengan empty/error state saat Sentry belum/tidak dapat
 *   dihubungi — tidak pernah 500 dan tidak pernah menampilkan dummy;
 * - Auth Token tidak pernah muncul di HTML;
 * - tag sensitif dari event tidak dirender.
 */
class SystemMonitoringTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Default: Sentry tidak dikonfigurasi untuk test akses.
        config([
            'monitoring.sentry.enabled' => true,
            'monitoring.sentry.auth_token' => null,
            'monitoring.sentry.organization' => null,
            'monitoring.sentry.project' => null,
            'monitoring.sentry.environments' => ['testing'],
            'monitoring.sentry.default_environment' => 'testing',
            'monitoring.sentry.cache_ttl' => 0,
        ]);
    }

    public function test_super_admin_sees_setup_state_when_sentry_is_not_configured(): void
    {
        $superAdmin = $this->makeUser('super_admin');

        $this->actingAs($superAdmin)
            ->get('/admin/system-monitoring')
            ->assertOk()
            ->assertSee(__('admin.monitoring.setup_title'))
            ->assertSee('SENTRY_AUTH_TOKEN')
            ->assertDontSee('Total error events: 0');
    }

    public function test_clinic_admin_cannot_open_monitoring(): void
    {
        $clinic = $this->makeClinic();
        $admin = $this->makeUser('clinic_admin', $clinic->id);

        $this->actingAs($admin)
            ->get('/admin/system-monitoring')
            ->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/system-monitoring/errors')
            ->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/system-monitoring/health')
            ->assertForbidden();
    }

    public function test_other_roles_cannot_trigger_test_event(): void
    {
        $clinic = $this->makeClinic();
        $admin = $this->makeUser('clinic_admin', $clinic->id);

        $this->actingAs($admin)
            ->post('/admin/system-monitoring/test-event')
            ->assertForbidden();
    }

    public function test_clinic_admin_does_not_see_monitoring_menu(): void
    {
        $clinic = $this->makeClinic();
        $admin = $this->makeUser('clinic_admin', $clinic->id);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee(__('menu.system_monitoring'));
    }

    public function test_super_admin_sees_monitoring_menu(): void
    {
        $superAdmin = $this->makeUser('super_admin');

        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertSee(__('menu.system_monitoring'));
    }

    public function test_frontend_sdk_receives_only_public_dsn(): void
    {
        $this->configureSentry();
        config([
            'monitoring.sentry.frontend.dsn' => 'https://public@example.test/1',
            'monitoring.sentry.frontend.enabled' => true,
            'monitoring.sentry.frontend.traces_sample_rate' => 0.05,
        ]);

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin')
            ->assertOk()
            ->assertSee('id="sentry-frontend-config"', false)
            ->assertSee('https://public@example.test/1', false)
            ->assertDontSee('super-secret-token');
    }

    public function test_overview_renders_real_api_payload(): void
    {
        $this->configureSentry();
        $this->fakeSentryApi();

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring?environment=testing&period=24h')
            ->assertOk()
            ->assertSee('TimeoutException')
            ->assertSee(__('admin.monitoring.stat_unresolved'))
            ->assertSee('monitoring-trend-chart')
            ->assertDontSee('super-secret-token');
    }

    public function test_error_monitoring_page_supports_filters_and_cursor(): void
    {
        $this->configureSentry();

        Http::fake(function ($request) {
            $url = $request->url();

            if (! str_contains($url, '/issues/')) {
                return Http::response($this->statsPayload(), 200);
            }

            return Http::response([
                [
                    'id' => '42',
                    'shortId' => 'PETHEAL-42',
                    'title' => 'SQLSTATE connection refused',
                    'metadata' => ['title' => 'SQLSTATE connection refused', 'type' => 'QueryException'],
                    'culprit' => 'App\\Services\\PaymentService',
                    'level' => 'error',
                    'status' => 'unresolved',
                    'platform' => 'php',
                    'count' => '12',
                    'userCount' => 4,
                    'firstSeen' => '2026-12-01T10:00:00Z',
                    'lastSeen' => '2026-12-02T08:00:00Z',
                    'permalink' => 'https://sentry.io/organizations/petheal/issues/42/',
                ],
            ], 200, [
                'Link' => '<https://sentry.io/api/0/projects/petheal/backend/issues/?cursor=0:0:2>; rel="next"; results="true"; cursor="0:0:2"',
            ]);
        });

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring/errors?status=unresolved&level=error&q=SQLSTATE&environment=testing')
            ->assertOk()
            ->assertSee('SQLSTATE connection refused')
            ->assertSee('PETHEAL-42')
            ->assertSee('cursor=0%3A0%3A2', false);
    }

    public function test_android_platform_is_labelled_as_android(): void
    {
        $this->configureSentry();

        Http::fake(function ($request) {
            if (! str_contains($request->url(), '/issues/')) {
                return Http::response($this->statsPayload(), 200);
            }

            return Http::response([
                [
                    'id' => '77',
                    'shortId' => 'PETHEAL-77',
                    'title' => 'NullPointerException',
                    'metadata' => ['title' => 'NullPointerException', 'type' => 'NullPointerException'],
                    'culprit' => 'com.christopheraldoo.petheal.BookingScreen',
                    'level' => 'fatal',
                    'status' => 'unresolved',
                    'platform' => 'java',
                    'count' => '3',
                    'userCount' => 2,
                    'firstSeen' => '2026-12-03T01:00:00Z',
                    'lastSeen' => '2026-12-03T01:05:00Z',
                    'permalink' => 'https://sentry.io/organizations/petheal/issues/77/',
                ],
            ], 200);
        });

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring/errors?environment=testing')
            ->assertOk()
            ->assertSee('PETHEAL-77')
            ->assertSee('Android');
    }

    public function test_issue_detail_omits_sensitive_tags(): void
    {
        $this->configureSentry();

        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/events/latest/')) {
                return Http::response([
                    'eventID' => 'abcdef123456',
                    'message' => 'Unhandled exception',
                    'platform' => 'php',
                    'release' => ['version' => 'petheal@2026.12.01'],
                    'tags' => [
                        ['key' => 'environment', 'value' => 'testing'],
                        ['key' => 'password', 'value' => 'super-secret-token'],
                        ['key' => 'server_name', 'value' => 'petheal-prod-01'],
                    ],
                    'entries' => [
                        [
                            'type' => 'exception',
                            'data' => [
                                'values' => [[
                                    'type' => 'RuntimeException',
                                    'value' => 'Something failed',
                                    'stacktrace' => ['frames' => [[
                                        'filename' => 'app/Services/Foo.php',
                                        'function' => 'handle',
                                        'lineNo' => 42,
                                        'inApp' => true,
                                    ]]],
                                ]],
                            ],
                        ],
                        [
                            'type' => 'request',
                            'data' => ['url' => 'https://petheal.test/admin/bookings?token=secret', 'method' => 'GET'],
                        ],
                    ],
                ], 200);
            }

            return Http::response([
                'id' => '42',
                'shortId' => 'PETHEAL-42',
                'title' => 'Unhandled exception',
                'metadata' => ['title' => 'Unhandled exception'],
                'level' => 'error',
                'status' => 'unresolved',
                'platform' => 'php',
                'count' => '3',
                'userCount' => 1,
                'firstSeen' => '2026-12-01T10:00:00Z',
                'lastSeen' => '2026-12-02T08:00:00Z',
            ], 200);
        });

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring/errors/42?environment=testing')
            ->assertOk()
            ->assertSee('RuntimeException')
            ->assertSee('app/Services/Foo.php')
            ->assertDontSee('super-secret-token')
            // Query string request tidak dirender.
            ->assertDontSee('token=secret');
    }

    public function test_sentry_api_failure_renders_error_state_not_server_error(): void
    {
        $this->configureSentry();

        Http::fake([
            '*' => Http::response(['detail' => 'Invalid token'], 401),
        ]);

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring?environment=testing')
            ->assertOk()
            ->assertSee(__('admin.monitoring.api_error_title'))
            ->assertSee('401');
    }

    public function test_performance_and_releases_pages_render_without_tracing(): void
    {
        $this->configureSentry();

        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/sessions/')) {
                return Http::response(['groups' => []], 200);
            }
            if (str_contains($url, '/events/')) {
                return Http::response(['data' => [], 'meta' => []], 200);
            }
            if (str_contains($url, '/releases/')) {
                return Http::response([], 200);
            }

            return Http::response($this->statsPayload(), 200);
        });

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring/performance?environment=testing')
            ->assertOk()
            ->assertSee(__('admin.monitoring.perf_title'));

        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring/releases')
            ->assertOk()
            ->assertSee(__('admin.monitoring.releases_title'));
    }

    public function test_health_page_reports_runtime_checks(): void
    {
        $this->actingAs($this->makeUser('super_admin'))
            ->get('/admin/system-monitoring/health')
            ->assertOk()
            ->assertSee(__('admin.monitoring.health_local'))
            ->assertSee('Database MySQL');
    }

    public function test_sanitizer_strips_credentials_and_medical_content(): void
    {
        $event = Event::createEvent();
        $event->setRequest([
            'url' => 'https://petheal.test/admin/medical-records?search=Budi',
            'method' => 'GET',
            'data' => ['password' => 'secret', 'soap' => 'Subjective: demam'],
            'cookies' => ['session' => 'abc'],
        ]);
        $event->setExtra([
            'password' => 'secret',
            'user' => ['email' => 'budi@example.test', 'name' => 'Budi'],
            'nested' => ['access_token' => 'abc123', 'note' => 'hubungi 081234567890'],
            'diagnosis' => 'Otitis externa',
        ]);

        $result = SentrySanitizer::scrubEvent($event);

        $this->assertSame('[Filtered]', $result->getRequest()['data']);
        $this->assertSame('[Filtered]', $result->getRequest()['cookies']);
        $this->assertSame('https://petheal.test/admin/medical-records', $result->getRequest()['url']);
        $this->assertSame('[Filtered]', $result->getExtra()['password']);
        $this->assertSame('[Filtered]', $result->getExtra()['nested']['access_token']);
        $this->assertSame('[Filtered]', $result->getExtra()['diagnosis']);
        $this->assertSame('[email]', $result->getExtra()['user']['email']);
        $this->assertStringNotContainsString('081234567890', $result->getExtra()['nested']['note']);
    }

    /* --------------------------------------------------------------------- */

    private function configureSentry(): void
    {
        config([
            'monitoring.sentry.auth_token' => 'super-secret-token',
            'monitoring.sentry.organization' => 'petheal',
            'monitoring.sentry.project' => 'backend',
            'monitoring.sentry.api_base' => 'https://sentry.io/api/0',
            'monitoring.sentry.cache_ttl' => 0,
        ]);
    }

    private function fakeSentryApi(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, 'stats_v2')) {
                return Http::response($this->statsPayload(), 200);
            }

            if (str_contains($url, '/issues/')) {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
                $query = (string) ($params['query'] ?? '');

                $base = [
                    'shortId' => 'PETHEAL-7',
                    'culprit' => 'App\\Http\\Controllers\\BookingController',
                    'level' => 'error',
                    'status' => 'unresolved',
                    'platform' => 'php',
                    'count' => '7',
                    'userCount' => 3,
                    'firstSeen' => '2026-12-01T10:00:00Z',
                    'lastSeen' => '2026-12-02T09:00:00Z',
                    'permalink' => 'https://sentry.io/organizations/petheal/issues/7/',
                ];

                if (str_contains($query, 'is:unresolved')) {
                    return Http::response([[
                        'id' => '7',
                        'title' => 'TimeoutException',
                        'metadata' => ['title' => 'TimeoutException', 'type' => 'TimeoutException'],
                    ] + $base], 200);
                }

                return Http::response([
                    ['id' => '7', 'title' => 'TimeoutException', 'metadata' => ['title' => 'TimeoutException']] + $base,
                    ['id' => '8', 'title' => 'TypeError', 'metadata' => ['title' => 'TypeError']] + array_merge($base, ['status' => 'resolved']),
                ], 200);
            }

            return Http::response([], 200);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function statsPayload(): array
    {
        return [
            'intervals' => ['2026-12-01T00:00:00Z', '2026-12-01T01:00:00Z'],
            'groups' => [[
                'by' => [],
                'series' => ['sum(quantity)' => [2, 5]],
                'totals' => ['sum(quantity)' => 7],
            ]],
        ];
    }

    private function makeClinic(): Clinic
    {
        $suffix = Str::lower(Str::random(6));

        return Clinic::create([
            'name' => 'Klinik Monitoring '.$suffix,
            'slug' => 'klinik-monitoring-'.$suffix,
            'address' => 'Jl. Monitoring No. 1',
            'is_active' => true,
        ]);
    }

    private function makeUser(string $role, ?int $clinicId = null): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::create([
            'name' => 'Monitoring '.$suffix,
            'email' => 'monitoring-'.$suffix.'@test.local',
            'password' => Hash::make('password123'),
            'role' => $role,
            'clinic_id' => $clinicId,
        ]);
    }
}
