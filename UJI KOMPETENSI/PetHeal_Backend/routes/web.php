<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\ClinicalWorkspaceController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DoctorController;
use App\Http\Controllers\Admin\MedicalRecordController;
use App\Http\Controllers\Admin\NotificationSettingsController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PrivacyRequestController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WalkInController;
use App\Http\Controllers\Doctor\DoctorAuthController;
use App\Http\Controllers\Doctor\DoctorBookingController;
use App\Http\Controllers\Doctor\DoctorDashboardController;
use App\Http\Controllers\Doctor\DoctorMedicalRecordController;
use App\Http\Controllers\Doctor\DoctorProfileController;
use App\Http\Controllers\Doctor\DoctorScheduleController;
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
Route::get('/klinik', [\App\Http\Controllers\PublicClinicController::class, 'index'])->name('public.clinics');
Route::get('/klinik/{slug}', [\App\Http\Controllers\PublicClinicController::class, 'show'])->name('public.clinic');
Route::get('/klinik/{slug}/antrian', [\App\Http\Controllers\PublicClinicController::class, 'queue'])->name('public.queue');

// Aktivasi akun pasien walk-in. Publik karena pasien belum bisa login.
Route::get('/akun/aktivasi/{token}', [\App\Http\Controllers\PatientActivationController::class, 'show'])
    ->name('patient.activate.form');
Route::post('/akun/aktivasi/{token}', [\App\Http\Controllers\PatientActivationController::class, 'activate'])
    ->middleware('throttle:otp-verify')
    ->name('patient.activate');

// Maintenance mode check
Route::get('/maintenance', function () {
    return view('maintenance');
})->name('maintenance');

Route::get('/down.json', function () {
    return response()->json(['maintenance' => true, 'message' => 'Sedang dalam pemeliharaan'], 503);
});

// Welcome page
//
// Angka dan status server dihitung di sini lalu di-cache 60 detik. Sebelumnya
// lima query dijalankan langsung dari Blade pada setiap kunjungan (audit web
// pemilik klinik P2-2), dan label "server menyala" adalah teks statis (P2-1).
Route::get('/', function () {
    if (app()->isDownForMaintenance()) {
        return redirect()->route('maintenance');
    }

    $stats = \Illuminate\Support\Facades\Cache::remember('landing_stats_v1', 60, function () {
        $count = function (string $class, ?\Closure $scope = null) {
            try {
                $query = $class::query();
                if ($scope) {
                    $scope($query);
                }
                return $query->count();
            } catch (\Throwable $e) {
                return null;
            }
        };

        return [
            'doctors' => $count(\App\Models\Doctor::class, fn ($q) => $q->where('is_active', true)),
            'todayBookings' => $count(\App\Models\Booking::class, fn ($q) => $q->whereDate('booking_date', today())),
            'patients' => $count(\App\Models\User::class, fn ($q) => $q->where('role', 'user')),
            'records' => $count(\App\Models\MedicalRecord::class),
            'clinics' => $count(\App\Models\Clinic::class, fn ($q) => $q->where('is_active', true)),
            'services' => $count(\App\Models\Service::class, fn ($q) => $q->where('is_active', true)),
        ];
    });

    $healthy = false;
    try {
        \Illuminate\Support\Facades\DB::select('select 1');
        $healthy = true;
    } catch (\Throwable $e) {
        $healthy = false;
    }

    return view('welcome', $stats + ['healthy' => $healthy]);
});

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

// Admin Authentication Routes (Public)
Route::get('/admin/login', [AdminAuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AdminAuthController::class, 'login'])->middleware('throttle:admin-login')->name('admin.login.post');

