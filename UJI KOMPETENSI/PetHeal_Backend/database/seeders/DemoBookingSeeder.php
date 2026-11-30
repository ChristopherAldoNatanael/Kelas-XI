<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data demo check-in & nomor antrian untuk satu akun Android, dibuat di dua
 * klinik sekaligus supaya tombol "Panggil" bisa didemokan baik dari akun
 * admin/dokter PetHeal Pusat maupun KucingGarong.
 *
 * Jalankan:
 *   php artisan db:seed --class=DemoBookingSeeder
 *
 * Aman diulang: hanya baris milik akun demo yang berawalan "[DEMO]" yang
 * dihapus lalu dibuat ulang. Booking nyata tidak pernah disentuh.
 */
class DemoBookingSeeder extends Seeder
{
    /** Akun yang dipakai di aplikasi Android untuk demo. */
    private const DEMO_EMAIL = 'christopher.aldo1@smk.belajar.id';

    /** Penanda baris demo agar bisa dibersihkan tanpa menyentuh data asli. */
    private const MARKER = '[DEMO]';

    /**
     * Klinik + dokter yang punya akun portal untuk demo panggil antrian.
     * (clinic_id, doctor_id)
     */
    private const TARGETS = [
        [1, 1961],     // Klinik PetHeal Pusat  → Dr. Christopher Aldo Natanael
        [2577, 1962],  // KucingGarong          → Dr. Christopher Aldo Natanael
    ];

