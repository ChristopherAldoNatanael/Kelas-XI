<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regresi kebijakan cache HTTP + kompresi.
 *
 * Halaman publik boleh di-cache singkat, sedangkan area admin/API privat
 * wajib `no-store` agar data medis tidak tersimpan di cache browser/proxy.
 */
class CachePolicyTest extends TestCase
{
    public function test_landing_and_public_directory_are_cacheable(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=60, public, stale-while-revalidate=120');

        $this->get('/klinik')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=120, public, stale-while-revalidate=300');

        $this->get('/privasi')
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=3600, public, stale-while-revalidate=600');
    }

    public function test_admin_and_authenticated_api_are_never_stored(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->getJson('/api/bookings')
            ->assertStatus(401)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_public_catalog_api_is_cacheable(): void
    {
        $response = $this->get('/api/public/clinics');

        $response->assertOk();
        $this->assertStringContainsString('max-age=60', (string) $response->headers->get('Cache-Control'));
    }

    public function test_html_response_is_gzipped_when_client_supports_it(): void
    {
        $response = $this->withHeaders(['Accept-Encoding' => 'gzip'])->get('/');

        $response->assertOk();
        $response->assertHeader('Content-Encoding', 'gzip');
        $this->assertStringContainsString('Accept-Encoding', (string) $response->headers->get('Vary'));
    }
}
