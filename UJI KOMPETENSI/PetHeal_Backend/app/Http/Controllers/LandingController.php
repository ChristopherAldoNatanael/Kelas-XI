<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Halaman publik yang tidak butuh data pengguna: landing, halaman maintenance,
 * dan penanda maintenance untuk load balancer.
 *
 * Rute closure dipindahkan ke controller agar `php artisan route:cache` bisa
 * dipakai di produksi. Route cache memangkas waktu bootstrap karena seluruh
 * definisi rute dibaca dari satu berkas PHP, bukan dieksekusi ulang.
 */
class LandingController extends Controller
{
    public function index(): RedirectResponse|\Illuminate\View\View
    {
        if (app()->isDownForMaintenance()) {
            return redirect()->route('maintenance');
        }

        $stats = Cache::remember('landing_stats_v1', 60, function () {
            $count = function (string $class, ?\Closure $scope = null) {
                try {
                    $query = $class::query();
                    if ($scope) {
                        $scope($query);
                    }

                    return $query->count();
                } catch (\Throwable) {
                    return null;
                }
            };

            return [
                'doctors' => $count(Doctor::class, fn ($q) => $q->where('is_active', true)),
                'todayBookings' => $count(Booking::class, fn ($q) => $q->whereDate('booking_date', today())),
                'patients' => $count(User::class, fn ($q) => $q->where('role', 'user')),
                'records' => $count(MedicalRecord::class),
                'clinics' => $count(Clinic::class, fn ($q) => $q->where('is_active', true)),
                'services' => $count(Service::class, fn ($q) => $q->where('is_active', true)),
            ];
        });

        // Satu ping database per kunjungan: cukup untuk indikator "server
        // merespons" tanpa menjalankan query statistik lagi (sudah di-cache).
        $healthy = false;
        try {
            DB::select('select 1');
            $healthy = true;
        } catch (\Throwable) {
            $healthy = false;
        }

        return view('welcome', $stats + ['healthy' => $healthy]);
    }

    public function maintenance(): \Illuminate\View\View
    {
        return view('maintenance');
    }

    public function downJson(): JsonResponse
    {
        return response()->json(['maintenance' => true, 'message' => 'Sedang dalam pemeliharaan'], 503);
    }
}
