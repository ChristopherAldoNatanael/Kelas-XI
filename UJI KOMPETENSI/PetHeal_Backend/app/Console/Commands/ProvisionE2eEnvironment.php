<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

/**
 * Menyiapkan data deterministik untuk test E2E (Playwright).
 *
 * Kenapa command, bukan seeder biasa:
 * - Test E2E butuh akun dengan 2FA yang SUDAH aktif dan rahasia TOTP yang
 *   diketahui, supaya login bisa diotomatiskan tanpa email.
 * - Data dibuat idempoten: menjalankan berulang tidak menggandakan klinik.
 * - Command ini menolak berjalan di luar local/testing supaya kredensial uji
 *   tidak pernah muncul di server produksi.
 *
 * Hasil juga ditulis ke storage/app/e2e/credentials.json untuk dibaca
 * Playwright (email, password, secret TOTP, slug klinik, nama hewan).
 */
class ProvisionE2eEnvironment extends Command
{
    protected $signature = 'petheal:e2e-provision';

    protected $description = 'Siapkan klinik + akun + booking tetap untuk test E2E (hanya local/testing).';

    /** Rahasia TOTP tetap (base32). Dipakai test untuk menghitung kode 6 digit. */
    private const TOTP_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public const ADMIN_EMAIL = 'e2e-admin@petheal.test';

    public const ADMIN_PASSWORD = 'HarimauLiat2026';

    public const DOCTOR_EMAIL = 'e2e-doctor@petheal.test';

    public const OWNER_EMAIL = 'e2e-owner@petheal.test';

    public const CLINIC_SLUG = 'e2e-clinic';

    public const PET_NAME = 'Bulu E2E';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Command ini hanya boleh jalan di APP_ENV=local atau testing.');

            return self::FAILURE;
        }

        $this->info('Menyiapkan data E2E...');

        DB::transaction(function (): void {
            $clinic = Clinic::updateOrCreate(
                ['slug' => self::CLINIC_SLUG],
                [
                    'name' => 'Klinik E2E PetHeal',
                    'address' => 'Jl. Pengujian Otomatis No. 1',
                    'phone' => '0210000001',
                    'email' => 'e2e-clinic@petheal.test',
                    'primary_color' => '#18C964',
                    'is_active' => true,
                ]
            );

            $admin = User::updateOrCreate(
                ['email' => self::ADMIN_EMAIL],
                [
                    'name' => 'Admin E2E',
                    'password' => Hash::make(self::ADMIN_PASSWORD),
                    'role' => 'clinic_admin',
                    'clinic_id' => $clinic->id,
                    'email_verified_at' => now(),
                    'disabled_at' => null,
                ]
            );

            // Atribut istimewa (2FA, kebijakan sandi) tidak mass-assignable
            // pada model tersimpan — harus forceFill (audit C1).
            $admin->forceFill([
                'password_policy_version' => StrongPassword::POLICY_VERSION,
                'two_factor_secret' => self::TOTP_SECRET,
                'two_factor_confirmed_at' => now(),
            ])->save();

            $doctorUser = User::updateOrCreate(
                ['email' => self::DOCTOR_EMAIL],
                [
                    'name' => 'drh. E2E',
                    'password' => Hash::make(self::ADMIN_PASSWORD),
                    'role' => 'doctor',
                    'clinic_id' => $clinic->id,
                    'email_verified_at' => now(),
                    'disabled_at' => null,
                ]
            );

            $doctorUser->forceFill([
                'password_policy_version' => StrongPassword::POLICY_VERSION,
            ])->save();

            $doctor = Doctor::updateOrCreate(
                ['clinic_id' => $clinic->id, 'name' => 'drh. E2E'],
                [
                    'user_id' => $doctorUser->id,
                    'specialization' => 'Umum',
                    'phone' => '081200000001',
                    'email' => self::DOCTOR_EMAIL,
                    'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
                    'start_time' => '08:00:00',
                    'end_time' => '17:00:00',
                    'is_active' => true,
                ]
            );

            $service = Service::updateOrCreate(
                ['clinic_id' => $clinic->id, 'name' => 'Konsultasi E2E'],
                [
                    'description' => 'Layanan khusus pengujian otomatis.',
                    'price' => 100000,
                    'duration' => 30,
                    'category' => 'Konsultasi',
                    'is_active' => true,
                ]
            );

            $owner = User::updateOrCreate(
                ['email' => self::OWNER_EMAIL],
                [
                    'name' => 'Pemilik E2E',
                    'password' => Hash::make(self::ADMIN_PASSWORD),
                    'role' => 'user',
                    'clinic_id' => null,
                    'email_verified_at' => now(),
                ]
            );

            $pet = Pet::updateOrCreate(
                ['user_id' => $owner->id, 'name' => self::PET_NAME],
                [
                    'species' => 'Kucing',
                    'breed' => 'Domestik',
                    'gender' => 'male',
                    'date_of_birth' => Carbon::now()->subYears(2)->toDateString(),
                    'notes' => 'Data uji otomatis.',
                ]
            );

            $date = Carbon::today()->toDateString();

            Booking::updateOrCreate(
                [
                    'clinic_id' => $clinic->id,
                    'pet_id' => $pet->id,
                    'booking_date' => $date,
                ],
                [
                    'user_id' => $owner->id,
                    'doctor_id' => $doctor->id,
                    'service_id' => $service->id,
                    'booking_time' => '09:00:00',
                    'status' => 'pending',
                    'notes' => 'Booking tetap untuk test E2E.',
                    'service_type' => 'consultation',
                    'payment_type' => 'full',
                    'total_amount' => 100000,
                    'dp_amount' => 0,
                    'paid_amount' => 0,
                    'remaining_amount' => 100000,
                    'payment_status' => 'unpaid',
                ]
            );
        });

        $payload = [
            'base_url' => config('app.url'),
            'clinic_slug' => self::CLINIC_SLUG,
            'pet_name' => self::PET_NAME,
            'admin' => [
                'email' => self::ADMIN_EMAIL,
                'password' => self::ADMIN_PASSWORD,
                'totp_secret' => self::TOTP_SECRET,
            ],
            'doctor' => [
                'email' => self::DOCTOR_EMAIL,
                'password' => self::ADMIN_PASSWORD,
            ],
            'owner' => [
                'email' => self::OWNER_EMAIL,
                'password' => self::ADMIN_PASSWORD,
            ],
        ];

        // Disimpan eksplisit di storage/app/e2e (bukan disk 'local') supaya
        // letaknya sama di semua versi Laravel dan mudah dibaca Playwright.
        $credentialsPath = storage_path('app/e2e/credentials.json');
        File::ensureDirectoryExists(dirname($credentialsPath), 0700);
        File::put($credentialsPath, json_encode($payload, JSON_PRETTY_PRINT));
        @chmod($credentialsPath, 0600);

        $this->info('Selesai. Kredensial: storage/app/e2e/credentials.json');
        $this->line('  admin : '.self::ADMIN_EMAIL.' / '.self::ADMIN_PASSWORD.' (+2FA)');
        $this->line('  klinik: '.self::CLINIC_SLUG);

        return self::SUCCESS;
    }
}
