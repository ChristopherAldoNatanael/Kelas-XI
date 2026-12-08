<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Penjaga kontrak API.
 *
 * `public/openapi.json` dihasilkan Scramble dari route + controller yang
 * sebenarnya. Test ini memastikan berkas itu:
 *   1. ada dan JSON-nya sah (OpenAPI 3.1),
 *   2. memuat SEMUA route `/api/*` (tidak ada endpoint yang lolos diam-diam),
 *   3. mendeklarasikan Bearer auth,
 *   4. memuat endpoint inti yang dipakai aplikasi Android.
 *
 * Bila test ini gagal setelah route diubah, regenerasi dengan:
 *   php artisan scramble:export --path=public/openapi.json
 */
class OpenApiContractTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $spec;

    private const HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    protected function setUp(): void
    {
        parent::setUp();

        $path = base_path('public/openapi.json');
        $this->assertFileExists($path, 'public/openapi.json tidak ada. Jalankan: php artisan scramble:export --path=public/openapi.json');

        $decoded = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($decoded, 'public/openapi.json bukan JSON yang sah.');
        $this->spec = $decoded;
    }

    public function test_berkas_adalah_openapi_3_1_yang_sah(): void
    {
        $this->assertArrayHasKey('openapi', $this->spec);
        $this->assertStringStartsWith('3.1', (string) $this->spec['openapi']);

        $this->assertArrayHasKey('info', $this->spec);
        $this->assertNotEmpty($this->spec['info']['title'] ?? null);
        $this->assertNotEmpty($this->spec['info']['version'] ?? null);

        $this->assertArrayHasKey('paths', $this->spec);
        $this->assertGreaterThanOrEqual(100, count($this->spec['paths']));
    }

    public function test_setiap_route_api_terdokumentasi(): void
    {
        $documented = [];

        foreach ($this->spec['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                if (! in_array($method, self::HTTP_METHODS, true)) {
                    continue;
                }

                $documented[] = $this->normalize(strtoupper($method).' /api'.$path);
            }
        }

        $actual = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                $method = strtolower($method);

                if (! in_array($method, self::HTTP_METHODS, true)) {
                    continue;
                }

                $actual[] = $this->normalize(strtoupper($method).' /'.$route->uri());
            }
        }

        $missing = array_values(array_diff(array_unique($actual), array_unique($documented)));

        $this->assertSame(
            [],
            $missing,
            "Route berikut belum masuk public/openapi.json:\n - ".implode("\n - ", $missing)
        );
    }

    public function test_bearer_auth_dideklarasikan(): void
    {
        $schemes = $this->spec['components']['securitySchemes'] ?? [];

        $this->assertArrayHasKey('http', $schemes, 'Skema keamanan Bearer tidak ada di spesifikasi.');
        $this->assertSame('http', $schemes['http']['type'] ?? null);
        $this->assertSame('bearer', $schemes['http']['scheme'] ?? null);
    }

    public function test_endpoint_inti_aplikasi_android_ada(): void
    {
        $paths = array_keys($this->spec['paths']);

        foreach ([
            '/auth/login',
            '/auth/register',
            '/pets',
            '/bookings',
            '/medical-records',
            '/payment-methods',
            '/public/clinics',
        ] as $expected) {
            $this->assertContains($expected, $paths, "Endpoint inti {$expected} tidak ada di spesifikasi.");
        }
    }

    /**
     * Samakan nama parameter ({id}, {pet}, {booking}) supaya perbandingan
     * route dan spesifikasi tidak gagal hanya karena beda nama variabel.
     *
     * PATCH dan PUT diperlakukan sama: `apiResource` Laravel mendaftarkan
     * keduanya ke satu action, sedangkan Scramble menuliskan PUT saja.
     */
    private function normalize(string $uri): string
    {
        $uri = (string) preg_replace('/\{[^}]+\}/', '{}', $uri);

        return (string) preg_replace('/^PATCH /', 'PUT ', $uri);
    }
}
