package com.christopheraldoo.petheal.data.model

import com.google.gson.annotations.SerializedName

// ============= USER MODELS =============
data class User(
    val id: Int? = null,
    @SerializedName("firebase_uid") val firebaseUid: String? = null,
    val name: String? = null,
    val email: String? = null,
    val role: String? = null,
    val phone: String? = null,
    val photo: String? = null,
    @SerializedName("refund_bank_name") val refundBankName: String? = null,
    @SerializedName("refund_account_number") val refundAccountNumber: String? = null,
    @SerializedName("refund_account_holder") val refundAccountHolder: String? = null,
    @SerializedName("refund_account_complete") val refundAccountComplete: Boolean = false,
    // PHASE 7: backend binds every user to one clinic (userResponse includes it).
    val clinic: ClinicRef? = null,
    @SerializedName("created_at") val createdAt: String? = null,
    @SerializedName("updated_at") val updatedAt: String? = null
)

// ============= CLINIC MODELS (multi-tenant) =============
// Backend: GET /api/public/clinics(+/{slug}), X-Clinic-Slug header,
// ?clinic_slug= on anonymous catalog calls.
//
// MULTI-CLINIC (2026-11-11): pasien TIDAK terikat satu klinik. Objek ini
// dipakai sebagai label klinik milik satu transaksi (booking/rekam medis),
// jadi `address` & `phone` ikut dibaca agar struk mencetak alamat yang benar.
data class ClinicRef(
    val id: Int? = null,
    val name: String? = null,
    val slug: String? = null,
    val address: String? = null,
    val phone: String? = null,
    @SerializedName("logo_url") val logoUrl: String? = null,
    @SerializedName("primary_color") val primaryColor: String? = null
)

data class Clinic(
    val id: Int? = null,
    val name: String? = null,
    val slug: String? = null,
    val address: String? = null,
    val phone: String? = null,
    val email: String? = null,
    @SerializedName("logo_url") val logoUrl: String? = null,
    @SerializedName("primary_color") val primaryColor: String? = null,
    val description: String? = null,
    @SerializedName("doctors_count") val doctorsCount: Int? = null,
    @SerializedName("services_count") val servicesCount: Int? = null
)

data class PublicClinicsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<Clinic>? = null
)

data class ClinicExperienceReview(
    val id: Int? = null,
    val rating: Int? = null,
    val review: String? = null,
    @SerializedName("user_name") val userName: String? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

data class ClinicExperienceReviewsData(
    @SerializedName("average_rating") val averageRating: Double? = null,
    @SerializedName("total_reviews") val totalReviews: Int? = null,
    val reviews: List<ClinicExperienceReview> = emptyList()
)

data class ClinicExperienceReviewsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: ClinicExperienceReviewsData? = null
)

data class ClinicReviewRequest(
    val rating: Int,
    val review: String? = null
)

data class ClinicReviewResponse(
    val success: Boolean,
    val message: String? = null
)

data class ClinicDetailResponse(
    val success: Boolean,
    val message: String? = null,
    val data: Clinic? = null
)

data class AuthResponse(
    val success: Boolean,
    val message: String? = null,
    val data: AuthData? = null
)

data class AuthData(
    val token: String,
    val user: User
)

data class LoginRequest(
    @SerializedName("id_token") val idToken: String,
    @SerializedName("fcm_token") val fcmToken: String? = null,
    @SerializedName("device_type") val deviceType: String = "android",
    // PHASE 7: tenant binding for fresh accounts (backend: optional, validated).
    @SerializedName("clinic_slug") val clinicSlug: String? = null,
    // A1: tombol Google pun wajib membawa hasil verifikasi manusia.
    @SerializedName("turnstile_token") val turnstileToken: String? = null
)

data class EmailPasswordRequest(
    val email: String,
    val password: String,
    @SerializedName("fcm_token") val fcmToken: String? = null,
    @SerializedName("device_type") val deviceType: String = "android",
    // Tenant guard: backend 403s when the account belongs to another clinic.
    // Null = no pre-check (server binding still synced from the response).
    @SerializedName("clinic_slug") val clinicSlug: String? = null,
    // Audit A1: hanya dikirim setelah backend meminta (3x gagal).
    @SerializedName("captcha_id") val captchaId: String? = null,
    @SerializedName("captcha_answer") val captchaAnswer: String? = null,
    // Turnstile: token dari widget Cloudflare (diverifikasi ulang di server).
    @SerializedName("turnstile_token") val turnstileToken: String? = null
)

// ── Pendaftaran email via kode OTP ─────────────────────────────────────────
// Satu-satunya jalur daftar email: minta kode → verifikasi kode → akun dibuat.
// (Endpoint lama auth/register-direct sudah pensiun dan menjawab 410.)
data class RegisterOtpRequest(
    val name: String,
    val email: String,
    val password: String,
    val phone: String? = null,
    @SerializedName("clinic_slug") val clinicSlug: String? = null,
    // Audit A1: diisi bila memakai captcha mandiri; boleh kosong bila
    // klien memakai Turnstile.
    @SerializedName("captcha_id") val captchaId: String? = null,
    @SerializedName("captcha_answer") val captchaAnswer: String? = null,
    // Turnstile: dikirim bila provider aktif; server memverifikasi ke Cloudflare.
    @SerializedName("turnstile_token") val turnstileToken: String? = null
)

// ── Captcha mandiri (audit A1) ──────────────────────────────────────────────
data class CaptchaChallenge(
    @SerializedName("captcha_id") val captchaId: String,
    val prompt: String,
    @SerializedName("expires_in") val expiresIn: Int = 300
)