// Join Request (replaces old register).
// Pendaftaran admin dua langkah: kirim kode ke email, lalu verifikasi kode.
// Permintaan baru diteruskan ke super admin setelah email terbukti milik
// pendaftar — kode untuk dashboard admin terpisah dari kode aplikasi pet owner.
// Pemulihan kata sandi staf dari halaman login. Wajib ada: tanpa jalur ini
// pemilik klinik yang lupa sandi kehilangan akses permanen (audit web pemilik
// klinik, P0-2). Kode memakai OtpService dengan tujuan `admin_reset`.
Route::get('/admin/forgot-password', [\App\Http\Controllers\Admin\AdminPasswordResetController::class, 'showRequestForm'])->name('admin.password.request');
Route::post('/admin/forgot-password', [\App\Http\Controllers\Admin\AdminPasswordResetController::class, 'sendCode'])->middleware('throttle:password-reset')->name('admin.password.send');
Route::get('/admin/reset-password', [\App\Http\Controllers\Admin\AdminPasswordResetController::class, 'showResetForm'])->name('admin.password.reset');
Route::post('/admin/reset-password', [\App\Http\Controllers\Admin\AdminPasswordResetController::class, 'reset'])->middleware('throttle:password-reset-verify')->name('admin.password.update');

Route::get('/admin/register', [AdminAuthController::class, 'showJoinRequestForm'])->name('admin.register');
Route::post('/admin/register', [AdminAuthController::class, 'requestJoinOtp'])->middleware('throttle:otp-send')->name('admin.register.post');
Route::post('/admin/register/verifikasi', [AdminAuthController::class, 'verifyJoinOtp'])->middleware('throttle:otp-verify')->name('admin.register.verify');
Route::post('/admin/register/kirim-ulang', [AdminAuthController::class, 'resendJoinOtp'])->middleware('throttle:otp-send')->name('admin.register.resend');
Route::post('/admin/register/batalkan', [AdminAuthController::class, 'cancelJoinOtp'])->name('admin.register.cancel');

// Aktivasi akun staf dari undangan pemilik klinik. Publik karena staf belum
// punya akun. Token dipakai sekali; setelah kata sandi dibuat tautan mati.
Route::get('/admin/staff/activate/{token}', [\App\Http\Controllers\Admin\StaffController::class, 'showActivation'])
    ->name('admin.staff.activate.form');
