<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Support\PetAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PetController extends Controller
{
    /**
     * Get all pets for authenticated user
     */
    public function index(Request $request)
    {
        $perPage = min(max((int) $request->query('per_page', 50), 1), 100);

        $pets = Pet::whereIn('id', PetAccess::accessiblePetIds($request->user()))
            ->with([
                'user:id,name',
                'medicalRecords' => function ($query) {
                    $query->latest()->limit(5);
                },
            ])
            ->latest()
            ->paginate($perPage);

        // Status izin ditempel ke setiap baris agar aplikasi dapat menampilkan
        // badge "Dibagikan" dan menyembunyikan tombol edit.
        $pets->getCollection()->each(function (Pet $pet) use ($request) {
            $isOwner = (int) $pet->user_id === (int) $request->user()->id;
            $pet->setAttribute('is_caregiver', !$isOwner);
            $pet->setAttribute('caregiver_permission', $isOwner ? null : PetAccess::permissionFor($request->user(), (int) $pet->id));
            $pet->setAttribute('owner_name', $isOwner ? null : $pet->user?->name);

            if (!$isOwner) {
                $pet->setRelation('medicalRecords', collect());
            }
        });

        // Same extra-payment gate as the medical-record endpoints: a locked
        // record must not ship its diagnosis inside the pet payload.
        $pets->getCollection()->each(
            fn ($pet) => $pet->medicalRecords->each->maskClinicalFields()
        );

        return response()->json([
            'success' => true,
            'data' => $pets->items(),
            'pagination' => [
                'current_page' => $pets->currentPage(),
                'last_page' => $pets->lastPage(),
                'per_page' => $pets->perPage(),
                'total' => $pets->total(),
            ],
        ]);
    }

    /**
     * Get single pet details
     */
    public function show(Request $request, $id)
    {
        if (!PetAccess::canView($request->user(), (int) $id)) {
            return response()->json([
                'success' => false,
                'message' => 'Pet not found',
            ], 404);
        }

        $pet = Pet::with(['user:id,name', 'medicalRecords.doctor', 'bookings.doctor'])
            ->findOrFail($id);

        $isOwner = (int) $pet->user_id === (int) $request->user()->id;
        $pet->setAttribute('is_caregiver', !$isOwner);
        $pet->setAttribute('caregiver_permission', $isOwner ? null : PetAccess::permissionFor($request->user(), (int) $pet->id));
        $pet->setAttribute('owner_name', $isOwner ? null : $pet->user?->name);

        if ($isOwner) {
            $pet->medicalRecords->each->maskClinicalFields();
        } else {
            // Pengasuh memakai endpoint ringkasan perawatan terpisah. Rekam
            // medis penuh dan riwayat booking tidak pernah ikut payload ini.
            $pet->setRelation('medicalRecords', collect());
            $pet->setRelation('bookings', collect());
        }

        return response()->json([
            'success' => true,
            'data' => $pet,
        ]);
    }

    /**
     * Create new pet
     */
    public function store(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255',
            'species'       => 'required|string|max:100',
            'breed'         => 'nullable|string|max:100',
            'age'           => 'nullable|integer|min:0',
            'weight'        => 'nullable|numeric|min:0',
            'gender'        => 'nullable|in:male,female,Male,Female',
            'date_of_birth' => 'nullable|date',
            // Sebelumnya `nullable` saja: file selain gambar lolos ke
            // ImageService. Aturan ini sama dengan endpoint upload khusus foto.
            'photo'         => 'nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'notes'         => 'nullable|string',
        ]);

        // Store relative path only (e.g. "pets/filename.jpg")
        // Android builds the full URL using its BASE_URL + "storage/" + path
        $photoPath = null;
        if ($request->hasFile('photo')) {
            // ✅ OPTIMIZED: Compress and resize to max 800px width, 80% quality
            $fileName = time() . '_' . uniqid() . '.jpg';
            $photoPath = \App\Services\ImageService::process(
                $request->file('photo'),
                'pets/' . $fileName,
                800,  // Max width 800px
                80    // 80% quality
            );
        } elseif ($request->filled('photo')) {
            $photoPath = $request->input('photo');
        }

        $gender = $request->input('gender');
        if ($gender) $gender = strtolower($gender);

        $pet = Pet::create([
            'user_id'       => $request->user()->id,
            'name'          => $request->input('name'),
            'species'       => $request->input('species'),
            'breed'         => $request->input('breed'),
            'age'           => $request->input('age'),
            'weight'        => $request->input('weight'),
            'gender'        => $gender,
            'date_of_birth' => $request->input('date_of_birth'),
            'photo'         => $photoPath,
            'notes'         => $request->input('notes'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pet created successfully',
            'data'    => $pet,
        ], 201);
    }

    /**
     * Create new pet with photo (multipart/form-data)
     */
    public function storeWithPhoto(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255',
            'species'       => 'required|string|max:100',
            'breed'         => 'nullable|string|max:100',
            'age'           => 'nullable|integer|min:0',
            'weight'        => 'nullable|numeric|min:0',
            'gender'        => 'nullable|in:male,female,Male,Female',
            'date_of_birth' => 'nullable|date',
            'photo'         => 'required|image|mimes:jpeg,png,jpg,webp|max:4096',
            'notes'         => 'nullable|string',
        ]);

        // Store relative path — Android builds full URL with BASE_URL
        // ✅ OPTIMIZED: Compress and resize to max 800px width, 80% quality
        $fileName = time() . '_' . uniqid() . '.jpg';
        $photoPath = \App\Services\ImageService::process(
            $request->file('photo'),
            'pets/' . $fileName,
            800,  // Max width 800px
            80    // 80% quality
        );

        $gender = $request->input('gender');
        if ($gender) $gender = strtolower($gender);

        $pet = Pet::create([
            'user_id'       => $request->user()->id,
            'name'          => $request->input('name'),
            'species'       => $request->input('species'),
            'breed'         => $request->input('breed'),
            'age'           => $request->input('age'),
            'weight'        => $request->input('weight'),
            'gender'        => $gender,
            'date_of_birth' => $request->input('date_of_birth'),
            'photo'         => $photoPath,
            'notes'         => $request->input('notes'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pet created successfully',
            'data'    => $pet,
        ], 201);
    }

    /**
     * Update pet
     */
    public function update(Request $request, $id)
    {
        $pet = Pet::where('user_id', $request->user()->id)->find($id);

        if (!$pet) {
            return response()->json([
                'success' => false,
                'message' => 'Pet not found',
            ], 404);
        }

        $request->validate([
            'name'          => 'sometimes|string|max:255',
            'species'       => 'sometimes|string|max:100',
            'breed'         => 'sometimes|nullable|string|max:100',
            'age'           => 'sometimes|nullable|integer|min:0',
            'weight'        => 'sometimes|nullable|numeric|min:0',
            'gender'        => 'sometimes|nullable|in:male,female,Male,Female',
            'date_of_birth' => 'sometimes|nullable|date',
            'photo'         => 'sometimes|nullable|image|mimes:jpeg,png,jpg,webp|max:4096',
            'notes'         => 'sometimes|nullable|string',
            'remove_photo'  => 'sometimes|boolean',
        ]);

        $data = $request->only(['name', 'species', 'breed', 'age', 'weight', 'date_of_birth', 'notes']);

        if ($request->has('gender') && $request->input('gender') !== null) {
            $data['gender'] = strtolower($request->input('gender'));
        }

        // Handle photo update — store relative path.
        // Precedence: uploaded file > remove_photo > raw photo string.
        // `remove_photo` is additive (old clients never send it), so the
        // existing contract is untouched.
        if ($request->hasFile('photo')) {
            // Delete old file if it's a relative path in storage
            if ($pet->photo && !str_starts_with($pet->photo, 'http')) {
                Storage::disk('public')->delete($pet->photo);
            }
            // ✅ OPTIMIZED: Compress and resize
            $fileName = time() . '_' . uniqid() . '.jpg';
            $data['photo'] = \App\Services\ImageService::process(
                $request->file('photo'),
                'pets/' . $fileName,
                800,
                80
            );
        } elseif ($request->boolean('remove_photo')) {
            if ($pet->photo && !str_starts_with($pet->photo, 'http')) {
                Storage::disk('public')->delete($pet->photo);
            }
            $data['photo'] = null;
        } elseif ($request->filled('photo')) {
            $data['photo'] = $request->input('photo');
        }

        $pet->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Pet updated successfully',
            'data'    => $pet,
        ]);
    }

    /**
     * Delete pet
     */
    public function destroy(Request $request, $id)
    {
        $pet = Pet::where('user_id', $request->user()->id)->find($id);

        if (!$pet) {
            return response()->json([
                'success' => false,
                'message' => 'Pet not found',
            ], 404);
        }

        // Riwayat klinis adalah milik klinik, bukan milik pemilik hewan. Booking
        // dan rekam medis memakai foreign key ON DELETE CASCADE, jadi menghapus
        // baris `pets` ikut menghapus booking, rekam medis (SOAP, diagnosis,
        // resep), dan payment_events booking tersebut tanpa konfirmasi apa pun —
        // termasuk dari akun pemilik hewan yang sedang login.
        //
        // Selama hewan masih punya riwayat, permintaan ditolak dan pemilik
        // diarahkan ke klinik (jalur yang sama dengan penolakan hapus user di
        // panel admin). Hewan tanpa riwayat tetap bisa dihapus.
        $historyCounts = [
            'bookings' => $pet->bookings()->count(),
            'medical_records' => MedicalRecord::whereIn('booking_id', $pet->bookings()->select('id'))->count(),
        ];

        if ($historyCounts['bookings'] > 0 || $historyCounts['medical_records'] > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Hewan ini memiliki riwayat kunjungan atau rekam medis sehingga data tidak dapat dihapus dari aplikasi. Hubungi klinik untuk penanganan data.',
                'code' => 'pet_has_history',
                'data' => $historyCounts,
            ], 409);
        }

        // Delete photo file if it's a relative path (not an external URL)
        if ($pet->photo && !str_starts_with($pet->photo, 'http')) {
            Storage::disk('public')->delete($pet->photo);
        }

        $pet->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pet deleted successfully',
        ]);
    }

    /**
     * Upload pet photo (dedicated endpoint)
     */
    public function uploadPhoto(Request $request, $id)
    {
        $pet = Pet::where('user_id', $request->user()->id)->find($id);

        if (!$pet) {
            return response()->json([
                'success' => false,
                'message' => 'Pet not found',
            ], 404);
        }

        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:4096',
        ]);

        // Delete old file (relative path)
        if ($pet->photo && !str_starts_with($pet->photo, 'http')) {
            Storage::disk('public')->delete($pet->photo);
        }

        // Store relative path — Android builds full URL with BASE_URL
        // ✅ OPTIMIZED: Compress and resize to max 800px width, 80% quality
        $fileName = time() . '_' . uniqid() . '.jpg';
        $relativePath = \App\Services\ImageService::process(
            $request->file('photo'),
            'pets/' . $fileName,
            800,
            80
        );

        $pet->photo = $relativePath;
        $pet->save();

        return response()->json([
            'success' => true,
            'message' => 'Photo uploaded successfully',
            'data'    => [
                'photo_url' => $relativePath,
            ],
        ]);
    }
}
