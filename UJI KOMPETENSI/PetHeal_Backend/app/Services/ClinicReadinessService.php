<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\ClinicClosure;
use App\Models\ClinicMerchantConfig;
use App\Models\ClinicPaymentAccount;
use App\Models\ClinicProduct;
use App\Models\Doctor;
use App\Models\PrivacyRequest;
use App\Models\ProfessionalCredential;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Kesiapan klinik untuk melayani pasien.
 *
 * Satu sumber kebenaran untuk:
 *  - checklist "Persiapan klinik" di dashboard (7 langkah, masing-masing
 *    menaut ke form yang tepat),
 *  - panel status (pembayaran online, pickup, merchant Pet Shop, izin, jam
 *    buka, kredensial dokter, permintaan PDP lewat tenggat),
 *  - skor kelengkapan profil klinik.
 *
 * Sebelum modul ini, semua kondisi di atas hanya terlihat di halaman
 * pengaturan masing-masing — pemilik klinik baru tahu setelah ada pasien yang
 * gagal membayar (audit P0-6, P1-12, P1-16, P1-17, P2-5).
 *
 * Semua angka berasal dari satu putaran query agregat dan di-cache 2 menit
 * per klinik. Cache dibuang setiap kali pengaturan klinik/pembayaran berubah
 * lewat forget() supaya panel tidak menampilkan status lama.
 */
class ClinicReadinessService
{
    public const CACHE_VERSION = 'v1';

    public const CACHE_TTL_SECONDS = 120;

    public static function cacheKey(int $clinicId): string
    {
        return 'clinic_readiness_' . self::CACHE_VERSION . '_' . $clinicId;
    }

    /** Panggil setelah pengaturan klinik / pembayaran / produk berubah. */
    public static function forget(?int $clinicId): void
    {
        if ($clinicId) {
            Cache::forget(self::cacheKey($clinicId));
        }
    }

    /**
     * @return array{
     *   steps: array<int,array{key:string,label:string,hint:string,done:bool,url:string,cta:string}>,
     *   done:int,total:int,percent:int,ready:bool,
     *   alerts: array<int,array{key:string,level:string,title:string,message:string,url:string,cta:string}>,
     *   profile: array{percent:int,missing:array<int,string>},
     *   meta: array<string,mixed>
     * }
     */
    public function forClinic(?Clinic $clinic): array
    {
        if (!$clinic) {
            return $this->emptyState();
        }

        return Cache::remember(
            self::cacheKey($clinic->id),
            self::CACHE_TTL_SECONDS,
            fn () => $this->build($clinic)
        );
    }

    private function emptyState(): array
    {
        return [
            'steps' => [],
            'done' => 0,
            'total' => 0,
            'percent' => 0,
            'ready' => false,
            'alerts' => [],
            'profile' => ['percent' => 0, 'missing' => []],
            'meta' => [],
        ];
    }

