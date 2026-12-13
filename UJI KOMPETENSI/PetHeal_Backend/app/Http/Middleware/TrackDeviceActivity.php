<?php

namespace App\Http\Middleware;

use App\Services\SecurityMonitoringService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menjaga "Terakhir aktif" perangkat tetap akurat.
 *
 * Dipanggil pada setiap request API yang sudah terautentikasi. Penulisan ke
 * database dibatasi sekali per 5 menit per token (lihat
 * SecurityMonitoringService::touch) supaya tidak menambah beban pada setiap
 * request.
 */
class TrackDeviceActivity
{
    public function __construct(private readonly SecurityMonitoringService $security) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            try {
                $this->security->touch($user, $request);
            } catch (\Throwable $e) {
                // Pencatatan aktivitas tidak boleh menggagalkan request bisnis.
                report($e);
            }
        }

        return $next($request);
    }
}
