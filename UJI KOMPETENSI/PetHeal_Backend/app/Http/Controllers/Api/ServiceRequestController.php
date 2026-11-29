<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestAttachment;
use App\Services\ServiceRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Permintaan layanan dari aplikasi pet owner.
 *
 * Hanya pemilik yang boleh melihat dan merespons permintaannya sendiri.
 * `clinic_id` selalu divalidasi ke klinik aktif; `doctor_id` (bila dikirim)
 * wajib dokter klinik tersebut.
 */
class ServiceRequestController extends Controller
{
    public function __construct(private readonly ServiceRequestService $service)
    {
    }

    public function index(Request $request)
    {
        $requests = $this->accessibleRequests($request)
            ->with(['clinic', 'pet', 'doctor', 'offerDoctor', 'offerService', 'booking', 'attachments'])
            ->orderByDesc('created_at')
            ->paginate(20);

        foreach ($requests->items() as $serviceRequest) {
            $this->service->expireIfNeeded($serviceRequest);
        }

        return response()->json([
            'success' => true,
            'data' => collect($requests->items())
                ->map(fn (ServiceRequest $item) => $this->serialize($item))
                ->all(),
            'pagination' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $clinicRule = Rule::exists('clinics', 'id')->where('is_active', true);
        $request->validate([
            'clinic_id' => ['required', $clinicRule],
            'pet_id' => ['required', Rule::exists('pets', 'id')->whereIn('id', \App\Support\PetAccess::accessiblePetIds($user))],
            'need_type' => ['required', Rule::in(array_keys(ServiceRequest::NEED_TYPES))],
            'complaint' => 'required|string|min:10|max:2000',
            'preferred_date' => 'nullable|date|after_or_equal:today',
            'preferred_time' => 'nullable|date_format:H:i',
            'medical_record_id' => ['nullable', 'integer'],
            'doctor_id' => ['nullable', 'integer'],
        ], [
            'complaint.min' => 'Jelaskan kebutuhan atau keluhan minimal 10 karakter agar klinik dapat menindaklanjuti.',
            'pet_id.exists' => 'Hewan tidak ditemukan pada akun Anda.',
        ]);

        $clinic = Clinic::where('is_active', true)->findOrFail($request->input('clinic_id'));
        $pet = Pet::whereIn('id', \App\Support\PetAccess::accessiblePetIds($user))
            ->findOrFail($request->input('pet_id'));

        // Referensi rekam medis hanya boleh milik hewan ini.
        $medicalRecordId = $request->input('medical_record_id');
        if ($medicalRecordId) {
            $record = MedicalRecord::where('id', $medicalRecordId)
                ->where('pet_id', $pet->id)
                ->where('clinic_id', $clinic->id)
                ->first();

            if (!$record) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rekam medis rujukan tidak ditemukan untuk hewan ini di klinik tersebut.',
                ], 422);
            }
        }