/**
 * Provider verifikasi manusia (audit A1).
 *
 * `provider` = "turnstile" → tampilkan widget Cloudflare.
 * `provider` = "native"    → tampilkan soal aritmetika dari server.
 */
data class CaptchaConfig(
    val provider: String = "native",
    @SerializedName("site_key") val siteKey: String? = null,
    @SerializedName("native_available") val nativeAvailable: Boolean = true,
    @SerializedName("native_fallback") val nativeFallback: Boolean = true
) {
    val isTurnstile: Boolean get() = provider == "turnstile" && !siteKey.isNullOrBlank()
}

data class CaptchaConfigResponse(
    val success: Boolean,
    val data: CaptchaConfig? = null
)

data class CaptchaResponse(
    val success: Boolean,
    val data: CaptchaChallenge? = null
)

data class VerifyRegisterOtpRequest(
    val email: String,
    val code: String,
    @SerializedName("fcm_token") val fcmToken: String? = null,
    @SerializedName("device_type") val deviceType: String = "android"
)

data class ResendOtpRequest(
    val email: String
)

/** Balasan request/resend OTP: `expires_in_minutes` untuk hitung mundur UI. */
data class OtpSentResponse(
    val success: Boolean,
    val message: String? = null,
    // Backend mengirim `mail_sent=false` bila kode dibuat tetapi email gagal
    // terkirim (mis. SMTP down). UI perlu memberi tahu user, bukan diam saja.
    @SerializedName("mail_sent") val mailSent: Boolean? = null,
    val data: OtpSentData? = null
)

/**
 * Verifikasi kode OTP yang tidak butuh parameter lain (hapus akun).
 * Ganti email memakai [EmailChangeVerifyOtpRequest] karena butuh alamat baru.
 */
data class VerifyOtpCodeRequest(
    val code: String
)

data class EmailChangeOtpRequest(
    val email: String
)

data class EmailChangeVerifyOtpRequest(
    val email: String,
    val code: String
)

data class OtpSentData(
    val email: String? = null,
    @SerializedName("expires_in_minutes") val expiresInMinutes: Int? = null
)

data class FirebaseRegisterRequest(
    @SerializedName("id_token") val idToken: String,
    val name: String,
    val phone: String? = null,
    @SerializedName("fcm_token") val fcmToken: String? = null,
    @SerializedName("device_type") val deviceType: String = "android",
    @SerializedName("clinic_slug") val clinicSlug: String? = null,
    // A1: pendaftaran Google wajib membawa hasil verifikasi manusia.
    @SerializedName("turnstile_token") val turnstileToken: String? = null
)

// ============= PET MODELS =============
data class Pet(
    val id: Int? = null,
    @SerializedName("user_id") val userId: Int? = null,
    val name: String? = null,
    val species: String? = null,
    val breed: String? = null,
    val gender: String? = null,
    @SerializedName("date_of_birth") val dateOfBirth: String? = null,
    val age: Int? = null,
    val weight: Double? = null,
    val photo: String? = null,
    @SerializedName("is_caregiver") val isCaregiver: Boolean = false,
    @SerializedName("caregiver_permission") val caregiverPermission: String? = null,
    @SerializedName("owner_name") val ownerName: String? = null,
    @SerializedName("created_at") val createdAt: String? = null,
    @SerializedName("updated_at") val updatedAt: String? = null
)

data class PetResponse(
    val success: Boolean,
    val message: String? = null,
    val data: Pet? = null
)

data class PetsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<Pet>? = null,
    // PHASE 7: backend paginates (per_page, default 50). Parsed, first page used.
    val pagination: Pagination? = null
)

data class PhotoUploadResponse(
    val success: Boolean,
    val message: String? = null,
    val data: PhotoUploadData? = null
)

data class PhotoUploadData(
    @SerializedName("photo_url") val photoUrl: String? = null
)

data class PetRequest(
    val name: String,
    val species: String,
    val breed: String? = null,
    val gender: String? = null,
    @SerializedName("date_of_birth") val dateOfBirth: String? = null,
    val age: Int? = null,
    val weight: Double? = null,
    val photo: String? = null,
    // Additif & kompatibel: field hilang dari JSON saat null (Gson default),
    // jadi payload lama tidak berubah. true = server menghapus photo yang
    // tersimpan setelah update (dihormati hanya bila tidak ada file baru).
    @SerializedName("remove_photo") val removePhoto: Boolean? = null
)

// ============= PET HEALTH TRACKING MODELS =============
data class Pagination(
    @SerializedName("current_page") val currentPage: Int? = null,
    @SerializedName("last_page") val lastPage: Int? = null,
    @SerializedName("per_page") val perPage: Int? = null,
    val total: Int? = null
)

