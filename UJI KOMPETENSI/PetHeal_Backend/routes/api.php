<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CaptchaController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ClinicReviewController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeviceSecurityController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\MidtransWebhookController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OwnerLabResultController;
use App\Http\Controllers\Api\OwnerMedicalRecordPortalController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentMethodController;
use App\Http\Controllers\Api\PetCaregiverController;
use App\Http\Controllers\Api\PetController;
use App\Http\Controllers\Api\PetShopClinicController;
use App\Http\Controllers\Api\PetShopController;
use App\Http\Controllers\Api\PetShopOrderController;
use App\Http\Controllers\Api\PrivacyRequestController;
use App\Http\Controllers\Api\PublicClinicController;
use App\Http\Controllers\Api\RefundAccountController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\ServiceRequestController;
use App\Http\Controllers\Api\VaccinationController;
use App\Http\Controllers\Api\WeightRecordController;
use App\Http\Controllers\ChatSseController;
use App\Http\Middleware\ApiAuthenticate;
use App\Http\Middleware\TrackDeviceActivity;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public routes (no authentication required)
Route::middleware('throttle:auth')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/firebase-login', [AuthController::class, 'firebaseLogin']);
    Route::post('/auth/register-direct', [AuthController::class, 'registerDirect']);
});

Route::middleware('throttle:public-catalog')->group(function () {
    // Konfigurasi provider verifikasi (Turnstile atau captcha mandiri).
    Route::get('/auth/captcha/config', [CaptchaController::class, 'config']);

    // Soal captcha mandiri. Dimuat lebih awal oleh klien agar pengguna tidak
    // menunggu saat menekan tombol kirim.
    Route::get('/auth/captcha', [CaptchaController::class, 'show']);
});

// Password reset (public)
Route::middleware('throttle:password-reset')->group(function () {
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
});