        // Dokter rujukan (opsional) harus dokter klinik yang dipilih.
        $doctorId = $request->input('doctor_id');
        if ($doctorId) {
            $doctor = Doctor::where('id', $doctorId)
                ->where('clinic_id', $clinic->id)
                ->where('is_active', true)
                ->first();

            if (!$doctor) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dokter tidak tersedia di klinik yang dipilih.',
                ], 422);
            }
        }

        $serviceRequest = $this->service->submit($user, $pet, [
            'clinic_id' => $clinic->id,
            'doctor_id' => $doctorId,
            'medical_record_id' => $medicalRecordId,
            'need_type' => $request->input('need_type'),
            'complaint' => $request->input('complaint'),
            'preferred_date' => $request->input('preferred_date'),
            'preferred_time' => $request->input('preferred_time'),
        ]);

        $serviceRequest->load(['clinic', 'pet', 'doctor', 'offerDoctor', 'offerService', 'attachments']);

        return response()->json([
            'success' => true,
            'message' => 'Permintaan layanan terkirim. Klinik akan meninjaunya.',
            'data' => $this->serialize($serviceRequest),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $serviceRequest = $this->accessibleRequests($request)
            ->with(['clinic', 'pet', 'doctor', 'offerDoctor', 'offerService', 'booking', 'attachments'])
            ->find($id);

        if (!$serviceRequest) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan layanan tidak ditemukan.',
            ], 404);
        }

        $this->service->expireIfNeeded($serviceRequest);

        return response()->json([
            'success' => true,
            'data' => $this->serialize($serviceRequest, true),
        ]);
    }

    public function cancel(Request $request, $id)
    {
        $serviceRequest = $this->accessibleRequests($request)->find($id);

        if (! $serviceRequest) {
            abort(404);
        }

        if ($serviceRequest->status === ServiceRequest::STATUS_CONVERTED) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan ini sudah menjadi booking. Batalkan dari halaman booking.',
            ], 409);
        }

        try {
            $this->service->cancel(
                $serviceRequest,
                $request->input('reason')
            );
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $serviceRequest->refresh()->load(['clinic', 'pet', 'doctor', 'offerDoctor', 'offerService', 'booking', 'attachments']);

        return response()->json([
            'success' => true,
            'message' => 'Permintaan layanan dibatalkan.',
            'data' => $this->serialize($serviceRequest),
        ]);
    }

    public function accept(Request $request, $id)
    {
        $request->validate([
            'note' => 'nullable|string|max:500',
        ]);

        $serviceRequest = $this->accessibleRequests($request)->find($id);

        if (!$serviceRequest) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan layanan tidak ditemukan.',
            ], 404);
        }

        try {
            $booking = $this->service->accept($serviceRequest, $request->input('note'));
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $serviceRequest->refresh()->load(['clinic', 'pet', 'doctor', 'offerDoctor', 'offerService', 'booking']);

        return response()->json([
            'success' => true,
            'message' => 'Penawaran disetujui. Booking berhasil dibuat.',
            'data' => $this->serialize($serviceRequest, true),
            'booking' => $booking->load(['clinic', 'doctor', 'service', 'pet']),
        ]);
    }

    public function reject(Request $request, $id)
    {
        $request->validate([
            'note' => 'nullable|string|max:500',
        ]);

        $serviceRequest = $this->accessibleRequests($request)->find($id);

        if (!$serviceRequest) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan layanan tidak ditemukan.',
            ], 404);
        }

        try {
            $this->service->reject($serviceRequest, $request->input('note'));
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $serviceRequest->refresh()->load(['clinic', 'pet', 'doctor', 'offerDoctor', 'offerService', 'booking']);

        return response()->json([
            'success' => true,
            'message' => 'Penawaran ditolak.',
            'data' => $this->serialize($serviceRequest, true),
        ]);
    }

    /**
     * Bentuk respons aplikasi. Nama dokter/admin tidak membocorkan data lain;
     * catatan medis hanya disertakan pada detail milik pemilik.
     *
     * @return array<string, mixed>
     */
    private function serialize(ServiceRequest $request, bool $detail = false): array
    {
        $offer = $request->offered_at ? [
            'service_id' => $request->offer_service_id,
            'service_name' => $request->offer_service_name
                ?? $request->offerService?->name,
            'description' => $request->offer_description
                ?? $request->offerService?->description,
            'price' => $request->offer_price !== null ? (float) $request->offer_price : null,
            'price_type' => $request->offer_price_type,
            'duration_minutes' => $request->offer_duration_minutes,
            'doctor_id' => $request->offer_doctor_id,
            'doctor_name' => $request->offerDoctor?->name,
            'schedule_date' => $request->offer_schedule_date,
            'schedule_time' => $request->offer_schedule_time,
            'notes' => $request->offer_notes,
            'valid_until' => $request->offer_valid_until?->toIso8601String(),
            'is_expired' => $request->isOfferExpired(),
        ] : null;

        $payload = [
            'id' => $request->id,
            'code' => $request->code,
            'status' => $request->status,
            'status_label' => ServiceRequest::statusLabel($request->status),
            'need_type' => $request->need_type,
            'need_type_label' => $request->need_type_label,
            'complaint' => $request->complaint,
            'preferred_date' => $request->preferred_date,
            'preferred_time' => $request->preferred_time,
            'created_at' => $request->created_at?->toIso8601String(),
            'clinic' => $request->clinic ? [
                'id' => $request->clinic->id,
                'name' => $request->clinic->name,
                'slug' => $request->clinic->slug,
            ] : null,
            'pet' => $request->pet ? [
                'id' => $request->pet->id,
                'name' => $request->pet->name,
                'species' => $request->pet->species,
            ] : null,
            'doctor' => $request->doctor ? [
                'id' => $request->doctor->id,
                'name' => $request->doctor->name,
            ] : null,
            'medical_record_id' => $request->medical_record_id,
            'booking_id' => $request->booking_id,
            'attachments' => $request->attachments
                ->map(fn (ServiceRequestAttachment $file) => [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size_bytes' => (int) $file->size_bytes,
                    'url' => url('/api/service-requests/' . $request->id . '/attachments/' . $file->id),
                ])
                ->values()
                ->all(),
            'offer' => $offer,
            'can_respond' => $request->status === ServiceRequest::STATUS_OFFERED && !$request->isOfferExpired(),
            'can_cancel' => in_array($request->status, [
                ServiceRequest::STATUS_SUBMITTED,
                ServiceRequest::STATUS_UNDER_REVIEW,
                ServiceRequest::STATUS_WAITING_DOCTOR,
                ServiceRequest::STATUS_WAITING_OFFER,
                ServiceRequest::STATUS_OFFERED,
                ServiceRequest::STATUS_ACCEPTED,
            ], true),
        ];

        if ($detail) {
            $payload['doctor_recommendation'] = $request->doctor_recommendation;
            $payload['doctor_notes'] = $request->doctor_notes;
            $payload['admin_notes'] = $request->admin_notes;
            $payload['needs_follow_up'] = (bool) $request->needs_follow_up;
            $payload['owner_response_note'] = $request->owner_response_note;
            $payload['accepted_at'] = $request->accepted_at?->toIso8601String();
            $payload['rejected_at'] = $request->rejected_at?->toIso8601String();
            $payload['booking'] = $request->booking ? [
                'id' => $request->booking->id,
                'status' => $request->booking->status,
                'payment_status' => $request->booking->payment_status,
                'booking_date' => $request->booking->booking_date,
                'booking_time' => $request->booking->booking_time,
                'total_amount' => (float) $request->booking->total_amount,
            ] : null;
        }

        return $payload;
    }

    /**
     * Unggah foto pendukung (luka, kulit, mata, dan sejenisnya).
     * Berkas disimpan di disk lokal dan hanya dapat diunduh pemiliknya.
     */
    public function storeAttachment(Request $request, $id)
    {
        $request->validate([
            'photo' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'photo.required' => 'Pilih foto yang ingin dilampirkan.',
            'photo.image' => 'Berkas harus berupa gambar.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
        ]);

        $serviceRequest = $request->user()->serviceRequests()->find($id);

        if (!$serviceRequest) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan layanan tidak ditemukan.',
            ], 404);
        }

        if (in_array($serviceRequest->status, [
            ServiceRequest::STATUS_CONVERTED,
            ServiceRequest::STATUS_REJECTED,
            ServiceRequest::STATUS_CANCELLED,
            ServiceRequest::STATUS_EXPIRED,
        ], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan ini sudah selesai dan tidak dapat dilampiri foto baru.',
            ], 422);
        }

        if ($serviceRequest->attachments()->count() >= 5) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 5 foto per permintaan.',
            ], 422);
        }

        $file = $request->file('photo');
        $path = $file->store('service-requests/' . $serviceRequest->id, 'local');

        $attachment = $serviceRequest->attachments()->create([
            'user_id' => $request->user()->id,
            'path' => $path,
            'original_name' => $file->getClientOriginalName() ?: 'foto.jpg',
            'mime_type' => $file->getClientMimeType() ?: 'image/jpeg',
            'size_bytes' => (int) $file->getSize(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Foto berhasil dilampirkan.',
            'data' => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => (int) $attachment->size_bytes,
                'url' => url('/api/service-requests/' . $serviceRequest->id . '/attachments/' . $attachment->id),
            ],
        ], 201);
    }

    public function downloadAttachment(Request $request, $id, $attachmentId)
    {
        $serviceRequest = $request->user()->serviceRequests()->find($id);

        if (!$serviceRequest) {
            abort(404);
        }

        $attachment = $serviceRequest->attachments()->find($attachmentId);

        if (!$attachment || !Storage::disk('local')->exists($attachment->path)) {
            abort(404);
        }

        return Storage::disk('local')->download(
            $attachment->path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type]
        );
    }
    /**
     * Permintaan milik pemilik hewan atau yang dibuat pengasuh.
     * Status/penawaran tetap satu baris; kepemilikan pembayaran tidak berubah.
     */
    private function accessibleRequests(Request $request)
    {
        $userId = (int) $request->user()->id;

        return ServiceRequest::query()
            ->where(function ($query) use ($userId) {
                $query->where('user_id', $userId)
                    ->orWhere('created_by_user_id', $userId);
            });
    }

}