data class WeightRecord(
    val id: Int? = null,
    @SerializedName("pet_id") val petId: Int? = null,
    val weight: Double? = null,
    @SerializedName("recorded_at") val recordedAt: String? = null,
    val notes: String? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

data class WeightChange(
    val absolute: Double? = null,
    val percentage: Double? = null,
    val trend: String? = null
)

data class WeightHistoryData(
    @SerializedName("pet_id") val petId: Int? = null,
    @SerializedName("pet_name") val petName: String? = null,
    @SerializedName("current_weight") val currentWeight: Double? = null,
    val records: List<WeightRecord>? = null,
    @SerializedName("weight_change") val weightChange: WeightChange? = null,
    val pagination: Pagination? = null
)

data class WeightHistoryResponse(
    val success: Boolean,
    val message: String? = null,
    val data: WeightHistoryData? = null
)

data class WeightRecordResponse(
    val success: Boolean,
    val message: String? = null,
    val data: WeightRecord? = null
)

data class WeightRecordRequest(
    val weight: Double,
    @SerializedName("recorded_at") val recordedAt: String? = null,
    val notes: String? = null
)

data class Vaccination(
    val id: Int? = null,
    @SerializedName("pet_id") val petId: Int? = null,
    @SerializedName("vaccine_name") val vaccineName: String? = null,
    @SerializedName("batch_number") val batchNumber: String? = null,
    @SerializedName("date_administered") val dateAdministered: String? = null,
    @SerializedName("next_due_date") val nextDueDate: String? = null,
    val veterinarian: String? = null,
    val notes: String? = null,
    @SerializedName("reminder_sent") val reminderSent: Boolean? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

data class VaccinationData(
    @SerializedName("pet_id") val petId: Int? = null,
    @SerializedName("pet_name") val petName: String? = null,
    val vaccinations: List<Vaccination>? = null,
    @SerializedName("upcoming_due") val upcomingDue: List<Vaccination>? = null,
    val pagination: Pagination? = null
)

data class VaccinationsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: VaccinationData? = null
)

data class VaccinationResponse(
    val success: Boolean,
    val message: String? = null,
    val data: Vaccination? = null
)

data class VaccinationRequest(
    @SerializedName("vaccine_name") val vaccineName: String,
    @SerializedName("batch_number") val batchNumber: String? = null,
    @SerializedName("date_administered") val dateAdministered: String,
    @SerializedName("next_due_date") val nextDueDate: String? = null,
    val veterinarian: String? = null,
    val notes: String? = null
)

// ============= SERVICE MODELS =============
data class Service(
    val id: Int? = null,
    val name: String? = null,
    val description: String? = null,
    val price: Double? = null,
    val category: String? = null,
    val duration: Int? = null,
    /** Klinik pemilik layanan. Dipakai memastikan layanan cocok dengan dokter. */
    @SerializedName("clinic_id") val clinicId: Int? = null,
    @SerializedName("is_active") val isActive: Boolean? = null,
    @SerializedName("created_at") val createdAt: String? = null,
    @SerializedName("updated_at") val updatedAt: String? = null
)

data class ServicesResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<Service>? = null
)

data class ServiceResponse(
    val success: Boolean,
    val message: String? = null,
    val data: Service? = null
)
// ============= DOCTOR MODELS =============
data class Doctor(
    val id: Int? = null,
    val name: String? = null,
    val specialization: String? = null,
    val photo: String? = null,
    @SerializedName("available_days") val availableDays: String? = null,
    @SerializedName("available_time") val availableTime: String? = null,
    @SerializedName("average_rating") val averageRating: Double? = null,
    @SerializedName("reviews_count") val reviewsCount: Int? = null,
    // PHASE 4: tanggal cuti/jam khusus terdekat (detail dokter saja). Dipakai
    // date rail untuk menandai hari libur tanpa request tambahan.
    @SerializedName("schedule_exceptions") val scheduleExceptions: List<DoctorScheduleException>? = null,
    /**
     * MULTI-CLINIC: klinik tempat dokter ini praktik. Backend mengirim objek
     * ringkas (`id`/`name`/`slug`/`address`/`primary_color`); null berarti
     * server belum menyertakannya — UI harus tetap jalan tanpa baris klinik.
     */
    val clinic: DoctorClinicRef? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

/** Klinik ringkas yang menempel pada dokter (bukan `ClinicCard` penuh). */
data class DoctorClinicRef(
    val id: Int? = null,
    val name: String? = null,
    val slug: String? = null,
    val address: String? = null,
    @SerializedName("primary_color") val primaryColor: String? = null,
    // Koordinat klinik: satu-satunya sumber untuk menghitung jarak user di
    // sisi klien (Haversine LocationHelper). Null = klinik belum diisi
    // koordinat → jarak tidak ditampilkan, bukan 0 km.
    val latitude: Double? = null,
    val longitude: Double? = null
)

data class DoctorScheduleException(
    val date: String? = null,
    @SerializedName("is_closed") val isClosed: Boolean = false,
    @SerializedName("start_time") val startTime: String? = null,
    @SerializedName("end_time") val endTime: String? = null,
    val reason: String? = null
)

data class DoctorsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<Doctor>? = null
    // NOTE: backend doctors list is limit-based, unpaginated by design.
)

data class DoctorResponse(
    val success: Boolean,
    val message: String? = null,
    val data: Doctor? = null
)

data class TimeSlot(
    val time: String,
    val available: Boolean
)

data class SlotsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<TimeSlot>? = null,
    // PHASE 4: metadata jadwal efektif (cuti / jam khusus). Nullable supaya
    // klien tetap jalan bila backend lama belum mengirimnya.
    val meta: SlotMeta? = null
)

/**
 * Jadwal efektif satu tanggal dari backend.
 *
 * `isClosed` = dokter cuti sehari penuh; `hasException` + `startTime`/
 * `endTime` = jam praktik khusus tanggal itu. `reason` hanya untuk tampilan.
 */
data class SlotMeta(
    @SerializedName("doctor_id") val doctorId: Int? = null,
    val date: String? = null,
    @SerializedName("is_working_day") val isWorkingDay: Boolean = false,
    @SerializedName("is_closed") val isClosed: Boolean = false,
    @SerializedName("has_exception") val hasException: Boolean = false,
    @SerializedName("start_time") val startTime: String? = null,
    @SerializedName("end_time") val endTime: String? = null,
    val reason: String? = null,
    // Jam operasional klinik pada tanggal tersebut. Null = klinik belum
    // mengisi jam, sehingga jadwal mengikuti dokter saja.
    @SerializedName("clinic_id") val clinicId: Int? = null,
    @SerializedName("clinic_name") val clinicName: String? = null,
    @SerializedName("clinic_opening_time") val clinicOpeningTime: String? = null,
    @SerializedName("clinic_closing_time") val clinicClosingTime: String? = null,
    @SerializedName("clinic_operating_days") val clinicOperatingDays: List<String>? = null,
    @SerializedName("clinic_is_open") val clinicIsOpen: Boolean? = null,
    @SerializedName("clinic_closed") val clinicClosed: Boolean = false,
    @SerializedName("outside_clinic_hours") val outsideClinicHours: Boolean = false
)

