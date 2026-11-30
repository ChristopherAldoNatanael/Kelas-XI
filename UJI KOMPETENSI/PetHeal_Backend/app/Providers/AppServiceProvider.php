<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use App\Support\Mail\BrevoApiTransport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Transport email verifikasi lewat Brevo REST API (bukan SMTP relay).
        Mail::extend('brevo-api', fn () => new BrevoApiTransport((string) config('services.brevo.key')));

        // Force HTTPS hanya di production, atau kalau APP_URL pakai ngrok/https
        // Di local dengan APP_URL=http://127.0.0.1:8000 → TIDAK force HTTPS
        $appUrl = config('app.url', '');
        $isProduction = config('app.env') === 'production';
        $isNgrok = str_contains($appUrl, 'ngrok');
        $isHttpsUrl = str_starts_with($appUrl, 'https://');

        if ($isProduction || ($isNgrok && $isHttpsUrl)) {
            URL::forceScheme('https');
        }
        
        // Pagination bawaan Laravel memakai komponen generik yang terlihat
        // asing di konsol admin, jadi seluruh admin memakai view "petheal"
        // (resources/views/vendor/pagination/petheal.blade.php).
        Paginator::defaultView('pagination::petheal');

        // Tunnel publik (ngrok/Cloudflare) sering dipakai untuk mencoba aplikasi
        // dari perangkat lain. Halaman WEB (admin & portal dokter) tidak
        // melewati sanitasi error milik API, sehingga stack trace + query +
        // path server bisa tampil di browser saat APP_DEBUG=true.
        //
        // Debug dimatikan HANYA untuk host tunnel: pengembangan di localhost
        // tetap menampilkan pesan lengkap, demo lewat tunnel tidak membocorkan
        // isi server. Error tetap tercatat di storage/logs.
        if (! $this->app->runningInConsole() && $this->app->bound('request')) {
            $host = strtolower(request()->getHost());

            if (preg_match('/(^|\.)(ngrok(-free)?\.(dev|app|io)|ngrok\.io|trycloudflare\.com|loca\.lt)$/', $host)) {
                config(['app.debug' => false]);
            }
        }

        // Share $isSuperAdmin and $allClinics with all admin views
        View::composer('admin.*', function ($view) {
            $user = auth()->user();
            $isSuperAdmin = $user && $user->role === 'super_admin';
            $view->with('isSuperAdmin', $isSuperAdmin);

            if ($isSuperAdmin) {
                $clinics = \Illuminate\Support\Facades\Cache::remember('admin_active_clinics', 300, function () {
                    return \App\Models\Clinic::where('is_active', true)->orderBy('name')->get();
                });
                $view->with('allClinics', $clinics);
            }
        });
        
        // Configure rate limiters
        // Stream chat: satu koneksi bisa berumur 25 detik lalu menyambung ulang.
        RateLimiter::for('chat-stream', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(8)->by(strtolower((string) $request->input('email')) . '|' . $request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')) . '|' . $request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(3)->by(strtolower((string) $request->input('email')) . '|' . $request->ip());
        });

        // Verifikasi kode reset dilonggarkan seperti otp-verify: satu percobaan
        // = verify + reset (2 request), dan salah kode sudah dibatasi 5x di
        // OtpService. Throttle ketat di sini hanya mengunci user yang salah ketik.
        RateLimiter::for('password-reset-verify', function (Request $request) {
            return Limit::perMinute(10)->by(strtolower((string) $request->input('email')) . '|' . $request->ip());
        });

        // Kirim kode OTP dibatasi ketat (memakai kuota email Gmail), sementara
        // verifikasi kode dibatasi longgar: percobaan salah sudah dibatasi di
        // OtpService (maks 5 per kode), jadi throttle ketat di sini hanya akan
        // mengunci user yang salah ketik.
        RateLimiter::for('otp-send', function (Request $request) {
            $key = strtolower((string) $request->input('email')) . '|' . $request->ip();

            return [
                Limit::perMinute(3)->by($key),
                Limit::perDay(20)->by($key),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            return Limit::perMinute(10)->by(
                strtolower((string) $request->input('email')) . '|' . $request->ip()
            );
        });

        // Kode dashboard admin dikirim ke email akun yang sedang login, jadi
        // batasnya per akun (bukan per input email yang bisa dipalsukan).
        RateLimiter::for('admin-otp-send', function (Request $request) {
            $key = 'admin|' . ($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(2)->by($key),
                Limit::perDay(10)->by($key),
            ];
        });

        // Percobaan kode dibatasi 5x per kode di OtpService; throttle ini hanya
        // mencegah spam submit dari satu akun.
        RateLimiter::for('admin-password-verify', function (Request $request) {
            return Limit::perMinute(10)->by('admin-password|' . ($request->user()?->id ?: $request->ip()));
        });

        // Portal dokter memakai aturan yang sama dengan admin: kode dikirim ke
        // email akun yang sedang login, jadi kuncinya per akun.
        RateLimiter::for('doctor-otp-send', function (Request $request) {
            $key = 'doctor|' . ($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(2)->by($key),
                Limit::perDay(10)->by($key),
            ];
        });

        RateLimiter::for('doctor-password-verify', function (Request $request) {
            return Limit::perMinute(10)->by('doctor-password|' . ($request->user()?->id ?: $request->ip()));
        });

        // Aksi sensitif akun pet owner (hapus akun & ganti email). Endpoint ini
        // sudah di belakang Bearer token, jadi kuncinya per AKUN — bukan per
        // input email yang bisa dipalsukan untuk mengakali kuota kirim.
        RateLimiter::for('account-otp-send', function (Request $request) {
            $key = 'account-otp|' . ($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(3)->by($key),
                Limit::perDay(10)->by($key),
            ];
        });

        RateLimiter::for('account-otp-verify', function (Request $request) {
            return Limit::perMinute(10)->by(
                'account-otp-verify|' . ($request->user()?->id ?: $request->ip())
            );
        });

        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('payment', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });


        RateLimiter::for('webhook', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        // Katalog publik (discovery klinik, kategori, perbandingan harga) dipakai
        // halaman onboarding & halaman klinik sebelum login, jadi diberi batas
        // per IP yang longgar tapi tetap ada.
        RateLimiter::for('public-catalog', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });

        
        RateLimiter::for('api-heavy', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        // Panel kesiapan klinik di dashboard memakai cache 2 menit. Setiap
        // perubahan data yang memengaruhi checklist/panel harus membuang cache
        // agar status tidak menampilkan kondisi lama setelah disimpan.
        $flushReadiness = function ($model) {
            \App\Services\ClinicReadinessService::forget($model->clinic_id ?? null);
        };

        \App\Models\Clinic::saved(function ($model) {
            \App\Services\ClinicReadinessService::forget($model->id);
        });

        foreach ([
            \App\Models\ClinicPaymentAccount::class,
            \App\Models\ClinicMerchantConfig::class,
            \App\Models\Doctor::class,
            \App\Models\Service::class,
            \App\Models\ClinicProduct::class,
            \App\Models\ProfessionalCredential::class,
            \App\Models\PrivacyRequest::class,
        ] as $modelClass) {
            $modelClass::saved($flushReadiness);
            $modelClass::deleted($flushReadiness);
        }

        // Notifikasi internal staf. Dipasang sebagai model event, bukan
        // duplikasi di setiap controller, supaya SEMUA jalur pembuatan data
        // (aplikasi Android, walk-in, panel admin, webhook Midtrans) memberi
        // kabar yang sama. Service menulis satu insert massal per event.
        \App\Models\Booking::created(function (\App\Models\Booking $booking) {
            app(\App\Services\AdminNotificationService::class)->bookingCreated($booking);
            // Dokter yang ditugaskan juga perlu tahu tanpa membuka menu.
            app(\App\Services\AdminNotificationService::class)->bookingAssignedToDoctor($booking);
        });

        \App\Models\Booking::updated(function (\App\Models\Booking $booking) {
            if ($booking->wasChanged('payment_status')
                && in_array($booking->payment_status, ['paid', 'dp_paid', 'partial'], true)) {
                app(\App\Services\AdminNotificationService::class)->bookingPaid($booking, $booking->payment_status);
            }
        });

        \App\Models\ServiceRequest::created(function (\App\Models\ServiceRequest $serviceRequest) {
            app(\App\Services\AdminNotificationService::class)->serviceRequested($serviceRequest);
            app(\App\Services\AdminNotificationService::class)->serviceRequestForDoctor($serviceRequest);
        });

        // Pesan chat dari pemilik → notifikasi ke dokter yang menangani.
        \App\Models\ChatMessage::created(function (\App\Models\ChatMessage $message) {
            $conversation = $message->conversation;

            if ($conversation) {
                app(\App\Services\AdminNotificationService::class)->chatMessageForDoctor($conversation, $message);
            }
        });

        \App\Models\PrivacyRequest::created(function (\App\Models\PrivacyRequest $privacyRequest) {
            app(\App\Services\AdminNotificationService::class)->privacyRequested($privacyRequest);
        });

        \App\Models\ProductOrder::created(function (\App\Models\ProductOrder $order) {
            app(\App\Services\AdminNotificationService::class)->petShopOrdered($order);
        });

        // Badge peringatan stok obat di menu. Dihitung sekali per menit per
        // klinik dan dibagikan ke seluruh halaman admin lewat satu composer,
        // sehingga tidak menambah query di setiap request (audit P3-7).
        View::composer('layouts.admin', function ($view) {
            $alerts = ['low_stock' => 0, 'expired' => 0];
            $clinicId = auth()->check() ? currentClinicId() : null;

            if ($clinicId) {
                try {
                    $alerts = \Illuminate\Support\Facades\Cache::remember(
                        'menu_medicine_alerts_' . $clinicId,
                        60,
                        fn () => [
                            'low_stock' => \App\Models\Medicine::where('clinic_id', $clinicId)
                                ->lowStock()->where('is_active', true)->count(),
                            'expired' => \App\Models\Medicine::where('clinic_id', $clinicId)
                                ->expired()->notDisposed()->count(),
                        ]
                    );
                } catch (\Throwable $e) {
                    $alerts = ['low_stock' => 0, 'expired' => 0];
                }
            }

            $view->with('menuAlerts', $alerts);
        });
    }
}
