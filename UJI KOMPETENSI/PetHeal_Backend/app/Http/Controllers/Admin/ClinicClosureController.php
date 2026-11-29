<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Clinic;
use App\Models\ClinicClosure;
use App\Services\ClinicReadinessService;
use App\Services\FCMService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Libur / tutup sementara satu klinik.
 *
 * Sebelumnya tidak ada cara menutup klinik untuk libur nasional atau renovasi.
 * Pemilik harus membuat cuti satu per satu untuk setiap dokter, dan booking
 * yang sudah masuk tetap dianggap sah (audit P1-7). Data di sini dipakai
 * DoctorScheduleService::clinicWindow, sehingga endpoint slot aplikasi,
 * papan jadwal, dan pembuatan booking admin memakai jawaban yang sama.
 */
class ClinicClosureController extends Controller
{
    public function __construct(private readonly FCMService $fcm)
    {
    }

    public function store(Request $request)
    {
        $clinic = $this->clinic($request);

        $validated = $request->validate([
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|min:5|max:200',
        ], [
            'reason.required' => 'Alasan libur wajib diisi agar pasien dan staf memahami kenapa klinik tutup.',
            'reason.min' => 'Alasan libur minimal 5 karakter.',
        ]);

        $overlap = ClinicClosure::query()
            ->where('clinic_id', $clinic->id)
            ->where('start_date', '<=', $validated['end_date'])
            ->where('end_date', '>=', $validated['start_date'])
            ->exists();

        if ($overlap) {
            return back()->with('error', 'Sudah ada libur klinik pada rentang tanggal tersebut.');
        }

        $closure = ClinicClosure::create([
            'clinic_id' => $clinic->id,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'reason' => trim($validated['reason']),
            'created_by' => auth()->id(),
        ]);

        $conflicts = $this->conflictingBookings($closure)->count();

        AuditLog::log(
            'clinic.closure.create',
            "Klinik ditutup {$validated['start_date']} s/d {$validated['end_date']} ({$validated['reason']}). {$conflicts} booking bentrok.",
            $closure
        );

        ClinicReadinessService::forget($clinic->id);

        $message = 'Klinik ditutup pada rentang tanggal tersebut. Slot baru tidak akan ditawarkan.';

        if ($conflicts > 0) {
            $message .= " Ada {$conflicts} booking pada rentang itu yang perlu ditindaklanjuti.";
        }

        return back()->with($conflicts > 0 ? 'warning' : 'success', $message);
    }

    public function destroy(Request $request, $id)
    {
        $clinic = $this->clinic($request);

        $closure = ClinicClosure::where('clinic_id', $clinic->id)->findOrFail($id);
        $closure->delete();

        AuditLog::log('clinic.closure.delete', 'Libur klinik dibatalkan: ' . $closure->start_date . ' s/d ' . $closure->end_date, null);
        ClinicReadinessService::forget($clinic->id);

        return back()->with('success', 'Libur klinik dibatalkan. Slot kembali sesuai jadwal normal.');
    }

    /**
     * Batalkan booking yang jatuh pada rentang libur, dengan alasan yang sama,
     * lalu kirim pemberitahuan ke setiap pemilik hewan.
     */
    public function cancelBookings(Request $request, $id)
    {
        $clinic = $this->clinic($request);
        $closure = ClinicClosure::where('clinic_id', $clinic->id)->findOrFail($id);

        $reason = 'Klinik tutup: ' . $closure->reason;

        $bookings = $this->conflictingBookings($closure)->get();

        foreach ($bookings as $booking) {
            DB::transaction(function () use ($booking, $reason) {
                $booking->update([
                    'status' => 'cancelled',
                    'cancellation_reason' => $reason,
                ]);
            });

            AuditLog::log('booking.cancel', "Booking #{$booking->id} dibatalkan karena klinik tutup ({$closure->reason}).", $booking);

            try {
                $this->fcm->sendToUser(
                    (int) $booking->user_id,
                    'Kunjungan dibatalkan — klinik tutup',
                    'Booking #' . $booking->id . ' pada ' . $booking->booking_date . ' dibatalkan karena klinik tutup (' . $closure->reason . '). Silakan pilih jadwal baru di aplikasi.',
                    ['type' => 'booking', 'booking_id' => (string) $booking->id, 'clinic_id' => (string) $booking->clinic_id]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mengirim notifikasi pembatalan libur', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        AuditLog::log(
            'clinic.closure.cancel_bookings',
            "{$bookings->count()} booking dibatalkan karena libur klinik {$closure->start_date} s/d {$closure->end_date}.",
            $closure
        );

        return back()->with('success', $bookings->count() . ' booking dibatalkan dan pemiliknya diberi tahu.');
    }

    private function conflictingBookings(ClinicClosure $closure)
    {
        return Booking::query()
            ->where('clinic_id', $closure->clinic_id)
            ->whereBetween('booking_date', [
                $closure->start_date->toDateString(),
                $closure->end_date->toDateString(),
            ])
            ->whereIn('status', ['pending', 'confirmed']);
    }

    private function clinic(Request $request): Clinic
    {
        $user = $request->user();

        $clinic = $user->role === 'super_admin'
            ? currentClinic()
            : Clinic::find(requireTenantClinicId($user));

        abort_unless($clinic, 403, 'Akun ini belum terhubung ke klinik.');

        return $clinic;
    }
}