/** Slot + jadwal efektif tanggal tersebut; dikembalikan bersama oleh repository. */
data class DoctorSlots(
    val slots: List<TimeSlot>,
    val meta: SlotMeta? = null
)

data class DoctorReviewUser(
    val id: Int? = null,
    val name: String? = null
)

data class DoctorReview(
    val id: Int? = null,
    @SerializedName("doctor_id") val doctorId: Int? = null,
    @SerializedName("user_id") val userId: Int? = null,
    @SerializedName("booking_id") val bookingId: Int? = null,
    val rating: Int? = null,
    val review: String? = null,
    val user: DoctorReviewUser? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

data class DoctorReviewsData(
    val reviews: List<DoctorReview>? = null,
    @SerializedName("average_rating") val averageRating: Double? = null,
    @SerializedName("total_reviews") val totalReviews: Int? = null
)

data class DoctorReviewsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: DoctorReviewsData? = null,
    // PHASE 7: backend paginates server-side (page 1 served, no page param sent).
    val pagination: Pagination? = null
)

data class DoctorReviewRequest(
    @SerializedName("booking_id") val bookingId: Int,
    val rating: Int,
    val review: String? = null
)

data class DoctorReviewResponse(
    val success: Boolean,
    val message: String? = null,
    val data: DoctorReview? = null
)