// Verifikasi & simpan kata sandi baru dipisah dari throttle kirim kode.
// Satu percobaan reset = 2 request (verify + reset), jadi kuota 3/menit yang
// dipakai bersama membuat percobaan kedua hampir selalu kena 429. Percobaan
// kode yang salah tetap dibatasi OtpService (maks 5 per kode).
Route::middleware('throttle:password-reset-verify')->group(function () {
    Route::post('/auth/verify-reset-code', [AuthController::class, 'verifyResetCode']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
});

// Registrasi email dengan kode OTP (kirim kode -> verifikasi -> akun dibuat)
Route::middleware('throttle:otp-send')->group(function () {
    Route::post('/auth/register/request-otp', [AuthController::class, 'requestRegisterOtp']);
    Route::post('/auth/register/resend-otp', [AuthController::class, 'resendRegisterOtp']);
});

Route::middleware('throttle:otp-verify')->group(function () {
    Route::post('/auth/register/verify-otp', [AuthController::class, 'verifyRegisterOtp']);
});

// Health check dipanggil monitoring, bukan manusia: batasnya sama dengan
// katalog publik supaya tidak bisa dipakai membanjiri server.
Route::get('/health', [HealthController::class, 'index'])->middleware('throttle:public-catalog');

// Public clinic routes (no auth required)
Route::prefix('public')->middleware('throttle:public-catalog')->group(function () {
    Route::get('/clinics', [PublicClinicController::class, 'index']);
    Route::get('/clinics/{slug}', [PublicClinicController::class, 'show']);
    Route::get('/clinics/{slug}/services', [PublicClinicController::class, 'services']);
    Route::get('/clinics/{slug}/reviews', [ClinicReviewController::class, 'index']);
    Route::get('/service-categories', [PublicClinicController::class, 'serviceCategories']);
    // MULTI-CLINIC DISCOVERY: `compare` & `{id}` didaftarkan sebelum pola
    // `/services/{slug}` lain agar tidak saling menimpa.
    Route::get('/services/compare', [PublicClinicController::class, 'compareServices']);
    Route::get('/services/{id}', [PublicClinicController::class, 'serviceDetail'])
        ->whereNumber('id');
});

// Payment methods (public - no auth required)
Route::get('/payment-methods', [PaymentMethodController::class, 'index'])
    ->middleware('throttle:public-catalog');

// Services (public list for backward compat, but also available authenticated with clinic filter)
// Public access shows all active services; authenticated access filters by user's clinic
Route::get('/services', [ServiceController::class, 'index'])
    ->middleware('throttle:public-catalog');
Route::get('/services/{id}', [ServiceController::class, 'show'])
    ->middleware('throttle:public-catalog');

// Midtrans webhook (public - Midtrans will call this without auth token)
Route::post('/midtrans/webhook', [MidtransWebhookController::class, 'handle'])
    ->middleware('throttle:webhook');

// Stream chat memakai token pendek (EventSource tidak bisa mengirim header).
Route::get('/chat/stream', [ChatSseController::class, 'api'])
    ->middleware('throttle:chat-stream');

// Protected routes (authentication required)
Route::middleware(['throttle:api', ApiAuthenticate::class, TrackDeviceActivity::class])->group(function () {
    // Auth routes
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Perangkat & aktivitas keamanan akun (lihat docs/SECURITY_DEVICES.md).
    Route::get('/auth/devices', [DeviceSecurityController::class, 'index']);
    Route::patch('/auth/devices/{device}', [DeviceSecurityController::class, 'update']);
    Route::delete('/auth/devices/{device}', [DeviceSecurityController::class, 'destroy']);
    Route::get('/auth/security-events', [DeviceSecurityController::class, 'events']);
    Route::post('/auth/security-events/read', [DeviceSecurityController::class, 'markEventsRead']);

    // Rekening pengembalian dana — validasi lokal tanpa API bank.
    // Lihat docs/REFUND_ACCOUNT.md. Rate limit memakai config, bukan angka
    // yang tersebar di route.
    Route::get('/banks', [RefundAccountController::class, 'banks']);
    Route::get('/banks/{code}/validation-rules', [RefundAccountController::class, 'validationRules']);

    Route::prefix('auth/refund-accounts')
        ->middleware('throttle:'.max(1, (int) config('refund_account.rate_limit_per_minute', 30)).',1')
        ->group(function () {
            Route::post('/validate', [RefundAccountController::class, 'validateAccount']);
            Route::get('/', [RefundAccountController::class, 'index']);
            Route::post('/', [RefundAccountController::class, 'store']);
            Route::match(['put', 'patch'], '/{refundAccount}', [RefundAccountController::class, 'update']);
            Route::delete('/{refundAccount}', [RefundAccountController::class, 'destroy']);
            Route::post('/{refundAccount}/primary', [RefundAccountController::class, 'setPrimary']);
        });

    // Cabut seluruh sesi di semua perangkat (audit B4). Dipakai setelah ganti
    // kata sandi dan saat pengguna mencurigai akunnya dipakai orang lain.
    Route::delete('/auth/sessions', [AuthController::class, 'revokeSessions']);
    Route::get('/auth/profile', [AuthController::class, 'profile']);
    Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
    Route::post('/auth/profile/photo', [AuthController::class, 'uploadProfilePhoto'])->middleware('throttle:uploads');
    Route::delete('/auth/account', [AuthController::class, 'deleteAccount']);

    // Aksi sensitif akun: hapus akun & ganti email wajib kode OTP.
    // Dibatasi per AKUN (bukan per input email yang bisa dipalsukan).
    Route::middleware('throttle:account-otp-send')->group(function () {
        Route::post('/auth/account/delete/request-otp', [AuthController::class, 'requestDeleteOtp']);
        Route::post('/auth/email/change/request-otp', [AuthController::class, 'requestEmailChangeOtp']);
    });

    Route::middleware('throttle:account-otp-verify')->group(function () {
        Route::post('/auth/account/delete/verify-otp', [AuthController::class, 'verifyDeleteOtp']);
        Route::post('/auth/email/change/verify-otp', [AuthController::class, 'verifyEmailChangeOtp']);
    });

    // Dashboard (personal stats)
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Device token routes (for FCM)
    Route::post('/device-token', [DeviceTokenController::class, 'store']);
    Route::delete('/device-token', [DeviceTokenController::class, 'destroy']);

    // Notification history routes
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications', [NotificationController::class, 'clearAll']);

    // Pet routes — custom routes MUST come BEFORE apiResource
    // Pengasuh hewan: izin per hewan, bukan role akun.
    Route::get('/caregivers/invitations', [PetCaregiverController::class, 'invitations']);
    Route::post('/caregivers/invitations/{id}/accept', [PetCaregiverController::class, 'accept'])
        ->whereNumber('id')->middleware('throttle:api');
    Route::post('/caregivers/invitations/{id}/decline', [PetCaregiverController::class, 'decline'])
        ->whereNumber('id')->middleware('throttle:api');
    Route::delete('/caregivers/{id}', [PetCaregiverController::class, 'leave'])
        ->whereNumber('id');
    Route::get('/pets/{petId}/caregivers', [PetCaregiverController::class, 'indexForPet'])
        ->whereNumber('petId');
    Route::get('/pets/{petId}/care-summary', [PetCaregiverController::class, 'careSummary'])
        ->whereNumber('petId');
    Route::post('/pets/{petId}/caregivers', [PetCaregiverController::class, 'invite'])
        ->whereNumber('petId')->middleware('throttle:api');
    Route::patch('/pets/{petId}/caregivers/{id}', [PetCaregiverController::class, 'updatePermission'])
        ->whereNumber('petId')->whereNumber('id');
    Route::post('/pets/{petId}/caregivers/{id}/resend', [PetCaregiverController::class, 'resend'])
        ->whereNumber('petId')->whereNumber('id')->middleware('throttle:api');
    Route::delete('/pets/{petId}/caregivers/{id}', [PetCaregiverController::class, 'revoke'])
        ->whereNumber('petId')->whereNumber('id');

    Route::post('/pets/with-photo', [PetController::class, 'storeWithPhoto'])->middleware('throttle:uploads');
    Route::post('/pets/{id}/photo', [PetController::class, 'uploadPhoto'])->middleware('throttle:uploads');
    Route::get('/pets/{petId}/medical-records', [MedicalRecordController::class, 'getByPet']);
    Route::get('/pets/{petId}/weight-history', [WeightRecordController::class, 'index']);
    Route::post('/pets/{petId}/weight-records', [WeightRecordController::class, 'store']);
    Route::delete('/pets/{petId}/weight-records/{recordId}', [WeightRecordController::class, 'destroy']);
    Route::get('/pets/{petId}/vaccinations', [VaccinationController::class, 'index']);
    Route::get('/pets/{petId}/vaccination-certificate', [VaccinationController::class, 'certificate']);
    Route::post('/pets/{petId}/vaccinations', [VaccinationController::class, 'store']);
    Route::put('/pets/{petId}/vaccinations/{vaccinationId}', [VaccinationController::class, 'update']);
    Route::delete('/pets/{petId}/vaccinations/{vaccinationId}', [VaccinationController::class, 'destroy']);
    Route::apiResource('pets', PetController::class);

    // Doctor routes
    Route::get('/doctors', [DoctorController::class, 'index']);
    Route::get('/doctors/{id}', [DoctorController::class, 'show']);
    Route::get('/doctors/{id}/slots', [DoctorController::class, 'getAvailableSlots']);
    Route::post('/doctors/{id}/reviews', [DoctorController::class, 'storeReview']);
    Route::get('/doctors/{id}/reviews', [DoctorController::class, 'getReviews']);

    // Permintaan layanan (kontrol / layanan yang belum ada di katalog).
    // Didaftarkan sebelum resource booking agar tidak tertukar pola.
    Route::get('/service-requests', [ServiceRequestController::class, 'index']);
    Route::post('/service-requests', [ServiceRequestController::class, 'store'])
        ->middleware('throttle:api');
    Route::get('/service-requests/{id}', [ServiceRequestController::class, 'show'])
        ->whereNumber('id');
    Route::post('/service-requests/{id}/accept', [ServiceRequestController::class, 'accept'])
        ->whereNumber('id')
        ->middleware('throttle:api');
    Route::post('/service-requests/{id}/cancel', [ServiceRequestController::class, 'cancel'])
        ->whereNumber('id')
        ->middleware('throttle:api');
    Route::post('/service-requests/{id}/reject', [ServiceRequestController::class, 'reject'])
        ->whereNumber('id')
        ->middleware('throttle:api');
    Route::post('/service-requests/{id}/attachments', [ServiceRequestController::class, 'storeAttachment'])
        ->whereNumber('id')
        ->middleware('throttle:uploads');
    Route::get('/service-requests/{id}/attachments/{attachmentId}', [ServiceRequestController::class, 'downloadAttachment'])
        ->whereNumber('id')
        ->whereNumber('attachmentId');

    // Booking routes
    Route::get('/bookings/upcoming', [BookingController::class, 'upcoming']);
    // Check-in mandiri: pasien mendapat nomor antrian saat tiba di klinik.
    Route::post('/bookings/{id}/check-in', [BookingController::class, 'checkIn'])
        ->middleware('throttle:api')
        ->name('bookings.check-in');
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancel']);
    Route::post('/bookings/{id}/reschedule', [BookingController::class, 'reschedule']);
    Route::post('/bookings/{id}/clinic-review', [ClinicReviewController::class, 'store'])
        ->whereNumber('id')
        ->middleware('throttle:api');
    // Pemilik memilih melunasi sisa tagihan tunai di klinik. Ini hanya
    // mencatat niat; uang baru diakui setelah kasir mengonfirmasi.
    Route::post('/bookings/{id}/pay-at-clinic', [BookingController::class, 'payAtClinic'])
        ->middleware('throttle:api')
        ->name('bookings.pay-at-clinic');
    Route::get('/bookings/{id}/medical-record', [MedicalRecordController::class, 'getByBooking']);
    Route::apiResource('bookings', BookingController::class)->only(['index', 'store', 'show', 'destroy']);

    // Medical record routes
    Route::post('/medical-records/{id}/pay', [MedicalRecordController::class, 'createExtraPayment'])->middleware('throttle:payment');
    Route::get('/medical-records/{id}/payment-status', [MedicalRecordController::class, 'paymentStatus']);
    // Portal pemilik: ringkasan amendment dan salinan PDF sekali pakai.
    // Endpoint additive; payload /api/medical-records tidak berubah.
    Route::get('/medical-records/{id}/amendments', [OwnerMedicalRecordPortalController::class, 'amendments']);
    Route::get('/medical-records/{id}/export', [OwnerMedicalRecordPortalController::class, 'createExport']);
    Route::get('/medical-record-exports/{token}', [OwnerMedicalRecordPortalController::class, 'downloadExport']);
    // Daftar ringan untuk Android; endpoint lama tetap dipertahankan.
    Route::get('/medical-records/summary', [MedicalRecordController::class, 'summary']);

    // Hasil laboratorium yang sudah diverifikasi dokter, hanya untuk pemilik.
    Route::get('/lab-results', [OwnerLabResultController::class, 'index']);
    Route::apiResource('medical-records', MedicalRecordController::class)->only(['index', 'show']);

    // Percakapan dokter (pemilik hewan). Pengasuh tidak diberi akses.
    Route::get('/chat/conversations', [ChatController::class, 'index']);
    Route::post('/chat/conversations', [ChatController::class, 'start']);
    Route::get('/chat/conversations/{id}/messages', [ChatController::class, 'messages'])->whereNumber('id');
    Route::get('/chat/conversations/{id}/poll', [ChatController::class, 'poll'])->whereNumber('id');
    Route::post('/chat/conversations/{id}/messages', [ChatController::class, 'send'])->whereNumber('id');
    Route::post('/chat/conversations/{id}/stream-token', [ChatController::class, 'streamToken'])->whereNumber('id');

    // Permintaan PDP milik sendiri. Penanganan tetap lewat admin.
    Route::get('/privacy-requests', [PrivacyRequestController::class, 'index']);
    Route::post('/privacy-requests', [PrivacyRequestController::class, 'store']);
    Route::get('/privacy-requests/{id}/response', [PrivacyRequestController::class, 'downloadResponse']);

    // Payment routes (Midtrans integration)
    Route::get('/payment/preflight', [PaymentController::class, 'preflight']);
    Route::post('/payment/snap-token', [PaymentController::class, 'createSnapToken'])->middleware('throttle:payment');
    Route::get('/payment/transaction-status/{orderId}', [PaymentController::class, 'getTransactionStatus']);
    Route::post('/payment/sync-status', [PaymentController::class, 'syncPaymentStatus'])->middleware('throttle:payment');
    Route::post('/payment/remaining/{bookingId}', [PaymentController::class, 'createRemainingPaymentSnapToken'])->middleware('throttle:payment');
    Route::get('/payment/booking/{bookingId}', [PaymentController::class, 'getBookingPaymentStatus']);

    // Pet Shop: katalog + pesanan pasien.
    // Satu pesanan hanya boleh dari satu klinik (divalidasi backend).
    Route::prefix('pet-shop')->group(function () {
        Route::get('/categories', [PetShopController::class, 'categories']);
        Route::get('/sellers', [PetShopController::class, 'sellers']);
        Route::get('/products', [PetShopController::class, 'products']);
        Route::get('/products/{id}', [PetShopController::class, 'show'])->whereNumber('id');
        Route::get('/products/{id}/clinics', [PetShopClinicController::class, 'productClinics'])->whereNumber('id');

        // Penemuan klinik untuk Click & Collect. Koordinat hanya dipakai untuk
        // menghitung jarak pada request ini dan tidak disimpan.
        Route::get('/clinics/nearby', [PetShopClinicController::class, 'nearby']);
        Route::get('/clinics/filters', [PetShopClinicController::class, 'filters']);

        Route::get('/orders', [PetShopOrderController::class, 'index']);
        Route::post('/orders', [PetShopOrderController::class, 'store'])
            ->middleware('throttle:payment');
        Route::get('/orders/{id}', [PetShopOrderController::class, 'show'])->whereNumber('id');
        Route::post('/orders/{id}/cancel', [PetShopOrderController::class, 'cancel'])->whereNumber('id');
        Route::post('/orders/{id}/pay', [PetShopOrderController::class, 'pay'])
            ->whereNumber('id')
            ->middleware('throttle:payment');
        Route::get('/orders/{id}/payment-status', [PetShopOrderController::class, 'paymentStatus'])->whereNumber('id');
        Route::post('/orders/{id}/payment/sync', [PetShopOrderController::class, 'syncPayment'])
            ->whereNumber('id')
            ->middleware('throttle:payment');
        Route::get('/orders/{id}/receipt', [PetShopOrderController::class, 'receipt'])->whereNumber('id');
        Route::get('/orders/{id}/receipt/pdf', [PetShopOrderController::class, 'receiptPdf'])
            ->whereNumber('id')
            ->middleware('throttle:payment');
        Route::get('/orders/{id}/pickup-pass', [PetShopOrderController::class, 'pickupPass'])->whereNumber('id');
        Route::get('/orders/{id}/pickup-pass/qr', [PetShopOrderController::class, 'pickupPassQr'])
            ->whereNumber('id')
            ->middleware('throttle:payment');
    });
});