    private function build(Clinic $clinic): array
    {
        $clinicId = $clinic->id;

        // ── Satu putaran agregat ────────────────────────────────────────────
        $doctorStats = Doctor::query()
            ->where('clinic_id', $clinicId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active')
            ->selectRaw('SUM(CASE WHEN is_active = 1 AND user_id IS NOT NULL THEN 1 ELSE 0 END) as with_account')
            ->selectRaw('SUM(CASE WHEN is_active = 1 AND start_time IS NOT NULL AND end_time IS NOT NULL THEN 1 ELSE 0 END) as with_schedule')
            ->first();

        $activeDoctors = (int) ($doctorStats->active ?? 0);
        $doctorsWithAccount = (int) ($doctorStats->with_account ?? 0);
        $doctorsWithSchedule = (int) ($doctorStats->with_schedule ?? 0);

        $activeServices = Service::where('clinic_id', $clinicId)->where('is_active', true)->count();

        $bookingCount = Booking::where('clinic_id', $clinicId)->count();

        $paymentStatus = ClinicPaymentAccount::where('clinic_id', $clinicId)->value('status')
            ?? ClinicPaymentAccount::STATUS_NOT_CONFIGURED;
        $paymentActive = $paymentStatus === ClinicPaymentAccount::STATUS_ACTIVE;

        // Mode pembayaran online yang benar-benar dipakai sekarang.
        // 'clinic'  = akun Midtrans klinik aktif
        // 'pending' = kredensial klinik menunggu verifikasi
        // 'demo'    = belum diatur, tetapi akun pusat PetHeal bisa dipakai
        // 'none'    = tidak ada jalur pembayaran online (butuh setup)
        $paymentMode = $paymentActive
            ? 'clinic'
            : ($paymentStatus === ClinicPaymentAccount::STATUS_PENDING_VERIFICATION
                ? 'pending'
                : ($paymentStatus === ClinicPaymentAccount::STATUS_NOT_CONFIGURED
                    && app(PaymentAccountResolver::class)->centralFallbackUsable()
                    ? 'demo'
                    : 'none'));

        $merchantStatus = ClinicMerchantConfig::where('clinic_id', $clinicId)->value('onboarding_status');
        $hasProducts = ClinicProduct::where('clinic_id', $clinicId)->exists();

        $staffCount = User::where('clinic_id', $clinicId)
            ->whereIn('role', ['clinic_admin', 'admin'])
            ->whereNull('disabled_at')
            ->count();

        // Ulasan pasien: satu agregat, dipakai kartu dashboard dan panel status.
        $reviewRow = \App\Models\ClinicExperienceReview::query()
            ->where('clinic_id', $clinicId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(AVG(rating), 0) as average')
            ->selectRaw('SUM(CASE WHEN reply IS NULL THEN 1 ELSE 0 END) as unanswered')
            ->first();

        $reviewTotal = (int) ($reviewRow->total ?? 0);
        $reviewAverage = round((float) ($reviewRow->average ?? 0), 2);
        $reviewUnanswered = (int) ($reviewRow->unanswered ?? 0);

        // ── Kelengkapan profil ──────────────────────────────────────────────
        $profileFields = [
            'nama klinik' => filled($clinic->name),
            'alamat' => filled($clinic->address),
            'telepon' => filled($clinic->phone),
            'email klinik' => filled($clinic->email),
            'kota' => filled($clinic->city),
            'titik peta' => $clinic->latitude !== null && $clinic->longitude !== null,
            'nomor izin' => filled($clinic->license_number),
            'jam buka & tutup' => filled($clinic->opening_time) && filled($clinic->closing_time),
            'hari operasional' => !empty($clinic->operating_days),
        ];
        $missing = array_keys(array_filter($profileFields, fn ($ok) => !$ok));
        $profilePercent = (int) round((count($profileFields) - count($missing)) / max(count($profileFields), 1) * 100);

        $profileDone = $missing === [];
        $hoursDone = filled($clinic->opening_time) && filled($clinic->closing_time);
        $licenseDone = filled($clinic->license_number);
        $steps = [
            [
                'key' => 'profile',
                'label' => 'Lengkapi profil & lokasi klinik',
                'hint' => 'Alamat, kota, dan titik peta dipakai saat pasien mencari klinik terdekat.',
                'done' => $profileDone,
                'url' => route('admin.settings', ['tab' => 'klinik']),
                'cta' => 'Buka profil klinik',
            ],
            [
                'key' => 'hours',
                'label' => 'Atur jam & hari operasional',
                'hint' => 'Tanpa jam buka, klinik dianggap buka setiap hari dan booking bisa masuk saat tutup.',
                'done' => $hoursDone && !empty($clinic->operating_days),
                'url' => route('admin.settings', ['tab' => 'klinik']) . '#jam-operasional',
                'cta' => 'Atur jam buka',
            ],
            [
                'key' => 'license',
                'label' => 'Isi nomor izin klinik',
                'hint' => 'Nomor izin tercetak pada kop resume medis dan dokumen resmi.',
                'done' => $licenseDone,
                'url' => route('admin.settings', ['tab' => 'klinik']),
                'cta' => 'Lengkapi izin',
            ],
            [
                'key' => 'doctors',
                'label' => 'Tambah dokter aktif & jadwal praktik',
                'hint' => 'Minimal satu dokter aktif dengan jam praktik agar pasien bisa memilih slot.',
                'done' => $activeDoctors > 0 && $doctorsWithSchedule > 0,
                'url' => route('admin.doctors.create'),
                'cta' => $activeDoctors > 0 ? 'Atur jadwal dokter' : 'Tambah dokter',
            ],
            [
                'key' => 'services',
                'label' => 'Tambah layanan & tarif',
                'hint' => 'Pasien memilih layanan saat booking; tanpa layanan, harga tidak bisa dihitung.',
                'done' => $activeServices > 0,
                'url' => route('admin.services.create'),
                'cta' => 'Tambah layanan',
            ],
            [
                'key' => 'payment',
                'label' => $paymentMode === 'demo'
                    ? 'Atur akun Midtrans klinik sendiri (disarankan)'
                    : 'Aktifkan pembayaran online (Midtrans)',
                'hint' => $paymentMode === 'demo'
                    ? 'Pembayaran online sudah jalan lewat akun Midtrans pusat (demo). Mengatur akun sendiri membuat dana masuk langsung ke rekening klinik.'
                    : 'Bisa dilewati bila klinik hanya menerima pembayaran di tempat.',
                'done' => $paymentMode === 'clinic' || $paymentMode === 'demo' || $paymentMode === 'pending',
                'url' => route('admin.payment-settings.index'),
                'cta' => $paymentMode === 'demo' ? 'Atur Midtrans (disarankan)' : 'Atur pembayaran',
            ],
            [
                'key' => 'publish',
                'label' => 'Tayangkan klinik di aplikasi',
                'hint' => 'Klinik baru tidak muncul di pencarian pasien sampai pemilik menayangkannya.',
                'done' => (bool) $clinic->is_published,
                'url' => route('admin.settings', ['tab' => 'klinik']) . '#publikasi-klinik',
                'cta' => 'Atur publikasi',
            ],
        ];

        $done = count(array_filter($steps, fn ($step) => $step['done']));
        $total = count($steps);

        // ── Panel status ────────────────────────────────────────────────────
        $alerts = [];
        $settingsUrl = route('admin.settings', ['tab' => 'klinik']);

        if ($paymentMode === 'none' || $paymentMode === 'pending') {
            $alerts[] = [
                'key' => 'payment',
                'level' => 'warning',
                'title' => $paymentMode === 'pending'
                    ? 'Pembayaran online menunggu verifikasi'
                    : 'Pembayaran online belum tersedia',
                'message' => $paymentMode === 'pending'
                    ? 'Kredensial sudah dikirim dan menunggu verifikasi. Selama menunggu, pasien dapat membayar di klinik.'
                    : 'Pasien hanya bisa membayar di klinik. Aktifkan Midtrans bila ingin menerima DP atau pembayaran online.',
                'url' => route('admin.payment-settings.index'),
                'cta' => 'Atur Midtrans',
            ];
        }

        if (!$clinic->is_published) {
            $alerts[] = [
                'key' => 'publish',
                'level' => 'warning',
                'title' => 'Klinik belum tayang di aplikasi',
                'message' => 'Klinik tidak muncul di pencarian pasien sampai Anda menayangkannya.',
                'url' => $settingsUrl . '#publikasi-klinik',
                'cta' => 'Tayangkan klinik',
            ];
        }

        if ($missing !== []) {
            $alerts[] = [
                'key' => 'profile',
                'level' => count($missing) >= 4 ? 'warning' : 'info',
                'title' => 'Profil klinik ' . $profilePercent . '% lengkap',
                'message' => 'Belum terisi: ' . implode(', ', $missing) . '.',
                'url' => $settingsUrl,
                'cta' => 'Lengkapi profil',
            ];
        }

        if ($hasProducts && !$clinic->pickup_enabled) {
            $alerts[] = [
                'key' => 'pickup',
                'level' => 'info',
                'title' => 'Pengambilan produk (pickup) nonaktif',
                'message' => 'Klinik punya produk Pet Shop, tetapi tidak muncul sebagai lokasi pengambilan.',
                'url' => $settingsUrl,
                'cta' => 'Aktifkan pickup',
            ];
        }

        if ($hasProducts && $merchantStatus !== null && $merchantStatus !== ClinicMerchantConfig::STATUS_ACTIVE) {
            $alerts[] = [
                'key' => 'merchant',
                'level' => 'info',
                'title' => 'Pembayaran online Pet Shop belum aktif',
                'message' => 'Pesanan produk online belum bisa dibayar sampai pendaftaran merchant diselesaikan super admin.',
                'url' => route('admin.pet-shop.dashboard'),
                'cta' => 'Buka Pet Shop',
            ];
        }

        if (filled($clinic->license_expiry) && $clinic->license_expiry->isPast()) {
            $alerts[] = [
                'key' => 'license_expired',
                'level' => 'danger',
                'title' => 'Izin klinik sudah kedaluwarsa',
                'message' => 'Perbarui nomor izin dan masa berlakunya agar dokumen resmi tetap sah.',
                'url' => $settingsUrl,
                'cta' => 'Perbarui izin',
            ];
        } elseif (filled($clinic->license_expiry) && $clinic->license_expiry->lessThanOrEqualTo(now()->addDays(60))) {
            $alerts[] = [
                'key' => 'license_soon',
                'level' => 'warning',
                'title' => 'Izin klinik akan kedaluwarsa',
                'message' => 'Masa berlaku berakhir ' . $clinic->license_expiry->translatedFormat('d F Y') . '.',
                'url' => $settingsUrl,
                'cta' => 'Perbarui izin',
            ];
        }

        // Kredensial dokter hampir habis (STR/SIP) — datanya sudah ada, hanya
        // belum pernah ditampilkan ke pemilik klinik (P2-8).
        $expiringCredentials = ProfessionalCredential::query()
            ->where('clinic_id', $clinicId)
            ->where('is_current', true)
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [today(), today()->addDays(60)])
            ->with('doctor:id,name')
            ->orderBy('expires_at')
            ->limit(4)
            ->get();

        if ($expiringCredentials->isNotEmpty()) {
            $names = $expiringCredentials
                ->map(fn ($credential) => ($credential->doctor->name ?? 'Dokter')
                    . ' (' . Carbon::parse($credential->expires_at)->translatedFormat('d M Y') . ')')
                ->join(', ');
            $alerts[] = [
                'key' => 'credential',
                'level' => 'warning',
                'title' => 'Kredensial dokter hampir kedaluwarsa',
                'message' => $names . '.',
                'url' => route('admin.doctors.index'),
                'cta' => 'Periksa dokter',
            ];
        }

        $overduePrivacy = PrivacyRequest::query()
            ->where('clinic_id', $clinicId)
            ->overdue()
            ->count();

        if ($overduePrivacy > 0) {
            $alerts[] = [
                'key' => 'privacy',
                'level' => 'danger',
                'title' => $overduePrivacy . ' permintaan privasi melewati tenggat',
                'message' => 'UU PDP mewajibkan tanggapan dalam batas waktu. Selesaikan atau tolak dengan alasan.',
                'url' => route('admin.privacy-requests.index'),
                'cta' => 'Buka permintaan',
            ];
        }

        if ($reviewUnanswered > 0) {
            $alerts[] = [
                'key' => 'reviews',
                'level' => 'info',
                'title' => $reviewUnanswered . ' ulasan pasien belum dibalas',
                'message' => 'Balasan singkat menunjukkan keluhan ditanggapi dan menjaga reputasi klinik.',
                'url' => route('admin.clinic-reviews.index', ['filter' => 'unanswered']),
                'cta' => 'Balas ulasan',
            ];
        }

        $expiredOffers = ServiceRequest::query()
            ->where('clinic_id', $clinicId)
            ->where('status', 'offered')
            ->whereNotNull('offer_valid_until')
            ->where('offer_valid_until', '<', now())
            ->count();

        if ($expiredOffers > 0) {
            $alerts[] = [
                'key' => 'offers',
                'level' => 'info',
                'title' => $expiredOffers . ' penawaran layanan sudah kedaluwarsa',
                'message' => 'Penawaran lewat masa berlaku tidak lagi bisa diterima pasien.',
                'url' => route('admin.service-requests.index', ['status' => 'expired']),
                'cta' => 'Tinjau penawaran',
            ];
        }

        $activeClosure = ClinicClosure::query()
            ->where('clinic_id', $clinicId)
            ->where('end_date', '>=', today()->toDateString())
            ->where('start_date', '<=', today()->addDays(14)->toDateString())
            ->orderBy('start_date')
            ->first();

        $meta = [
            'payment_status' => $paymentStatus,
            'payment_active' => $paymentActive,
            // Dipakai view untuk membedakan banner "belum aktif" (butuh aksi)
            // dari keterangan tenang "memakai akun demo" (tidak perlu aksi).
            'payment_mode' => $paymentMode,
            'payment_demo' => $paymentMode === 'demo',
            'pickup_enabled' => (bool) $clinic->pickup_enabled,
            'merchant_status' => $merchantStatus,
            'has_products' => $hasProducts,
            'published' => (bool) $clinic->is_published,
            'active_doctors' => $activeDoctors,
            'doctors_with_account' => $doctorsWithAccount,
            'doctors_with_schedule' => $doctorsWithSchedule,
            'active_services' => $activeServices,
            'bookings' => $bookingCount,
            'staff' => $staffCount,
            'closure' => $activeClosure,
            'reviews' => [
                'count' => $reviewTotal,
                'average' => $reviewAverage,
                'unanswered' => $reviewUnanswered,
            ],
        ];

        // Urutkan peringatan: danger dulu, lalu warning, lalu info. View hanya
        // menampilkan beberapa kartu agar dashboard tidak penuh, sehingga hal
        // yang paling berisiko (PDP lewat tenggat, izin kedaluwarsa) tidak boleh
        // tertutup oleh info biasa.
        $weight = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, fn ($a, $b) => ($weight[$a['level']] ?? 3) <=> ($weight[$b['level']] ?? 3));

        return [
            'steps' => $steps,
            'done' => $done,
            'total' => $total,
            'percent' => (int) round($done / max($total, 1) * 100),
            'ready' => $done === $total,
            'alerts' => $alerts,
            'profile' => [
                'percent' => $profilePercent,
                'missing' => $missing,
            ],
            'meta' => $meta,
        ];
    }
}