// ============= BOOKING MODELS =============
data class Booking(
    val id: Int? = null,
    @SerializedName("user_id") val userId: Int? = null,
    @SerializedName("pet_id") val petId: Int? = null,
    @SerializedName("doctor_id") val doctorId: Int? = null,
    @SerializedName("service_id") val serviceId: Int? = null,
    @SerializedName("booking_date") val bookingDate: String? = null,
    @SerializedName("booking_time") val bookingTime: String? = null,
    val status: String? = null,
    val notes: String? = null,
    @SerializedName("payment_method_id") val paymentMethodId: Int? = null,
    // PHASE 7: backend has no payment_method_id column; it stores the
    // selected method's NAME here. Read this, not paymentMethodId.
    @SerializedName("payment_method") val paymentMethod: String? = null,
    @SerializedName("payment_type") val paymentType: String? = null,
    @SerializedName("payment_status") val paymentStatus: String? = null,
    @SerializedName("total_amount") val totalAmount: Double? = null,
    @SerializedName("dp_amount") val dpAmount: Double? = null,
    @SerializedName("paid_amount") val paidAmount: Double? = null,
    @SerializedName("remaining_amount") val remainingAmount: Double? = null,
    @SerializedName("is_caregiver_booking") val isCaregiverBooking: Boolean = false,
    @SerializedName("caregiver_permission") val caregiverPermission: String? = null,
    @SerializedName("owner_name") val ownerName: String? = null,
    @SerializedName("cancellation_reason") val cancellationReason: String? = null,
    /** Nominal yang sudah benar-benar dikembalikan (0 bila belum ada). */
    @SerializedName("refunded_amount") val refundedAmount: Double? = null,
    /** Sisa uang yang masih harus dikembalikan ke pemilik. */
    @SerializedName("refund_pending_amount") val refundPendingAmount: Double? = null,
    /**
     * Bukti transfer yang diunggah kasir. Hanya diisi pada detail booking
     * milik pemilik; pengasuh selalu menerima daftar kosong.
     */
    @SerializedName("refund_proofs") val refundProofs: List<RefundProof> = emptyList(),
    @SerializedName("confirmed_at") val confirmedAt: String? = null,
    @SerializedName("completed_at") val completedAt: String? = null,
    // Antrian harian klinik. Null = belum check-in; nomor hanya ada setelah
    // pasien datang dan klinik (atau pasien sendiri) melakukan check-in.
    @SerializedName("queue_number") val queueNumber: Int? = null,
    @SerializedName("queue_date") val queueDate: String? = null,
    @SerializedName("queue_status") val queueStatus: String? = null,
    @SerializedName("queue_label") val queueLabel: String? = null,
    /** Jumlah antrian di depan; null bila sudah dilayani/selesai. */
    @SerializedName("queue_position") val queuePosition: Int? = null,
    @SerializedName("checked_in_at") val checkedInAt: String? = null,
    /**
     * MULTI-CLINIC: klinik milik BOOKING ini. Struk & detail booking wajib
     * memakai nilai ini, bukan klinik terakhir yang dipakai di aplikasi.
     */
    val clinic: ClinicRef? = null,
    @SerializedName("clinic_id") val clinicId: Int? = null,
    val pet: Pet? = null,
    val doctor: Doctor? = null,
    val service: Service? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

/** Satu baris bukti pengembalian dana (transfer bank / e-wallet / tunai). */
data class RefundProof(
    val id: Int? = null,
    val amount: Double? = null,
    val method: String? = null,
    @SerializedName("method_label") val methodLabel: String? = null,
    val reference: String? = null,
    val reason: String? = null,
    @SerializedName("proof_url") val proofUrl: String? = null,
    /** "image" atau "pdf"; menentukan cara membuka dokumen. */
    @SerializedName("proof_type") val proofType: String? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

data class BookingResponse(
    val success: Boolean,
    val message: String? = null,
    val data: Booking? = null
)

data class BookingsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<Booking>? = null,
    // PHASE 7: backend paginates (20 fixed). Parsed, first page used.
    val pagination: Pagination? = null
)

data class BookingRequest(
    @SerializedName("pet_id") val petId: Int,
    @SerializedName("doctor_id") val doctorId: Int,
    @SerializedName("service_id") val serviceId: Int,
    @SerializedName("booking_date") val bookingDate: String,
    @SerializedName("booking_time") val bookingTime: String,
    val notes: String? = null,
    @SerializedName("payment_method_id") val paymentMethodId: Int? = null,
    @SerializedName("payment_type") val paymentType: String? = null,
    @SerializedName("total_amount") val totalAmount: Double? = null,
    @SerializedName("dp_amount") val dpAmount: Double? = null,
    /**
     * MULTI-CLINIC (2026-11-09): klinik tujuan booking yang DIPILIH user,
     * bukan klinik favorit di preferensi. Backend mencocokkannya dengan
     * klinik dokter dan layanan; tanpa ini header `X-Clinic-Slug` yang
     * tersimpan bisa menolak booking ke klinik lain.
     */
    @SerializedName("clinic_slug") val clinicSlug: String? = null,
    /**
     * Kontrol lanjutan: tautkan booking baru ke rekam medis sebelumnya.
     * Backend memvalidasi bahwa rekam medis itu milik pet & klinik yang sama.
     */
    @SerializedName("medical_record_id") val medicalRecordId: Int? = null
)

data class RescheduleRequest(
    @SerializedName("booking_date") val bookingDate: String,
    @SerializedName("booking_time") val bookingTime: String
)

// ============= MEDICAL RECORD MODELS =============
data class MedicalRecord(
    val id: Int? = null,
    @SerializedName("booking_id") val bookingId: Int? = null,
    @SerializedName("pet_id") val petId: Int? = null,
    @SerializedName("doctor_id") val doctorId: Int? = null,
    val diagnosis: String? = null,
    // SOAP — nullable karena rekam medis lama hanya punya diagnosis/treatment.
    // Null juga berarti "tersembunyi" selama record masih terkunci pembayaran.
    val subjective: String? = null,
    val objective: String? = null,
    val assessment: String? = null,
    val plan: String? = null,
    val attachments: List<MedicalRecordAttachment>? = null,
    val treatment: String? = null,
    val medicine: String? = null,
    val notes: String? = null,
    @SerializedName("next_visit_date") val nextVisitDate: String? = null,
    val cost: Double? = null,
    @SerializedName("treatment_cost") val treatmentCost: Double? = null,
    @SerializedName("medicine_cost") val medicineCost: Double? = null,
    val prescription: List<PrescriptionItem> = emptyList(),
    @SerializedName("total_medical_cost") val totalMedicalCost: Double? = null,
    @SerializedName("extra_payment_amount") val extraPaymentAmount: Double? = null,
    @SerializedName("extra_payment_paid_amount") val extraPaymentPaidAmount: Double? = null,
    @SerializedName("extra_payment_status") val extraPaymentStatus: String? = null,
    @SerializedName("extra_payment_order_id") val extraPaymentOrderId: String? = null,
    @SerializedName("extra_payment_date") val extraPaymentDate: String? = null,
    @SerializedName("can_view_full_record") val canViewFullRecord: Boolean? = null,
    /**
     * Klinik tempat rekam medis ini dibuat (dari booking-nya, bukan klinik
     * yang terakhir dipakai). Null untuk data lama → UI menampilkan cadangan
     * netral, bukan nama klinik lain.
     */
    val clinic: ClinicRef? = null,
    val booking: Booking? = null,
    val pet: Pet? = null,
    val doctor: Doctor? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

/**
 * Lampiran rekam medis (rontgen / hasil lab / foto kondisi).
 *
 * `url` sudah null di server bila berkas hilang, jadi UI tidak perlu menebak.
 */
data class PrescriptionItem(
    val id: Int? = null,
    @SerializedName("medicine_name") val medicineName: String? = null,
    val dose: String? = null,
    val route: String? = null,
    val frequency: String? = null,
    @SerializedName("duration_days") val durationDays: Int? = null,
    val instruction: String? = null,
    val quantity: Double? = null,
    val unit: String? = null,
    val price: Double? = null
)

data class MedicalRecordAttachment(
    val id: Int? = null,
    val url: String? = null,
    val caption: String? = null,
    @SerializedName("original_name") val originalName: String? = null,
    @SerializedName("mime_type") val mimeType: String? = null,
    @SerializedName("is_image") val isImage: Boolean = false
) {
    /** Label yang jujur: keterangan dulu, baru nama berkas. */
    val label: String
        get() = caption?.takeIf { it.isNotBlank() }
            ?: originalName?.takeIf { it.isNotBlank() }
            ?: "Lampiran"
}

data class MedicalRecordsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<MedicalRecord>? = null,
    // PHASE 7: backend paginates (20 fixed). Parsed, first page used.
    val pagination: Pagination? = null
)

data class MedicalRecordResponse(
    val success: Boolean,
    val message: String? = null,
    val data: MedicalRecord? = null
)

data class MedicalRecordPaymentStatusResponse(
    val success: Boolean,
    val message: String? = null,
    val data: MedicalRecordPaymentStatus? = null
)

data class MedicalRecordPaymentStatus(
    val id: Int,
    @SerializedName("extra_payment_status") val extraPaymentStatus: String? = null,
    @SerializedName("extra_payment_amount") val extraPaymentAmount: Double? = null,
    @SerializedName("extra_payment_paid_amount") val extraPaymentPaidAmount: Double? = null,
    @SerializedName("extra_payment_order_id") val extraPaymentOrderId: String? = null,
    @SerializedName("extra_payment_date") val extraPaymentDate: String? = null,
    @SerializedName("can_view_full_record") val canViewFullRecord: Boolean? = null
)

// ============= OWNER PORTAL: AMENDMENT, EXPORT, PDP =============
/**
 * Ringkasan amendment versi pemilik. Server hanya mengirim field whitelist,
 * tetapi model tetap sempit agar data internal tidak pernah bisa dipetakan.
 */
data class MedicalRecordAmendmentSummary(
    val id: Int? = null,
    val type: String? = null,
    val status: String? = null,
    @SerializedName("requested_at") val requestedAt: String? = null,
    @SerializedName("reviewed_at") val reviewedAt: String? = null,
    @SerializedName("applied_at") val appliedAt: String? = null,
    @SerializedName("applied_version_no") val appliedVersionNo: Int? = null
) {
    val statusLabel: String
        get() = when (status) {
            "requested" -> "Menunggu tinjauan"
            "approved" -> "Disetujui"
            "applied" -> "Sudah diterapkan"
            "rejected" -> "Ditolak"
            "cancelled" -> "Dibatalkan"
            else -> status ?: "-"
        }
}

data class MedicalRecordAmendmentsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<MedicalRecordAmendmentSummary>? = null
)

