<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\LabResult;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pemilik hanya boleh melihat hasil laboratorium yang sudah diverifikasi.
 * Hasil preliminary tidak boleh bocor lewat API.
 */
class OwnerLabResultTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_sees_only_verified_lab_results_for_own_pet(): void
    {
        $suffix = strtolower(Str::random(6));
        $owner = User::create([
            'name' => 'Pemilik Lab',
            'email' => 'lab-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
        $other = User::create([
            'name' => 'Pemilik Lain',
            'email' => 'lab-other-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
        $clinic = Clinic::create([
            'name' => 'Klinik Lab ' . $suffix,
            'slug' => 'klinik-lab-' . $suffix,
            'address' => 'Jl. Lab',
            'is_active' => true,
        ]);
        $doctor = Doctor::create([
            'name' => 'Dr Lab ' . $suffix,
            'specialization' => 'Umum',
            'is_active' => true,
            'clinic_id' => $clinic->id,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'available_days' => ['monday'],
        ]);
        $pet = Pet::create([
            'user_id' => $owner->id,
            'name' => 'Milo Lab',
            'species' => 'Cat',
            'gender' => 'male',
        ]);
        $otherPet = Pet::create([
            'user_id' => $other->id,
            'name' => 'Bruno Lab',
            'species' => 'Dog',
            'gender' => 'male',
        ]);

        $record = MedicalRecord::create([
            'pet_id' => $pet->id,
            'doctor_id' => $doctor->id,
            'clinic_id' => $clinic->id,
            'diagnosis' => 'Observasi',
            'treatment' => 'Cek darah',
        ]);
        $otherRecord = MedicalRecord::create([
            'pet_id' => $otherPet->id,
            'doctor_id' => $doctor->id,
            'clinic_id' => $clinic->id,
            'diagnosis' => 'Observasi',
            'treatment' => 'Cek darah',
        ]);

        $order = LabOrder::create([
            'clinic_id' => $clinic->id,
            'medical_record_id' => $record->id,
            'ordered_at' => now(),
            'priority' => LabOrder::PRIORITY_ROUTINE,
            'status' => LabOrder::STATUS_COMPLETED,
        ]);
        $item = LabOrderItem::create([
            'clinic_id' => $clinic->id,
            'lab_order_id' => $order->id,
            'test_code' => 'CBC',
            'test_name' => 'Darah Lengkap',
            'specimen_type' => 'Darah',
            'status' => LabOrderItem::STATUS_RESULTED,
        ]);

        LabResult::create([
            'clinic_id' => $clinic->id,
            'medical_record_id' => $record->id,
            'lab_order_id' => $order->id,
            'lab_order_item_id' => $item->id,
            'test_name' => 'Darah Lengkap',
            'parameter' => 'Hemoglobin',
            'value' => '9.1',
            'unit' => 'g/dL',
            'reference_range' => '12-18',
            'reference_status' => LabResult::REFERENCE_MATCHED,
            'flag' => 'low',
            'status' => LabResult::STATUS_VERIFIED,
            'resulted_at' => now(),
            'verified_at' => now(),
        ]);
        LabResult::create([
            'clinic_id' => $clinic->id,
            'medical_record_id' => $record->id,
            'lab_order_id' => $order->id,
            'lab_order_item_id' => $item->id,
            'test_name' => 'Darah Lengkap',
            'parameter' => 'Leukosit',
            'value' => '12.0',
            'unit' => '10^3/uL',
            'status' => LabResult::STATUS_PRELIMINARY,
            'resulted_at' => now(),
        ]);
        LabResult::create([
            'clinic_id' => $clinic->id,
            'medical_record_id' => $otherRecord->id,
            'test_name' => 'Darah Lengkap',
            'parameter' => 'Hemoglobin',
            'value' => '14.0',
            'unit' => 'g/dL',
            'status' => LabResult::STATUS_VERIFIED,
            'resulted_at' => now(),
            'verified_at' => now(),
        ]);

        $token = $owner->createToken('lab-owner')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->getJson('/api/lab-results');

        $response->assertOk()
            ->assertJsonPath('data.0.pet.name', 'Milo Lab')
            ->assertJsonPath('data.0.has_abnormal', true)
            ->assertJsonCount(1, 'data.0.items')
            ->assertJsonPath('data.0.items.0.parameter', 'Hemoglobin')
            ->assertJsonPath('data.0.items.0.status', LabResult::STATUS_VERIFIED);

        $payload = $response->json('data');
        $this->assertCount(1, $payload, 'Hasil hewan lain dan hasil preliminary tidak boleh tampil.');
        $this->assertSame('Hemoglobin', $payload[0]['items'][0]['parameter']);
    }
}
