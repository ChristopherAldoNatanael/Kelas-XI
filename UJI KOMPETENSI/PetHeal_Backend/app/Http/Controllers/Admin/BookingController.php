<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorScheduleException;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use App\Models\UserRefundAccount;
use App\Services\DoctorScheduleService;
use App\Services\FCMService;
use App\Services\QueueService;
use App\Services\RefundService;
use App\Support\WhatsApp;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
     * List all bookings — clinic scoped
     */
    public function index(Request $request)
    {
        $clinicId = currentClinicId();

        $query = Booking::with(['user', 'pet', 'doctor', 'service'])
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId));

        // Filter status. PENTING: pakai filled(), bukan has(). Form filter
        // selalu mengirim `status=` dan `date=` walau dikosongkan, sedangkan
        // has() tetap bernilai true untuk nilai kosong sehingga
        // `where('status', '')` membuat tabel selalu kosong.
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        // Filter tanggal. String kosong atau tanggal tidak valid diabaikan,
        // supaya form yang belum diisi tidak mengosongkan hasil.
        $date = trim((string) $request->input('date'));
        if ($date !== '') {
            $query->where('booking_date', $date);
        }

        // Pencarian bebas: nomor booking, nama pemilik, nama hewan, nama
        // dokter, atau nomor telepon pemilik. Semua kondisi berada di dalam
        // satu grup supaya tidak melebarkan hasil dari klinik lain.
        $term = trim((string) $request->input('search'));
        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $like = '%'.$term.'%';
                $q->where('id', 'like', $like)
                    ->orWhereHas('user', function ($u) use ($like) {
                        $u->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    })
                    ->orWhereHas('pet', fn ($p) => $p->where('name', 'like', $like))
                    ->orWhereHas('doctor', fn ($d) => $d->where('name', 'like', $like));
            });
        }

        $bookings = $query->orderBy('booking_date', 'desc')
            ->orderBy('booking_time', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('admin.bookings.index', compact('bookings'));
    }

    /**
     * Daily schedule board — clinic scoped, grouped per doctor and time.
     *
     * The board intentionally reuses the existing booking status actions
     * (confirm/complete/cancel) instead of inventing a second workflow.
     */
    public function schedule(Request $request)
    {
        $validated = $request->validate([
            'date' => 'nullable|date',
            'doctor_id' => 'nullable|integer|exists:doctors,id',
        ]);

        $selectedDate = $validated['date'] ?? now()->toDateString();
        $clinicId = currentClinicId();

        // The schedule board is an operational, clinic-scoped screen. A super
        // admin in system-overview mode must choose a clinic first.
        if (! $clinicId) {
            $clinics = Clinic::where('is_active', true)->orderBy('name')->get();

            return view('admin.schedule.select_clinic', compact('clinics'));
        }

        $doctors = Doctor::query()
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->when(! empty($validated['doctor_id']), fn ($q) => $q->whereKey($validated['doctor_id']))
            // Preload klinik: effectiveSchedule() membaca jam operasional dan
            // libur klinik untuk setiap dokter di papan jadwal.
            ->with('clinic')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $bookings = Booking::with(['user', 'pet', 'doctor', 'service'])
            ->where('booking_date', $selectedDate)
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->when(! empty($validated['doctor_id']), fn ($q) => $q->where('doctor_id', $validated['doctor_id']))
            ->orderBy('booking_time')
            ->get();

        $bookingsByDoctor = $bookings->groupBy('doctor_id');
        $statusCounts = $bookings->countBy('status');

        $stats = [
            'total' => $bookings->count(),
            'pending' => (int) ($statusCounts['pending'] ?? 0),
            'confirmed' => (int) ($statusCounts['confirmed'] ?? 0),
            'completed' => (int) ($statusCounts['completed'] ?? 0),
            'cancelled' => (int) ($statusCounts['cancelled'] ?? 0),
        ];

        // PHASE 4: jadwal efektif per dokter untuk tanggal yang dipilih.
        // Papan jadwal memakai service yang sama dengan endpoint slot, jadi
        // badge "cuti" dan slot picker Android tidak mungkin berbeda.
        $dayExceptions = DoctorScheduleException::query()
            ->where('clinic_id', $clinicId)
            ->where('date', $selectedDate)
            ->get()
            ->keyBy('doctor_id');

        $effectiveSchedules = [];
        $bookingsNeedingReview = [];
        foreach ($doctors as $doctor) {
            $schedule = $this->schedule->effectiveSchedule($doctor, $selectedDate);
            $effectiveSchedules[$doctor->id] = $schedule;

            foreach ($bookingsByDoctor[$doctor->id] ?? [] as $booking) {
                if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
                    continue;
                }
                if (! $this->schedule->isTimeWithinSchedule($schedule, (string) $booking->booking_time)) {
                    $bookingsNeedingReview[$booking->id] = true;
                }
            }
        }

        $selectedDoctorId = $validated['doctor_id'] ?? null;
        $previousDate = Carbon::parse($selectedDate)->subDay()->toDateString();
        $nextDate = Carbon::parse($selectedDate)->addDay()->toDateString();
        $isToday = Carbon::parse($selectedDate)->isToday();

        return view('admin.schedule.index', compact(
            'doctors',
            'bookingsByDoctor',
            'stats',
            'selectedDate',
            'selectedDoctorId',
            'previousDate',
            'nextDate',
            'isToday',
            'dayExceptions',
            'effectiveSchedules',
            'bookingsNeedingReview'
        ));
    }

    /**
     * Form "Buat janji temu" untuk resepsionis.
     *
     * Sebelumnya panel admin hanya punya walk-in yang selalu "hari ini, jam
     * sekarang"; booking lewat telepon tidak bisa dijadwalkan (audit P0-5).
     * Form ini memakai DoctorScheduleService yang sama dengan aplikasi, jadi
     * slot yang ditawarkan tidak mungkin berbeda dari slot pasien.
     */
    public function create(Request $request)
    {
        $clinicId = currentClinicId();

        if (! $clinicId) {
            return redirect()->route('admin.dashboard')->with('error', 'Pilih klinik terlebih dahulu.');
        }

        $doctors = Doctor::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'specialization', 'start_time', 'end_time']);

        $services = Service::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'price']);

        return view('admin.bookings.create', [
            'doctors' => $doctors,
            'services' => $services,
            'selectedDoctorId' => $request->integer('doctor_id') ?: null,
            'selectedDate' => $request->query('date') ?: now()->toDateString(),
            'preselectedOwner' => $request->integer('owner_id')
                ? User::with('pets:id,user_id,name,species')
                    ->where('role', 'user')
                    ->find($request->integer('owner_id'))
                : null,
            'preselectedPetId' => $request->integer('pet_id') ?: null,
        ]);
    }

    /** Slot tersedia untuk form booking admin (JSON). */
    public function slots(Request $request)
    {
        $validated = $request->validate([
            'doctor_id' => 'required|integer',
            'date' => 'required|date',
        ]);

        $clinicId = currentClinicId();

        $doctor = Doctor::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->with('clinic')
            ->find($validated['doctor_id']);

        if (! $doctor) {
            return response()->json(['success' => false, 'message' => 'Dokter tidak ditemukan di klinik ini.'], 404);
        }

        $schedule = $this->schedule->effectiveSchedule($doctor, $validated['date']);

        return response()->json([
            'success' => true,
            'schedule' => $schedule,
            'slots' => $this->schedule->slotsFor($doctor, $validated['date'], $schedule),
        ]);
    }

    /** Simpan janji temu yang dibuat staf klinik. */
    public function store(Request $request)
    {
        $clinicId = currentClinicId();

        if (! $clinicId) {
            return redirect()->route('admin.dashboard')->with('error', 'Pilih klinik terlebih dahulu.');
        }

        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'pet_id' => 'required|integer|exists:pets,id',
            'doctor_id' => 'required|integer',
            'service_id' => 'nullable|integer',
            'booking_date' => 'required|date|after_or_equal:today',
            'booking_time' => 'required|date_format:H:i',
            'notes' => 'nullable|string|max:1000',
            'confirm_now' => 'nullable|boolean',
        ]);

        $owner = User::query()
            ->where('role', 'user')
            ->find($validated['user_id']);

        $pet = Pet::query()
            ->where('user_id', $validated['user_id'])
            ->find($validated['pet_id']);

        if (! $owner || ! $pet) {
            return back()->withInput()->with('error', 'Hewan yang dipilih bukan milik pemilik tersebut.');
        }

        $doctor = Doctor::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->find($validated['doctor_id']);

        if (! $doctor) {
            return back()->withInput()->with('error', 'Dokter yang dipilih tidak aktif di klinik ini.');
        }

        $service = null;
        if (! empty($validated['service_id'])) {
            $service = Service::query()
                ->where('clinic_id', $clinicId)
                ->where('is_active', true)
                ->find($validated['service_id']);

            if (! $service) {
                return back()->withInput()->with('error', 'Layanan yang dipilih tidak aktif di klinik ini.');
            }
        }

        $clinic = currentClinic();
        $closure = $clinic?->closureOn($validated['booking_date']);
        if ($closure) {
            return back()->withInput()->with('error', 'Klinik tutup pada tanggal tersebut ('.$closure->reason.'). Pilih tanggal lain.');
        }

        if ($message = $this->schedule->validateSlot($doctor, $validated['booking_date'], $validated['booking_time'])) {
            return back()->withInput()->with('error', $message);
        }

        $duplicate = Booking::query()
            ->where('clinic_id', $clinicId)
            ->where('doctor_id', $doctor->id)
            ->whereDate('booking_date', $validated['booking_date'])
            ->whereTime('booking_time', $validated['booking_time'].':00')
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($duplicate) {
            return back()->withInput()->with('error', 'Slot ini sudah terisi booking lain. Pilih jam yang berbeda.');
        }

        $status = $request->boolean('confirm_now') ? 'confirmed' : 'pending';
        $total = (float) ($service->price ?? 0);

        $booking = Booking::create([
            'user_id' => $owner->id,
            'created_by_user_id' => auth()->id(),
            'pet_id' => $pet->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service?->id,
            'booking_date' => $validated['booking_date'],
            'booking_time' => $validated['booking_time'],
            'status' => $status,
            'notes' => $validated['notes'] ?? null,
            'total_amount' => $total,
            'paid_amount' => 0,
            'remaining_amount' => $total,
            'payment_status' => 'unpaid',
            'payment_type' => 'full',
            'clinic_id' => $clinicId,
            'confirmed_at' => $status === 'confirmed' ? now() : null,
        ]);
        AuditLog::log(
            'booking.create',
            "Booking #{$booking->id} dibuat dari panel untuk {$pet->name} ({$owner->name}) dengan {$doctor->name} pada {$validated['booking_date']} {$validated['booking_time']}.",
            $booking
        );

        return redirect()->route('admin.bookings.show', $booking->id)
            ->with('success', 'Janji temu dibuat. '.($status === 'confirmed' ? 'Status sudah dikonfirmasi.' : 'Status masih menunggu konfirmasi.'));
    }

    /**
     * Pindahkan jadwal booking tanpa membatalkannya.
     *
     * Sebelumnya satu-satunya jalan adalah batal + booking ulang, sehingga
     * riwayat kunjungan terpecah menjadi dua baris (audit P1-8).
     */
    public function reschedule(Request $request, $id)
    {
        $clinicId = currentClinicId();

        $validated = $request->validate([
            'booking_date' => 'required|date|after_or_equal:today',
            'booking_time' => 'required|date_format:H:i',
            'reason' => 'nullable|string|max:255',
        ]);

        $booking = Booking::with(['doctor', 'pet'])
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->findOrFail($id);

        if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
            return back()->with('error', 'Hanya booking yang belum selesai bisa dipindahkan.');
        }

        if (! $booking->doctor) {
            return back()->with('error', 'Booking ini tidak punya dokter, jadi jadwal tidak bisa dipindahkan.');
        }

        $closure = currentClinic()?->closureOn($validated['booking_date']);
        if ($closure) {
            return back()->with('error', 'Klinik tutup pada tanggal tersebut ('.$closure->reason.').');
        }

        if ($message = $this->schedule->validateSlot($booking->doctor, $validated['booking_date'], $validated['booking_time'])) {
            return back()->with('error', $message);
        }

        $duplicate = Booking::query()
            ->where('clinic_id', $booking->clinic_id)
            ->where('doctor_id', $booking->doctor_id)
            ->whereDate('booking_date', $validated['booking_date'])
            ->whereTime('booking_time', $validated['booking_time'].':00')
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereKeyNot($booking->id)
            ->exists();

        if ($duplicate) {
            return back()->with('error', 'Slot tujuan sudah terisi. Pilih jam lain.');
        }

        $before = $booking->booking_date.' '.$booking->booking_time;

        $booking->update([
            'booking_date' => $validated['booking_date'],
            'booking_time' => $validated['booking_time'],
            // Antrian lama tidak berlaku lagi pada tanggal baru.
            'queue_number' => null,
            'queue_date' => null,
            'queue_status' => 'waiting',
            'checked_in_at' => null,
            'called_at' => null,
            'queue_finished_at' => null,
        ]);

        AuditLog::log(
            'booking.reschedule',
            "Booking #{$booking->id} dipindahkan dari {$before} ke {$validated['booking_date']} {$validated['booking_time']}."
                .(! empty($validated['reason']) ? " Alasan: {$validated['reason']}" : ''),
            $booking
        );

        $this->fcmService->sendToUser(
            (int) $booking->user_id,
            'Jadwal kunjungan diubah',
            'Booking #'.$booking->id.' ('.($booking->pet?->name ?? 'hewan Anda').') dipindahkan ke '
                .Carbon::parse($validated['booking_date'])->translatedFormat('d F Y').' pukul '
                .$validated['booking_time'].'. Hubungi klinik bila waktu ini tidak cocok.',
            ['type' => 'booking', 'booking_id' => (string) $booking->id, 'clinic_id' => (string) $booking->clinic_id]
        );

        return back()->with('success', 'Jadwal dipindahkan ke '.$validated['booking_date'].' pukul '.$validated['booking_time'].'.');
    }

    /**
     * Show booking details — clinic scoped
     */
    public function show($id)
    {
        $clinicId = currentClinicId();
        $query = Booking::with(['user', 'pet', 'doctor', 'service', 'medicalRecord'])->where('id', $id);
        if ($clinicId) {
            $query->where('clinic_id', $clinicId);
        }
        $booking = $query->firstOrFail();

        // Ringkasan refund: berapa yang sudah dikembalikan dan berapa sisa
        // dana yang masih bisa dikembalikan. Dihitung di server agar form
        // tidak menampilkan batas yang salah.
        $refundService = app(RefundService::class);
        $refunds = $booking->refunds()->latest()->get();
        $refundedTotal = $refundService->refundedTotal($booking);
        $refundable = $refundService->refundableAmount($booking);

        // "Selesai" tanpa pelunasan hanya boleh lewat konfirmasi eksplisit
        // (checkbox di halaman). Status lunas = pembayaran penuh tercatat.
        $settled = $booking->payment_status === 'paid' || (float) $booking->remaining_amount <= 0.0;

        // ── Alur pengembalian dana ────────────────────────────────────────
        // Pasien bisa membatalkan sebelum pernah datang ke klinik, sehingga
        // klinik tidak punya nomor rekening pasien. Panel refund menyediakan
        // pesan WhatsApp siap kirim (berisi nomor booking, tanggal, nominal) dan
        // pilihan "Kembalikan via Midtrans" bila pembayarannya online.
        $patientPhone = $booking->user?->phone;
        $refundWaMessage = __('admin.refund_wa_template', [
            'name' => $booking->user?->name ?? __('admin.owner_placeholder'),
            'booking' => $booking->id,
            'date' => $booking->booking_date
                ? \Illuminate\Support\Carbon::parse($booking->booking_date)->translatedFormat('d M Y')
                : '-',
            'clinic' => $booking->clinic?->name ?? config('app.name'),
            'amount' => number_format($refundable, 0, ',', '.'),
        ]);
        $refundWaLink = WhatsApp::link($patientPhone, $refundWaMessage);
        $canRefundViaMidtrans = $refundable > 0 && $booking->refundableOnlinePayment() !== null;

        // Rekening tersamar saja yang dikirim ke view; nomor utuh hanya lewat
        // `revealRefundAccount()` yang tercatat di audit log.
        $refundDestination = $this->refundDestinationFor($booking);

        return view('admin.bookings.show', compact(
            'booking',
            'refunds',
            'refundedTotal',
            'refundable',
            'settled',
            'patientPhone',
            'refundWaMessage',
            'refundWaLink',
            'canRefundViaMidtrans',
            'refundDestination'
        ));
    }

    /**
     * Buka nomor rekening tujuan refund untuk admin klinik.
     *
     * Halaman detail sengaja hanya memuat nomor tersamar: nomor utuh baru
     * dikirim setelah admin memintanya, dan setiap pembukaan tercatat di
     * `audit_logs` (siapa, kapan, booking mana). Tanpa ini nomor rekening pasien
     * ikut tersimpan di cache browser, screenshot, dan riwayat halaman.
     */
    public function revealRefundAccount($id)
    {
        $booking = $this->scopedBookingQuery($id)->firstOrFail();
        $destination = $this->refundDestinationFor($booking);
        $account = $destination['account'];

        if (! $account) {
            return response()->json([
                'success' => false,
                'code' => 'no_refund_account',
                'message' => $destination['has_blocked_only']
                    ? __('admin.refund_account_reveal_blocked')
                    : __('admin.refund_account_reveal_missing'),
            ], 404);
        }

        $number = $account->revealAccountNumber();

        if ($number === '') {
            // Ciphertext rusak (mis. APP_KEY berganti). Jangan tampilkan apa pun;
            // minta rekening diisi ulang supaya klinik tidak transfer ke nomor
            // yang tidak bisa dipastikan.
            return response()->json([
                'success' => false,
                'code' => 'unreadable_account',
                'message' => __('admin.refund_account_reveal_unreadable'),
            ], 409);
        }

        $bankName = optional($account->bank)->name ?? __('admin.refund_accounts.unknown_bank');

        AuditLog::log(
            'refund_account.reveal',
            'Nomor rekening tujuan refund dibuka untuk booking #'.$booking->id
                .' ('.$bankName.', akun berakhiran '.substr($number, -4).')',
            $booking
        );

        return response()->json([
            'success' => true,
            'data' => [
                'bank_name' => $bankName,
                'account_number' => $number,
                'account_holder_name' => $account->account_holder_name,
                'verification_status' => $account->verification_status,
                'verification_status_label' => $account->statusLabel(),
            ],
        ]);
    }

    /**
     * Rekening tujuan refund untuk satu booking.
     *
     * Hanya rekening milik pemilik booking dan hanya yang masih boleh dipakai
     * (`UserRefundAccount::scopeUsable`). Rekening yang sudah ditolak atau
     * dinonaktifkan tidak pernah ditawarkan supaya klinik tidak mengirim uang
     * ke rekening yang sudah tidak sah.
     *
     * @return array{account: ?UserRefundAccount, has_blocked_only: bool}
     */
    private function refundDestinationFor(Booking $booking): array
    {
        // Utama didahulukan, sisanya urut waktu dibuat — sama dengan urutan di
        // aplikasi pemilik, jadi admin melihat pilihan yang konsisten.
        $owner = User::query()->find($booking->user_id);
        $accounts = $owner?->refundAccounts()
            ->with('bank')
            ->orderByDesc('is_primary')
            ->orderBy('created_at')
            ->get() ?? collect();

        $usable = $accounts->filter(fn (UserRefundAccount $account) => $account->isUsable());

        return [
            'account' => $usable->first(),
            'has_blocked_only' => $accounts->isNotEmpty() && $usable->isEmpty(),
        ];
    }

    /** Booking milik klinik yang sedang aktif di sesi admin. */
    private function scopedBookingQuery($id)
    {
        $query = Booking::query()->where('id', $id);

        if ($clinicId = currentClinicId()) {
            $query->where('clinic_id', $clinicId);
        }

        return $query;
    }

    /**
     * Confirm booking — clinic scoped
     */
    public function confirm($id)
    {
        $clinicId = currentClinicId();

        // PHASE 3 (C-01): status transition under row lock so concurrent
        // confirm/cancel/complete cannot interleave (last-write-wins).
        $booking = DB::transaction(function () use ($id, $clinicId) {
            $query = Booking::with(['pet'])->where('status', 'pending')->where('id', $id);
            if ($clinicId) {
                $query->where('clinic_id', $clinicId);
            }
            $booking = $query->lockForUpdate()->firstOrFail();

            $booking->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
            ]);

            return $booking;
        });

        $sent = $this->fcmService->sendBookingStatusUpdate(
            $booking->user_id,
            $booking->pet->name,
            'confirmed',
            (string) $booking->booking_date,
            $booking->id,
            $booking->pet_id,
            $booking->doctor_id,
            $booking->clinic_id
        );

        AuditLog::log('booking.confirm', "Confirmed booking #{$id} for {$booking->pet->name}", $booking);

        return redirect()->back()->with(
            $sent ? 'success' : 'warning',
            $sent ? 'Booking confirmed and notification sent successfully' : 'Booking confirmed, but push notification could not be delivered.'
        );
    }

    /**
     * Complete booking — clinic scoped
     */
    public function complete(Request $request, $id)
    {
        $clinicId = currentClinicId();

        // Penanda bila transisi ditolak karena tagihan belum lunas. Ditangani
        // di luar transaksi supaya pengguna mendapat pesan yang bisa
        // ditindaklanjuti, bukan halaman error 500.
        $blockedByUnpaid = null;
        $blockedByNoRecord = null;

        // PHASE 3 (C-01): see confirm().
        $booking = DB::transaction(function () use ($id, $clinicId, $request, &$blockedByUnpaid, &$blockedByNoRecord) {
            $query = Booking::with(['pet'])->whereIn('status', ['pending', 'confirmed'])->where('id', $id);
            if ($clinicId) {
                $query->where('clinic_id', $clinicId);
            }
            $booking = $query->lockForUpdate()->firstOrFail();

            // Kunjungan yang selesai tanpa rekam medis kehilangan justru data
            // yang menjadi alasan klinik memakai sistem ini (audit P1-9).
            // Walk-in tanpa layanan tetap boleh, tetapi harus lewat konfirmasi
            // sadar yang tercatat di audit log.
            $hasRecord = $booking->medicalRecord()->exists();
            if (! $hasRecord && ! $request->boolean('confirm_no_record')) {
                $blockedByNoRecord = $booking;

                return null;
            }

            // Aturan sama dengan Pet Shop (ProductOrderService::complete):
            // transaksi yang belum lunas tidak boleh ditutup tanpa tindakan
            // sadar. "Lunas" = tercatat paid atau sisa tagihan sudah 0.
            $settled = $booking->payment_status === 'paid' || (float) $booking->remaining_amount <= 0.0;

            if (! $settled && ! $request->boolean('confirm_unpaid')) {
                $blockedByUnpaid = $booking;

                return null;
            }

            $booking->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            return $booking;
        });

        if ($blockedByNoRecord) {
            return redirect()->back()->with('error', 'Kunjungan ini belum punya rekam medis. Buat rekam medis terlebih dahulu, atau centang "Selesaikan tanpa rekam medis" bila memang tidak ada tindakan yang dicatat.');
        }

        if ($blockedByUnpaid) {
            return redirect()->back()->with('error', __('admin.complete_unpaid_blocked', [
                'id' => $blockedByUnpaid->id,
                'amount' => 'Rp '.number_format((float) $blockedByUnpaid->remaining_amount, 0, ',', '.'),
            ]));
        }

        $sent = $this->fcmService->sendBookingStatusUpdate(
            $booking->user_id,
            $booking->pet->name,
            'completed',
            (string) $booking->booking_date,
            $booking->id,
            $booking->pet_id,
            $booking->doctor_id,
            $booking->clinic_id
        );

        AuditLog::log('booking.complete', "Completed booking #{$id} for {$booking->pet->name}".($request->boolean('confirm_no_record') && ! $booking->medicalRecord()->exists() ? ' (tanpa rekam medis, disetujui admin)' : ''), $booking);

        return redirect()->back()->with(
            $sent ? 'success' : 'warning',
            $sent ? 'Booking marked as completed and notification sent' : 'Booking marked as completed, but push notification could not be delivered.'
        );
    }

    /**
     * Cancel booking — clinic scoped
     */
    public function cancel(Request $request, $id)
    {
        $clinicId = currentClinicId();

        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        // PHASE 3 (C-01): see confirm().
        $booking = DB::transaction(function () use ($id, $clinicId, $request) {
            $query = Booking::with(['pet'])->whereIn('status', ['pending', 'confirmed'])->where('id', $id);
            if ($clinicId) {
                $query->where('clinic_id', $clinicId);
            }
            $booking = $query->lockForUpdate()->firstOrFail();

            $booking->update([
                'status' => 'cancelled',
                'cancellation_reason' => $request->input('reason'),
            ]);

            // Uang yang sudah masuk menjadi kewajiban refund sejak detik ini,
            // bukan menunggu admin membuka halaman pembayaran. Status ditulis di
            // dalam transaksi yang sama dengan pembatalan supaya tidak pernah ada
            // booking batal yang masih terlihat `paid`.
            $booking->syncRefundPaymentStatus();

            $this->queue->releaseOnCancel($booking, $request->input('reason'));

            return $booking;
        });

        $sent = $this->fcmService->sendBookingStatusUpdate(
            $booking->user_id,
            $booking->pet->name,
            'cancelled',
            (string) $booking->booking_date,
            $booking->id,
            $booking->pet_id,
            $booking->doctor_id,
            $booking->clinic_id
        );

        AuditLog::log('booking.cancel', "Cancelled booking #{$id} for {$booking->pet->name}", $booking);

        // Pembatalan hanya mengubah status booking. Uang yang sudah masuk tetap
        // tercatat di `paid_amount`, tetapi tidak ada satu baris pun yang
        // menyatakan kewajiban mengembalikannya (refund dicatat manual lewat
        // halaman pembayaran). Akibatnya booking batal yang sudah dibayar mudah
        // terlewat: pasien sudah tidak punya antrian, uangnya masih di klinik.
        // Jejak eksplisit di bawah ini membuat kewajiban refund terlihat di audit
        // log dan di pesan setelah aksi. `payment_status` booking sudah menjadi
        // `refund_pending` (lihat Booking::syncRefundPaymentStatus), sehingga
        // booking ini juga muncul di daftar "refund belum dicatat" pada halaman
        // pembayaran.
        $paidAmount = $booking->refundableAmount();

        if ($paidAmount > 0) {
            AuditLog::log(
                'booking.refund_due',
                sprintf(
                    'Booking #%d dibatalkan setelah menerima Rp%s; refund belum dicatat.',
                    $booking->id,
                    number_format($paidAmount, 0, ',', '.')
                ),
                $booking
            );

            Log::warning('Booking dibatalkan padahal sudah ada pembayaran', [
                'booking_id' => $booking->id,
                'clinic_id' => $booking->clinic_id,
                'paid_amount' => $paidAmount,
            ]);

            try {
                $this->fcmService->sendToUser(
                    (int) $booking->user_id,
                    'Pembatalan diterima',
                    'Booking '.$booking->pet->name.' dibatalkan. Dana yang sudah dibayarkan akan diproses pengembaliannya oleh klinik.',
                    [
                        'type' => 'payment',
                        'booking_id' => (string) $booking->id,
                        'clinic_id' => (string) $booking->clinic_id,
                    ]
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim notifikasi refund pembatalan', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $message = $sent
            ? 'Booking cancelled and notification sent successfully'
            : 'Booking cancelled, but push notification could not be delivered.';

        if ($paidAmount > 0) {
            $message .= ' Dana masuk Rp'.number_format($paidAmount, 0, ',', '.')
                .' masih perlu direfund melalui halaman pembayaran.';
        }

        return redirect()->back()->with(
            $sent ? ($paidAmount > 0 ? 'warning' : 'success') : 'warning',
            $message
        );
    }

    /**
     * Export bookings as PDF — clinic scoped
     */
    public function exportPdf(Request $request)
    {
        $validated = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            // PHASE 4: honor the index filters the UI hint promises.
            'status' => 'nullable|in:pending,confirmed,completed,cancelled',
            'date' => 'nullable|date',
            'search' => 'nullable|string|max:100',
        ]);

        $clinicId = currentClinicId();
        $query = Booking::with(['pet.user', 'doctor', 'service'])
            ->when($clinicId, fn ($q) => $q->where('clinic_id', $clinicId))
            ->latest();

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['date'])) {
            $query->where('booking_date', $validated['date']);
        }

        if (! empty($validated['from'])) {
            $query->where('booking_date', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->where('booking_date', '<=', $validated['to']);
        }

        // Kata kunci yang sama dengan layar daftar, supaya berkas yang diunduh
        // benar-benar berisi baris yang sedang dilihat admin.
        $term = trim((string) ($validated['search'] ?? ''));
        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function ($q) use ($like) {
                $q->where('id', 'like', $like)
                    ->orWhereHas('user', function ($u) use ($like) {
                        $u->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like);
                    })
                    ->orWhereHas('pet', fn ($p) => $p->where('name', 'like', $like))
                    ->orWhereHas('doctor', fn ($d) => $d->where('name', 'like', $like));
            });
        }

        $bookings = $query->get();
        $html = view('admin.exports.bookings_pdf', compact('bookings'))->render();
        $dompdf = new Dompdf;
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="bookings-export-'.now()->format('Y-m-d').'.pdf"');
    }

    public function sendReminder(Request $request, $id)
    {
        $request->validate([
            'reminder_type' => 'required|in:1_hour,tomorrow,custom',
            'custom_message' => 'nullable|string|max:255|required_if:reminder_type,custom',
        ]);

        $clinicId = currentClinicId();
        $query = Booking::with(['user', 'pet', 'doctor'])->where('id', $id);
        if ($clinicId) {
            $query->where('clinic_id', $clinicId);
        }
        $booking = $query->firstOrFail();

        $sent = $this->fcmService->sendManualReminder(
            $booking->user_id,
            $booking->pet->name,
            $booking->doctor->name,
            (string) $booking->booking_date,
            (string) $booking->booking_time,
            (string) $request->input('reminder_type', 'tomorrow'),
            $request->input('custom_message'),
            $booking->id,
            $booking->pet_id,
            $booking->doctor_id
        );

        // PHASE 4: status reminder hanya dicatat saat benar-benar terkirim.
        // Pengiriman gagal tidak boleh membuat admin mengira pasien sudah
        // diingatkan (dan tidak boleh memblokir percobaan berikutnya).
        if ($sent) {
            $booking->update(['last_reminder_at' => now()]);
        }

        AuditLog::log('booking.send_reminder', "Sent reminder for booking #{$id} to {$booking->user->name}", $booking);

        return redirect()->back()
            ->with(
                $sent ? 'success' : 'warning',
                $sent
                    ? 'Reminder sent to '.$booking->user->name.'\'s device!'
                    : 'Reminder request was saved, but push notification could not be delivered to the device.'
            );
    }
}