data class MedicalRecordExportTicket(
    @SerializedName("export_id") val exportId: Int? = null,
    val format: String? = null,
    val purpose: String? = null,
    @SerializedName("expires_at") val expiresAt: String? = null,
    @SerializedName("download_url") val downloadUrl: String? = null,
    val token: String? = null
)

data class MedicalRecordExportResponse(
    val success: Boolean,
    val message: String? = null,
    val data: MedicalRecordExportTicket? = null
)

data class PrivacyRequest(
    val id: Int? = null,
    @SerializedName("request_type") val requestType: String? = null,
    val status: String? = null,
    val description: String? = null,
    @SerializedName("requested_at") val requestedAt: String? = null,
    @SerializedName("due_at") val dueAt: String? = null,
    @SerializedName("verified_at") val verifiedAt: String? = null,
    @SerializedName("completed_at") val completedAt: String? = null,
    @SerializedName("rejection_reason") val rejectionReason: String? = null,
    @SerializedName("response_available") val responseAvailable: Boolean = false,
    @SerializedName("response_file_name") val responseFileName: String? = null,
    @SerializedName("response_file_size") val responseFileSize: Int? = null,
    @SerializedName("response_download_count") val responseDownloadCount: Int = 0,
    @SerializedName("is_overdue") val isOverdue: Boolean = false,
    @SerializedName("created_at") val createdAt: String? = null
) {
    val typeLabel: String
        get() = when (requestType) {
            "access" -> "Salinan data"
            "correction" -> "Koreksi data"
            "erasure" -> "Penghapusan data"
            "restriction" -> "Pembatasan pemrosesan"
            "portability" -> "Portabilitas data"
            "objection" -> "Keberatan"
            else -> requestType ?: "-"
        }

    val statusLabel: String
        get() = when (status) {
            "received" -> "Diterima"
            "verified" -> "Diverifikasi"
            "in_progress" -> "Diproses"
            "completed" -> "Selesai"
            "rejected" -> "Ditolak"
            else -> status ?: "-"
        }
}

data class PrivacyRequestsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<PrivacyRequest>? = null,
    val pagination: Pagination? = null
)

data class PrivacyRequestResponse(
    val success: Boolean,
    val message: String? = null,
    val data: PrivacyRequest? = null
)

data class PrivacyRequestCreateRequest(
    @SerializedName("request_type") val requestType: String,
    val description: String,
    @SerializedName("clinic_id") val clinicId: Int? = null
)

// ============= DEVICE TOKEN MODELS =============
data class DeviceTokenRequest(
    val token: String,
    @SerializedName("device_type") val deviceType: String = "android"
)

data class DeviceTokenResponse(
    val success: Boolean,
    val message: String? = null
)

// ============= CAREGIVER MODELS =============
data class CaregiverPerson(
    val id: Int? = null,
    val name: String? = null,
    val email: String? = null
)

data class CaregiverPetRef(
    val id: Int? = null,
    val name: String? = null,
    val species: String? = null,
    val breed: String? = null,
    @SerializedName("photo_url") val photoUrl: String? = null
)

data class PetCaregiverLink(
    val id: Int? = null,
    val permission: String? = null,
    @SerializedName("permission_label") val permissionLabel: String? = null,
    val status: String? = null,
    @SerializedName("status_label") val statusLabel: String? = null,
    @SerializedName("accepted_at") val acceptedAt: String? = null,
    @SerializedName("revoked_at") val revokedAt: String? = null,
    @SerializedName("expires_at") val expiresAt: String? = null,
    val user: CaregiverPerson? = null,
    val pet: CaregiverPetRef? = null,
    val owner: CaregiverPerson? = null,
    @SerializedName("invited_by") val invitedBy: CaregiverPerson? = null
)

data class PetCaregiverListData(
    val pet: CaregiverPetRef? = null,
    @SerializedName("max_caregivers") val maxCaregivers: Int = 5,
    val caregivers: List<PetCaregiverLink> = emptyList()
)

data class PetCaregiverListResponse(
    val success: Boolean,
    val message: String? = null,
    val data: PetCaregiverListData? = null
)

data class CaregiverInvitationsData(
    val invitations: List<PetCaregiverLink> = emptyList(),
    val active: List<PetCaregiverLink> = emptyList()
)

data class CaregiverInvitationsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: CaregiverInvitationsData? = null
)

