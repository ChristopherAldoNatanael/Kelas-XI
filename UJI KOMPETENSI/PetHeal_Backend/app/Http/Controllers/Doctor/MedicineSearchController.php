<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Services\MedicineSearchService;
use Illuminate\Http\Request;

/**
 * Pencarian obat untuk combobox resep di portal dokter.
 *
 * Hanya obat milik klinik dokter yang login. Id klinik tidak pernah dibaca
 * dari request, sehingga dokter tidak bisa menyisir stok klinik lain lewat
 * parameter URL.
 */
class MedicineSearchController extends Controller
{
    public function __construct(private readonly MedicineSearchService $search) {}

    public function __invoke(Request $request)
    {
        $doctor = $request->user()->doctor;
        abort_unless($doctor instanceof Doctor, 404);

        $validated = $request->validate([
            'q' => 'nullable|string|max:80',
            'limit' => 'nullable|integer|between:1,'.MedicineSearchService::MAX_LIMIT,
        ]);

        return response()->json([
            'success' => true,
            'clinic_id' => (int) $doctor->clinic_id,
            'data' => $doctor->clinic_id
                ? $this->search->search(
                    (int) $doctor->clinic_id,
                    (string) ($validated['q'] ?? ''),
                    (int) ($validated['limit'] ?? MedicineSearchService::DEFAULT_LIMIT)
                )
                : [],
        ]);
    }
}
