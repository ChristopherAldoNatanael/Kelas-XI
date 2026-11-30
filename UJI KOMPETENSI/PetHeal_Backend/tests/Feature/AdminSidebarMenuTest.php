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
            'name' => 'Klinik Sidebar ' . Str::random(4),
            'slug' => 'klinik-sidebar-' . Str::lower(Str::random(6)),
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

    private function makeUser(string $role, ?int $clinicId = null): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::create([
            'name' => 'Menu ' . $suffix,
            'email' => 'menu-' . $suffix . '@sidebar.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'clinic_id' => $clinicId,
        ]);
    }
}
