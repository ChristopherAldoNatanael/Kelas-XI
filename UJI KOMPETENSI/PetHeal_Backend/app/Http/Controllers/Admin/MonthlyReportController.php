<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\MedicalRecord;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Laporan bulanan terpadu.
 *
 * Sebelum ini pemilik klinik harus menjumlahkan sendiri pendapatan dari
 * halaman pembayaran, rekam medis, dan penjualan Pet Shop (audit P2-17), dan
 * tidak ada metrik retensi / no-show (P2-18). Halaman ini menyatukan semuanya
 * dalam satu periode dan bisa diunduh sebagai CSV untuk pembukuan.
 *
 * Angka memakai definisi yang sama dengan dashboard:
 *  - pendapatan booking  = paid_amount booking pada periode − refund,
 *  - biaya tambahan      = medical_records.extra_payment_paid_amount,
 *  - Pet Shop            = product_orders.total_amount yang completed.
 */
class MonthlyReportController extends Controller
{
    public function index(Request $request)
    {
        $clinicId = currentClinicId();

        abort_unless($clinicId, 403, 'Pilih klinik terlebih dahulu.');

        [$month, $start, $end] = $this->resolvePeriod($request);

        return view('admin.reports.monthly', array_merge(
            ['month' => $month, 'start' => $start, 'end' => $end],
            $this->build($clinicId, $start, $end)
        ));
    }

