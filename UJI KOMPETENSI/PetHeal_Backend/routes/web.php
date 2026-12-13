<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminPasswordResetController;
use App\Http\Controllers\Admin\AdminTwoFactorController;
use App\Http\Controllers\Admin\BankController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\ClinicalWorkspaceController;
use App\Http\Controllers\Admin\ClinicClosureController;
use App\Http\Controllers\Admin\ClinicController;
use App\Http\Controllers\Admin\ClinicReviewController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DoctorController;
use App\Http\Controllers\Admin\MedicalRecordController;
use App\Http\Controllers\Admin\MedicineController;
use App\Http\Controllers\Admin\MedicineSearchController;
use App\Http\Controllers\Admin\MedicineStockController;
use App\Http\Controllers\Admin\MonthlyReportController;
use App\Http\Controllers\Admin\NotificationCenterController;
use App\Http\Controllers\Admin\NotificationSettingsController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\PetShopCategoryController;
use App\Http\Controllers\Admin\PetShopDashboardController;
use App\Http\Controllers\Admin\PetShopMerchantController;
use App\Http\Controllers\Admin\PetShopOrderController;
use App\Http\Controllers\Admin\PetShopPickupController;
use App\Http\Controllers\Admin\PetShopProductController;
use App\Http\Controllers\Admin\PetShopSalesController;
use App\Http\Controllers\Admin\PrivacyRequestController;
use App\Http\Controllers\Admin\QueueController;
use App\Http\Controllers\Admin\RefundAccountController;
use App\Http\Controllers\Admin\ServiceCategoryController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\ServiceRequestController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SuperAdminController;
use App\Http\Controllers\Admin\SystemMonitoringController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WalkInController;
use App\Http\Controllers\ChatSseController;
use App\Http\Controllers\Doctor\DoctorAuthController;
use App\Http\Controllers\Doctor\DoctorBookingController;
use App\Http\Controllers\Doctor\DoctorChatController;
use App\Http\Controllers\Doctor\DoctorDashboardController;
use App\Http\Controllers\Doctor\DoctorMedicalRecordController;
use App\Http\Controllers\Doctor\DoctorNotificationController;
use App\Http\Controllers\Doctor\DoctorProfileController;
use App\Http\Controllers\Doctor\DoctorQueueController;
use App\Http\Controllers\Doctor\DoctorScheduleController;
use App\Http\Controllers\Doctor\DoctorServiceRequestController;
use App\Http\Controllers\Doctor\MedicineSearchController as DoctorMedicineSearchController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\PatientActivationController;
use App\Http\Controllers\PublicClinicController;
use App\Http\Controllers\RefundProofController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| These routes are for the admin panel.
|
*/

// Kebijakan privasi publik — ditautkan dari landing dan halaman login.
Route::view('/privasi', 'privacy.public')->name('privacy.public');

// Direktori klinik publik + layar antrian ruang tunggu (read-only).
Route::get('/klinik', [PublicClinicController::class, 'index'])->name('public.clinics');
Route::get('/klinik/{slug}', [PublicClinicController::class, 'show'])->name('public.clinic');
Route::get('/klinik/{slug}/antrian', [PublicClinicController::class, 'queue'])->name('public.queue');

// Aktivasi akun pasien walk-in. Publik karena pasien belum bisa login.
Route::get('/akun/aktivasi/{token}', [PatientActivationController::class, 'show'])
    ->name('patient.activate.form');
Route::post('/akun/aktivasi/{token}', [PatientActivationController::class, 'activate'])
    ->middleware('throttle:otp-verify')
    ->name('patient.activate');

// Halaman publik dasar (lihat LandingController agar route bisa di-cache).
Route::get('/maintenance', [LandingController::class, 'maintenance'])->name('maintenance');
Route::get('/down.json', [LandingController::class, 'downJson']);
Route::get('/', [LandingController::class, 'index']);

/*
|--------------------------------------------------------------------------
| Dokumen medis (akses lewat tanda tangan)
|--------------------------------------------------------------------------
|
| Lampiran dan verifikasi dokumen dibuka memakai URL bertanda tangan berumur
| pendek, bukan folder `storage` publik. Tautan dibuat oleh model
| MedicalRecordAttachment dan controller resume medis.
|
*/
Route::get('/medical-records/{record}/attachments/{attachment}', [MedicalRecordController::class, 'downloadAttachment'])
    ->middleware('signed')
    ->name('medical-records.attachments.download');

Route::get('/medical-records/{id}/verify', [MedicalRecordController::class, 'verify'])
    ->middleware('signed')
    ->name('medical-records.verify');

// Bukti transfer refund: berkas sensitif, hanya lewat tautan bertanda tangan.
Route::get('/refund-proofs/{type}/{id}', [RefundProofController::class, 'show'])
    ->whereIn('type', ['booking', 'petshop'])
    ->whereNumber('id')
    ->middleware('signed')
    ->name('refund-proof.show');

// Admin Authentication Routes (Public)
Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:admin-login')->name('admin.login.post');

// Langkah kedua login admin — verifikasi dua faktor (audit A7).
// Rute ini belum memakai middleware admin.auth karena sesinya memang belum
// dibuka sampai kode TOTP terverifikasi.
Route::get('/admin/2fa/setup', [AdminTwoFactorController::class, 'setup'])
    ->middleware('throttle:admin-login')
    ->name('admin.2fa.setup');
Route::post('/admin/2fa/setup', [AdminTwoFactorController::class, 'confirmSetup'])
    ->middleware('throttle:admin-password-verify')
    ->name('admin.2fa.setup.confirm');
Route::get('/admin/2fa/challenge', [AdminTwoFactorController::class, 'challenge'])
    ->middleware('throttle:admin-login')
    ->name('admin.2fa.challenge');
Route::post('/admin/2fa/challenge', [AdminTwoFactorController::class, 'confirmChallenge'])
    ->middleware('throttle:admin-password-verify')
    ->name('admin.2fa.challenge.confirm');

