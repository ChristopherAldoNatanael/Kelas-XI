<?php

namespace App\Http\Controllers\Doctor;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\QueueService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Antrian pasien milik dokter yang sedang login.
 *
 * Dokter hanya melihat booking dengan `doctor_id` dirinya pada kliniknya.
 * Pemeriksaan dinyatakan selesai lewat penyimpanan rekam medis (lihat
 * DoctorMedicalRecordController) — halaman ini tidak membuat rekam medis
 * duplikat dan tidak menutup booking tanpa dokumen klinis.
 */
class DoctorQueueController extends DoctorPortalController
{
    public function __construct(private readonly QueueService $queue)
    {
    }

    public function index(Request $request)
    {
        $doctor = $this->doctor();

        $raw = (string) $request->input('date', '');
        $date = \Illuminate\Support\Carbon::hasFormat($raw, 'Y-m-d')
            ? $raw
            : today()->toDateString();

        $bookings = Booking::with(['pet', 'user', 'service', 'medicalRecord'])
            ->where('doctor_id', $doctor->id)
            ->where('clinic_id', $doctor->clinic_id)
            ->whereDate('queue_date', $date)
            ->whereNotNull('queue_number')
            ->orderBy('queue_number')
            ->get();

        // Sama seperti papan admin: booking yang nomornya berasal dari tanggal
        // lain harus tetap terlihat sebagai "belum check-in" di tanggal
        // booking-nya, bukan hilang dari dua papan sekaligus.
        $notCheckedIn = Booking::with(['pet', 'user'])
            ->where('doctor_id', $doctor->id)
            ->where('clinic_id', $doctor->clinic_id)
            ->whereDate('booking_date', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('queue_number')
                    ->orWhereDate('queue_date', '!=', $date);
            })
            ->whereIn('status', ['pending', 'confirmed'])
            ->orderBy('booking_time')
            ->get();

        $waiting = $bookings->whereIn('queue_status', [QueueService::STATUS_WAITING, QueueService::STATUS_CALLED])->values();
        $serving = $bookings->where('queue_status', QueueService::STATUS_IN_SERVICE)->values();
        $finished = $bookings->whereIn('queue_status', [QueueService::STATUS_DONE, QueueService::STATUS_NO_SHOW])
            ->sortByDesc('queue_finished_at')->values();

        $stats = [
            'waiting' => $waiting->count(),
            'serving' => $serving->count(),
            'done' => $bookings->where('queue_status', QueueService::STATUS_DONE)->count(),
            'no_show' => $bookings->where('queue_status', QueueService::STATUS_NO_SHOW)->count(),
        ];

        return view('doctor.queue.index', compact(
            'doctor', 'date', 'waiting', 'serving', 'finished', 'notCheckedIn', 'stats'
        ));
    }

    public function call($id)
    {
        return $this->act($id, QueueService::STATUS_CALLED, 'Pasien dipanggil.');
    }

    public function recall($id)
    {
        return $this->act($id, QueueService::STATUS_CALLED, 'Panggilan ulang dikirim.');
    }

    public function start($id)
    {
        return $this->act($id, QueueService::STATUS_IN_SERVICE, 'Pemeriksaan dimulai.');
    }

    public function skip(Request $request, $id)
    {
        $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        return $this->act(
            $id,
            QueueService::STATUS_NO_SHOW,
            'Pasien dilewati.',
            $request->input('reason')
        );
    }

    /**
     * Kembalikan pasien yang terlanjur dilewati ke daftar tunggu.
     *
     * Sebelumnya status `no_show` tidak punya jalan kembali dari portal
     * dokter, sehingga salah klik membuat pasien “hilang” dari papan hari itu.
     * QueueService sudah mengizinkan `no_show → waiting`; tinggal dipakai.
     */
    public function restore($id)
    {
        return $this->act(
            $id,
            QueueService::STATUS_WAITING,
            'Pasien dikembalikan ke daftar tunggu.'
        );
    }

    /**
     * Daftarkan pasien yang belum check-in ke antrian tanggal yang dipilih.
     *
     * Dokter sering membuka praktik sebelum admin datang; tanpa aksi ini
     * pasien yang sudah hadir tidak bisa dipanggil sama sekali.
     */
    public function checkIn(Request $request, $id)
    {
        $doctor = $this->doctor();

        $date = (string) $request->input('date', '');
        $date = \Illuminate\Support\Carbon::hasFormat($date, 'Y-m-d') ? $date : today()->toDateString();

        $booking = Booking::where('doctor_id', $doctor->id)
            ->where('clinic_id', $doctor->clinic_id)
            ->findOrFail($id);

        // Nomor hanya untuk tanggal booking itu sendiri; mencegah pasien
        // besok masuk papan hari ini karena salah pilih tanggal.
        if (\Carbon\Carbon::parse($booking->booking_date)->toDateString() !== $date) {
            return back()->with('error', 'Tanggal check-in harus sama dengan tanggal booking.');
        }

        try {
            $updated = $this->queue->checkIn($booking, $date, $doctor->user_id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::log(
            'doctor.queue.check_in',
            "Dokter mendaftarkan booking #{$updated->id} ke antrian — nomor {$updated->queue_number} ({$date}).",
            $updated
        );

        return back()->with('success', "Nomor antrian {$updated->queue_number} diberikan untuk pasien.");
    }

    private function act($id, string $status, string $success, ?string $note = null)
    {
        $doctor = $this->doctor();

        $booking = Booking::where('doctor_id', $doctor->id)
            ->where('clinic_id', $doctor->clinic_id)
            ->findOrFail($id);

        try {
            $updated = $this->queue->transition($booking, $status, $note);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditLog::log(
            'doctor.queue.' . $status,
            "Dokter mengubah antrian #{$updated->queue_number} → {$updated->queue_status}.",
            $updated
        );

        return back()->with('success', $success);
    }
}
