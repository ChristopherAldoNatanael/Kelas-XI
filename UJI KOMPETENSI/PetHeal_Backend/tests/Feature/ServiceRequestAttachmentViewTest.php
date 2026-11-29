<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Pet;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Foto permintaan layanan harus bisa PRATINJAU di web admin, bukan hanya
 * terunduh. Route yang sama juga tidak boleh membocorkan berkas ke klinik lain.
 */
class ServiceRequestAttachmentViewTest extends TestCase
{
    use DatabaseTransactions;

    private Clinic $clinic;
    private Clinic $otherClinic;
    private User $admin;
    private User $otherAdmin;
    private User $owner;
    private Pet $pet;
    private ServiceRequest $serviceRequest;
    private ServiceRequestAttachment $attachment;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $suffix = strtolower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Klinik Foto ' . $suffix,
            'slug' => 'klinik-foto-' . $suffix,
            'address' => 'Jl. Foto',
            'is_active' => true,
        ]);
        $this->otherClinic = Clinic::create([
            'name' => 'Klinik Lain ' . $suffix,
            'slug' => 'klinik-lain-' . $suffix,
            'address' => 'Jl. Lain',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'Admin Foto',
            'email' => 'admin-foto-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'clinic_admin',
            'clinic_id' => $this->clinic->id,
        ]);
        $this->otherAdmin = User::create([
            'name' => 'Admin Klinik Lain',
            'email' => 'admin-lain-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'clinic_admin',
            'clinic_id' => $this->otherClinic->id,
        ]);
        $this->owner = User::create([
            'name' => 'Pemilik Foto',
            'email' => 'owner-foto-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Foto Pet',
            'species' => 'Cat',
            'gender' => 'female',
        ]);

        $this->serviceRequest = ServiceRequest::create([
            'code' => 'SR-FOTO-' . strtoupper(Str::random(5)),
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'clinic_id' => $this->clinic->id,
            'need_type' => 'consultation',
            'complaint' => 'Ada luka pada kaki yang perlu diperiksa.',
            'status' => ServiceRequest::STATUS_SUBMITTED,
        ]);

        $path = 'service-requests/' . $this->serviceRequest->id . '/luka.jpg';
        Storage::disk('local')->put($path, 'fake-image-bytes');

        $this->attachment = ServiceRequestAttachment::create([
            'service_request_id' => $this->serviceRequest->id,
            'user_id' => $this->owner->id,
            'path' => $path,
            'original_name' => 'luka.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 16,
        ]);
    }

    public function test_admin_can_see_gallery_and_preview_photo_inline(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.service-requests.show', $this->serviceRequest->id))
            ->assertOk()
            ->assertSee('Foto pendukung')
            ->assertSee('luka.jpg');

        $response = $this->actingAs($this->admin)
            ->get(route('admin.service-requests.attachment', [
                $this->serviceRequest->id,
                $this->attachment->id,
            ]));

        $response->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'inline',
            strtolower((string) $response->headers->get('Content-Disposition'))
        );
    }

    public function test_other_clinic_cannot_open_photo(): void
    {
        $this->actingAs($this->otherAdmin)
            ->get(route('admin.service-requests.attachment', [
                $this->serviceRequest->id,
                $this->attachment->id,
            ]))
            ->assertNotFound();
    }
}