    public function run(): void
    {
        $user = User::where('email', self::DEMO_EMAIL)->first();

        if (! $user) {
            $this->command?->error('Akun demo tidak ditemukan: ' . self::DEMO_EMAIL);

            return;
        }

        $pet = Pet::where('user_id', $user->id)->orderBy('id')->first();

        if (! $pet) {
            $pet = Pet::create([
                'user_id' => $user->id,
                'name' => 'Harimau',
                'species' => 'Kucing',
                'gender' => 'male',
            ]);

            $this->command?->info('Hewan demo dibuat: #' . $pet->id . ' ' . $pet->name);
        }

        $removed = Booking::where('user_id', $user->id)
            ->where('notes', 'like', self::MARKER . '%')
            ->delete();

        if ($removed > 0) {
            $this->command?->info("Booking demo lama dihapus: {$removed} baris.");
        }

        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();
        $created = [];

        foreach (self::TARGETS as [$clinicId, $doctorId]) {
            $clinic = Clinic::find($clinicId);
            $doctor = Doctor::where('clinic_id', $clinicId)->whereKey($doctorId)->first();

            if (! $clinic || ! $doctor) {
                $this->command?->warn("Lewati klinik #{$clinicId}: dokter #{$doctorId} tidak ditemukan.");

                continue;
            }

            // Minimal 4 layanan aktif milik klinik ini untuk variasi demo.
            $services = Service::where('clinic_id', $clinicId)
                ->where('is_active', true)
                ->orderBy('id')
                ->limit(4)
                ->get();

            if ($services->count() < 3) {
                $this->command?->warn("Lewati klinik #{$clinicId}: layanan aktif kurang dari 3.");

                continue;
            }

            $s1 = $services[0];
            $s2 = $services[1] ?? $s1;
            $s3 = $services[2] ?? $s1;
            $s4 = $services[3] ?? $s1;
            $short = $clinic->name;

            $rows = [
                // ── HARI INI: siap check-in → nomor antrian berurutan ──
                [
                    'date' => $today, 'time' => '09:00', 'service' => $s1,
                    'status' => 'confirmed', 'method' => 'QRIS',
                    'type' => 'full', 'paid' => (float) $s1->price,
                    'payment_status' => 'paid',
                    'notes' => self::MARKER . " {$short} hari ini 1 — check-in sekarang (lunas)",
                ],
                [
                    'date' => $today, 'time' => '10:00', 'service' => $s2,
                    'status' => 'confirmed', 'method' => 'GoPay',
                    'type' => 'full', 'paid' => (float) $s2->price,
                    'payment_status' => 'paid',
                    'notes' => self::MARKER . " {$short} hari ini 2 — check-in sekarang (lunas)",
                ],
                [
                    'date' => $today, 'time' => '11:00', 'service' => $s3,
                    'status' => 'confirmed', 'method' => 'QRIS',
                    'type' => 'dp', 'paid' => round((float) $s3->price / 2),
                    'payment_status' => 'dp_paid',
                    'notes' => self::MARKER . " {$short} hari ini 3 — DP sudah dibayar, sisa bisa dilunasi",
                ],
                // ── BESOK ──
                [
                    'date' => $tomorrow, 'time' => '09:30', 'service' => $s4,
                    'status' => 'confirmed', 'method' => 'BCA Virtual Account',
                    'type' => 'full', 'paid' => (float) $s4->price,
                    'payment_status' => 'paid',
                    'notes' => self::MARKER . " {$short} besok 1 — sudah dikonfirmasi",
                ],
                [
                    'date' => $tomorrow, 'time' => '13:00', 'service' => $s1,
                    'status' => 'pending', 'method' => null,
                    'type' => 'full', 'paid' => 0.0,
                    'payment_status' => 'unpaid',
                    'notes' => self::MARKER . " {$short} besok 2 — menunggu konfirmasi klinik",
                ],
            ];

            foreach ($rows as $row) {
                /** @var Service $serviceRow */
                $serviceRow = $row['service'];
                $total = (float) $serviceRow->price;
                $paid = (float) $row['paid'];
                $dp = $row['type'] === 'dp' ? round($total / 2) : 0.0;

                $created[] = Booking::create([
                    'user_id' => $user->id,
                    'created_by_user_id' => $user->id,
                    'pet_id' => $pet->id,
                    'doctor_id' => $doctor->id,
                    'service_id' => $serviceRow->id,
                    'clinic_id' => $clinicId,
                    'booking_date' => $row['date'],
                    'booking_time' => $row['time'],
                    'status' => $row['status'],
                    'notes' => $row['notes'],
                    'service_type' => 'consultation',
                    'payment_method' => $row['method'],
                    'payment_type' => $row['type'],
                    'dp_amount' => $dp,
                    'total_amount' => $total,
                    'paid_amount' => $paid,
                    'remaining_amount' => max(0, $total - $paid),
                    'payment_status' => $row['payment_status'],
                    'payment_date' => $paid > 0 ? now() : null,
                    'confirmed_at' => $row['status'] === 'confirmed' ? now() : null,
                ]);
            }

            // Riwayat kunjungan lampau + rekam medis final, supaya saat dokter
            // membuka "Rekam Medis Baru" panel riwayat hewan berisi data nyata
            // untuk dianalisa (bukan kosong).
            $pastVisits = [
                [
                    'days_ago' => 34,
                    'service' => $s2,
                    'diagnosis' => 'Gastroenteritis ringan (muntah dan diare 2 hari)',
                    'treatment' => 'Rehidrasi cairan infus, antiemetik, dan diet lambung selama 3 hari.',
                    'medicine' => 'Metoclopramide 0,5 mg/kg tiap 12 jam (3 hari); probiotik 1 sachet/hari.',
                    'next_visit' => today()->subDays(27)->toDateString(),
                ],
                [
                    'days_ago' => 12,
                    'service' => $s1,
                    'diagnosis' => 'Pemeriksaan umum: kondisi stabil, nafsu makan normal',
                    'treatment' => 'Pemeriksaan fisik lengkap, penimbangan, dan vaksinasi ulangan.',
                    'medicine' => 'Vitamin B kompleks 1 ml intramuskular (single dose).',
                    'next_visit' => today()->addDays(6)->toDateString(),
                ],
            ];

            foreach ($pastVisits as $index => $visit) {
                /** @var Service $pastService */
                $pastService = $visit['service'];
                $visitDate = today()->subDays((int) $visit['days_ago'])->toDateString();

                $pastBooking = Booking::create([
                    'user_id' => $user->id,
                    'created_by_user_id' => $user->id,
                    'pet_id' => $pet->id,
                    'doctor_id' => $doctor->id,
                    'service_id' => $pastService->id,
                    'clinic_id' => $clinicId,
                    'booking_date' => $visitDate,
                    'booking_time' => $index === 0 ? '10:00' : '14:00',
                    'status' => 'completed',
                    'notes' => self::MARKER . " {$short} riwayat kunjungan " . ($index + 1),
                    'service_type' => 'consultation',
                    'payment_method' => 'QRIS',
                    'payment_type' => 'full',
                    'dp_amount' => 0,
                    'total_amount' => (float) $pastService->price,
                    'paid_amount' => (float) $pastService->price,
                    'remaining_amount' => 0,
                    'payment_status' => 'paid',
                    'payment_date' => now()->subDays((int) $visit['days_ago']),
                    'confirmed_at' => now()->subDays((int) $visit['days_ago']),
                    'completed_at' => now()->subDays((int) $visit['days_ago']),
                ]);

                $pastRecord = MedicalRecord::create([
                    'booking_id' => $pastBooking->id,
                    'pet_id' => $pet->id,
                    'doctor_id' => $doctor->id,
                    'clinic_id' => $clinicId,
                    'status' => MedicalRecord::STATUS_FINAL,
                    'created_by' => $doctor->user_id,
                    'finalized_at' => now()->subDays((int) $visit['days_ago']),
                    'finalized_by' => $doctor->user_id,
                    'subjective' => 'Pemilik melaporkan kondisi hewan sebelum kunjungan.',
                    'objective' => 'Pemeriksaan fisik: suhu, denyut, dan berat badan dicatat.',
                    'assessment' => $visit['diagnosis'],
                    'plan' => $visit['treatment'],
                    'diagnosis' => $visit['diagnosis'],
                    'treatment' => $visit['treatment'],
                    'medicine' => $visit['medicine'],
                    'notes' => self::MARKER . ' riwayat demo untuk panel riwayat rekam medis',
                    'next_visit_date' => $visit['next_visit'],
                ]);

                // Resep terstruktur supaya panel riwayat menampilkan tabel obat
                // yang sama seperti saat dokter menginputnya.
                $pastRecord->prescriptionItems()->createMany([
                    [
                        'medicine_name' => 'Amoxicillin',
                        'dose' => '0,5 ml',
                        'frequency' => '2x sehari',
                        'duration_days' => 5,
                        'quantity' => 10,
                        'instruction' => 'Diberikan setelah makan',
                    ],
                    [
                        'medicine_name' => 'Probiotik',
                        'dose' => '1 sachet',
                        'frequency' => '1x sehari',
                        'duration_days' => 5,
                        'quantity' => 5,
                        'instruction' => 'Campur ke makanan',
                    ],
                ]);

                $created[] = $pastBooking;
            }
        }

        $this->command?->info('Data demo check-in & antrian siap untuk ' . self::DEMO_EMAIL);
        $this->command?->table(
            ['ID', 'Klinik', 'Tanggal', 'Jam', 'Status', 'Pembayaran', 'Layanan'],
            Booking::with(['service', 'clinic'])
                ->whereIn('id', collect($created)->pluck('id'))
                ->orderBy('clinic_id')->orderBy('booking_date')->orderBy('booking_time')
                ->get()
                ->map(fn (Booking $b) => [
                    $b->id,
                    $b->clinic?->name,
                    substr((string) $b->booking_date, 0, 10),
                    $b->booking_time,
                    $b->status,
                    $b->payment_status . ' (sisa Rp' . number_format((float) $b->remaining_amount, 0, ',', '.') . ')',
                    $b->service?->name,
                ])->all()
        );

        $this->command?->line('Login admin klinik 1 : nael@gmail.com');
        $this->command?->line('Login dokter klinik 1: limzyy9@gmail.com');
        $this->command?->line('Login admin klinik 2577 : crispybite123@gmail.com');
        $this->command?->line('Login dokter klinik 2577: christopheraldo26@gmail.com');
        $this->command?->line('Setelah pasien check-in di aplikasi, tombol "Panggil" muncul di /admin/queue dan /doctor/queue (juga di detail booking).');
    }
}
