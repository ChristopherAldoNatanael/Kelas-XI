<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Menu sidebar berdasarkan role.
 *
 * Laporan bulanan adalah laporan per klinik. Super admin yang sedang melihat
 * ringkasan seluruh sistem tidak menampilkannya; admin klinik tetap punya
 * akses lewat sidebar.
 */
class AdminSidebarMenuTest extends TestCase
{
    use DatabaseTransactions;

    public function test_monthly_report_is_hidden_from_super_admin_sidebar(): void
    {
        $superAdmin = $this->makeUser('super_admin');

        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('Laporan Bulanan')
            ->assertDontSee('Ruang Klinis');
    }

    public function test_monthly_report_stays_in_clinic_admin_sidebar(): void
    {
        $clinic = Clinic::create([
            'name' => 'Klinik Sidebar '.Str::random(4),
            'slug' => 'klinik-sidebar-'.Str::lower(Str::random(6)),
            'address' => 'Jl. Menu No. 1',
            'is_active' => true,
        ]);

        $admin = $this->makeUser('clinic_admin', $clinic->id);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Laporan Bulanan')
            ->assertDontSee('Ruang Klinis');
    }

    public function test_super_admin_management_link_only_for_super_admin(): void
    {
        $clinic = Clinic::create([
            'name' => 'Klinik Sidebar '.Str::random(4),
            'slug' => 'klinik-sidebar-'.Str::lower(Str::random(6)),
            'address' => 'Jl. Menu No. 2',
            'is_active' => true,
        ]);

        $superAdmin = $this->makeUser('super_admin');
        $clinicAdmin = $this->makeUser('clinic_admin', $clinic->id);

        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Akun Super Admin');

        $this->actingAs($clinicAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('Akun Super Admin');
    }

    /**
     * Urutan grup sidebar super admin: Ringkasan → Klinik & Akses → Data &
     * Katalog Global → Pengawasan Sistem → Pengaturan, dengan setiap item di
     * bawah grup yang benar. Dijaga sebagai tes supaya menu tidak kembali
     * berdesakan dalam satu daftar panjang.
     */
    public function test_super_admin_sidebar_is_grouped_by_domain_in_order(): void
    {
        $superAdmin = $this->makeUser('super_admin');

        $this->actingAs($superAdmin)
            ->get('/admin')
            ->assertOk()
            ->assertSeeInOrder([
                'Ringkasan',
                'Ringkasan Sistem',
                'Klinik & Akses',
                'Permintaan Gabung',
                'Akun Super Admin',
                'Data & Katalog Global',
                'Kategori Layanan',
                'Kategori Produk',
                'Katalog Bank',
                'Merchant Klinik',
                'Rekening Refund',
                'Pengawasan Sistem',
                'System Monitoring',
                'Log Audit',
                'Pengaturan',
                'Pengaturan Pembayaran',
                'Template Notifikasi',
            ])
            // Mode ringkasan sistem: menu operasional per klinik (termasuk
            // grup Pet Shop) tidak ditampilkan, hanya konfigurasi globalnya.
            ->assertDontSee('Penjualan Produk')
            ->assertDontSee('Antrian');
    }

    /** Di dalam konteks klinik: menu operasional dulu, lalu grup platform. */
    public function test_super_admin_in_clinic_context_sees_operations_before_platform(): void
    {
        $clinic = Clinic::create([
            'name' => 'Klinik Konteks '.Str::random(4),
            'slug' => 'klinik-konteks-'.Str::lower(Str::random(6)),
            'address' => 'Jl. Konteks No. 1',
            'is_active' => true,
        ]);

        $superAdmin = $this->makeUser('super_admin');

        $this->actingAs($superAdmin)
            ->withSession(['current_clinic_id' => $clinic->id])
            ->get('/admin')
            ->assertOk()
            ->assertSeeInOrder([
                'Operasional',
                'Klinis',
                'Keuangan & Penjualan',
                'Penjualan Produk',
                'Klinik & Akses',
                'Data & Katalog Global',
                'Pengawasan Sistem',
                'Pengaturan',
            ]);
    }

    /** Peran klinik tidak melihat grup platform sama sekali. */
    public function test_clinic_admin_sidebar_has_no_platform_groups(): void
    {
        $clinic = Clinic::create([
            'name' => 'Klinik Sidebar '.Str::random(4),
            'slug' => 'klinik-sidebar-'.Str::lower(Str::random(6)),
            'address' => 'Jl. Menu No. 3',
            'is_active' => true,
        ]);

        $admin = $this->makeUser('clinic_admin', $clinic->id);

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSeeInOrder(['Administrasi', 'Log Audit', 'Laporan Bulanan'])
            ->assertDontSee('Klinik & Akses')
            ->assertDontSee('Data & Katalog Global')
            ->assertDontSee('Pengawasan Sistem')
            ->assertDontSee('Akun Super Admin');
    }

    private function makeUser(string $role, ?int $clinicId = null): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::create([
            'name' => 'Menu '.$suffix,
            'email' => 'menu-'.$suffix.'@sidebar.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => $role,
            'clinic_id' => $clinicId,
        ]);
    }
}