// Join Request (replaces old register).
// Pendaftaran admin dua langkah: kirim kode ke email, lalu verifikasi kode.
// Permintaan baru diteruskan ke super admin setelah email terbukti milik
// pendaftar — kode untuk dashboard admin terpisah dari kode aplikasi pet owner.
// Pemulihan kata sandi staf dari halaman login. Wajib ada: tanpa jalur ini
// pemilik klinik yang lupa sandi kehilangan akses permanen (audit web pemilik
// klinik, P0-2). Kode memakai OtpService dengan tujuan `admin_reset`.
Route::get('/admin/forgot-password', [AdminPasswordResetController::class, 'showRequestForm'])->name('admin.password.request');
Route::post('/admin/forgot-password', [AdminPasswordResetController::class, 'sendCode'])->middleware('throttle:password-reset')->name('admin.password.send');
Route::get('/admin/reset-password', [AdminPasswordResetController::class, 'showResetForm'])->name('admin.password.reset');
Route::post('/admin/reset-password', [AdminPasswordResetController::class, 'reset'])->middleware('throttle:password-reset-verify')->name('admin.password.update');

Route::get('/admin/register', [AdminAuthController::class, 'showJoinRequestForm'])->name('admin.register');
Route::post('/admin/register', [AdminAuthController::class, 'requestJoinOtp'])->middleware('throttle:otp-send')->name('admin.register.post');
Route::post('/admin/register/verifikasi', [AdminAuthController::class, 'verifyJoinOtp'])->middleware('throttle:otp-verify')->name('admin.register.verify');
Route::post('/admin/register/kirim-ulang', [AdminAuthController::class, 'resendJoinOtp'])->middleware('throttle:otp-send')->name('admin.register.resend');
Route::post('/admin/register/batalkan', [AdminAuthController::class, 'cancelJoinOtp'])->name('admin.register.cancel');

// Aktivasi akun staf dari undangan pemilik klinik. Publik karena staf belum
// punya akun. Token dipakai sekali; setelah kata sandi dibuat tautan mati.
Route::get('/admin/staff/activate/{token}', [StaffController::class, 'showActivation'])
    ->name('admin.staff.activate.form');
Route::post('/admin/staff/activate/{token}', [StaffController::class, 'activate'])
    ->middleware('throttle:otp-verify')
    ->name('admin.staff.activate');