Route::post('/admin/staff/activate/{token}', [\App\Http\Controllers\Admin\StaffController::class, 'activate'])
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
        Route::get('/clinics', [App\Http\Controllers\Admin\ClinicController::class, 'index'])->name('clinics.index');
        Route::get('/clinics/create', [App\Http\Controllers\Admin\ClinicController::class, 'create'])->name('clinics.create');
        Route::post('/clinics', [App\Http\Controllers\Admin\ClinicController::class, 'store'])->name('clinics.store');
        Route::get('/clinics/{clinic}/edit', [App\Http\Controllers\Admin\ClinicController::class, 'edit'])->name('clinics.edit');
        Route::put('/clinics/{clinic}', [App\Http\Controllers\Admin\ClinicController::class, 'update'])->name('clinics.update');
        Route::delete('/clinics/{clinic}', [App\Http\Controllers\Admin\ClinicController::class, 'destroy'])->name('clinics.destroy');
        Route::post('/clinics/{clinic}/toggle-active', [App\Http\Controllers\Admin\ClinicController::class, 'toggleActive'])->name('clinics.toggle-active');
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
    Route::get('/settings', [App\Http\Controllers\Admin\AdminAuthController::class, 'settings'])->name('settings');
    Route::post('/settings/profile', [App\Http\Controllers\Admin\AdminAuthController::class, 'updateProfile'])->name('settings.profile');
    // Email adalah identitas login: perubahan wajib kode ke alamat BARU.
    Route::post('/settings/email/otp', [App\Http\Controllers\Admin\AdminAuthController::class, 'sendEmailChangeOtp'])->middleware('throttle:admin-otp-send')->name('settings.email.otp');
    Route::post('/settings/email', [App\Http\Controllers\Admin\AdminAuthController::class, 'updateEmail'])->middleware('throttle:admin-password-verify')->name('settings.email.update');
    Route::post('/settings/email/cancel', [App\Http\Controllers\Admin\AdminAuthController::class, 'cancelEmailChange'])->name('settings.email.cancel');
    Route::put('/settings/clinic', [App\Http\Controllers\Admin\ClinicController::class, 'updateProfile'])->name('settings.clinic.update');
    // Publikasi klinik: pemilik memutuskan kapan kliniknya muncul di aplikasi.
    Route::post('/settings/clinic/publish', [App\Http\Controllers\Admin\ClinicController::class, 'publish'])->name('settings.clinic.publish');
    // Libur / tutup sementara: satu data untuk semua dokter, dipakai juga oleh
    // endpoint slot aplikasi lewat DoctorScheduleService::clinicWindow.
    Route::post('/settings/clinic/closures', [\App\Http\Controllers\Admin\ClinicClosureController::class, 'store'])->name('settings.clinic.closures.store');
    Route::delete('/settings/clinic/closures/{id}', [\App\Http\Controllers\Admin\ClinicClosureController::class, 'destroy'])->name('settings.clinic.closures.destroy');
    Route::post('/settings/clinic/closures/{id}/cancel-bookings', [\App\Http\Controllers\Admin\ClinicClosureController::class, 'cancelBookings'])->name('settings.clinic.closures.cancel-bookings');
    // Ganti password admin wajib kode verifikasi yang dikirim ke email akun.
    Route::post('/settings/password/otp', [App\Http\Controllers\Admin\AdminAuthController::class, 'sendPasswordOtp'])->middleware('throttle:admin-otp-send')->name('settings.password.otp');
    Route::post('/settings/password/otp/cancel', [App\Http\Controllers\Admin\AdminAuthController::class, 'cancelPasswordOtp'])->name('settings.password.otp.cancel');
    Route::post('/settings/password', [App\Http\Controllers\Admin\AdminAuthController::class, 'updatePassword'])->middleware('throttle:admin-password-verify')->name('settings.password');
    // Daftar sesi & keluarkan perangkat lain (audit U-2).
    Route::post('/settings/sessions/revoke-others', [App\Http\Controllers\Admin\AdminAuthController::class, 'revokeOtherSessions'])->name('settings.sessions.revoke-others');
    // PHASE 3 (F-02): notification templates are GLOBAL (AppSetting, no
    // clinic column) — any clinic admin could rewrite push copy for ALL
    // clinics. Restricted to super_admin like join-requests/clinics.
    Route::get('/notification-settings', [NotificationSettingsController::class, 'index'])->middleware('super_admin')->name('notification-settings.index');
    Route::put('/notification-settings', [NotificationSettingsController::class, 'update'])->middleware('super_admin')->name('notification-settings.update');

    // Kategori layanan standar (global) — dasar perbandingan harga antar
    // klinik, jadi hanya super_admin yang boleh mengubah.
    Route::middleware('super_admin')->group(function () {
        Route::get('/service-categories', [App\Http\Controllers\Admin\ServiceCategoryController::class, 'index'])->name('service-categories.index');
        Route::post('/service-categories', [App\Http\Controllers\Admin\ServiceCategoryController::class, 'store'])->name('service-categories.store');
        Route::put('/service-categories/{serviceCategory}', [App\Http\Controllers\Admin\ServiceCategoryController::class, 'update'])->name('service-categories.update');
        Route::delete('/service-categories/{serviceCategory}', [App\Http\Controllers\Admin\ServiceCategoryController::class, 'destroy'])->name('service-categories.destroy');
    });

    // Laporan bulanan terpadu: kunjungan, pendapatan, retensi, no-show.
    Route::get('/reports/monthly', [\App\Http\Controllers\Admin\MonthlyReportController::class, 'index'])->name('reports.monthly');
    Route::get('/reports/monthly/export', [\App\Http\Controllers\Admin\MonthlyReportController::class, 'export'])->name('reports.monthly.export');

    // Lonceng notifikasi internal staf. Feed dipanggil JS tiap 30 detik.
    Route::get('/notifications', [\App\Http\Controllers\Admin\NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [\App\Http\Controllers\Admin\NotificationCenterController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/read-all', [\App\Http\Controllers\Admin\NotificationCenterController::class, 'markAll'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\Admin\NotificationCenterController::class, 'markRead'])->whereNumber('id')->name('notifications.read');

    // Audit Logs (filter tanggal/aksi/pengguna + ekspor CSV)
    Route::get('/audit-logs', [DashboardController::class, 'auditLogs'])->name('audit-logs');
    Route::get('/audit-logs/export', [DashboardController::class, 'exportAuditLogs'])->name('audit-logs.export');

    // Users
    Route::resource('users', UserController::class);

    // Staf klinik & kontrol akses. Hanya pemilik klinik (clinic_admin) yang
    // boleh mengelola; super admin memakai halaman Klinik. Penjagaan peran ada
    // di controller supaya pesannya jelas (403 tanpa konteks membingungkan).
    Route::prefix('staff')->name('staff.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\StaffController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Admin\StaffController::class, 'store'])->middleware('throttle:admin-otp-send')->name('store');
        Route::post('/invitations/{id}/resend', [\App\Http\Controllers\Admin\StaffController::class, 'resend'])->middleware('throttle:admin-otp-send')->name('resend');
        Route::post('/invitations/{id}/cancel', [\App\Http\Controllers\Admin\StaffController::class, 'cancel'])->name('cancel');
        Route::put('/{id}/role', [\App\Http\Controllers\Admin\StaffController::class, 'updateRole'])->name('role');
        Route::post('/{id}/toggle', [\App\Http\Controllers\Admin\StaffController::class, 'toggle'])->name('toggle');
        // Persetujuan permintaan gabung klinik oleh PEMILIK (audit P0-3).
        Route::post('/join-requests/{id}/approve', [\App\Http\Controllers\Admin\StaffController::class, 'approveJoinRequest'])->name('join-requests.approve');
        Route::post('/join-requests/{id}/reject', [\App\Http\Controllers\Admin\StaffController::class, 'rejectJoinRequest'])->name('join-requests.reject');
        Route::post('/{id}/revoke-sessions', [\App\Http\Controllers\Admin\StaffController::class, 'revokeSessions'])->name('sessions.revoke');
        Route::delete('/{id}', [\App\Http\Controllers\Admin\StaffController::class, 'destroy'])->name('destroy');
    });

    // Antrian harian. Rute aksi didaftarkan sebelum resource agar tidak
    // tertangkap oleh pola /bookings/{id}.
    Route::get('/queue', [\App\Http\Controllers\Admin\QueueController::class, 'index'])->name('queue.index');
    Route::post('/queue/call-next', [\App\Http\Controllers\Admin\QueueController::class, 'callNext'])->name('queue.call-next');
    Route::post('/queue/{id}/check-in', [\App\Http\Controllers\Admin\QueueController::class, 'checkIn'])->name('queue.check-in');
    Route::post('/queue/{id}/status', [\App\Http\Controllers\Admin\QueueController::class, 'updateStatus'])->name('queue.status');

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
    Route::get('/service-requests', [\App\Http\Controllers\Admin\ServiceRequestController::class, 'index'])->name('service-requests.index');
    Route::get('/service-requests/doctor/{doctor}/slots', [\App\Http\Controllers\Admin\ServiceRequestController::class, 'doctorSlots'])->name('service-requests.doctor-slots');
    Route::get('/service-requests/{id}', [\App\Http\Controllers\Admin\ServiceRequestController::class, 'show'])->name('service-requests.show');
    Route::get('/service-requests/{id}/attachments/{attachment}', [\App\Http\Controllers\Admin\ServiceRequestController::class, 'downloadAttachment'])->name('service-requests.attachment');
    Route::post('/service-requests/{id}', [\App\Http\Controllers\Admin\ServiceRequestController::class, 'update'])->name('service-requests.update');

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
    Route::get('/export/bookings', [BookingController::class, 'exportPdf'])->name('bookings.export');

    // Doctors
    // PHASE 4: jadwal & cuti per tanggal. Didaftarkan sebelum resource agar
    // tidak bergantung pada urutan pencocokan `/doctors/{id}`.
    Route::get('/doctors/{id}/schedule', [\App\Http\Controllers\Admin\DoctorScheduleController::class, 'show'])->name('doctors.schedule');
    Route::post('/doctors/{id}/schedule-exceptions', [\App\Http\Controllers\Admin\DoctorScheduleController::class, 'store'])->name('doctors.schedule-exceptions.store');
    Route::delete('/doctors/{id}/schedule-exceptions/{exception}', [\App\Http\Controllers\Admin\DoctorScheduleController::class, 'destroy'])->name('doctors.schedule-exceptions.destroy');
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
    Route::get('/clinic-reviews', [\App\Http\Controllers\Admin\ClinicReviewController::class, 'index'])->name('clinic-reviews.index');
    Route::post('/clinic-reviews/{id}/reply', [\App\Http\Controllers\Admin\ClinicReviewController::class, 'reply'])->name('clinic-reviews.reply');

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
    Route::get('/services/template/csv', [App\Http\Controllers\Admin\ServiceController::class, 'downloadTemplateCsv'])->name('services.template.csv');
    Route::get('/services/template/xlsx', [App\Http\Controllers\Admin\ServiceController::class, 'downloadTemplateXlsx'])->name('services.template.xlsx');
    Route::get('/services/import/error-report', [App\Http\Controllers\Admin\ServiceController::class, 'downloadImportErrorReport'])->name('services.import.error-report');
    Route::post('/services/import', [App\Http\Controllers\Admin\ServiceController::class, 'import'])->name('services.import');
    Route::resource('services', App\Http\Controllers\Admin\ServiceController::class)->except(['show']);

    // Stok obat. Rute aksi khusus didaftarkan SEBELUM resource supaya
    // `/medicines/{id}/stock-in` tidak tertangkap sebagai {medicine} biasa.
    Route::get('/medicines/template/csv', [App\Http\Controllers\Admin\MedicineController::class, 'downloadTemplateCsv'])->name('medicines.template.csv');
    Route::get('/medicines/template/xlsx', [App\Http\Controllers\Admin\MedicineController::class, 'downloadTemplateXlsx'])->name('medicines.template.xlsx');
    Route::get('/medicines/export/csv', [App\Http\Controllers\Admin\MedicineController::class, 'exportCsv'])->name('medicines.export.csv');
    Route::get('/medicines/export/xlsx', [App\Http\Controllers\Admin\MedicineController::class, 'exportXlsx'])->name('medicines.export.xlsx');
    Route::get('/medicines/import/error-report', [App\Http\Controllers\Admin\MedicineController::class, 'downloadImportErrorReport'])->name('medicines.import.error-report');
    Route::post('/medicines/import', [App\Http\Controllers\Admin\MedicineController::class, 'import'])->name('medicines.import');
    // Aksi massal & pemusnahan. Harus SEBELUM resource supaya
    // `/medicines/bulk-destroy` tidak dicocokkan sebagai `{medicine}`.
    // Alias lama: /medicines/disposals tidak lagi punya tampilan sendiri dan
    // mengalihkan ke riwayat mutasi stok (filter Pemusnahan). Dipertahankan
    // hanya agar tautan, bookmark, dan notifikasi lama tidak menjadi 404.
    Route::get('/medicines/disposals', [App\Http\Controllers\Admin\MedicineController::class, 'disposals'])->name('medicines.disposals');
    Route::post('/medicines/bulk-destroy', [App\Http\Controllers\Admin\MedicineController::class, 'bulkDestroy'])->name('medicines.bulk-destroy');
    Route::delete('/medicines/destroy-all', [App\Http\Controllers\Admin\MedicineController::class, 'destroyAll'])->name('medicines.destroy-all');
    Route::post('/medicines/bulk-dispose', [App\Http\Controllers\Admin\MedicineController::class, 'bulkDispose'])->name('medicines.bulk-dispose');

    // Monitoring kedaluwarsa per batch & mutasi stok berstatus. Didaftarkan
    // sebelum resource agar `/medicines/expiry` tidak dianggap {medicine}.
    Route::get('/medicines/expiry', [\App\Http\Controllers\Admin\MedicineStockController::class, 'expiry'])->name('medicines.expiry');
    Route::get('/medicines/mutations', [\App\Http\Controllers\Admin\MedicineStockController::class, 'mutations'])->name('medicines.mutations.index');
    Route::get('/medicines/mutations/create', [\App\Http\Controllers\Admin\MedicineStockController::class, 'createMutation'])->name('medicines.mutations.create');
    Route::post('/medicines/mutations', [\App\Http\Controllers\Admin\MedicineStockController::class, 'storeMutation'])->name('medicines.mutations.store');
    Route::get('/medicines/mutations/{mutation}', [\App\Http\Controllers\Admin\MedicineStockController::class, 'showMutation'])->name('medicines.mutations.show');
    Route::post('/medicines/mutations/{mutation}/process', [\App\Http\Controllers\Admin\MedicineStockController::class, 'processMutation'])->name('medicines.mutations.process');
    Route::post('/medicines/mutations/{mutation}/complete', [\App\Http\Controllers\Admin\MedicineStockController::class, 'completeMutation'])->name('medicines.mutations.complete');
    Route::post('/medicines/mutations/{mutation}/cancel', [\App\Http\Controllers\Admin\MedicineStockController::class, 'cancelMutation'])->name('medicines.mutations.cancel');
    Route::post('/medicines/mutations/{mutation}/reverse', [\App\Http\Controllers\Admin\MedicineStockController::class, 'reverseMutation'])->name('medicines.mutations.reverse');
    Route::get('/medicines/mutations/{mutation}/document/{field}', [\App\Http\Controllers\Admin\MedicineStockController::class, 'downloadDocument'])->name('medicines.mutations.document');
    Route::post('/medicines/{id}/dispose', [App\Http\Controllers\Admin\MedicineController::class, 'dispose'])->name('medicines.dispose');
    Route::post('/medicines/{id}/stock-in', [App\Http\Controllers\Admin\MedicineController::class, 'stockIn'])->name('medicines.stock-in');
    Route::post('/medicines/{id}/adjust', [App\Http\Controllers\Admin\MedicineController::class, 'adjust'])->name('medicines.adjust');
    Route::get('/medicines/{id}/movements', [App\Http\Controllers\Admin\MedicineController::class, 'movements'])->name('medicines.movements');
    Route::resource('medicines', App\Http\Controllers\Admin\MedicineController::class)->except(['show']);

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
        Route::get('/', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'index'])->name('index');
        Route::post('/select-clinic', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'selectClinic'])
            ->middleware('super_admin')->name('select-clinic');
        Route::post('/credentials', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'storeCredentials'])->name('credentials.store');
        Route::post('/credentials/{version}/test', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'testConnection'])
            ->whereNumber('version')->name('credentials.test');
        Route::post('/credentials/{version}/activate', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'activate'])
            ->whereNumber('version')->name('credentials.activate');
        Route::post('/deactivate', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'deactivate'])->name('deactivate');
        Route::post('/production-approval', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'approveProduction'])
            ->middleware('super_admin')->name('production.approve');
        // Tindak lanjut notifikasi webhook yang tidak bisa diproses otomatis
        // (signature invalid / order id tidak dikenal). Payload tetap tersimpan;
        // aksi ini hanya menandai bahwa masalahnya sudah ditinjau admin.
        Route::post('/notifications/{notification}/review', [\App\Http\Controllers\Admin\PaymentSettingsController::class, 'resolveNotification'])
            ->whereNumber('notification')->name('notifications.review');
    });

    // ── Pet Shop (Penjualan Produk) ─────────────────────────────────────────
    // Domain terpisah dari layanan medis & stok obat. Semua query dibatasi
    // clinic_id oleh controller (bukan hanya menu yang disembunyikan).
    Route::prefix('pet-shop')->name('pet-shop.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\PetShopDashboardController::class, 'index'])->name('dashboard');

        Route::get('/products', [\App\Http\Controllers\Admin\PetShopProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [\App\Http\Controllers\Admin\PetShopProductController::class, 'create'])->name('products.create');
        Route::post('/products', [\App\Http\Controllers\Admin\PetShopProductController::class, 'store'])->name('products.store');

        // Rute statis import/template HARUS di atas `/products/{product}`,
        // kalau tidak `products/import` akan dibaca sebagai id produk.
        Route::post('/products/import', [\App\Http\Controllers\Admin\PetShopProductController::class, 'import'])->name('products.import');
        Route::get('/products/import/error-report', [\App\Http\Controllers\Admin\PetShopProductController::class, 'downloadImportErrorReport'])->name('products.import.error-report');
        Route::get('/products/template/csv', [\App\Http\Controllers\Admin\PetShopProductController::class, 'downloadTemplateCsv'])->name('products.template.csv');
        Route::get('/products/template/xlsx', [\App\Http\Controllers\Admin\PetShopProductController::class, 'downloadTemplateXlsx'])->name('products.template.xlsx');
        Route::get('/products/export/csv', [\App\Http\Controllers\Admin\PetShopProductController::class, 'exportCsv'])->name('products.export.csv');
        Route::get('/products/export/xlsx', [\App\Http\Controllers\Admin\PetShopProductController::class, 'exportXlsx'])->name('products.export.xlsx');

        Route::get('/products/{product}', [\App\Http\Controllers\Admin\PetShopProductController::class, 'show'])->name('products.show');
        Route::get('/products/{product}/edit', [\App\Http\Controllers\Admin\PetShopProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [\App\Http\Controllers\Admin\PetShopProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [\App\Http\Controllers\Admin\PetShopProductController::class, 'destroy'])->name('products.destroy');
        Route::post('/products/{product}/toggle', [\App\Http\Controllers\Admin\PetShopProductController::class, 'toggle'])->name('products.toggle');
        Route::post('/variants/{variant}/stock', [\App\Http\Controllers\Admin\PetShopProductController::class, 'adjustStock'])->name('variants.stock');

        // Verifikasi pengambilan (Click & Collect): QR / kode manual / nomor pesanan.
        Route::get('/pickups', [\App\Http\Controllers\Admin\PetShopPickupController::class, 'index'])->name('pickups.index');
        Route::get('/pickups/history', [\App\Http\Controllers\Admin\PetShopPickupController::class, 'history'])->name('pickups.history');
        Route::post('/pickups/{order}/confirm', [\App\Http\Controllers\Admin\PetShopPickupController::class, 'confirm'])->name('pickups.confirm');

        Route::get('/orders', [\App\Http\Controllers\Admin\PetShopOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [\App\Http\Controllers\Admin\PetShopOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/transition', [\App\Http\Controllers\Admin\PetShopOrderController::class, 'transition'])->name('orders.transition');
        Route::post('/orders/{order}/payment', [\App\Http\Controllers\Admin\PetShopPickupController::class, 'recordPayment'])->name('orders.payment');
        Route::get('/orders/{order}/receipt', [\App\Http\Controllers\Admin\PetShopOrderController::class, 'receipt'])->name('orders.receipt');
        Route::post('/refunds/{refund}/confirm', [\App\Http\Controllers\Admin\PetShopOrderController::class, 'confirmRefund'])->name('refunds.confirm');

        Route::get('/sales', [\App\Http\Controllers\Admin\PetShopSalesController::class, 'index'])->name('sales.index');
        Route::get('/sales/export', [\App\Http\Controllers\Admin\PetShopSalesController::class, 'export'])->name('sales.export');

        // Kategori global & konfigurasi merchant hanya untuk super_admin.
        Route::middleware('super_admin')->group(function () {
            Route::get('/categories', [\App\Http\Controllers\Admin\PetShopCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categories', [\App\Http\Controllers\Admin\PetShopCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{category}', [\App\Http\Controllers\Admin\PetShopCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{category}', [\App\Http\Controllers\Admin\PetShopCategoryController::class, 'destroy'])->name('categories.destroy');

            Route::get('/merchants', [\App\Http\Controllers\Admin\PetShopMerchantController::class, 'index'])->name('merchants.index');
            Route::put('/merchants/{clinic}', [\App\Http\Controllers\Admin\PetShopMerchantController::class, 'update'])->name('merchants.update');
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
        Route::get('/notifications', [\App\Http\Controllers\Doctor\DoctorNotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/feed', [\App\Http\Controllers\Doctor\DoctorNotificationController::class, 'feed'])->name('notifications.feed');
        Route::post('/notifications/{id}/read', [\App\Http\Controllers\Doctor\DoctorNotificationController::class, 'markRead'])->whereNumber('id')->name('notifications.read');
        Route::post('/notifications/read-all', [\App\Http\Controllers\Doctor\DoctorNotificationController::class, 'markAll'])->name('notifications.read-all');

        // Antrian praktik: hanya pasien milik dokter ini hari ini.
        Route::get('/queue', [\App\Http\Controllers\Doctor\DoctorQueueController::class, 'index'])->name('queue.index');
        Route::post('/queue/{id}/call', [\App\Http\Controllers\Doctor\DoctorQueueController::class, 'call'])->name('queue.call');
        Route::post('/queue/{id}/recall', [\App\Http\Controllers\Doctor\DoctorQueueController::class, 'recall'])->name('queue.recall');
        Route::post('/queue/{id}/start', [\App\Http\Controllers\Doctor\DoctorQueueController::class, 'start'])->name('queue.start');
        Route::post('/queue/{id}/skip', [\App\Http\Controllers\Doctor\DoctorQueueController::class, 'skip'])->name('queue.skip');
        Route::post('/queue/{id}/restore', [\App\Http\Controllers\Doctor\DoctorQueueController::class, 'restore'])->name('queue.restore');
        Route::post('/queue/{id}/check-in', [\App\Http\Controllers\Doctor\DoctorQueueController::class, 'checkIn'])->name('queue.check-in');

        // Percakapan pemilik. Stream SSE memakai sesi dokter yang sama.
        Route::get('/chats', [\App\Http\Controllers\Doctor\DoctorChatController::class, 'index'])->name('chats.index');
        Route::get('/chats/{id}', [\App\Http\Controllers\Doctor\DoctorChatController::class, 'show'])->whereNumber('id')->name('chats.show');
        Route::post('/chats/{id}/messages', [\App\Http\Controllers\Doctor\DoctorChatController::class, 'send'])->whereNumber('id')->name('chats.messages');
        Route::get('/chats/{id}/poll', [\App\Http\Controllers\Doctor\DoctorChatController::class, 'poll'])->whereNumber('id')->name('chats.poll');
        Route::get('/chats/{id}/stream', [\App\Http\Controllers\ChatSseController::class, 'web'])->whereNumber('id')->name('chats.stream');

        // Evaluasi medis permintaan layanan yang ditugaskan ke dokter ini.
        Route::get('/service-requests', [\App\Http\Controllers\Doctor\DoctorServiceRequestController::class, 'index'])->name('service-requests.index');
        Route::get('/service-requests/{id}', [\App\Http\Controllers\Doctor\DoctorServiceRequestController::class, 'show'])->name('service-requests.show');
        Route::get('/service-requests/{id}/attachments/{attachment}', [\App\Http\Controllers\Doctor\DoctorServiceRequestController::class, 'downloadAttachment'])->name('service-requests.attachment');
        Route::post('/service-requests/{id}/recommend', [\App\Http\Controllers\Doctor\DoctorServiceRequestController::class, 'recommend'])->name('service-requests.recommend');

        Route::get('/bookings', [DoctorBookingController::class, 'index'])->name('bookings.index');
        Route::get('/bookings/{id}', [DoctorBookingController::class, 'show'])->name('bookings.show');
        Route::post('/bookings/{id}/confirm', [DoctorBookingController::class, 'confirm'])->name('bookings.confirm');
        Route::post('/bookings/{id}/complete', [DoctorBookingController::class, 'complete'])->name('bookings.complete');
        Route::post('/bookings/{id}/cancel', [DoctorBookingController::class, 'cancel'])->name('bookings.cancel');
        Route::post('/bookings/{id}/chat', [DoctorBookingController::class, 'chat'])->name('bookings.chat');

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