data class CaregiverActionResponse(
    val success: Boolean,
    val message: String? = null,
    val data: PetCaregiverLink? = null
)

data class CaregiverInviteRequest(
    val email: String,
    val permission: String
)

data class CaregiverPermissionRequest(
    val permission: String
)

data class CareSummaryMedication(
    val id: Int? = null,
    @SerializedName("medicine_name") val medicineName: String? = null,
    val dose: String? = null,
    val frequency: String? = null,
    @SerializedName("duration_days") val durationDays: Int? = null,
    val instruction: String? = null,
    val quantity: Double? = null,
    val unit: String? = null
)

data class CareSummaryClinic(
    val id: Int? = null,
    val name: String? = null,
    val phone: String? = null
)

data class CareSummaryData(
    val pet: CaregiverPetRef? = null,
    val permission: String? = null,
    @SerializedName("record_id") val recordId: Int? = null,
    @SerializedName("finalized_at") val finalizedAt: String? = null,
    @SerializedName("next_visit_date") val nextVisitDate: String? = null,
    @SerializedName("next_visit_time") val nextVisitTime: String? = null,
    @SerializedName("doctor_name") val doctorName: String? = null,
    val clinic: CareSummaryClinic? = null,
    val prescriptions: List<CareSummaryMedication> = emptyList()
)

data class CareSummaryResponse(
    val success: Boolean,
    val message: String? = null,
    val data: CareSummaryData? = null
)

// ============= NOTIFICATION MODELS =============
data class AppNotification(
    val id: String,
    val title: String,
    val body: String,
    val type: String,           // "booking_status" | "booking_reminder" | "vaccination_reminder" | "general"
    @SerializedName("pet_name") val petName: String? = null,
    val status: String? = null,
    val date: String? = null,
    @SerializedName("booking_id") val bookingId: Int? = null,
    @SerializedName("medical_record_id") val medicalRecordId: Int? = null,
    @SerializedName("service_request_id") val serviceRequestId: Int? = null,
    @SerializedName("pet_shop_order_id") val petShopOrderId: Int? = null,
    @SerializedName("caregiver_id") val caregiverId: Int? = null,
    @SerializedName("pet_id") val petId: Int? = null,
    @SerializedName("doctor_id") val doctorId: Int? = null,
    @SerializedName("conversation_id") val conversationId: Int? = null,
    val timestamp: Long,        // epoch-ms
    @SerializedName("is_read") val isRead: Boolean = false
)

data class NotificationsData(
    val notifications: List<AppNotification> = emptyList(),
    @SerializedName("unread_count") val unreadCount: Int = 0
)

data class NotificationsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: NotificationsData? = null
)

data class DashboardPetsSummary(
    val total: Int = 0,
    val active: Int = 0
)

data class DashboardBookingsSummary(
    val upcoming: List<Booking> = emptyList(),
    val pending: Int = 0,
    val confirmed: Int = 0
)

data class DashboardPaymentsSummary(
    @SerializedName("attention_count") val attentionCount: Int = 0,
    @SerializedName("outstanding_amount") val outstandingAmount: Double = 0.0
)

data class DashboardMedicalSummary(
    @SerializedName("total_visits") val totalVisits: Int = 0,
    @SerializedName("total_spent") val totalSpent: Double = 0.0,
    @SerializedName("recent_visits") val recentVisits: List<MedicalRecord> = emptyList(),
    @SerializedName("follow_up_due") val followUpDue: Int = 0
)

data class DashboardVaccinationAlerts(
    @SerializedName("due_soon") val dueSoon: List<Vaccination> = emptyList(),
    val overdue: List<Vaccination> = emptyList()
)

data class DashboardData(
    val pets: DashboardPetsSummary = DashboardPetsSummary(),
    val bookings: DashboardBookingsSummary = DashboardBookingsSummary(),
    val payments: DashboardPaymentsSummary = DashboardPaymentsSummary(),
    val medical: DashboardMedicalSummary = DashboardMedicalSummary(),
    @SerializedName("vaccination_alerts") val vaccinationAlerts: DashboardVaccinationAlerts = DashboardVaccinationAlerts(),
    val summary: String = ""
)

// ============= API RESPONSE WRAPPER =============
data class ApiResponse<T>(
    val success: Boolean,
    val message: String? = null,
    val data: T? = null
)

data class MessageResponse(
    val success: Boolean,
    val message: String? = null
)

// ============= PAYMENT METHOD MODELS =============
data class PaymentMethod(
    val id: Int? = null,
    val name: String? = null,
    val type: String? = null,
    val description: String? = null,
    val icon: String? = null,
    @SerializedName("is_active") val isActive: Boolean? = null
)

data class PaymentMethodsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<PaymentMethod>? = null
)

// ============= FORGOT PASSWORD MODELS =============
data class ForgotPasswordRequest(
    val email: String,
    @SerializedName("turnstile_token") val turnstileToken: String? = null
)

data class VerifyResetCodeRequest(
    val email: String,
    val code: String
)

data class ResetPasswordRequest(
    val email: String,
    val code: String,
    val password: String,
    @SerializedName("password_confirmation") val passwordConfirmation: String
)

// ============= SERVICE REQUEST MODELS =============
/**
 * Penawaran dari klinik untuk layanan yang belum ada di katalog.
 *
 * `priceType` membedakan harga final dan estimasi — UI wajib menampilkan
 * perbedaannya agar pemilik tidak mengira estimasi sebagai tagihan pasti.
 */
