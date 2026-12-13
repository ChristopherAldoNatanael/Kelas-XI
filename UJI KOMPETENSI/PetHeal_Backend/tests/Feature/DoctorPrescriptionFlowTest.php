<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineStockMovement;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use App\Services\MedicineStockService;
use App\Services\PrescriptionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Resep terstruktur di portal dokter: pencarian obat, harga otomatis,
 * pemotongan stok, dan keamanan transaksi.
 *
 * Regresi yang dijaga:
 * - harga yang dikirim browser tidak pernah dipakai (selalu master obat);
 * - stok berkurang tepat sekali walau form dikirim dua kali;
 * - kegagalan di obat kedua membatalkan seluruh transaksi (tidak ada resep
 *   setengah jadi / stok terpotong sebagian);
 * - obat klinik lain ditolak validasi walau id-nya dikirim manual.
 */
class DoctorPrescriptionFlowTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;

    private Clinic $clinic;

    private Clinic $otherClinic;

    private User $doctorUser;

    private Doctor $doctor;

    private User $owner;

    private Pet $pet;

    private Service $service;

    private Booking $booking;

    private Medicine $medicine;

    private Medicine $otherClinicMedicine;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->suffix = strtolower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Resep '.$this->suffix,
            'slug' => 'resep-'.$this->suffix,
            'address' => 'Jl. Resep',
            'is_active' => true,
        ]);

        $this->otherClinic = Clinic::create([
            'name' => 'Lain '.$this->suffix,
            'slug' => 'lain-'.$this->suffix,
            'address' => 'Jl. Lain',
            'is_active' => true,
        ]);

        $this->doctorUser = User::create([
            'name' => 'dr. Resep '.$this->suffix,
            'email' => 'drresep'.$this->suffix.'@resep.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->doctor = Doctor::create([
            'user_id' => $this->doctorUser->id,
            'clinic_id' => $this->clinic->id,
            'name' => 'dr. Resep '.$this->suffix,
            'specialization' => 'Umum',
            'email' => $this->doctorUser->email,
            'is_active' => true,
            'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]);

        $this->owner = User::create([
            'name' => 'Owner Resep '.$this->suffix,
            'email' => 'ownerresep'.$this->suffix.'@resep.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
            'clinic_id' => null,
        ]);

        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Resep Pet '.$this->suffix,
            'species' => 'Cat',
            'gender' => 'male',
            'weight' => 4,
        ]);

        $this->service = Service::create([
            'name' => 'Konsultasi '.$this->suffix,
            'price' => 100000,
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
        ]);

        $this->booking = Booking::create([
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => Carbon::today()->format('Y-m-d'),
            'booking_time' => '09:00',
            'status' => 'confirmed',
            'payment_type' => 'full',
            'payment_status' => 'unpaid',
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
        ]);

        $this->medicine = Medicine::create([
            'clinic_id' => $this->clinic->id,
            'name' => 'Amoxicillin '.$this->suffix,
            'unit' => 'tablet',
            'form' => 'tablet',
            'drug_class' => 'Antibiotik',
            'is_antibiotic' => true,
            'min_stock' => 2,
            'price' => 2500,
        ]);
        app(MedicineStockService::class)->setOpeningStock($this->medicine, 10);

        $this->otherClinicMedicine = Medicine::create([
            'clinic_id' => $this->otherClinic->id,
            'name' => 'Amoxicillin Lain '.$this->suffix,
            'unit' => 'tablet',
            'min_stock' => 1,
            'price' => 900,
        ]);
        app(MedicineStockService::class)->setOpeningStock($this->otherClinicMedicine, 50);
    }

    private function stockOf(Medicine $medicine): float
    {
        return (float) $medicine->fresh()->stock;
    }

    // ---------- Pencarian obat (combobox) ----------

    public function test_search_returns_only_the_doctors_clinic_medicines(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.medicines.search', ['q' => 'Amoxicillin']))
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($this->medicine->id, $ids);
        $this->assertNotContains($this->otherClinicMedicine->id, $ids);
        $response->assertJsonPath('clinic_id', $this->clinic->id);
    }

    public function test_search_payload_carries_price_stock_and_unit(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.medicines.search', ['q' => $this->suffix]))
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $this->medicine->id);

        $this->assertNotNull($row);
        $this->assertSame(2500.0, (float) $row['price']);
        $this->assertEqualsWithDelta(10.0, (float) $row['dispensable_stock'], 0.001);
        $this->assertSame('tablet', $row['unit']);
        $this->assertTrue($row['available']);
    }

    public function test_expired_batches_are_reported_as_unavailable(): void
    {
        $expired = Medicine::create([
            'clinic_id' => $this->clinic->id,
            'name' => 'Kedaluwarsa '.$this->suffix,
            'unit' => 'tablet',
            'min_stock' => 0,
            'price' => 1000,
            'expiry_date' => Carbon::yesterday()->format('Y-m-d'),
        ]);
        app(MedicineStockService::class)->setOpeningStock($expired, 5);

        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.medicines.search', ['q' => 'Kedaluwarsa '.$this->suffix]))
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $expired->id);

        $this->assertNotNull($row);
        $this->assertFalse($row['available']);
        $this->assertEqualsWithDelta(0.0, (float) $row['dispensable_stock'], 0.001);
    }

    public function test_search_is_clinic_isolated_for_other_doctors_medicines(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.medicines.search', ['q' => 'Amoxicillin Lain']))
            ->assertOk();

        $this->assertCount(0, $response->json('data'));
    }

    public function test_search_requires_a_logged_in_doctor(): void
    {
        $this->getJson(route('doctor.medicines.search', ['q' => 'Amo']))
            ->assertRedirect(route('doctor.login'));

        $this->assertSame(0, MedicalRecord::count());
    }

    // ---------- Simpan rekam medis + resep ----------

    public function test_store_uses_master_price_and_deducts_stock_once(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Infeksi saluran napas',
                'treatment' => 'Antibiotik 5 hari',
                'cost' => 100000,
                'treatment_cost' => 0,
                // Harga palsu dari klien harus diabaikan sepenuhnya.
                'medicine_cost' => 1,
                'prescription' => [
                    [
                        'medicine_id' => $this->medicine->id,
                        'quantity' => 2,
                        'dose' => '2x1',
                        'route' => 'oral',
                        'frequency' => '2x sehari',
                        'duration_days' => 5,
                        'instruction' => 'Sesudah makan',
                        'unit_price' => 1,
                    ],
                ],
            ]);

        $record = MedicalRecord::where('booking_id', $this->booking->id)->firstOrFail();
        $response->assertRedirect(route('doctor.medical-records.show', $record->id));

        $record->refresh();
        $this->assertEqualsWithDelta(5000.0, (float) $record->medicine_cost, 0.01);
        $this->assertEqualsWithDelta(105000.0, (float) $record->total_medical_cost, 0.01);

        $item = $record->prescriptionItems()->firstOrFail();
        $this->assertEqualsWithDelta(2500.0, (float) $item->unit_price, 0.01);
        $this->assertEqualsWithDelta(2.0, (float) $item->quantity, 0.01);

        $this->assertEqualsWithDelta(8.0, $this->stockOf($this->medicine), 0.001);

        $this->assertDatabaseHas('medicine_stock_movements', [
            'medical_record_id' => $record->id,
            'medicine_id' => $this->medicine->id,
            'type' => MedicineStockMovement::TYPE_OUT,
        ]);

        // Resep mengikuti batch FEFO yang benar-benar diserahkan.
        $this->assertNotNull($item->batch_number);
    }

    public function test_insufficient_stock_rolls_back_the_whole_record(): void
    {
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Infeksi',
                'treatment' => 'Antibiotik',
                'prescription' => [
                    ['medicine_id' => $this->medicine->id, 'quantity' => 99],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, MedicalRecord::where('booking_id', $this->booking->id)->count());
        $this->assertEqualsWithDelta(10.0, $this->stockOf($this->medicine), 0.001);
        $this->assertSame(0, MedicineStockMovement::where('medicine_id', $this->medicine->id)
            ->where('type', MedicineStockMovement::TYPE_OUT)
            ->count());
    }

    public function test_second_medicine_failure_does_not_leave_a_partial_deduction(): void
    {
        $second = Medicine::create([
            'clinic_id' => $this->clinic->id,
            'name' => 'Prednison '.$this->suffix,
            'unit' => 'tablet',
            'min_stock' => 0,
            'price' => 1500,
        ]);
        app(MedicineStockService::class)->setOpeningStock($second, 1);

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Infeksi',
                'treatment' => 'Kombinasi',
                'prescription' => [
                    ['medicine_id' => $this->medicine->id, 'quantity' => 2],
                    ['medicine_id' => $second->id, 'quantity' => 5],
                ],
            ])
            ->assertSessionHas('error');

        // Obat pertama tidak boleh terpotong walau validasinya lolos lebih dulu.
        $this->assertEqualsWithDelta(10.0, $this->stockOf($this->medicine), 0.001);
        $this->assertEqualsWithDelta(1.0, $this->stockOf($second), 0.001);
        $this->assertSame(0, MedicalRecord::where('booking_id', $this->booking->id)->count());
    }

    public function test_medicine_from_another_clinic_is_rejected_by_validation(): void
    {
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Infeksi',
                'treatment' => 'Antibiotik',
                'prescription' => [
                    ['medicine_id' => $this->otherClinicMedicine->id, 'quantity' => 1],
                ],
            ])
            ->assertSessionHasErrors('prescription.0.medicine_id');

        $this->assertSame(0, MedicalRecord::where('booking_id', $this->booking->id)->count());
        $this->assertEqualsWithDelta(50.0, $this->stockOf($this->otherClinicMedicine), 0.001);
    }

    public function test_quantity_zero_with_a_selected_medicine_is_rejected(): void
    {
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Infeksi',
                'treatment' => 'Antibiotik',
                'prescription' => [
                    ['medicine_id' => $this->medicine->id, 'quantity' => 0],
                ],
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, MedicalRecord::where('booking_id', $this->booking->id)->count());
        $this->assertEqualsWithDelta(10.0, $this->stockOf($this->medicine), 0.001);
    }

    public function test_duplicate_submit_does_not_deduct_stock_twice(): void
    {
        $payload = [
            'booking_id' => $this->booking->id,
            'diagnosis' => 'Infeksi',
            'treatment' => 'Antibiotik',
            'prescription' => [
                ['medicine_id' => $this->medicine->id, 'quantity' => 3],
            ],
        ];

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), $payload)
            ->assertRedirect();

        $this->assertEqualsWithDelta(7.0, $this->stockOf($this->medicine), 0.001);

        // Kiriman kedua (retry jaringan / tombol dobel): booking sudah punya
        // rekam medis, jadi tidak boleh menambah pemotongan.
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), $payload)
            ->assertSessionHas('warning');

        $this->assertEqualsWithDelta(7.0, $this->stockOf($this->medicine), 0.001);
        $this->assertSame(1, MedicalRecord::where('booking_id', $this->booking->id)->count());
    }

    public function test_update_restores_and_reapplies_stock_without_layering(): void
    {
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Infeksi',
                'treatment' => 'Antibiotik',
                'prescription' => [
                    ['medicine_id' => $this->medicine->id, 'quantity' => 2],
                ],
            ]);

        $record = MedicalRecord::where('booking_id', $this->booking->id)->firstOrFail();
        $this->assertEqualsWithDelta(8.0, $this->stockOf($this->medicine), 0.001);

        $this->actingAs($this->doctorUser)
            ->put(route('doctor.medical-records.update', $record->id), [
                'diagnosis' => 'Infeksi (koreksi)',
                'treatment' => 'Antibiotik dosis baru',
                'prescription' => [
                    ['medicine_id' => $this->medicine->id, 'quantity' => 3],
                ],
            ])
            ->assertRedirect();

        // 10 - 3 = 7, bukan 10 - 2 - 3 = 5.
        $this->assertEqualsWithDelta(7.0, $this->stockOf($this->medicine), 0.001);

        $record->refresh();
        $this->assertEqualsWithDelta(7500.0, (float) $record->medicine_cost, 0.01);
        $this->assertSame(1, $record->prescriptionItems()->count());
    }

    public function test_prescription_service_ignores_rows_without_medicine(): void
    {
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Sehat',
                'treatment' => 'Observasi',
                'medicine_cost' => 12000,
                'prescription' => [
                    ['medicine_id' => '', 'quantity' => 1],
                ],
            ])
            ->assertRedirect();

        $record = MedicalRecord::where('booking_id', $this->booking->id)->firstOrFail();

        // Tanpa resep terstruktur, biaya obat manual tetap dihormati.
        $this->assertEqualsWithDelta(12000.0, (float) $record->medicine_cost, 0.01);
        $this->assertEqualsWithDelta(10.0, $this->stockOf($this->medicine), 0.001);
    }

    /**
     * Combobox harus bisa dipakai dua cara: KLIK untuk membuka daftar obat
     * klinik (perilaku dropdown) dan KETIK untuk menyaring. Tanpa kata kunci,
     * endpoint pencarian tetap mengembalikan daftar terurut nama.
     */
    public function test_search_without_keyword_returns_list_for_the_dropdown(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.medicines.search'))
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($this->medicine->id, $ids);
        $this->assertNotContains($this->otherClinicMedicine->id, $ids);
        $this->assertLessThanOrEqual(20, count($ids));
    }

    public function test_inactive_medicine_never_appears_in_the_dropdown(): void
    {
        $this->medicine->forceFill(['is_active' => false])->save();

        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.medicines.search'))
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertNotContains($this->medicine->id, $ids);
    }

    public function test_medical_record_form_renders_medicine_combobox(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->get(route('doctor.medical-records.create', $this->booking->id))
            ->assertOk();

        $response->assertSee('data-prescription', false);
        $response->assertSee('role="combobox"', false);
        // Kombinasi ketik + dropdown: tombol buka daftar dan petunjuknya.
        $response->assertSee('data-medicine-toggle', false);
        $response->assertSee('Klik atau ketik nama obat', false);
        $response->assertSee('data-medicine-list', false);
        $response->assertSee('Tambah obat lain', false);
        $response->assertSee(route('doctor.medicines.search'), false);
    }

    public function test_batch_stock_is_used_before_level_mirror(): void
    {
        // Dua batch ber-ED: FEFO wajib memakai batch yang paling cepat
        // kedaluwarsa, dan batch tanpa ED (stok awal) dipakai paling akhir.
        app(MedicineStockService::class)->stockInBatch(
            $this->medicine,
            5,
            'JAUH-'.$this->suffix,
            Carbon::today()->addMonths(8)->format('Y-m-d'),
            'Penerimaan ED jauh'
        );

        app(MedicineStockService::class)->stockInBatch(
            $this->medicine,
            4,
            'DEKAT-'.$this->suffix,
            Carbon::today()->addMonths(2)->format('Y-m-d'),
            'Penerimaan ED dekat'
        );

        $earliest = MedicineBatch::where('medicine_id', $this->medicine->id)
            ->whereNotNull('expiry_date')
            ->orderBy('expiry_date')
            ->firstOrFail();

        $this->assertSame('DEKAT-'.$this->suffix, $earliest->batch_number);

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.store'), [
                'booking_id' => $this->booking->id,
                'diagnosis' => 'Infeksi',
                'treatment' => 'Antibiotik',
                'prescription' => [
                    ['medicine_id' => $this->medicine->id, 'quantity' => 2],
                ],
            ])
            ->assertRedirect();

        $record = MedicalRecord::where('booking_id', $this->booking->id)->firstOrFail();
        $item = $record->prescriptionItems()->firstOrFail();

        $this->assertSame($earliest->batch_number, $item->batch_number);
        $this->assertEqualsWithDelta(17.0, $this->stockOf($this->medicine), 0.001);
        // 2 tablet x Rp 2.500 = Rp 5.000 (biaya manual 0 diabaikan saat resep
        // terisi).
        $this->assertEqualsWithDelta(
            5000.0,
            (float) app(PrescriptionService::class)->resolveMedicineCost($record, 0),
            0.01
        );
    }
}
