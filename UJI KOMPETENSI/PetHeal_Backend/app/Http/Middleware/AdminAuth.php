<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;

class AdminAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Check if user is authenticated
        if (!Auth::check()) {
            return redirect()->route('admin.login');
        }

        // Akun dokter memakai portal sendiri. Arahkan (jangan logout) supaya
        // tautan lama /admin tidak memutus sesi yang masih valid.
        if (Auth::user()->role === 'doctor') {
            if (Auth::user()->doctor) {
                return redirect()->route('doctor.dashboard');
            }

            Auth::logout();

            return redirect()->route('doctor.login')
                ->withErrors(['email' => 'Akun dokter belum terhubung ke profil praktik.']);
        }

        // Staf yang dinonaktifkan pemilik klinik harus langsung kehilangan
        // akses, termasuk bila sesinya masih hidup saat tombol ditekan.
        if (Auth::user()->disabled_at !== null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Akses akun ini sudah dinonaktifkan oleh pemilik klinik.']);
        }

        // Allow super_admin, clinic_admin, and legacy admin
        $allowedRoles = ['super_admin', 'clinic_admin', 'admin'];
        if (!in_array(Auth::user()->role, $allowedRoles)) {
            Auth::logout();
            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Anda tidak memiliki akses admin.']);
        }

        // PHASE 1 (D1, fail-closed): tenant roles must be bound to a clinic.
        // Previously a tenant user with clinic_id = NULL silently inherited
        // the super_admin overview (every `when($clinicId, ...)` became unscoped).
        // PHASE 3 (F-03): the clinic must also be ACTIVE — suspending a
        // clinic (toggleActive) must actually stop its admins. super_admin
        // without clinic keeps overview (existing behavior).
        if (Auth::user()->role !== 'super_admin') {
            $clinic = Auth::user()->clinic;
            if (!Auth::user()->clinic_id || !$clinic || !$clinic->is_active) {
                Auth::logout();
                return redirect()->route('admin.login')
                    ->withErrors(['email' => __('auth.inactive_clinic')]);
            }
        }

        // A8: kata sandi lama yang belum memenuhi kebijakan baru harus diganti
        // sebelum panel dipakai. Penandanya disimpan di session saat login,
        // bukan dihitung ulang di setiap request (supaya alur lama yang sah —
        // mis. impersonasi oleh pemilik — tidak ikut terblokir).
        if ($request->session()->get('admin.password_rotation_required') === true) {
            $allowed = $request->is('admin/settings*')
                || $request->routeIs('logout')
                || $request->routeIs('admin.2fa.*');

            if (!$allowed) {
                return redirect()
                    ->route('admin.settings', ['tab' => 'keamanan'])
                    ->with('warning', 'Kata sandi Anda belum memenuhi kebijakan keamanan terbaru. Mohon diubah sekarang agar panel bisa dipakai.');
            }
        }

        return $next($request);
    }
}
