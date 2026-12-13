<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\ChatMessage;
use App\Models\Clinic;
use App\Models\ClinicMerchantConfig;
use App\Models\ClinicPaymentAccount;
use App\Models\ClinicProduct;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\PrivacyRequest;
use App\Models\ProductOrder;
use App\Models\ProfessionalCredential;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Services\AdminNotificationService;
use App\Services\ClinicReadinessService;
use App\Support\Mail\BrevoApiTransport;
use App\Support\Monitoring\SentrySanitizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Sentry\Event as SentryEvent;
use Sentry\State\Scope as SentryScope;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Dokumentasi API (/docs/api + /docs/api.json). Lingkungan `local` selalu
        // boleh (lihat RestrictedDocsAccess). Di server sungguhan hanya super
        // admin, atau semua orang bila API_DOCS_PUBLIC=true (dipakai saat demo/
        // sidang). Spec mentahnya juga diekspor ke public/openapi.json.
        Gate::define('viewApiDocs', function ($user = null) {
            if (filter_var(env('API_DOCS_PUBLIC', false), FILTER_VALIDATE_BOOL)) {
                return true;
            }

            return $user !== null && ($user->role ?? null) === 'super_admin';
        });

        // Sentry: saringan terakhir sebelum event dikirim. Didaftarkan di sini
        // (bukan sebagai closure di config/sentry.php) supaya `config:cache`
        // tetap bisa menyerialkan konfigurasi. Processor hanya berjalan bila
        // SDK punya client (DSN terisi).
        if (class_exists(SentryScope::class)) {
            SentryScope::addGlobalEventProcessor(
                static function (SentryEvent $event): SentryEvent {
                    try {
                        return SentrySanitizer::scrubEvent($event);
                    } catch (\Throwable $e) {
                        // Saringan TIDAK BOLEH menjatuhkan event. Bila scrubbing
                        // gagal, kirim event asli (SDK sudah diminta tidak
                        // mengumpulkan PII) dan catat kegagalan tanpa payload.
                        Log::error('SentrySanitizer gagal menyaring event.', [
                            'error' => $e->getMessage(),
                        ]);

                        return $event;
                    }
                }
            );
        }

        // Transport email verifikasi lewat Brevo REST API (bukan SMTP relay).
        Mail::extend('brevo-api', fn () => new BrevoApiTransport((string) config('services.brevo.key')));

        // Skema URL mengikuti APP_URL. Jika APP_ENV=production tetapi APP_URL
        // masih http, memaksa https akan membuat tautan bertanda tangan
        // menunjuk porta TLS yang tidak dilayani server lokal.
        $appUrl = config('app.url', '');
        $isHttpsUrl = str_starts_with($appUrl, 'https://');

        if ($isHttpsUrl) {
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
                $clinics = Cache::remember('admin_active_clinics', 300, function () {
                    return Clinic::where('is_active', true)->orderBy('name')->get();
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
            return Limit::perMinute(8)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(3)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        // Verifikasi kode reset dilonggarkan seperti otp-verify: satu percobaan
        // = verify + reset (2 request), dan salah kode sudah dibatasi 5x di
        // OtpService. Throttle ketat di sini hanya mengunci user yang salah ketik.
        RateLimiter::for('password-reset-verify', function (Request $request) {
            return Limit::perMinute(10)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        // Kirim kode OTP dibatasi ketat (memakai kuota email Gmail), sementara
        // verifikasi kode dibatasi longgar: percobaan salah sudah dibatasi di
        // OtpService (maks 5 per kode), jadi throttle ketat di sini hanya akan
        // mengunci user yang salah ketik.
        RateLimiter::for('otp-send', function (Request $request) {
            $key = strtolower((string) $request->input('email')).'|'.$request->ip();

            return [
                Limit::perMinute(3)->by($key),
                Limit::perDay(20)->by($key),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            return Limit::perMinute(10)->by(
                strtolower((string) $request->input('email')).'|'.$request->ip()
            );
        });

        // Kode dashboard admin dikirim ke email akun yang sedang login, jadi
        // batasnya per akun (bukan per input email yang bisa dipalsukan).
        RateLimiter::for('admin-otp-send', function (Request $request) {
            $key = 'admin|'.($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(2)->by($key),
                Limit::perDay(10)->by($key),
            ];
        });

        // Percobaan kode dibatasi 5x per kode di OtpService; throttle ini hanya
        // mencegah spam submit dari satu akun.
        RateLimiter::for('admin-password-verify', function (Request $request) {
            return Limit::perMinute(10)->by('admin-password|'.($request->user()?->id ?: $request->ip()));
        });

        // Portal dokter memakai aturan yang sama dengan admin: kode dikirim ke
        // email akun yang sedang login, jadi kuncinya per akun.
        RateLimiter::for('doctor-otp-send', function (Request $request) {
            $key = 'doctor|'.($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(2)->by($key),
                Limit::perDay(10)->by($key),
            ];
        });

        RateLimiter::for('doctor-password-verify', function (Request $request) {
            return Limit::perMinute(10)->by('doctor-password|'.($request->user()?->id ?: $request->ip()));
        });

        // Aksi sensitif akun pet owner (hapus akun & ganti email). Endpoint ini
        // sudah di belakang Bearer token, jadi kuncinya per AKUN — bukan per
        // input email yang bisa dipalsukan untuk mengakali kuota kirim.
        RateLimiter::for('account-otp-send', function (Request $request) {
            $key = 'account-otp|'.($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(3)->by($key),
                Limit::perDay(10)->by($key),
            ];
        });

        RateLimiter::for('account-otp-verify', function (Request $request) {
            return Limit::perMinute(10)->by(
                'account-otp-verify|'.($request->user()?->id ?: $request->ip())
            );
        });

        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        // Pembukaan data sensitif di panel admin (mis. nomor rekening tujuan
        // refund). Batasnya rendah karena aksi ini tercatat di audit log dan
        // tidak perlu diulang terus-menerus dalam satu sesi kerja.
        RateLimiter::for('admin-sensitive', function (Request $request) {
            return Limit::perMinute(6)->by('admin-sensitive|'.($request->user()?->id ?: $request->ip()));
        });

        // Pengelolaan akun super admin. Dua lapis:
        //  - `management` membatasi seluruh aksi di halaman (termasuk GET) per
        //    akun, supaya sesi yang dicuri tidak bisa dipakai membanjiri sistem.
        //  - `unlock` jauh lebih ketat karena di situlah sandi + kode TOTP
        //    ditebak. Batas harian mencegah tebakan pelan-pelan (low-and-slow).
        RateLimiter::for('superadmin-management', function (Request $request) {
            $key = 'superadmin-mgmt|'.($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(40)->by($key),
                Limit::perDay(800)->by($key),
            ];
        });

        RateLimiter::for('superadmin-unlock', function (Request $request) {
            $key = 'superadmin-unlock|'.($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute(5)->by($key),
                Limit::perDay(30)->by($key),
            ];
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
            ClinicReadinessService::forget($model->clinic_id ?? null);
        };

        Clinic::saved(function ($model) {
            ClinicReadinessService::forget($model->id);
        });

        foreach ([
            ClinicPaymentAccount::class,
            ClinicMerchantConfig::class,
            Doctor::class,
            Service::class,
            ClinicProduct::class,
            ProfessionalCredential::class,
            PrivacyRequest::class,
        ] as $modelClass) {
            $modelClass::saved($flushReadiness);
            $modelClass::deleted($flushReadiness);
        }

        // Notifikasi internal staf. Dipasang sebagai model event, bukan
        // duplikasi di setiap controller, supaya SEMUA jalur pembuatan data
        // (aplikasi Android, walk-in, panel admin, webhook Midtrans) memberi
        // kabar yang sama. Service menulis satu insert massal per event.
        Booking::created(function (Booking $booking) {
            app(AdminNotificationService::class)->bookingCreated($booking);
            // Dokter yang ditugaskan juga perlu tahu tanpa membuka menu.
            app(AdminNotificationService::class)->bookingAssignedToDoctor($booking);
        });

        Booking::updated(function (Booking $booking) {
            if ($booking->wasChanged('payment_status')
                && in_array($booking->payment_status, ['paid', 'dp_paid', 'partial'], true)) {
                app(AdminNotificationService::class)->bookingPaid($booking, $booking->payment_status);
            }
        });

        ServiceRequest::created(function (ServiceRequest $serviceRequest) {
            app(AdminNotificationService::class)->serviceRequested($serviceRequest);
            app(AdminNotificationService::class)->serviceRequestForDoctor($serviceRequest);
        });

        // Pesan chat dari pemilik → notifikasi ke dokter yang menangani.
        ChatMessage::created(function (ChatMessage $message) {
            $conversation = $message->conversation;

            if ($conversation) {
                app(AdminNotificationService::class)->chatMessageForDoctor($conversation, $message);
            }
        });

        PrivacyRequest::created(function (PrivacyRequest $privacyRequest) {
            app(AdminNotificationService::class)->privacyRequested($privacyRequest);
        });

        ProductOrder::created(function (ProductOrder $order) {
            app(AdminNotificationService::class)->petShopOrdered($order);
        });

        // Badge peringatan stok obat di menu. Dihitung sekali per menit per
        // klinik dan dibagikan ke seluruh halaman admin lewat satu composer,
        // sehingga tidak menambah query di setiap request (audit P3-7).
        View::composer('layouts.admin', function ($view) {
            $alerts = ['low_stock' => 0, 'expired' => 0];
            $clinicId = auth()->check() ? currentClinicId() : null;

            if ($clinicId) {
                try {
                    $alerts = Cache::remember(
                        'menu_medicine_alerts_'.$clinicId,
                        60,
                        fn () => [
                            'low_stock' => Medicine::where('clinic_id', $clinicId)
                                ->lowStock()->where('is_active', true)->count(),
                            'expired' => Medicine::where('clinic_id', $clinicId)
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