data class ServiceRequestOffer(
    @SerializedName("service_id") val serviceId: Int? = null,
    @SerializedName("service_name") val serviceName: String? = null,
    val description: String? = null,
    val price: Double? = null,
    @SerializedName("price_type") val priceType: String? = null,
    @SerializedName("duration_minutes") val durationMinutes: Int? = null,
    @SerializedName("doctor_id") val doctorId: Int? = null,
    @SerializedName("doctor_name") val doctorName: String? = null,
    @SerializedName("schedule_date") val scheduleDate: String? = null,
    @SerializedName("schedule_time") val scheduleTime: String? = null,
    val notes: String? = null,
    @SerializedName("valid_until") val validUntil: String? = null,
    @SerializedName("is_expired") val isExpired: Boolean = false
)

data class ServiceRequestClinicRef(
    val id: Int? = null,
    val name: String? = null,
    val slug: String? = null
)

data class ServiceRequestBookingSummary(
    val id: Int? = null,
    val status: String? = null,
    @SerializedName("payment_status") val paymentStatus: String? = null,
    @SerializedName("booking_date") val bookingDate: String? = null,
    @SerializedName("booking_time") val bookingTime: String? = null,
    @SerializedName("total_amount") val totalAmount: Double? = null
)

/**
 * Pengajuan layanan (kontrol / layanan belum tersedia). Bukan booking:
 * booking baru lahir setelah penawaran disetujui.
 */
data class ServiceRequest(
    val id: Int? = null,
    val code: String? = null,
    val status: String? = null,
    @SerializedName("status_label") val statusLabel: String? = null,
    @SerializedName("need_type") val needType: String? = null,
    @SerializedName("need_type_label") val needTypeLabel: String? = null,
    val complaint: String? = null,
    @SerializedName("preferred_date") val preferredDate: String? = null,
    @SerializedName("preferred_time") val preferredTime: String? = null,
    @SerializedName("created_at") val createdAt: String? = null,
    val clinic: ServiceRequestClinicRef? = null,
    val pet: Pet? = null,
    val doctor: Doctor? = null,
    @SerializedName("medical_record_id") val medicalRecordId: Int? = null,
    @SerializedName("booking_id") val bookingId: Int? = null,
    val attachments: List<ServiceRequestAttachment> = emptyList(),
    val offer: ServiceRequestOffer? = null,
    @SerializedName("can_respond") val canRespond: Boolean = false,
    @SerializedName("can_cancel") val canCancel: Boolean = false,
    @SerializedName("doctor_recommendation") val doctorRecommendation: String? = null,
    @SerializedName("doctor_notes") val doctorNotes: String? = null,
    @SerializedName("admin_notes") val adminNotes: String? = null,
    @SerializedName("needs_follow_up") val needsFollowUp: Boolean? = null,
    @SerializedName("owner_response_note") val ownerResponseNote: String? = null,
    val booking: ServiceRequestBookingSummary? = null
)

data class ServiceRequestAttachment(
    val id: Int? = null,
    val name: String? = null,
    @SerializedName("mime_type") val mimeType: String? = null,
    @SerializedName("size_bytes") val sizeBytes: Long? = null,
    val url: String? = null
)

data class ServiceRequestAttachmentResponse(
    val success: Boolean,
    val message: String? = null,
    val data: ServiceRequestAttachment? = null
)

data class ServiceRequestsResponse(
    val success: Boolean,
    val message: String? = null,
    val data: List<ServiceRequest>? = null,
    val pagination: Pagination? = null
)

data class ServiceRequestResponse(
    val success: Boolean,
    val message: String? = null,
    val data: ServiceRequest? = null,
    val booking: Booking? = null
)

data class ServiceRequestCreateRequest(
    @SerializedName("clinic_id") val clinicId: Int,
    @SerializedName("pet_id") val petId: Int,
    @SerializedName("need_type") val needType: String,
    val complaint: String,
    @SerializedName("preferred_date") val preferredDate: String? = null,
    @SerializedName("preferred_time") val preferredTime: String? = null,
    @SerializedName("medical_record_id") val medicalRecordId: Int? = null,
    @SerializedName("doctor_id") val doctorId: Int? = null
)

// ── Hasil laboratorium (pemilik) ─────────────────────────────────────────
// Hanya hasil yang sudah diverifikasi dokter yang dikirim server. Model ini
// sengaja tidak membawa harga, diagnosis, atau data internal laboratorium.

data class LabResultItem(
    val id: Int? = null,
    @SerializedName("test_name") val testName: String? = null,
    val parameter: String? = null,
    val value: String? = null,
    val unit: String? = null,
    @SerializedName("reference_range") val referenceRange: String? = null,
    val flag: String? = null,
    val status: String? = null,
    @SerializedName("resulted_at") val resultedAt: String? = null,
    @SerializedName("verified_at") val verifiedAt: String? = null,
    val notes: String? = null
)

data class LabResultPetRef(
    val id: Int? = null,
    val name: String? = null,
    val species: String? = null
)

data class LabResultClinicRef(
    val id: Int? = null,
    val name: String? = null
)

data class LabResultOrder(
    @SerializedName("order_id") val orderId: Int? = null,
    @SerializedName("record_id") val recordId: Int? = null,
    @SerializedName("record_number") val recordNumber: String? = null,
    @SerializedName("visit_date") val visitDate: String? = null,
    val pet: LabResultPetRef? = null,
    val clinic: LabResultClinicRef? = null,
    @SerializedName("doctor_name") val doctorName: String? = null,
    @SerializedName("ordered_at") val orderedAt: String? = null,
    @SerializedName("verified_at") val verifiedAt: String? = null,
    val priority: String? = null,
    @SerializedName("has_abnormal") val hasAbnormal: Boolean = false,
    val items: List<LabResultItem> = emptyList()
)

data class LabResultsResponse(
    val success: Boolean,
    val data: List<LabResultOrder>? = null
)
