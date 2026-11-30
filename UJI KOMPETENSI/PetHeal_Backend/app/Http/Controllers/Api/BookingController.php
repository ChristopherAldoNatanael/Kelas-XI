<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Pet;
use App\Models\Service;
use App\Services\DoctorScheduleService;
use App\Services\FCMService;
use App\Services\QueueService;
use App\Support\Money;
use App\Support\PetAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    protected FCMService $fcmService;

    public function __construct(
        FCMService $fcmService,
        private readonly DoctorScheduleService $schedule,
        private readonly QueueService $queue
    ) {
        $this->fcmService = $fcmService;
    }

    /**
     * Tempelkan label & posisi antrian ke satu booking.
     *
     * Nomor mentah (`queue_number`) sudah ada di model, tetapi aplikasi
     * menampilkan "A-01" dan "X antrian lagi". Tanpa dua field turunan ini
     * strip antrian hilang setiap kali daftar di-refresh — dulu hanya respons
     * check-in yang menghitungnya.
     */
    private function attachQueueMeta(Booking $booking, ?int $position = null): Booking
    {
        $booking->setAttribute('queue_label', $booking->queue_number
            ? 'A-'.str_pad((string) $booking->queue_number, 2, '0', STR_PAD_LEFT)
            : null);
        // Posisi bisa dihitung sekaligus untuk satu halaman (positionsFor) atau
        // per baris (positionOf); pemanggil yang menentukan.
        $booking->setAttribute(
            'queue_position',
            $position ?? $this->queue->positionOf($booking)
        );

        return $booking;
    }

    /**
     * Get all bookings for authenticated user
     */
    public function index(Request $request)
    {
        // `clinic` wajib ikut: aplikasi mencetak struk per booking, dan pasien
        // bisa punya booking di beberapa klinik sekaligus.
        $user = $request->user();
        $caregiverPetIds = PetAccess::caregiverPetIds($user);

        $bookings = Booking::query()
            ->where(function ($query) use ($user, $caregiverPetIds) {
                $query->where('user_id', $user->id);
                if ($caregiverPetIds !== []) {
                    $query->orWhereIn('pet_id', $caregiverPetIds);
                }
            })
            ->with(['pet.user:id,name', 'doctor', 'service', 'clinic'])
            ->withSum('refunds as refunded_total', 'amount')
            ->orderBy('booking_date', 'desc')
            ->orderBy('booking_time', 'desc')
            ->paginate(20);

        $items = array_map(
            fn (Booking $booking) => $this->markCaregiverAccess($booking, $user),
            $bookings->items()
        );

        return response()->json([
            'success' => true,
            'data' => $this->withQueuePositions($items),
            'pagination' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
            ],
        ]);
    }

    /**
     * Tempelkan label antrian + posisi untuk sekumpulan booking dengan satu
     * query hitung per klinik/tanggal.
     *
     * @param  array<int, Booking>  $bookings
     * @return array<int, Booking>
     */
    private function withQueuePositions(array $bookings): array
    {
        $positions = $this->queue->positionsFor($bookings);

        return array_map(
            fn (Booking $booking) => $this->attachQueueMeta(
                $booking,
                $positions[$booking->id] ?? null
            ),
            $bookings
        );
    }

    /**
     * Get upcoming bookings
     * ✅ OPTIMIZED: Limit to 1 result for Home Screen performance
     */
    public function upcoming(Request $request)
    {
        $user = $request->user();
        $caregiverPetIds = PetAccess::caregiverPetIds($user);

        $bookings = Booking::query()
            ->upcoming()
            ->where(function ($query) use ($user, $caregiverPetIds) {
                $query->where('user_id', $user->id);
                if ($caregiverPetIds !== []) {
                    $query->orWhereIn('pet_id', $caregiverPetIds);
                }
            })
            ->with(['pet.user:id,name', 'doctor', 'service', 'clinic'])
            ->withSum('refunds as refunded_total', 'amount')
            ->orderBy('booking_date')
            ->orderBy('booking_time')
            ->limit(1)
            ->get();

        $items = $bookings->map(fn (Booking $booking) => $this->markCaregiverAccess($booking, $user));

        return response()->json([
            'success' => true,
            'data' => $this->withQueuePositions($items->all()),
        ]);
    }

    /**
     * Get single booking details
     */
    public function show(Request $request, $id)
    {
        $user = $request->user();
        $booking = Booking::with([
            'pet.user:id,name',
            'doctor',
            'service',
            'clinic',
            'medicalRecord',
            // Bukti transfer hanya dibutuhkan di detail booking, bukan di
            // daftar. Pemilik memakainya untuk mencocokkan mutasi rekening.
            'refunds' => fn ($query) => $query->orderByDesc('id'),
        ])
            ->withSum('refunds as refunded_total', 'amount')
            ->find($id);

        if (! $booking || ! $this->canViewBooking($booking, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Booking not found',
            ], 404);
        }

        $booking = $this->markCaregiverAccess($booking, $user);

        if ((int) $booking->user_id === (int) $user->id) {
            $booking->medicalRecord?->maskClinicalFields();
            $booking->setAttribute('refund_proofs', $this->refundProofs($booking));
        } else {
            $booking->setRelation('medicalRecord', null);
            // Pengasuh tidak boleh melihat bukti transfer: dokumen itu memuat
            // data rekening pemilik.
            $booking->setAttribute('refund_proofs', []);
        }

        // Relasi mentah tidak ikut dikirim. `proof_path` adalah lokasi disk,
        // bukan URL yang bisa dibuka aplikasi.
        $booking->unsetRelation('refunds');

        return response()->json([
            'success' => true,
            'data' => $this->attachQueueMeta($booking),
        ]);
    }

    /**
     * Bukti transfer yang boleh dilihat pemilik.
     *
     * Hanya field yang aman untuk aplikasi. `proof_path` dan `recorded_by`
     * tidak pernah keluar dari server.
     *
     * @return array<int, array<string, mixed>>
     */
    private function refundProofs(Booking $booking): array
    {
        return $booking->refunds
            ->filter(fn ($refund) => filled($refund->proof_path))
            ->map(function ($refund) {
                $extension = strtolower(pathinfo((string) $refund->proof_path, PATHINFO_EXTENSION));

                return [
                    'id' => $refund->id,
                    'amount' => (float) $refund->amount,
                    'method' => $refund->method,
                    'method_label' => $refund->method_label,
                    'reference' => $refund->reference,
                    'reason' => $refund->reason,
                    'proof_url' => $refund->proof_url,
                    'proof_type' => $extension === 'pdf' ? 'pdf' : 'image',
                    'created_at' => $refund->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Create new booking
     */
    public function store(Request $request)
    {
        // PHASE 2 (contract freeze) + PHASE 1 (D3): tenant-aware `exists`
        // validation. A plain `exists:doctors,id` leaks cross-tenant IDs
        // (existence oracle) and defers the clinic check. Scoped rules make
        // Clinic A -> ID Clinic B fail validation. super_admin without clinic
        // keeps unscoped rules (existing behavior).
        $user = $request->user();
        $isPatient = ($user->role ?? null) === 'user';
        // MULTI-CLINIC DISCOVERY: pasien memilih klinik PER BOOKING. `clinic_id`
        // lama pada akun pasien tidak lagi mengikat; klinik booking selalu
        // diambil dari dokter/layanan yang dipilih (lihat $bookingClinicId).
        $userClinicId = $isPatient ? null : $user->clinic_id;
        $isSuperAdmin = ($user->role ?? null) === 'super_admin';

        // Multi-clinic support: user tanpa clinic_id boleh booking jika menyertakan
        // clinic_slug yang valid. Klinik akan diresole dari doctor yang dipilih.
        // super_admin tetap bisa booking tanpa clinic binding.
        // clinic_admin dan doctor tetap scope ke klinik masing-masing.
        $requestClinicSlug = $request->input('clinic_slug');
        $requestClinicId = null;

        if (! $userClinicId && ! $isSuperAdmin) {
            // User tanpa clinic_id (regular customer): wajib pilih melalui doctor/service
            // clinic_id akan diresole dari doctor setelah validasi
            // Tidak lagi 403 — izinkan lanjut, validasi di bawah.
            if ($requestClinicSlug) {
                $requestedClinic = Clinic::where('slug', $requestClinicSlug)
                    ->where('is_active', true)->first();
                if ($requestedClinic) {
                    $requestClinicId = $requestedClinic->id;
                }
            }
        }

        $doctorRule = Rule::exists('doctors', 'id')->where('is_active', true);
        $serviceRule = Rule::exists('services', 'id')->where('is_active', true);
        // Pengasuh boleh membuat booking untuk hewan yang dibagikan. Pemilik
        // hewan tetap menjadi `user_id` (pembayaran, refund, rekam medis).
        $accessiblePetIds = PetAccess::accessiblePetIds($user);
        $petRule = Rule::exists('pets', 'id')->whereIn('id', $accessiblePetIds);
        if ($userClinicId) {
            $doctorRule->where('clinic_id', $userClinicId);
            $serviceRule->where('clinic_id', $userClinicId);
        } elseif ($requestClinicId) {
            $doctorRule->where('clinic_id', $requestClinicId);
            $serviceRule->where('clinic_id', $requestClinicId);
        }

        $request->validate([
            'pet_id' => ['required', $petRule],
            'doctor_id' => ['required', $doctorRule],
            'service_id' => ['required', $serviceRule],
            'booking_date' => 'required|date|after_or_equal:today',
            'booking_time' => 'required|date_format:H:i',
            'notes' => 'nullable|string',
            // Booking kontrol: rekam medis asal rekomendasi dokter (opsional).
            'medical_record_id' => 'nullable|integer',
            'payment_type' => 'nullable|in:dp,full',
            'payment_method_id' => 'nullable|exists:payment_methods,id',
        ]);

        // Verifikasi akses hewan: pemilik atau pengasuh aktif.
        $pet = Pet::whereIn('id', $accessiblePetIds)->find($request->input('pet_id'));
        if (! $pet) {
            return response()->json([
                'success' => false,
                'message' => 'Pet not found',
            ], 404);
        }

        $doctor = Doctor::where('is_active', true)->find($request->input('doctor_id'));
        if (! $doctor) {
            return response()->json([
                'success' => false,
                'message' => 'Doctor not found',
            ], 404);
        }

        // Rujukan rekam medis harus milik hewan ini DAN dibuat di klinik
        // dokter tujuan — rekam medis klinik lain tidak boleh ditautkan.
        if ($request->filled('medical_record_id')) {
            $sourceRecord = MedicalRecord::where('id', $request->input('medical_record_id'))
                ->where('pet_id', $pet->id)
                ->where('clinic_id', $doctor->clinic_id)
                ->first();

            if (! $sourceRecord) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rekam medis rujukan tidak ditemukan untuk hewan ini di klinik tersebut.',
                ], 422);
            }
        }

        $service = Service::active()->find($request->input('service_id'));
        if (! $service) {
            return response()->json([
                'success' => false,
                'message' => 'Service not found',
            ], 404);
        }

        // Clinic isolation:
        // - Clinic staff/admin: strictly isolated to their own clinic.
        // - Customer / super_admin: can book across clinics, but doctor & service must belong to the same clinic.
        // Kesalahan pasangan klinik dikembalikan sebagai VALIDASI (422 +
        // envelope `errors`) supaya klien dapat menandai field yang salah.
        if ((int) ($doctor->clinic_id ?? 0) !== (int) ($service->clinic_id ?? 0)) {
            throw ValidationException::withMessages([
                'service_id' => ['Dokter dan layanan harus berasal dari klinik yang sama.'],
            ]);
        }

        if ($userClinicId) {
            if ((int) $doctor->clinic_id !== (int) $userClinicId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dokter tidak berada di klinik Anda.',
                ], 422);
            }
            if ((int) $service->clinic_id !== (int) $userClinicId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Layanan tidak berada di klinik Anda.',
                ], 422);
            }
        } else {
            if ((int) $doctor->clinic_id !== (int) $service->clinic_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dokter dan layanan harus berasal dari klinik yang sama.',
                ], 422);
            }

            // Kalau klien menyebut klinik (clinic_slug), dokter/layanan wajib
            // berasal dari klinik itu — mencegah booking "nyasar" ke klinik
            // lain dari layar yang salah.
            if ($requestClinicId && (int) $doctor->clinic_id !== (int) $requestClinicId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dokter tidak berada di klinik yang dipilih.',
                ], 422);
            }
        }

        // Klinik booking = klinik dokter (satu-satunya sumber kebenaran).
        $bookingClinicId = (int) $doctor->clinic_id;

        // PHASE 4: tolak jam di luar jadwal efektif (cuti, jam khusus, atau di
        // luar jam praktik) SEBELUM menyimpan. Sebelumnya request yang
        // dimanipulasi bisa membuat booking jam berapa pun.
        $scheduleIssue = $this->schedule->validateSlot(
            $doctor,
            (string) $request->input('booking_date'),
            (string) $request->input('booking_time')
        );
        if ($scheduleIssue !== null) {
            return response()->json([
                'success' => false,
                'message' => $scheduleIssue,
                'code' => 'slot_unavailable',
            ], 422);
        }

        // Calculate payment
        $paymentType = $request->input('payment_type', 'full');
        $totalAmount = (float) $service->price;
        $dpAmount = 0;

        // If DP payment type, calculate DP as 50% if not provided
        if ($paymentType === 'dp') {
            // DP 50% dibulatkan HALF_UP dalam rupiah integer (Money::percentOf).
            // Perkalian float langsung bisa menghasilkan 74.999,9999 untuk
            // harga ganjil sehingga sisa tagihan meleset satu rupiah.
            $dpAmount = (float) Money::percentOf(Money::rupiah($totalAmount), 50);
            $paidAmount = 0; // Nothing paid yet - payment will be processed via Midtrans
            $remainingAmount = $dpAmount; // First payment is the DP amount
            $paymentStatus = 'dp_pending'; // Waiting for DP payment
        } else {
            // Full payment
            $paidAmount = 0; // Nothing paid yet - payment will be processed via Midtrans
            // PHASE 3 (B4): the full total is due until paid. Previously 0,
            // which hid unpaid full-price bookings from every "amount due"
            // surface (dashboard outstanding, payment attention, admin list).
            $remainingAmount = $totalAmount;
            $paymentStatus = 'pending'; // Waiting for full payment
        }

        // PHASE 1 (C4): `bookings` has NO `payment_method_id` column in any
        // migration (only `payment_method` string, see
        // 2026_03_02_000001_add_payment_to_bookings_table.php). The previous
        // `'payment_method_id' => ...` key was silently discarded by
        // mass-assignment, losing the user's choice. Resolve the id to the
        // existing string column instead — no schema change, no format change.
        $paymentMethodName = null;
        if ($request->filled('payment_method_id')) {
            $paymentMethodName = PaymentMethod::whereKey($request->input('payment_method_id'))
                ->value('name');
        }

        $petOwnerId = (int) $pet->user_id;
        $createdByUserId = (int) $request->user()->id === $petOwnerId
            ? null
            : (int) $request->user()->id;

        $booking = DB::transaction(function () use ($request, $paymentType, $totalAmount, $dpAmount, $paidAmount, $remainingAmount, $paymentStatus, $doctor, $paymentMethodName, $petOwnerId, $createdByUserId) {
            // Serialisasi per dokter: dua request yang lolos validasi jadwal
            // pada saat yang sama akan mengantre di baris dokter ini, jadi
            // pengecekan slot di bawah tidak bisa balapan (AUD-006).
            Doctor::whereKey($doctor->id)->lockForUpdate()->first();

            // Double-book check scoped within the same clinic
            $existingBooking = Booking::where('doctor_id', $request->input('doctor_id'))
                ->where('clinic_id', $doctor->clinic_id)
                ->where('booking_date', $request->input('booking_date'))
                ->where('booking_time', $request->input('booking_time'))
                ->whereIn('status', ['pending', 'confirmed'])
                ->lockForUpdate()
                ->first();

            if ($existingBooking) {
                return null;
            }

            return Booking::create([
                'user_id' => $petOwnerId,
                'created_by_user_id' => $createdByUserId,
                'pet_id' => $request->input('pet_id'),
                'doctor_id' => $request->input('doctor_id'),
                'service_id' => $request->input('service_id'),
                'medical_record_id' => $request->input('medical_record_id'),
                'booking_date' => $request->input('booking_date'),
                'booking_time' => $request->input('booking_time'),
                'status' => 'pending',
                'notes' => $request->input('notes'),
                'payment_method' => $paymentMethodName,
                'payment_type' => $paymentType,
                'total_amount' => $totalAmount,
                'dp_amount' => $dpAmount,
                'paid_amount' => $paidAmount,
                'remaining_amount' => $remainingAmount,
                'payment_status' => $paymentStatus,
                'clinic_id' => $doctor->clinic_id,
            ]);
        });

        if (! $booking) {
            return response()->json([
                'success' => false,
                'message' => 'This time slot is already booked',
                'code' => 'slot_conflict',
            ], 409);
        }

        // MULTI-CLINIC (2026-11-11): respons juga membawa klinik transaksi.
        // Tanpa ini aplikasi harus menebak klinik dari pilihan user, padahal
        // klinik booking = klinik dokter (bisa berbeda dari klinik favorit).
        $booking->load(['pet', 'doctor', 'service', 'clinic']);

        // Send notification (booking_date is now a plain string via accessor)
        $this->fcmService->sendBookingStatusUpdate(
            (int) $booking->user_id,
            $pet->name,
            'pending',
            $booking->booking_date,
            $booking->id,
            $booking->pet_id,
            $booking->doctor_id,
            $booking->clinic_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Booking created successfully',
            'data' => $booking,
        ], 201);
    }

    /**
     * Check-in mandiri: pasien tiba di klinik, mendapat nomor antrian.
     *
     * MULTI-CLINIC (2026-11-11): rute ini sebelumnya menunjuk method yang
     * tidak ada, sehingga tombol check-in di aplikasi selalu 500. Aturan yang
     * dijaga sama dengan `QueueService`: hanya booking milik pasien, hanya
     * pada tanggal jadwal (hari ini), hanya status confirmed, dan idempoten.
     * Nomor unik per klinik per hari — klinik B mulai dari 1 lagi.
     */
    public function checkIn(Request $request, $id)
    {
        $booking = Booking::with(['pet', 'doctor', 'service', 'clinic'])->find($id);

        if (! $booking || ! $this->canViewBooking($booking, $request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Booking tidak ditemukan.',
            ], 404);
        }

        if (! $this->canCheckInBooking($booking, $request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki akses untuk check-in booking ini.',
            ], 403);
        }

        // `booking_date` di-cast `date:Y-m-d` (string) untuk Android.
        $bookingDate = substr((string) $booking->booking_date, 0, 10);
        if ($bookingDate !== today()->toDateString()) {
            return response()->json([
                'success' => false,
                'message' => 'Check-in hanya bisa dilakukan pada hari jadwal.',
            ], 422);
        }

        try {
            $booking = $this->queue->checkIn($booking, $bookingDate, (string) $request->user()->id);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        // Field turunan ikut di dalam `data` (bukan hanya level atas) supaya
        // klien yang memetakan DTO Booking tetap menerima label & posisi.
        $fresh = $this->attachQueueMeta(
            $booking->fresh(['pet', 'doctor', 'service', 'clinic'])
        );

        return response()->json([
            'success' => true,
            'message' => 'Check-in berhasil.',
            'data' => $fresh,
            'queue_number' => $fresh->queue_number,
            'queue_label' => $fresh->queue_label,
            'queue_position' => $fresh->queue_position,
        ]);
    }

    /**
     * Cancel booking
     */
    public function cancel(Request $request, $id)
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        // PHASE 3 (B16): NULL instead of '' so reports/queries see one
        // representation of "no reason" (admin side requires a reason).
        $reason = $request->filled('reason') ? $request->input('reason') : null;

        $booking = DB::transaction(function () use ($user, $id, $reason) {
            // Baris dikunci sebelum dibaca. Tanpa lock, admin bisa
            // mengonfirmasi booking yang pada detik yang sama sedang
            // dibatalkan pasien, sehingga pasien menerima notifikasi
            // "dikonfirmasi" dan "dibatalkan" sekaligus.
            // Baris dikunci sebelum dibaca. Pemilik dan pengasuh aktif boleh
            // membatalkan booking hewan yang mereka kelola; keputusan akses
            // memakai aturan yang sama dengan halaman detail.
            $booking = Booking::whereKey($id)->lockForUpdate()->first();

            if (! $booking || ! $this->canViewBooking($booking, $user) || ! in_array($booking->status, ['pending', 'confirmed'], true)) {
                return null;
            }

            $booking->update([
                'status' => 'cancelled',
                'cancellation_reason' => $reason,
            ]);

            // Sejak pembatalan ini uang yang sudah masuk berstatus kewajiban
            // refund. Ditulis di transaksi yang sama (lihat
            // Booking::syncRefundPaymentStatus) agar tidak ada booking batal yang
            // masih tampil `paid` di aplikasi maupun laporan klinik.
            $booking->syncRefundPaymentStatus();

            // Nomor antrian yang sudah terlanjur diberikan ikut dilepas,
            // supaya pasien yang batal tidak dipanggil petugas.
            $this->queue->releaseOnCancel($booking, $reason);

            return $booking->fresh();
        });

        if (! $booking) {
            return response()->json([
                'success' => false,
                'message' => 'Booking not found or cannot be cancelled',
            ], 404);
        }

        // Invoice/receipt consumers need the service name AND the clinic that
        // owns this booking (pasien bisa booking di klinik berbeda).
        $booking->load(['pet', 'doctor', 'service', 'clinic']);

        // Pasien membatalkan booking yang sudah dibayar: uangnya tetap di klinik
        // sampai admin mencatat refund di halaman pembayaran. Tanpa jejak ini
        // kewajiban tersebut tidak muncul di mana pun — booking batal tidak lagi
        // tampil sebagai tagihan, dan tidak ada baris refund yang dibuat.
        $refundDue = $booking->refundableAmount();

        if ($refundDue > 0) {
            AuditLog::log(
                'booking.refund_due',
                sprintf(
                    'Pasien membatalkan booking #%d setelah membayar Rp%s; refund belum dicatat.',
                    $booking->id,
                    number_format($refundDue, 0, ',', '.')
                ),
                $booking,
                (int) $booking->user_id
            );

            Log::warning('Pasien membatalkan booking yang sudah dibayar', [
                'booking_id' => $booking->id,
                'clinic_id' => $booking->clinic_id,
                'paid_amount' => $refundDue,
            ]);
        }

        // Send notification
        $this->fcmService->sendBookingStatusUpdate(
            (int) $booking->user_id,
            $booking->pet->name,
            'cancelled',
            $booking->booking_date,
            $booking->id,
            $booking->pet_id,
            $booking->doctor_id,
            $booking->clinic_id
        );

        return response()->json([
            'success' => true,
            'message' => $refundDue > 0
                ? 'Booking cancelled successfully. Dana yang sudah dibayarkan akan diproses pengembaliannya oleh klinik.'
                : 'Booking cancelled successfully',
            'data' => $booking,
            'refund_due' => $refundDue,
        ]);
    }

    /**
     * Reschedule booking
     */
    /**
     * Pemilik memilih melunasi sisa tagihan secara tunai di klinik.
     *
     * Uang belum diterima, jadi status pembayaran TIDAK diubah menjadi paid.
     * Yang dicatat adalah niat/metode pembayaran; kasir tetap mengonfirmasi
     * lewat halaman pembayaran admin, dan barulah paid_amount bertambah.
     */
    public function payAtClinic(Request $request, $id)
    {
        $result = DB::transaction(function () use ($request, $id) {
            $booking = $request->user()->bookings()->lockForUpdate()->find($id);

            if (! $booking) {
                return ['status' => 404, 'message' => 'Booking tidak ditemukan.'];
            }

            if ($booking->status === 'cancelled') {
                return ['status' => 422, 'message' => 'Booking yang dibatalkan tidak dapat dilunasi.'];
            }

            if ($booking->payment_status === 'paid') {
                return ['status' => 422, 'message' => 'Booking ini sudah lunas.'];
            }

            // Aturan produk: tunai hanya untuk pelunasan SETELAH DP masuk.
            // Saat DP belum dibayar, slot belum diamankan sehingga kasir tidak
            // boleh dijadikan jalur pembayaran pertama.
            if ($booking->payment_type === 'dp' && (float) $booking->paid_amount <= 0.01) {
                return [
                    'status' => 422,
                    'message' => 'Bayar DP 50% terlebih dahulu sebelum memilih pembayaran tunai di klinik.',
                ];
            }

            $remaining = max(0, (float) ($booking->remaining_amount ?? 0));
            if ($remaining <= 0.01) {
                return ['status' => 422, 'message' => 'Tidak ada sisa tagihan yang perlu dibayar.'];
            }

            $booking->forceFill(['payment_method' => 'cash'])->save();

            // Niat tunai membatalkan transaksi online yang masih menunggu,
            // supaya pasien tidak membayar dua kali dari tautan lama.
            Payment::where('payable_type', Booking::class)
                ->where('payable_id', $booking->id)
                ->whereIn('status', [Payment::STATUS_UNPAID, Payment::STATUS_PENDING])
                ->update([
                    'status' => Payment::STATUS_CANCELLED,
                    'provider_status' => 'cancelled_pay_at_clinic',
                ]);

            AuditLog::log(
                'booking.pay_at_clinic',
                'Pemilik memilih melunasi sisa tagihan tunai di klinik.',
                $booking
            );

            return ['status' => 200, 'booking' => $booking];
        });

        if ($result['status'] !== 200) {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], $result['status']);
        }

        $booking = $result['booking']->fresh()->load(['pet', 'doctor', 'service', 'clinic']);

        // Simpan juga sebagai notifikasi in-app. Kartu di layar booking bisa
        // hilang saat pengguna berpindah halaman, sedangkan notifikasi ini
        // tetap ada di pusat notifikasi sampai kasir mengonfirmasi lunas.
        try {
            $remaining = max(0, (float) ($booking->remaining_amount ?? 0));

            $this->fcmService->sendToUser(
                (int) $booking->user_id,
                'Permintaan bayar di tempat tercatat',
                'Sisa tagihan Rp' . number_format($remaining, 0, ',', '.')
                    . ' akan dibayar tunai ke kasir klinik. Status lunas setelah kasir mengonfirmasi.',
                [
                    'type' => 'payment',
                    'category' => 'payment',
                    'booking_id' => (string) $booking->id,
                    'clinic_id' => (string) $booking->clinic_id,
                    'payment_method' => 'cash',
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi permintaan bayar di tempat', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Permintaan bayar di tempat dicatat. Kasir akan mengonfirmasi setelah pembayaran diterima.',
            'data' => $booking,
        ]);
    }

    public function reschedule(Request $request, $id)
    {
        // Pemilik dan pengasuh aktif sama-sama boleh memindahkan jadwal.
        // Status tetap harus `pending` (jadwal belum dikunci klinik).
        $booking = Booking::where('status', 'pending')->find($id);

        if (! $booking || ! $this->canViewBooking($booking, $request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Booking not found or cannot be rescheduled',
            ], 404);
        }

        $request->validate([
            'booking_date' => 'required|date|after_or_equal:today',
            'booking_time' => 'required|date_format:H:i',
        ]);

        // PHASE 4: reschedule memakai aturan jadwal yang sama dengan create.
        $doctor = Doctor::where('id', $booking->doctor_id)
            ->where('clinic_id', $booking->clinic_id)
            ->first();
        if (! $doctor) {
            return response()->json([
                'success' => false,
                'message' => 'Doctor not found',
            ], 404);
        }

        $scheduleIssue = $this->schedule->validateSlot(
            $doctor,
            (string) $request->input('booking_date'),
            (string) $request->input('booking_time')
        );
        if ($scheduleIssue !== null) {
            return response()->json([
                'success' => false,
                'message' => $scheduleIssue,
                'code' => 'slot_unavailable',
            ], 422);
        }

        $rescheduled = DB::transaction(function () use ($booking, $request, $id) {
            // Serialisasi per dokter agar dua reschedule bersamaan tidak lolos
            // pengecekan slot (lihat juga store()).
            Doctor::whereKey($booking->doctor_id)->lockForUpdate()->first();

            // Double-book check scoped within the same clinic
            $existingBooking = Booking::where('doctor_id', $booking->doctor_id)
                ->where('clinic_id', $booking->clinic_id)
                ->where('booking_date', $request->input('booking_date'))
                ->where('booking_time', $request->input('booking_time'))
                ->where('id', '!=', $id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->lockForUpdate()
                ->first();

            if ($existingBooking) {
                return false;
            }

            $booking->update([
                'booking_date' => $request->input('booking_date'),
                'booking_time' => $request->input('booking_time'),
            ]);

            return true;
        });

        if (! $rescheduled) {
            return response()->json([
                'success' => false,
                'message' => 'This time slot is already booked',
                'code' => 'slot_conflict',
            ], 409);
        }

        $booking->load(['pet', 'doctor', 'service', 'clinic']);

        // Send notification
        $this->fcmService->sendBookingStatusUpdate(
            $request->user()->id,
            $booking->pet->name,
            'rescheduled',
            $booking->booking_date,
            $booking->id,
            $booking->pet_id,
            $booking->doctor_id,
            $booking->clinic_id
        );

        return response()->json([
            'success' => true,
            'message' => 'Booking rescheduled successfully',
            'data' => $booking,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $booking = $request->user()->bookings()
            ->whereIn('status', ['pending', 'cancelled'])
            ->find($id);

        if (! $booking) {
            return response()->json([
                'success' => false,
                'message' => 'Booking not found or cannot be deleted',
            ], 404);
        }

        $booking->delete();

        return response()->json([
            'success' => true,
            'message' => 'Booking deleted successfully',
        ]);
    }

    private function canViewBooking(Booking $booking, $user): bool
    {
        if ((int) $booking->user_id === (int) $user->id) {
            return true;
        }

        return PetAccess::canView($user, (int) $booking->pet_id);
    }

    private function canCheckInBooking(Booking $booking, $user): bool
    {
        if ((int) $booking->user_id === (int) $user->id) {
            return true;
        }

        return PetAccess::canCheckIn($user, (int) $booking->pet_id);
    }

    /**
     * Tandai booking dari hewan yang dibagikan dan sembunyikan nominal.
     * Pengasuh boleh membawa hewan, tetapi tidak boleh melihat atau mengubah
     * kewajiban pembayaran pemilik.
     */
    private function markCaregiverAccess(Booking $booking, $user): Booking
    {
        $isOwner = (int) $booking->user_id === (int) $user->id;
        $permission = $isOwner ? null : PetAccess::permissionFor($user, (int) $booking->pet_id);

        $booking->setAttribute('is_caregiver_booking', ! $isOwner);
        $booking->setAttribute('caregiver_permission', $permission);
        $booking->setAttribute('owner_name', $isOwner ? null : $booking->pet?->user?->name);

        if (! $isOwner) {
            $booking->setAttribute('total_amount', null);
            $booking->setAttribute('paid_amount', null);
            $booking->setAttribute('remaining_amount', null);
            $booking->setAttribute('payment_method', null);
            $booking->setAttribute('refunded_amount', null);
            $booking->setAttribute('refund_pending_amount', null);
        }

        return $booking;
    }
}
