<?php

namespace Tests\Feature;

use App\Models\Pet;
use App\Models\User;
use App\Models\Vaccination;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class VaccinationCertificateTest extends TestCase
{
    use DatabaseTransactions;

    private function owner(string $suffix): User
    {
        return User::create([
            'name' => 'Pemilik Vaksin ' . $suffix,
            'email' => 'vax-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
    }

    public function test_owner_can_download_vaccination_certificate(): void
    {
        $suffix = strtolower(Str::random(6));
        $owner = $this->owner($suffix);
        $pet = Pet::create([
            'user_id' => $owner->id,
            'name' => 'Mochi Vaksin',
            'species' => 'Cat',
            'gender' => 'female',
        ]);
        Vaccination::create([
            'pet_id' => $pet->id,
            'vaccine_name' => 'Rabies',
            'batch_number' => 'BATCH-01',
            'date_administered' => now()->subMonth()->toDateString(),
            'next_due_date' => now()->addYear()->toDateString(),
            'veterinarian' => 'drh. Rani',
        ]);

        $token = $owner->createToken('vax-owner')->plainTextToken;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->get('/api/pets/' . $pet->id . '/vaccination-certificate');

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString(
            'Sertifikat-Vaksin-Mochi-Vaksin',
            (string) $response->headers->get('content-disposition')
        );
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    public function test_certificate_requires_vaccination_data(): void
    {
        $suffix = strtolower(Str::random(6));
        $owner = $this->owner($suffix);
        $pet = Pet::create([
            'user_id' => $owner->id,
            'name' => 'Kosong Vaksin',
            'species' => 'Dog',
            'gender' => 'male',
        ]);

        $token = $owner->createToken('vax-empty')->plainTextToken;
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->getJson('/api/pets/' . $pet->id . '/vaccination-certificate')
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_other_owner_cannot_download_certificate(): void
    {
        $suffix = strtolower(Str::random(6));
        $owner = $this->owner($suffix);
        $other = $this->owner('other-' . $suffix);
        $pet = Pet::create([
            'user_id' => $owner->id,
            'name' => 'Milo Vaksin',
            'species' => 'Cat',
            'gender' => 'male',
        ]);
        Vaccination::create([
            'pet_id' => $pet->id,
            'vaccine_name' => 'FVRCP',
            'date_administered' => now()->subMonth()->toDateString(),
        ]);

        $token = $other->createToken('vax-other')->plainTextToken;
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->getJson('/api/pets/' . $pet->id . '/vaccination-certificate')
            ->assertNotFound();
    }
}
