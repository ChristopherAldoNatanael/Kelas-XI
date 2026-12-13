<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MedicineSearchService;
use Illuminate\Http\Request;

/**
 * Pencarian obat untuk combobox resep di panel admin.
 *
 * Konteks klinik diambil dari sesi (`currentClinicId()`), bukan dari query
 * string. Super admin yang belum memilih klinik mendapat daftar kosong dengan
 * penanda `clinic_required` — lebih jelas daripada diam-diam mencari di semua
 * klinik dan mencampur stok antar klinik.
 */
class MedicineSearchController extends Controller
{
    public function __construct(private readonly MedicineSearchService $search) {}

    public function __invoke(Request $request)
    {
        $validated = $request->validate([
            'q' => 'nullable|string|max:80',
            'limit' => 'nullable|integer|between:1,'.MedicineSearchService::MAX_LIMIT,
        ]);

        $clinicId = currentClinicId();

        if (! $clinicId) {
            return response()->json([
                'success' => true,
                'clinic_required' => true,
                'data' => [],
                'message' => 'Pilih klinik terlebih dahulu untuk mencari stok obat.',
            ]);
        }

        return response()->json([
            'success' => true,
            'clinic_id' => (int) $clinicId,
            'data' => $this->search->search(
                (int) $clinicId,
                (string) ($validated['q'] ?? ''),
                (int) ($validated['limit'] ?? MedicineSearchService::DEFAULT_LIMIT)
            ),
        ]);
    }
}