// Protected Admin Routes
Route::middleware(['admin.auth'])->prefix('admin')->name('admin.')->group(function () {
    // Logout
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    // Switch clinic (super_admin only)
    Route::post('/switch-clinic', [AdminAuthController::class, 'switchClinic'])->middleware('super_admin')->name('switch-clinic');

    // Join Requests (super_admin only)
    Route::get('/join-requests', [AdminAuthController::class, 'joinRequests'])->middleware('super_admin')->name('join-requests');
    Route::post('/join-requests/{id}/approve', [AdminAuthController::class, 'approveJoinRequest'])->middleware('super_admin')->name('join-requests.approve');
    Route::post('/join-requests/{id}/reject', [AdminAuthController::class, 'rejectJoinRequest'])->middleware('super_admin')->name('join-requests.reject');

    // Clinics CRUD (super_admin only)
    Route::middleware('super_admin')->group(function () {
        Route::get('/clinics', [ClinicController::class, 'index'])->name('clinics.index');
        Route::get('/clinics/create', [ClinicController::class, 'create'])->name('clinics.create');
        Route::post('/clinics', [ClinicController::class, 'store'])->name('clinics.store');
        Route::get('/clinics/{clinic}/edit', [ClinicController::class, 'edit'])->name('clinics.edit');
        Route::put('/clinics/{clinic}', [ClinicController::class, 'update'])->name('clinics.update');
        Route::delete('/clinics/{clinic}', [ClinicController::class, 'destroy'])->name('clinics.destroy');
        Route::post('/clinics/{clinic}/toggle-active', [ClinicController::class, 'toggleActive'])->name('clinics.toggle-active');
    });

    // Legacy URL: clinic profile now lives in Settings → Clinic. Keep a
    // redirect so old bookmarks and links from before the consolidation
    // still land on the editable form.
    Route::get('/clinic-profile', fn () => redirect()->route('admin.settings', ['tab' => 'klinik']))
        ->name('clinic-profile');

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search', [DashboardController::class, 'search'])->name('search');

    // Settings
    Route::get('/settings', [AdminAuthController::class, 'settings'])->name('settings');
    Route::post('/settings/profile', [AdminAuthController::class, 'updateProfile'])->name('settings.profile');
    // Email adalah identitas login: perubahan wajib kode ke alamat BARU.
    Route::post('/settings/email/otp', [AdminAuthController::class, 'sendEmailChangeOtp'])->middleware('throttle:admin-otp-send')->name('settings.email.otp');
    Route::post('/settings/email', [AdminAuthController::class, 'updateEmail'])->middleware('throttle:admin-password-verify')->name('settings.email.update');
    Route::post('/settings/email/cancel', [AdminAuthController::class, 'cancelEmailChange'])->name('settings.email.cancel');
    Route::put('/settings/clinic', [ClinicController::class, 'updateProfile'])->name('settings.clinic.update');
    // Publikasi klinik: pemilik memutuskan kapan kliniknya muncul di aplikasi.
    Route::post('/settings/clinic/publish', [ClinicController::class, 'publish'])->name('settings.clinic.publish');
    // Libur / tutup sementara: satu data untuk semua dokter, dipakai juga oleh
    // endpoint slot aplikasi lewat DoctorScheduleService::clinicWindow.
    Route::post('/settings/clinic/closures', [ClinicClosureController::class, 'store'])->name('settings.clinic.closures.store');
    Route::delete('/settings/clinic/closures/{id}', [ClinicClosureController::class, 'destroy'])->name('settings.clinic.closures.destroy');
    Route::post('/settings/clinic/closures/{id}/cancel-bookings', [ClinicClosureController::class, 'cancelBookings'])->name('settings.clinic.closures.cancel-bookings');
    // Ganti password admin wajib kode verifikasi yang dikirim ke email akun.
    Route::post('/settings/password/otp', [AdminAuthController::class, 'sendPasswordOtp'])->middleware('throttle:admin-otp-send')->name('settings.password.otp');
    Route::post('/settings/password/otp/cancel', [AdminAuthController::class, 'cancelPasswordOtp'])->name('settings.password.otp.cancel');
    Route::post('/settings/password', [AdminAuthController::class, 'updatePassword'])->middleware('throttle:admin-password-verify')->name('settings.password');
    // Daftar sesi & keluarkan perangkat lain (audit U-2).
    Route::post('/settings/sessions/revoke-others', [AdminAuthController::class, 'revokeOtherSessions'])->name('settings.sessions.revoke-others');
    // PHASE 3 (F-02): notification templates are GLOBAL (AppSetting, no
    // clinic column) — any clinic admin could rewrite push copy for ALL
    // clinics. Restricted to super_admin like join-requests/clinics.
    // Pengelolaan akun super admin (web). Lapisan keamanannya sengaja tidak
    // memakai middleware `super_admin` biasa: RequireSuperAdminManagementAccess
    // mengembalikan 404 untuk akun non-super_admin supaya keberadaan halaman
    // ini tidak terungkap, lalu mewajibkan 2FA + langkah tambahan (sandi +
    // TOTP) yang kedaluwarsa setiap SUPERADMIN_REAUTH_TTL menit.
    Route::prefix('super-admins')->name('super-admins.')->group(function () {
        // Halaman kunci: satu-satunya rute yang boleh diakses sebelum langkah
        // tambahan diverifikasi.
        Route::get('/unlock', [SuperAdminController::class, 'showUnlock'])
            ->middleware('throttle:superadmin-unlock')
            ->name('unlock');
        Route::post('/unlock', [SuperAdminController::class, 'unlock'])
            ->middleware('throttle:superadmin-unlock')
            ->name('unlock.post');

        Route::middleware(['superadmin.management', 'throttle:superadmin-management'])->group(function () {
            Route::get('/', [SuperAdminController::class, 'index'])->name('index');
            Route::post('/', [SuperAdminController::class, 'store'])->name('store');
            Route::post('/lock', [SuperAdminController::class, 'lock'])->name('lock');
            Route::post('/{user}/reset-password', [SuperAdminController::class, 'resetPassword'])
                ->whereNumber('user')
                ->name('reset-password');
            Route::post('/{user}/reset-2fa', [SuperAdminController::class, 'resetTwoFactor'])
                ->whereNumber('user')
                ->name('reset-2fa');
            Route::post('/{user}/toggle-disabled', [SuperAdminController::class, 'toggleDisabled'])
                ->whereNumber('user')
                ->name('toggle-disabled');
        });
    });

    Route::get('/notification-settings', [NotificationSettingsController::class, 'index'])->middleware('super_admin')->name('notification-settings.index');
    Route::put('/notification-settings', [NotificationSettingsController::class, 'update'])->middleware('super_admin')->name('notification-settings.update');

    // Kategori layanan standar (global) — dasar perbandingan harga antar
    // klinik, jadi hanya super_admin yang boleh mengubah.
    Route::middleware('super_admin')->group(function () {
        Route::get('/service-categories', [ServiceCategoryController::class, 'index'])->name('service-categories.index');
        Route::post('/service-categories', [ServiceCategoryController::class, 'store'])->name('service-categories.store');
        Route::put('/service-categories/{serviceCategory}', [ServiceCategoryController::class, 'update'])->name('service-categories.update');
        Route::delete('/service-categories/{serviceCategory}', [ServiceCategoryController::class, 'destroy'])->name('service-categories.destroy');

        // Katalog bank lokal: mengubah batas panjang/status aturan bukan
        // wewenang klinik, jadi hanya super_admin.
        Route::get('/banks', [BankController::class, 'index'])->name('banks.index');
        Route::put('/banks/{bank}', [BankController::class, 'update'])->name('banks.update');

        // Peninjauan rekening refund lintas klinik (nomor selalu disamarkan).
        Route::get('/refund-accounts', [RefundAccountController::class, 'index'])->name('refund-accounts.index');
        Route::post('/refund-accounts/{refundAccount}/review', [RefundAccountController::class, 'review'])->name('refund-accounts.review');
    });

    // Laporan bulanan terpadu: kunjungan, pendapatan, retensi, no-show.
    Route::get('/reports/monthly', [MonthlyReportController::class, 'index'])->name('reports.monthly');
    Route::get('/reports/monthly/export', [MonthlyReportController::class, 'export'])->name('reports.monthly.export');

    // Lonceng notifikasi internal staf. Feed dipanggil JS tiap 30 detik.
    Route::get('/notifications', [NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationCenterController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/read-all', [NotificationCenterController::class, 'markAll'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationCenterController::class, 'markRead'])->whereNumber('id')->name('notifications.read');

    // Audit Logs (filter tanggal/aksi/pengguna + ekspor CSV)
    Route::get('/audit-logs', [DashboardController::class, 'auditLogs'])->name('audit-logs');
    Route::get('/audit-logs/export', [DashboardController::class, 'exportAuditLogs'])->name('audit-logs.export');

    // System Monitoring (Sentry) — khusus super_admin. Data bersifat global
    // (error aplikasi lintas klinik), bukan data klinik, sehingga tidak boleh
    // dibuka peran lain. Proteksi = middleware, bukan hanya menu tersembunyi.
    Route::prefix('system-monitoring')->name('system-monitoring.')
        ->middleware('super_admin')->group(function () {
            Route::get('/', [SystemMonitoringController::class, 'index'])->name('index');
            Route::get('/errors', [SystemMonitoringController::class, 'issues'])->name('issues');
            Route::get('/errors/{issue}', [SystemMonitoringController::class, 'show'])
                ->where('issue', '[A-Za-z0-9\-]+')
                ->name('issues.show');
            Route::get('/performance', [SystemMonitoringController::class, 'performance'])->name('performance');
            Route::get('/releases', [SystemMonitoringController::class, 'releases'])->name('releases');
            Route::get('/health', [SystemMonitoringController::class, 'health'])->name('health');
            Route::post('/test-event', [SystemMonitoringController::class, 'testEvent'])
                ->middleware('throttle:10,1')
                ->name('test-event');
        });

    // Users
    Route::resource('users', UserController::class);

    // Staf klinik & kontrol akses. Hanya pemilik klinik (clinic_admin) yang
    // boleh mengelola; super admin memakai halaman Klinik. Penjagaan peran ada
    // di controller supaya pesannya jelas (403 tanpa konteks membingungkan).
    Route::prefix('staff')->name('staff.')->group(function () {
        Route::get('/', [StaffController::class, 'index'])->name('index');
        Route::post('/', [StaffController::class, 'store'])->middleware('throttle:admin-otp-send')->name('store');
        Route::post('/invitations/{id}/resend', [StaffController::class, 'resend'])->middleware('throttle:admin-otp-send')->name('resend');
        Route::post('/invitations/{id}/cancel', [StaffController::class, 'cancel'])->name('cancel');
        Route::put('/{id}/role', [StaffController::class, 'updateRole'])->name('role');
        Route::post('/{id}/toggle', [StaffController::class, 'toggle'])->name('toggle');
        // Persetujuan permintaan gabung klinik oleh PEMILIK (audit P0-3).
        Route::post('/join-requests/{id}/approve', [StaffController::class, 'approveJoinRequest'])->name('join-requests.approve');
        Route::post('/join-requests/{id}/reject', [StaffController::class, 'rejectJoinRequest'])->name('join-requests.reject');
        Route::post('/{id}/revoke-sessions', [StaffController::class, 'revokeSessions'])->name('sessions.revoke');
        Route::delete('/{id}', [StaffController::class, 'destroy'])->name('destroy');
    });

    // Antrian harian. Rute aksi didaftarkan sebelum resource agar tidak
    // tertangkap oleh pola /bookings/{id}.
    Route::get('/queue', [QueueController::class, 'index'])->name('queue.index');
    Route::post('/queue/call-next', [QueueController::class, 'callNext'])->name('queue.call-next');
    Route::post('/queue/{id}/check-in', [QueueController::class, 'checkIn'])->name('queue.check-in');
    Route::post('/queue/{id}/status', [QueueController::class, 'updateStatus'])->name('queue.status');

    // Pendaftaran pasien datang langsung / darurat tanpa aplikasi.
    Route::get('/walk-ins', [WalkInController::class, 'index'])->name('walk-ins.index');
    Route::get('/walk-ins/owners', [WalkInController::class, 'searchOwners'])->name('walk-ins.owners');
    Route::post('/walk-ins', [WalkInController::class, 'store'])->name('walk-ins.store');

    // Ruang kerja klinis: lab, rawat inap, rujukan, penyakit, template, ekspor.
    Route::get('/clinical', [ClinicalWorkspaceController::class, 'index'])->name('clinical.index');
    Route::post('/clinical/inpatient/{id}/discharge', [ClinicalWorkspaceController::class, 'discharge'])->name('clinical.inpatient.discharge');
    Route::post('/clinical/referrals/{id}/void', [ClinicalWorkspaceController::class, 'voidReferral'])->name('clinical.referrals.void');
    Route::post('/clinical/templates/clinical', [ClinicalWorkspaceController::class, 'publishClinicalTemplate'])->name('clinical.templates.clinical');
    Route::post('/clinical/templates/consent', [ClinicalWorkspaceController::class, 'publishConsentTemplate'])->name('clinical.templates.consent');

    // Permintaan layanan: pengajuan pemilik → evaluasi dokter → penawaran admin.
    // Didaftarkan sebelum pola lain agar `/service-requests/{id}` tidak bentrok.
    Route::get('/service-requests', [ServiceRequestController::class, 'index'])->name('service-requests.index');
    Route::get('/service-requests/doctor/{doctor}/slots', [ServiceRequestController::class, 'doctorSlots'])->name('service-requests.doctor-slots');
    Route::get('/service-requests/{id}', [ServiceRequestController::class, 'show'])->name('service-requests.show');
    Route::get('/service-requests/{id}/attachments/{attachment}', [ServiceRequestController::class, 'downloadAttachment'])->name('service-requests.attachment');
    Route::post('/service-requests/{id}', [ServiceRequestController::class, 'update'])->name('service-requests.update');

    // Bookings
    Route::get('/schedule', [BookingController::class, 'schedule'])->name('bookings.schedule');
    // Form janji temu staf. Didaftarkan sebelum /bookings/{id} agar "create"
    // tidak dibaca sebagai id booking.
    Route::get('/bookings/create', [BookingController::class, 'create'])->name('bookings.create');
    Route::get('/bookings/slots', [BookingController::class, 'slots'])->name('bookings.slots');
    Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/{id}', [BookingController::class, 'show'])->name('bookings.show');
    Route::post('/bookings/{id}/reschedule', [BookingController::class, 'reschedule'])->name('bookings.reschedule');
    Route::post('/bookings/{id}/confirm', [BookingController::class, 'confirm'])->name('bookings.confirm');
    Route::post('/bookings/{id}/complete', [BookingController::class, 'complete'])->name('bookings.complete');
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::post('/bookings/{id}/send-reminder', [BookingController::class, 'sendReminder'])->name('bookings.send-reminder');
    // Nomor rekening tujuan refund hanya dikirim lewat aksi eksplisit dan
    // setiap pembukaan tercatat di audit log (lihat BookingController).
    Route::post('/bookings/{id}/refund-account/reveal', [BookingController::class, 'revealRefundAccount'])
        ->middleware('throttle:admin-sensitive')
        ->name('bookings.refund-account.reveal');
    Route::get('/export/bookings', [BookingController::class, 'exportPdf'])->name('bookings.export');

    // Doctors
    // PHASE 4: jadwal & cuti per tanggal. Didaftarkan sebelum resource agar
    // tidak bergantung pada urutan pencocokan `/doctors/{id}`.
    Route::get('/doctors/{id}/schedule', [App\Http\Controllers\Admin\DoctorScheduleController::class, 'show'])->name('doctors.schedule');
    Route::post('/doctors/{id}/schedule-exceptions', [App\Http\Controllers\Admin\DoctorScheduleController::class, 'store'])->name('doctors.schedule-exceptions.store');
    Route::delete('/doctors/{id}/schedule-exceptions/{exception}', [App\Http\Controllers\Admin\DoctorScheduleController::class, 'destroy'])->name('doctors.schedule-exceptions.destroy');
    // Akun portal dokter: undang lewat email, cabut bila akses harus dihentikan.
    Route::post('/doctors/{id}/invite', [DoctorController::class, 'invite'])->middleware('throttle:admin-otp-send')->name('doctors.invite');
    Route::post('/doctors/{id}/revoke-account', [DoctorController::class, 'revokeAccount'])->name('doctors.revoke-account');
    Route::resource('doctors', DoctorController::class);

    // Medical Records
    Route::get('/medical-records', [MedicalRecordController::class, 'index'])->name('medical-records.index');
    Route::get('/medical-records/export/pdf', [MedicalRecordController::class, 'exportPdf'])->name('medical-records.export.pdf');
    Route::get('/medical-records/export/csv', [MedicalRecordController::class, 'exportCsv'])->name('medical-records.export.csv');
    Route::get('/medical-records/create/{bookingId}', [MedicalRecordController::class, 'create'])->name('medical-records.create');
    Route::post('/medical-records', [MedicalRecordController::class, 'store'])->name('medical-records.store');
    Route::get('/medical-records/{id}', [MedicalRecordController::class, 'show'])->name('medical-records.show');
    Route::get('/medical-records/{id}/edit', [MedicalRecordController::class, 'edit'])->name('medical-records.edit');
    Route::put('/medical-records/{id}', [MedicalRecordController::class, 'update'])->name('medical-records.update');
    // Resume medis resmi (kop klinik, identitas dokter, cap isi dokumen).
    Route::get('/medical-records/{id}/resume', [MedicalRecordController::class, 'resumePdf'])->name('medical-records.resume');
    Route::post('/medical-records/{id}/allergies', [MedicalRecordController::class, 'storeAllergy'])->name('medical-records.allergies.store');
    Route::delete('/medical-records/{id}/allergies/{allergy}', [MedicalRecordController::class, 'destroyAllergy'])->name('medical-records.allergies.destroy');
    Route::post('/medical-records/{id}/emergency/consent', [MedicalRecordController::class, 'emergencyConsent'])->name('medical-records.emergency.consent');
    Route::post('/medical-records/{id}/emergency/triage', [MedicalRecordController::class, 'emergencyTriage'])->name('medical-records.emergency.triage');
    Route::post('/medical-records/{id}/emergency/close', [MedicalRecordController::class, 'emergencyClose'])->name('medical-records.emergency.close');
    Route::delete('/medical-records/{id}', [MedicalRecordController::class, 'destroy'])->name('medical-records.destroy');

    // Ulasan pengalaman klinik: dibaca dan dibalas pemilik klinik.
    Route::get('/clinic-reviews', [ClinicReviewController::class, 'index'])->name('clinic-reviews.index');
    Route::post('/clinic-reviews/{id}/reply', [ClinicReviewController::class, 'reply'])->name('clinic-reviews.reply');

    // Permintaan PDP (UU 27/2022): verifikasi, proses, selesai, atau tolak.
    Route::get('/privacy-requests', [PrivacyRequestController::class, 'index'])->name('privacy-requests.index');
    Route::get('/privacy-requests/{id}', [PrivacyRequestController::class, 'show'])->name('privacy-requests.show');
    Route::post('/privacy-requests/{id}/verify', [PrivacyRequestController::class, 'verify'])->name('privacy-requests.verify');
    Route::post('/privacy-requests/{id}/start', [PrivacyRequestController::class, 'start'])->name('privacy-requests.start');
    Route::post('/privacy-requests/{id}/complete', [PrivacyRequestController::class, 'complete'])->name('privacy-requests.complete');
    Route::post('/privacy-requests/{id}/reject', [PrivacyRequestController::class, 'reject'])->name('privacy-requests.reject');
    Route::post('/privacy-requests/{id}/response', [PrivacyRequestController::class, 'attachResponse'])->name('privacy-requests.response.attach');
    Route::post('/privacy-requests/{id}/response/generate', [PrivacyRequestController::class, 'generateResponse'])->name('privacy-requests.response.generate');
    Route::get('/privacy-requests/{id}/response/download', [PrivacyRequestController::class, 'downloadResponse'])->name('privacy-requests.response.download');

    // Services
    Route::get('/services/template/csv', [ServiceController::class, 'downloadTemplateCsv'])->name('services.template.csv');
    Route::get('/services/template/xlsx', [ServiceController::class, 'downloadTemplateXlsx'])->name('services.template.xlsx');
    Route::get('/services/import/error-report', [ServiceController::class, 'downloadImportErrorReport'])->name('services.import.error-report');
    Route::post('/services/import', [ServiceController::class, 'import'])->name('services.import');
    Route::resource('services', ServiceController::class)->except(['show']);

    // Combobox resep: pencarian obat per klinik (maks 50 baris per permintaan).
    // Harus SEBELUM resource `medicines` supaya tidak dicocokkan sebagai {id}.
    Route::get('/medicines/search', MedicineSearchController::class)->name('medicines.search');

    // Stok obat. Rute aksi khusus didaftarkan SEBELUM resource supaya
    // `/medicines/{id}/stock-in` tidak tertangkap sebagai {medicine} biasa.
    Route::get('/medicines/template/csv', [MedicineController::class, 'downloadTemplateCsv'])->name('medicines.template.csv');
    Route::get('/medicines/template/xlsx', [MedicineController::class, 'downloadTemplateXlsx'])->name('medicines.template.xlsx');
    Route::get('/medicines/export/csv', [MedicineController::class, 'exportCsv'])->name('medicines.export.csv');
    Route::get('/medicines/export/xlsx', [MedicineController::class, 'exportXlsx'])->name('medicines.export.xlsx');
    Route::get('/medicines/import/error-report', [MedicineController::class, 'downloadImportErrorReport'])->name('medicines.import.error-report');
    Route::post('/medicines/import', [MedicineController::class, 'import'])->name('medicines.import');
    // Aksi massal & pemusnahan. Harus SEBELUM resource supaya
    // `/medicines/bulk-destroy` tidak dicocokkan sebagai `{medicine}`.
    // Alias lama: /medicines/disposals tidak lagi punya tampilan sendiri dan
    // mengalihkan ke riwayat mutasi stok (filter Pemusnahan). Dipertahankan
    // hanya agar tautan, bookmark, dan notifikasi lama tidak menjadi 404.
    Route::get('/medicines/disposals', [MedicineController::class, 'disposals'])->name('medicines.disposals');
    Route::post('/medicines/bulk-destroy', [MedicineController::class, 'bulkDestroy'])->name('medicines.bulk-destroy');
    Route::delete('/medicines/destroy-all', [MedicineController::class, 'destroyAll'])->name('medicines.destroy-all');
    Route::post('/medicines/bulk-dispose', [MedicineController::class, 'bulkDispose'])->name('medicines.bulk-dispose');

    // Monitoring kedaluwarsa per batch & mutasi stok berstatus. Didaftarkan
    // sebelum resource agar `/medicines/expiry` tidak dianggap {medicine}.
    Route::get('/medicines/expiry', [MedicineStockController::class, 'expiry'])->name('medicines.expiry');
    Route::get('/medicines/mutations', [MedicineStockController::class, 'mutations'])->name('medicines.mutations.index');
    Route::get('/medicines/mutations/create', [MedicineStockController::class, 'createMutation'])->name('medicines.mutations.create');
    Route::post('/medicines/mutations', [MedicineStockController::class, 'storeMutation'])->name('medicines.mutations.store');
    Route::get('/medicines/mutations/{mutation}', [MedicineStockController::class, 'showMutation'])->name('medicines.mutations.show');
    Route::post('/medicines/mutations/{mutation}/process', [MedicineStockController::class, 'processMutation'])->name('medicines.mutations.process');
    Route::post('/medicines/mutations/{mutation}/complete', [MedicineStockController::class, 'completeMutation'])->name('medicines.mutations.complete');
    Route::post('/medicines/mutations/{mutation}/cancel', [MedicineStockController::class, 'cancelMutation'])->name('medicines.mutations.cancel');
    Route::post('/medicines/mutations/{mutation}/reverse', [MedicineStockController::class, 'reverseMutation'])->name('medicines.mutations.reverse');
    Route::get('/medicines/mutations/{mutation}/document/{field}', [MedicineStockController::class, 'downloadDocument'])->name('medicines.mutations.document');
    Route::post('/medicines/{id}/dispose', [MedicineController::class, 'dispose'])->name('medicines.dispose');
    Route::post('/medicines/{id}/stock-in', [MedicineController::class, 'stockIn'])->name('medicines.stock-in');
    Route::post('/medicines/{id}/adjust', [MedicineController::class, 'adjust'])->name('medicines.adjust');
    Route::get('/medicines/{id}/movements', [MedicineController::class, 'movements'])->name('medicines.movements');
    Route::resource('medicines', MedicineController::class)->except(['show']);

    // Payments (Midtrans Integration)
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/{id}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
    // Alias lama: detail pembayaran kini menjadi bagian dari detail booking,
    // jadi route ini hanya mengalihkan ke `admin.bookings.show#pembayaran`.
    Route::get('/payments/{id}', [PaymentController::class, 'show'])->name('payments.show');
    Route::post('/payments/{id}/confirm', [PaymentController::class, 'confirm'])->name('payments.confirm');
    // Refund manual: mencatat uang yang sudah dikembalikan ke pasien.
    Route::post('/payments/{id}/refund', [PaymentController::class, 'refund'])->name('payments.refund');
    Route::post('/payments/{id}/send-reminder', [PaymentController::class, 'sendReminder'])->name('payments.send-reminder');
    Route::get('/export/payments', [PaymentController::class, 'exportPdf'])->name('payments.export');

    // Pengaturan pembayaran Midtrans per klinik (VCMS).
    // Clinic Admin hanya dapat mengelola kliniknya sendiri; super_admin
    // memilih klinik terlebih dahulu lewat session context yang sama.
    Route::prefix('payment-settings')->name('payment-settings.')->group(function () {
        Route::get('/', [PaymentSettingsController::class, 'index'])->name('index');
        Route::post('/select-clinic', [PaymentSettingsController::class, 'selectClinic'])
            ->middleware('super_admin')->name('select-clinic');
        Route::post('/credentials', [PaymentSettingsController::class, 'storeCredentials'])->name('credentials.store');
        Route::post('/credentials/{version}/test', [PaymentSettingsController::class, 'testConnection'])
            ->whereNumber('version')->name('credentials.test');
        Route::post('/credentials/{version}/activate', [PaymentSettingsController::class, 'activate'])
            ->whereNumber('version')->name('credentials.activate');
        Route::post('/deactivate', [PaymentSettingsController::class, 'deactivate'])->name('deactivate');
        Route::post('/production-approval', [PaymentSettingsController::class, 'approveProduction'])
            ->middleware('super_admin')->name('production.approve');
        // Tindak lanjut notifikasi webhook yang tidak bisa diproses otomatis
        // (signature invalid / order id tidak dikenal). Payload tetap tersimpan;
        // aksi ini hanya menandai bahwa masalahnya sudah ditinjau admin.
        Route::post('/notifications/{notification}/review', [PaymentSettingsController::class, 'resolveNotification'])
            ->whereNumber('notification')->name('notifications.review');
    });

    // ── Pet Shop (Penjualan Produk) ─────────────────────────────────────────
    // Domain terpisah dari layanan medis & stok obat. Semua query dibatasi
    // clinic_id oleh controller (bukan hanya menu yang disembunyikan).
    Route::prefix('pet-shop')->name('pet-shop.')->group(function () {
        Route::get('/', [PetShopDashboardController::class, 'index'])->name('dashboard');

        Route::get('/products', [PetShopProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [PetShopProductController::class, 'create'])->name('products.create');
        Route::post('/products', [PetShopProductController::class, 'store'])->name('products.store');

        // Rute statis import/template HARUS di atas `/products/{product}`,
        // kalau tidak `products/import` akan dibaca sebagai id produk.
        Route::post('/products/import', [PetShopProductController::class, 'import'])->name('products.import');
        Route::get('/products/import/error-report', [PetShopProductController::class, 'downloadImportErrorReport'])->name('products.import.error-report');
        Route::get('/products/template/csv', [PetShopProductController::class, 'downloadTemplateCsv'])->name('products.template.csv');
        Route::get('/products/template/xlsx', [PetShopProductController::class, 'downloadTemplateXlsx'])->name('products.template.xlsx');
        Route::get('/products/export/csv', [PetShopProductController::class, 'exportCsv'])->name('products.export.csv');
        Route::get('/products/export/xlsx', [PetShopProductController::class, 'exportXlsx'])->name('products.export.xlsx');

        Route::get('/products/{product}', [PetShopProductController::class, 'show'])->name('products.show');
        Route::get('/products/{product}/edit', [PetShopProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [PetShopProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [PetShopProductController::class, 'destroy'])->name('products.destroy');
        Route::post('/products/{product}/toggle', [PetShopProductController::class, 'toggle'])->name('products.toggle');
        Route::post('/variants/{variant}/stock', [PetShopProductController::class, 'adjustStock'])->name('variants.stock');

        // Verifikasi pengambilan (Click & Collect): QR / kode manual / nomor pesanan.
        Route::get('/pickups', [PetShopPickupController::class, 'index'])->name('pickups.index');
        Route::get('/pickups/history', [PetShopPickupController::class, 'history'])->name('pickups.history');
        Route::post('/pickups/{order}/confirm', [PetShopPickupController::class, 'confirm'])->name('pickups.confirm');

        Route::get('/orders', [PetShopOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [PetShopOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/transition', [PetShopOrderController::class, 'transition'])->name('orders.transition');
        Route::post('/orders/{order}/payment', [PetShopPickupController::class, 'recordPayment'])->name('orders.payment');
        Route::get('/orders/{order}/receipt', [PetShopOrderController::class, 'receipt'])->name('orders.receipt');
        Route::post('/refunds/{refund}/confirm', [PetShopOrderController::class, 'confirmRefund'])->name('refunds.confirm');

        Route::get('/sales', [PetShopSalesController::class, 'index'])->name('sales.index');
        Route::get('/sales/export', [PetShopSalesController::class, 'export'])->name('sales.export');

        // Kategori global & konfigurasi merchant hanya untuk super_admin.
        Route::middleware('super_admin')->group(function () {
            Route::get('/categories', [PetShopCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [PetShopCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [PetShopCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{category}', [PetShopCategoryController::class, 'destroy'])->name('categories.destroy');

            Route::get('/merchants', [PetShopMerchantController::class, 'index'])->name('merchants.index');
            Route::put('/merchants/{clinic}', [PetShopMerchantController::class, 'update'])->name('merchants.update');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Doctor Portal
|--------------------------------------------------------------------------
|
| Portal khusus dokter: login terpisah, aktivasi lewat undangan email, dan
| hanya data milik dokter yang login. Admin tetap mengelola klinik dari /admin.
|
*/
Route::prefix('doctor')->name('doctor.')->group(function () {
    Route::get('/login', [DoctorAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [DoctorAuthController::class, 'login'])
        ->middleware('throttle:admin-login')
        ->name('login.post');

    Route::get('/activate', [DoctorAuthController::class, 'showActivationNotice'])->name('activate');
    Route::get('/activate/{token}', [DoctorAuthController::class, 'showActivationForm'])->name('activate.token');
    Route::post('/activate/{token}', [DoctorAuthController::class, 'activate'])
        ->middleware('throttle:otp-verify')
        ->name('activate.post');

    Route::middleware('doctor.auth')->group(function () {
        Route::post('/logout', [DoctorAuthController::class, 'logout'])->name('logout');

        Route::get('/', [DoctorDashboardController::class, 'index'])->name('dashboard');
        Route::get('/welcome', [DoctorAuthController::class, 'welcome'])->name('welcome');

        // Lonceng notifikasi dokter (booking baru, chat pemilik, permintaan layanan).
        Route::get('/notifications', [DoctorNotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/feed', [DoctorNotificationController::class, 'feed'])->name('notifications.feed');
        Route::post('/notifications/{id}/read', [DoctorNotificationController::class, 'markRead'])->whereNumber('id')->name('notifications.read');
        Route::post('/notifications/read-all', [DoctorNotificationController::class, 'markAll'])->name('notifications.read-all');

        // Antrian praktik: hanya pasien milik dokter ini hari ini.
        Route::get('/queue', [DoctorQueueController::class, 'index'])->name('queue.index');
        Route::post('/queue/{id}/call', [DoctorQueueController::class, 'call'])->name('queue.call');
        Route::post('/queue/{id}/recall', [DoctorQueueController::class, 'recall'])->name('queue.recall');
        Route::post('/queue/{id}/start', [DoctorQueueController::class, 'start'])->name('queue.start');
        Route::post('/queue/{id}/skip', [DoctorQueueController::class, 'skip'])->name('queue.skip');
        Route::post('/queue/{id}/restore', [DoctorQueueController::class, 'restore'])->name('queue.restore');
        Route::post('/queue/{id}/check-in', [DoctorQueueController::class, 'checkIn'])->name('queue.check-in');

        // Percakapan pemilik. Stream SSE memakai sesi dokter yang sama.
        // `unread-count` didaftarkan sebelum `/chats/{id}` (yang dibatasi
        // whereNumber) supaya lencana sidebar punya endpoint JSON stabil.
        Route::get('/chats/unread-count', [DoctorChatController::class, 'unreadTotal'])->name('chats.unread');
        Route::get('/chats', [DoctorChatController::class, 'index'])->name('chats.index');
        Route::get('/chats/{id}', [DoctorChatController::class, 'show'])->whereNumber('id')->name('chats.show');
        Route::post('/chats/{id}/messages', [DoctorChatController::class, 'send'])->whereNumber('id')->name('chats.messages');
        Route::get('/chats/{id}/poll', [DoctorChatController::class, 'poll'])->whereNumber('id')->name('chats.poll');
        Route::get('/chats/{id}/stream', [ChatSseController::class, 'web'])->whereNumber('id')->name('chats.stream');

        // Evaluasi medis permintaan layanan yang ditugaskan ke dokter ini.
        Route::get('/service-requests', [DoctorServiceRequestController::class, 'index'])->name('service-requests.index');
        Route::get('/service-requests/{id}', [DoctorServiceRequestController::class, 'show'])->name('service-requests.show');
        Route::get('/service-requests/{id}/attachments/{attachment}', [DoctorServiceRequestController::class, 'downloadAttachment'])->name('service-requests.attachment');
        Route::post('/service-requests/{id}/recommend', [DoctorServiceRequestController::class, 'recommend'])->name('service-requests.recommend');

        Route::get('/bookings', [DoctorBookingController::class, 'index'])->name('bookings.index');
        Route::get('/bookings/{id}', [DoctorBookingController::class, 'show'])->name('bookings.show');
        Route::post('/bookings/{id}/confirm', [DoctorBookingController::class, 'confirm'])->name('bookings.confirm');
        Route::post('/bookings/{id}/complete', [DoctorBookingController::class, 'complete'])->name('bookings.complete');
        Route::post('/bookings/{id}/cancel', [DoctorBookingController::class, 'cancel'])->name('bookings.cancel');
        Route::post('/bookings/{id}/chat', [DoctorBookingController::class, 'chat'])->name('bookings.chat');

        // Pencarian obat untuk combobox resep (dibatasi klinik dokter ini).
        Route::get('/medicines/search', DoctorMedicineSearchController::class)->name('medicines.search');

        Route::get('/medical-records', [DoctorMedicalRecordController::class, 'index'])->name('medical-records.index');
        Route::get('/medical-records/create/{bookingId}', [DoctorMedicalRecordController::class, 'create'])->name('medical-records.create');
        Route::post('/medical-records', [DoctorMedicalRecordController::class, 'store'])->name('medical-records.store');
        Route::post('/medical-records/{id}/emergency/consent', [DoctorMedicalRecordController::class, 'emergencyConsent'])->name('medical-records.emergency.consent');
        Route::post('/medical-records/{id}/emergency/triage', [DoctorMedicalRecordController::class, 'emergencyTriage'])->name('medical-records.emergency.triage');
        Route::post('/medical-records/{id}/emergency/close', [DoctorMedicalRecordController::class, 'emergencyClose'])->name('medical-records.emergency.close');
        Route::get('/medical-records/{id}', [DoctorMedicalRecordController::class, 'show'])->name('medical-records.show');
        Route::get('/medical-records/{id}/edit', [DoctorMedicalRecordController::class, 'edit'])->name('medical-records.edit');
        Route::put('/medical-records/{id}', [DoctorMedicalRecordController::class, 'update'])->name('medical-records.update');
        Route::get('/medical-records/{id}/resume', [DoctorMedicalRecordController::class, 'resumePdf'])->name('medical-records.resume');
        Route::post('/medical-records/{id}/void-request', [DoctorMedicalRecordController::class, 'requestVoid'])->name('medical-records.void-request');

        Route::get('/schedule', [DoctorScheduleController::class, 'index'])->name('schedule.index');
        Route::post('/schedule', [DoctorScheduleController::class, 'store'])->name('schedule.store');
        Route::delete('/schedule/{exceptionId}', [DoctorScheduleController::class, 'destroy'])->name('schedule.destroy');

        Route::get('/profile', [DoctorProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [DoctorProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/password/otp', [DoctorProfileController::class, 'sendPasswordOtp'])
            ->middleware('throttle:doctor-otp-send')->name('profile.password.otp');
        Route::post('/profile/password/otp/cancel', [DoctorProfileController::class, 'cancelPasswordOtp'])
            ->name('profile.password.otp.cancel');
        Route::put('/profile/password', [DoctorProfileController::class, 'updatePassword'])
            ->middleware('throttle:doctor-password-verify')->name('profile.password');
    });
});
