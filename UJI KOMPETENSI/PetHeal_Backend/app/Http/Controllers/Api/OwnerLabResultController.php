<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LabResult;
use App\Support\PetAccess;
use Illuminate\Http\Request;

/**
 * Hasil laboratorium untuk pemilik hewan.
 *
 * Hanya hasil yang sudah diverifikasi dokter yang tampil. Hasil preliminary,
 * pending, dibatalkan, atau void tetap internal klinik. Pengasuh tidak diberi
 * akses karena ini bagian dari rekam medis.
 */
class OwnerLabResultController extends Controller
{
    public function index(Request $request)
    {
        $petIds = PetAccess::ownedPetIds($request->user());

        if ($petIds === []) {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        $results = LabResult::query()
            ->whereIn('status', [LabResult::STATUS_VERIFIED, LabResult::STATUS_CORRECTED, LabResult::STATUS_LEGACY])
            ->whereNull('voided_at')
            ->whereHas('record', fn ($query) => $query->whereIn('pet_id', $petIds))
            ->with([
                'record:id,pet_id,clinic_id,doctor_id,created_at',
                'record.pet:id,name,species',
                'record.clinic:id,name',
                'record.doctor:id,name',
                'order:id,medical_record_id,clinic_id,ordered_at,priority,status',
            ])
            ->orderByDesc('verified_at')
            ->orderByDesc('resulted_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $orders = $results
            ->groupBy(fn (LabResult $result) => $result->lab_order_id ?: 'record-' . $result->medical_record_id)
            ->map(function ($items) {
                /** @var LabResult $first */
                $first = $items->first();
                $record = $first->record;

                return [
                    'order_id' => $first->lab_order_id,
                    'record_id' => $first->medical_record_id,
                    'record_number' => null,
                    'visit_date' => optional($record?->created_at)->toDateString(),
                    'pet' => [
                        'id' => $record?->pet?->id,
                        'name' => $record?->pet?->name,
                        'species' => $record?->pet?->species,
                    ],
                    'clinic' => [
                        'id' => $record?->clinic?->id,
                        'name' => $record?->clinic?->name,
                    ],
                    'doctor_name' => $record?->doctor?->name,
                    'ordered_at' => optional($first->order?->ordered_at)->toIso8601String(),
                    'verified_at' => optional($items->max('verified_at'))->toIso8601String(),
                    'priority' => $first->order?->priority,
                    'has_abnormal' => $items->contains(fn (LabResult $item) => in_array($item->flag, ['high', 'low', 'critical_high', 'critical_low', 'abnormal'], true)),
                    'items' => $items->values()->map(fn (LabResult $item) => [
                        'id' => $item->id,
                        'test_name' => $item->test_name,
                        'parameter' => $item->parameter,
                        'value' => $item->value,
                        'unit' => $item->unit,
                        'reference_range' => $item->reference_range ?: $item->reference_text,
                        'flag' => $item->flag,
                        'status' => $item->status,
                        'resulted_at' => optional($item->resulted_at)->toIso8601String(),
                        'verified_at' => optional($item->verified_at)->toIso8601String(),
                        'notes' => $item->notes,
                    ])->all(),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }
}