    public function export(Request $request)
    {
        $clinicId = currentClinicId();

        abort_unless($clinicId, 403, 'Pilih klinik terlebih dahulu.');

        [$month, $start, $end] = $this->resolvePeriod($request);
        $data = $this->build($clinicId, $start, $end);

        AuditLog::log('report.monthly.export', 'Mengekspor laporan bulanan ' . $month . ' ke CSV.', null);

        $filename = 'laporan-bulanan-' . $month . '.csv';

        return response()->streamDownload(function () use ($data, $start, $end, $month) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, ['Laporan bulanan klinik', $month]);
            fputcsv($out, ['Periode', $start->format('Y-m-d') . ' s/d ' . $end->format('Y-m-d')]);
            fputcsv($out, []);

            fputcsv($out, ['Ringkasan kunjungan']);
            fputcsv($out, ['Total booking', $data['visits']['total']]);
            fputcsv($out, ['Selesai', $data['visits']['completed']]);
            fputcsv($out, ['Dibatalkan', $data['visits']['cancelled']]);
            fputcsv($out, ['Tidak hadir (no-show)', $data['visits']['no_show']]);
            fputcsv($out, ['Tingkat no-show (%)', $data['visits']['no_show_rate']]);
            fputcsv($out, ['Pasien unik', $data['patients']['total']]);
            fputcsv($out, ['Pasien baru', $data['patients']['new']]);
            fputcsv($out, ['Pasien kembali', $data['patients']['returning']]);
            fputcsv($out, []);

            fputcsv($out, ['Pendapatan']);
            foreach ($data['revenue']['lines'] as $line) {
                fputcsv($out, [$line['label'], $line['amount']]);
            }
            fputcsv($out, ['Total diterima', $data['revenue']['total']]);
            fputcsv($out, []);

            fputcsv($out, ['Kunjungan per dokter']);
            fputcsv($out, ['Dokter', 'Kunjungan', 'Selesai']);
            foreach ($data['doctors'] as $row) {
                fputcsv($out, [$row['name'], $row['visits'], $row['completed']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Pendapatan per layanan']);
            fputcsv($out, ['Layanan', 'Jumlah booking', 'Nilai']);
            foreach ($data['services'] as $row) {
                fputcsv($out, [$row['name'], $row['bookings'], $row['amount']]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function resolvePeriod(Request $request): array
    {
        $request->validate([
            'month' => 'nullable|date_format:Y-m',
        ]);

        $month = $request->input('month') ?: now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        $end = $start->copy()->endOfMonth()->endOfDay();

        return [$month, $start, $end];
    }

    private function build(int $clinicId, Carbon $start, Carbon $end): array
    {
        // ── Kunjungan: satu query conditional aggregation ────────────────────
        $visitRow = Booking::query()
            ->where('clinic_id', $clinicId)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN queue_status = 'no_show' THEN 1 ELSE 0 END) as no_show")
            ->first();

        $total = (int) ($visitRow->total ?? 0);
        $noShow = (int) ($visitRow->no_show ?? 0);

        $visits = [
            'total' => $total,
            'completed' => (int) ($visitRow->completed ?? 0),
            'cancelled' => (int) ($visitRow->cancelled ?? 0),
            'no_show' => $noShow,
            'no_show_rate' => $total > 0 ? round($noShow / $total * 100, 1) : 0.0,
        ];

        // ── Pasien baru vs kembali ──────────────────────────────────────────
        $patientIds = Booking::query()
            ->where('clinic_id', $clinicId)
            ->whereBetween('created_at', [$start, $end])
            ->distinct()
            ->pluck('user_id')
            ->filter()
            ->values();

        $firstVisit = Booking::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('user_id', $patientIds->all() ?: [0])
            ->selectRaw('user_id, MIN(created_at) as first_at')
            ->groupBy('user_id')
            ->pluck('first_at', 'user_id');

        $newPatients = $firstVisit->filter(fn ($date) => Carbon::parse($date)->between($start, $end))->count();

        $patients = [
            'total' => $patientIds->count(),
            'new' => $newPatients,
            'returning' => max($patientIds->count() - $newPatients, 0),
        ];

        // ── Pendapatan ──────────────────────────────────────────────────────
        $bookingRevenue = (float) Booking::query()
            ->where('clinic_id', $clinicId)
            ->whereBetween('created_at', [$start, $end])
            ->sum('paid_amount');

        $refunds = (float) DB::table('booking_refunds')
            ->whereIn('booking_id', Booking::query()
                ->where('clinic_id', $clinicId)
                ->whereBetween('created_at', [$start, $end])
                ->select('id'))
            ->sum('amount');

        $extras = (float) MedicalRecord::query()
            ->where('clinic_id', $clinicId)
            ->whereBetween('created_at', [$start, $end])
            ->sum('extra_payment_paid_amount');

        $petShop = (float) DB::table('product_orders')
            ->where('clinic_id', $clinicId)
            ->whereBetween('created_at', [$start, $end])
            ->where('status', 'completed')
            ->sum('total_amount');

        $revenue = [
            'lines' => [
                ['label' => 'Pembayaran booking (setelah refund)', 'amount' => (int) round($bookingRevenue - $refunds)],
                ['label' => 'Biaya tindakan tambahan', 'amount' => (int) round($extras)],
                ['label' => 'Penjualan Pet Shop', 'amount' => (int) round($petShop)],
            ],
            'total' => (int) round($bookingRevenue - $refunds + $extras + $petShop),
            'refunds' => (int) round($refunds),
        ];

        // ── Kunjungan per dokter ────────────────────────────────────────────
        $doctors = Booking::query()
            ->where('bookings.clinic_id', $clinicId)
            ->whereBetween('bookings.created_at', [$start, $end])
            ->join('doctors', 'doctors.id', '=', 'bookings.doctor_id')
            ->selectRaw('doctors.id, doctors.name, COUNT(*) as visits')
            ->selectRaw("SUM(CASE WHEN bookings.status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->groupBy('doctors.id', 'doctors.name')
            ->orderByDesc('visits')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'visits' => (int) $row->visits,
                'completed' => (int) $row->completed,
            ])
            ->all();

        // ── Pendapatan per layanan ──────────────────────────────────────────
        $services = Booking::query()
            ->where('bookings.clinic_id', $clinicId)
            ->whereBetween('bookings.created_at', [$start, $end])
            ->whereNotNull('bookings.service_id')
            ->join('services', 'services.id', '=', 'bookings.service_id')
            ->selectRaw('services.name, COUNT(*) as bookings, COALESCE(SUM(bookings.paid_amount), 0) as amount')
            ->groupBy('services.name')
            ->orderByDesc('amount')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'bookings' => (int) $row->bookings,
                'amount' => (int) round((float) $row->amount),
            ])
            ->all();

        // Layanan tanpa booking pada periode tetap ditampilkan sebagai bagian
        // "tidak menghasilkan" hanya bila belum ada data sama sekali.
        if ($services === []) {
            $services = Service::query()
                ->where('clinic_id', $clinicId)
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(5)
                ->get()
                ->map(fn ($service) => [
                    'name' => $service->name,
                    'bookings' => 0,
                    'amount' => 0,
                ])
                ->all();
        }

        $maxDoctorVisits = collect($doctors)->max('visits') ?: 1;

        return compact('visits', 'patients', 'revenue', 'doctors', 'services', 'maxDoctorVisits');
    }
}
