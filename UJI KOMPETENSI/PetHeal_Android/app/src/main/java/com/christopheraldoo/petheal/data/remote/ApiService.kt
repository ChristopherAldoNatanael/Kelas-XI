package com.christopheraldoo.petheal.data.remote

import com.christopheraldoo.petheal.data.model.*
import com.christopheraldoo.petheal.data.model.SnapTokenRequest
import com.christopheraldoo.petheal.data.model.SnapTokenResponse
import com.christopheraldoo.petheal.data.model.TransactionStatusResponse
import okhttp3.MultipartBody
import okhttp3.ResponseBody
import retrofit2.Response
import retrofit2.http.*

/**
 * ✅ OPTIMIZED: All endpoints now use NetworkInterceptor for auth.
 * Removed redundant @Header("Authorization") parameters.
 * This prevents token overwrite conflicts and simplifies repository code.
 */
interface ApiService {

    // ============= AUTH =============
    @POST("auth/login")
    suspend fun login(@Body request: EmailPasswordRequest): Response<AuthResponse>

    // Soal captcha (audit A1). Dimuat lebih awal agar pengguna tidak menunggu
    // saat menekan tombol kirim.
    @GET("auth/captcha")
    suspend fun captcha(): Response<CaptchaResponse>

    // Provider verifikasi: Turnstile (Cloudflare) atau captcha mandiri.
    @GET("auth/captcha/config")
    suspend fun captchaConfig(): Response<CaptchaConfigResponse>

    // Pendaftaran email = minta kode OTP → verifikasi kode (akun dibuat di
    // langkah verifikasi). Endpoint lama auth/register-direct menjawab 410.
    @POST("auth/register/request-otp")
    suspend fun requestRegisterOtp(@Body request: RegisterOtpRequest): Response<OtpSentResponse>

    @POST("auth/register/verify-otp")
    suspend fun verifyRegisterOtp(@Body request: VerifyRegisterOtpRequest): Response<AuthResponse>

    @POST("auth/register/resend-otp")
    suspend fun resendRegisterOtp(@Body request: ResendOtpRequest): Response<OtpSentResponse>

    @POST("auth/firebase-login")
    suspend fun firebaseLogin(@Body request: LoginRequest): Response<AuthResponse>

    @POST("auth/register")
    suspend fun firebaseRegister(@Body request: FirebaseRegisterRequest): Response<AuthResponse>

    @POST("auth/logout")
    suspend fun logout(): Response<MessageResponse>

    // PHASE 7: declared (backend DELETE /api/auth/account exists); used for
    // account removal flows incl. integration-probe cleanup.
    @DELETE("auth/account")
    suspend fun deleteAccount(): Response<MessageResponse>

    // ============= PERANGKAT & KEAMANAN AKUN =============
    // Lihat docs/SECURITY_DEVICES.md di backend. Semua data milik akun yang
    // sedang login; tidak ada parameter user_id dari klien.
    @GET("auth/devices")
    suspend fun getDevices(): Response<DevicesResponse>

    @PATCH("auth/devices/{id}")
    suspend fun renameDevice(
        @Path("id") id: Int,
        @Body request: RenameDeviceRequest
    ): Response<DeviceResponse>

    @DELETE("auth/devices/{id}")
    suspend fun revokeDevice(@Path("id") id: Int): Response<MessageResponse>

    // Mengeluarkan semua sesi LAIN; perangkat yang sedang dipakai tetap masuk.
    @DELETE("auth/sessions")
    suspend fun revokeOtherSessions(): Response<MessageResponse>

    @GET("auth/security-events")
    suspend fun getSecurityEvents(
        @Query("per_page") perPage: Int = 20,
        @Query("severity") severity: String? = null
    ): Response<SecurityEventsResponse>

    @POST("auth/security-events/read")
    suspend fun markSecurityEventsRead(): Response<MarkReadResponse>

    // Rekening pengembalian dana — validasi lokal di server, tanpa API bank.
    @GET("banks")
    suspend fun getBanks(@Query("search") search: String? = null): Response<BanksResponse>

    @POST("auth/refund-accounts/validate")
    suspend fun validateRefundAccount(@Body body: ValidateRefundAccountRequest): Response<ValidateRefundAccountResponse>

    @GET("auth/refund-accounts")
    suspend fun getRefundAccounts(): Response<RefundAccountsResponse>

    @POST("auth/refund-accounts")
    suspend fun createRefundAccount(@Body body: SaveRefundAccountRequest): Response<RefundAccountResponse>

    @PUT("auth/refund-accounts/{id}")
    suspend fun updateRefundAccount(
        @Path("id") id: Long,
        @Body body: SaveRefundAccountRequest
    ): Response<RefundAccountResponse>

    @DELETE("auth/refund-accounts/{id}")
    suspend fun deleteRefundAccount(@Path("id") id: Long): Response<MessageResponse>

    @POST("auth/refund-accounts/{id}/primary")
    suspend fun setPrimaryRefundAccount(@Path("id") id: Long): Response<RefundAccountResponse>

    // Verifikasi email sebelum hapus akun / ganti email. Kode dikirim ke email
    // akun (hapus) atau ke alamat baru (ganti email); akun hanya berubah
    // setelah kode diverifikasi.
    @POST("auth/account/delete/request-otp")
    suspend fun requestDeleteAccountOtp(): Response<OtpSentResponse>

    @POST("auth/account/delete/verify-otp")
    suspend fun verifyDeleteAccountOtp(@Body request: VerifyOtpCodeRequest): Response<OtpSentResponse>

    @POST("auth/email/change/request-otp")
    suspend fun requestEmailChangeOtp(@Body request: EmailChangeOtpRequest): Response<OtpSentResponse>

    @POST("auth/email/change/verify-otp")
    suspend fun verifyEmailChangeOtp(@Body request: EmailChangeVerifyOtpRequest): Response<ApiResponse<User>>

    @GET("auth/profile")
    suspend fun getProfile(): Response<ApiResponse<User>>

    @PUT("auth/profile")
    suspend fun updateProfile(@Body params: Map<String, String>): Response<ApiResponse<User>>

    @Multipart
    @POST("auth/profile/photo")
    suspend fun uploadProfilePhoto(@Part photo: MultipartBody.Part): Response<ApiResponse<User>>

    // ============= FORGOT PASSWORD =============
    @POST("auth/forgot-password")
    suspend fun forgotPassword(@Body request: ForgotPasswordRequest): Response<MessageResponse>

    @POST("auth/verify-reset-code")
    suspend fun verifyResetCode(@Body request: VerifyResetCodeRequest): Response<MessageResponse>

    @POST("auth/reset-password")
    suspend fun resetPassword(@Body request: ResetPasswordRequest): Response<MessageResponse>

    @GET("dashboard")
    suspend fun getDashboard(): Response<ApiResponse<DashboardData>>

    // ============= PETS =============
    @GET("pets")
    suspend fun getPets(): Response<PetsResponse>

    @GET("pets/{id}")
    suspend fun getPet(@Path("id") id: Int): Response<PetResponse>

    @POST("pets")
    suspend fun createPet(@Body pet: PetRequest): Response<PetResponse>

    @Multipart
    @POST("pets/with-photo")
    suspend fun createPetWithPhoto(
        @Part("name") name: okhttp3.RequestBody,
        @Part("species") species: okhttp3.RequestBody,
        @Part("breed") breed: okhttp3.RequestBody?,
        @Part("gender") gender: okhttp3.RequestBody?,
        @Part("date_of_birth") dateOfBirth: okhttp3.RequestBody?,
        @Part("age") age: okhttp3.RequestBody?,
        @Part("weight") weight: okhttp3.RequestBody?,
        @Part photo: MultipartBody.Part
    ): Response<PetResponse>

    @PUT("pets/{id}")
    suspend fun updatePet(@Path("id") id: Int, @Body pet: PetRequest): Response<PetResponse>

    @Multipart
    @POST("pets/{id}/photo")
    suspend fun uploadPetPhoto(@Path("id") id: Int, @Part photo: MultipartBody.Part): Response<PhotoUploadResponse>

    @DELETE("pets/{id}")
    suspend fun deletePet(@Path("id") id: Int): Response<MessageResponse>

    // ============= PET HEALTH TRACKING =============
    @GET("pets/{petId}/weight-history")
    suspend fun getWeightHistory(@Path("petId") petId: Int): Response<WeightHistoryResponse>

    @POST("pets/{petId}/weight-records")
    suspend fun addWeightRecord(
        @Path("petId") petId: Int,
        @Body request: WeightRecordRequest
    ): Response<WeightRecordResponse>

    @DELETE("pets/{petId}/weight-records/{recordId}")
    suspend fun deleteWeightRecord(
        @Path("petId") petId: Int,
        @Path("recordId") recordId: Int
    ): Response<MessageResponse>

    @GET("pets/{petId}/vaccinations")
    suspend fun getVaccinations(@Path("petId") petId: Int): Response<VaccinationsResponse>

    @Streaming
    @GET("pets/{petId}/vaccination-certificate")
    suspend fun downloadVaccinationCertificate(@Path("petId") petId: Int): Response<ResponseBody>

    @POST("pets/{petId}/vaccinations")
    suspend fun addVaccination(
        @Path("petId") petId: Int,
        @Body request: VaccinationRequest
    ): Response<VaccinationResponse>

    @DELETE("pets/{petId}/vaccinations/{vaccinationId}")
    suspend fun deleteVaccination(
        @Path("petId") petId: Int,
        @Path("vaccinationId") vaccinationId: Int
    ): Response<MessageResponse>

    // ============= PUBLIC CLINICS (multi-tenant picker, no auth) =============
    @GET("public/clinics")
    suspend fun getPublicClinics(): Response<PublicClinicsResponse>

    /**
     * MULTI-CLINIC DISCOVERY: daftar klinik dengan pencarian, filter, dan
     * pengurutan berdasarkan jarak/rating. `lat`/`lng` opsional — tanpa
     * koordinat backend mengembalikan `distance_km = null` (bukan 0).
     */
    @GET("public/clinics")
    suspend fun discoverClinics(
        @Query("search") search: String? = null,
        @Query("category") category: String? = null,
        @Query("service") service: String? = null,
        @Query("sort") sort: String? = null,
        @Query("lat") lat: Double? = null,
        @Query("lng") lng: Double? = null,
        @Query("min_rating") minRating: Double? = null,
        @Query("max_distance_km") maxDistanceKm: Double? = null,
        // Dikirim sebagai 1/0 (bukan true/false): rule `boolean` Laravel hanya
        // menerima 1/0/true/false asli sehingga string "true" ditolak 422.
        @Query("open_now") openNow: Int? = null,
        @Query("limit") limit: Int? = null
    ): Response<ClinicListResponse>

    @GET("public/clinics/{slug}")
    suspend fun getPublicClinic(@Path("slug") slug: String): Response<ClinicDetailResponse>

    /** Detail klinik + daftar layanan (layar Clinic Detail). */
    @GET("public/clinics/{slug}")
    suspend fun getClinicDetail(
        @Path("slug") slug: String,
        @Query("lat") lat: Double? = null,
        @Query("lng") lng: Double? = null
    ): Response<ClinicDetailFullResponse>

    @GET("public/clinics/{slug}/reviews")
    suspend fun getClinicExperienceReviews(
        @Path("slug") slug: String
    ): Response<ClinicExperienceReviewsResponse>

    @GET("public/service-categories")
    suspend fun getServiceCategories(): Response<ServiceCategoriesResponse>

    /**
     * Perbandingan harga antar klinik. Dasar pembanding SELALU kategori
     * standar / `service_id` (bukan nama mirip) — lihat backend
     * PublicClinicController::compareServices.
     */
    @GET("public/services/compare")
    suspend fun compareServices(
        @Query("category_slug") categorySlug: String? = null,
        @Query("service_id") serviceId: Int? = null,
        @Query("name") name: String? = null,
        @Query("lat") lat: Double? = null,
        @Query("lng") lng: Double? = null,
        @Query("sort") sort: String? = null,
        @Query("min_price") minPrice: Double? = null,
        @Query("max_price") maxPrice: Double? = null,
        @Query("max_distance_km") maxDistanceKm: Double? = null,
        @Query("min_rating") minRating: Double? = null,
        // Lihat catatan di discoverClinics: 1/0, bukan true/false.
        @Query("open_now") openNow: Int? = null
    ): Response<CompareResponse>

    @GET("public/services/{id}")
    suspend fun getPublicServiceDetail(
        @Path("id") id: Int,
        @Query("lat") lat: Double? = null,
        @Query("lng") lng: Double? = null
    ): Response<ServiceDetailResponse>

    // ============= SERVICES =============
    // PHASE 7: anonymous callers MUST pass clinic_slug (backend 422 otherwise).
    // Authenticated users are scoped by their own clinic server-side.
    // MULTI-CLINIC: `clinic_id` memaksa scope satu klinik. Tanpa parameter
    // ini pasien menerima layanan SEMUA klinik (perilaku lama, sengaja
    // dipertahankan agar perbandingan harga lintas klinik tetap jalan).
    @GET("services")
    suspend fun getServices(
        @Query("clinic_slug") clinicSlug: String? = null,
        @Query("clinic_id") clinicId: Int? = null
    ): Response<ServicesResponse>

    @GET("services/{id}")
    suspend fun getService(
        @Path("id") id: Int,
        @Query("clinic_slug") clinicSlug: String? = null,
        @Query("clinic_id") clinicId: Int? = null
    ): Response<ServiceResponse>

    // ============= DOCTORS =============
    // `clinic_id`/`clinic_slug` memfilter katalog ke satu klinik. Tanpa
    // keduanya pasien menerima dokter seluruh klinik, masing-masing membawa
    // `clinic` ringkas agar UI tidak perlu menebak klinik tujuannya.
    @GET("doctors")
    suspend fun getDoctors(
        @Query("clinic_id") clinicId: Int? = null,
        @Query("clinic_slug") clinicSlug: String? = null
    ): Response<DoctorsResponse>

    // `clinic_id` memaksa scope satu klinik. Dipakai saat dokter berasal dari
    // klinik yang bukan klinik tersimpan (booking lintas klinik).
    @GET("doctors/{id}")
    suspend fun getDoctor(
        @Path("id") id: Int,
        @Query("clinic_id") clinicId: Int? = null
    ): Response<DoctorResponse>

    @GET("doctors/{id}/slots")
    suspend fun getDoctorSlots(@Path("id") id: Int, @Query("date") date: String): Response<SlotsResponse>

    @GET("doctors/{id}/reviews")
    suspend fun getDoctorReviews(@Path("id") id: Int): Response<DoctorReviewsResponse>

    @POST("doctors/{id}/reviews")
    suspend fun submitDoctorReview(
        @Path("id") id: Int,
        @Body request: DoctorReviewRequest
    ): Response<DoctorReviewResponse>

    // ============= BOOKINGS =============
    @GET("bookings")
    suspend fun getBookings(
        @Query("page") page: Int = 1
    ): Response<BookingsResponse>

    @GET("bookings/upcoming")
    suspend fun getUpcomingBookings(): Response<BookingsResponse>

    @GET("bookings/{id}")
    suspend fun getBooking(@Path("id") id: Int): Response<BookingResponse>

    @POST("bookings")
    suspend fun createBooking(@Body booking: BookingRequest): Response<BookingResponse>

    /** Check-in mandiri: hanya berlaku pada hari jadwal & booking terkonfirmasi. */
    @POST("bookings/{id}/check-in")
    suspend fun checkInBooking(@Path("id") id: Int): Response<BookingResponse>

    @POST("bookings/{id}/cancel")
    suspend fun cancelBooking(@Path("id") id: Int, @Body reason: Map<String, String>): Response<BookingResponse>

    /** Catat niat melunasi sisa tagihan tunai di klinik (belum lunas). */
    @POST("bookings/{id}/pay-at-clinic")
    suspend fun payAtClinic(@Path("id") id: Int): Response<BookingResponse>

    @POST("bookings/{id}/reschedule")
    suspend fun rescheduleBooking(@Path("id") id: Int, @Body request: RescheduleRequest): Response<BookingResponse>

    @DELETE("bookings/{id}")
    suspend fun deleteBooking(@Path("id") id: Int): Response<MessageResponse>

    // ============= SERVICE REQUESTS =============
    // Pengajuan layanan yang belum ada di katalog. Bukan booking dan bukan
    // pembayaran; booking hanya dibuat setelah penawaran disetujui.
    @GET("service-requests")
    suspend fun getServiceRequests(): Response<ServiceRequestsResponse>

    @GET("service-requests/{id}")
    suspend fun getServiceRequest(@Path("id") id: Int): Response<ServiceRequestResponse>

    @POST("service-requests")
    suspend fun createServiceRequest(@Body request: ServiceRequestCreateRequest): Response<ServiceRequestResponse>

    @POST("service-requests/{id}/accept")
    suspend fun acceptServiceRequest(
        @Path("id") id: Int,
        @Body body: Map<String, String>
    ): Response<ServiceRequestResponse>

    @POST("service-requests/{id}/cancel")
    suspend fun cancelServiceRequest(
        @Path("id") id: Int,
        @Body body: Map<String, String>
    ): Response<ServiceRequestResponse>

    @POST("service-requests/{id}/reject")
    suspend fun rejectServiceRequest(
        @Path("id") id: Int,
        @Body body: Map<String, String>
    ): Response<ServiceRequestResponse>

    @Multipart
    @POST("service-requests/{id}/attachments")
    suspend fun uploadServiceRequestPhoto(
        @Path("id") id: Int,
        @Part photo: MultipartBody.Part
    ): Response<ServiceRequestAttachmentResponse>

    // ============= MEDICAL RECORDS =============
    @GET("medical-records/summary")
    suspend fun getMedicalRecordSummaries(
        @Query("page") page: Int = 1
    ): Response<MedicalRecordsResponse>

    @GET("lab-results")
    suspend fun getLabResults(): Response<LabResultsResponse>

    @GET("medical-records")
    suspend fun getMedicalRecords(
        @Query("page") page: Int = 1
    ): Response<MedicalRecordsResponse>

    @GET("medical-records/{id}")
    suspend fun getMedicalRecord(@Path("id") id: Int): Response<MedicalRecordResponse>

    @POST("bookings/{id}/clinic-review")
    suspend fun submitClinicReview(
        @Path("id") id: Int,
        @Body body: ClinicReviewRequest
    ): Response<ClinicReviewResponse>

    @GET("bookings/{id}/medical-record")
    suspend fun getBookingMedicalRecord(@Path("id") id: Int): Response<MedicalRecordResponse>

    @POST("medical-records/{id}/pay")
    suspend fun createMedicalRecordExtraPayment(@Path("id") id: Int): Response<SnapTokenResponse>

    @GET("medical-records/{id}/payment-status")
    suspend fun getMedicalRecordPaymentStatus(@Path("id") id: Int): Response<MedicalRecordPaymentStatusResponse>

    @GET("caregivers/invitations")
    suspend fun getCaregiverInvitations(): Response<CaregiverInvitationsResponse>

    @POST("caregivers/invitations/{id}/accept")
    suspend fun acceptCaregiverInvitation(@Path("id") id: Int): Response<CaregiverActionResponse>

    @POST("caregivers/invitations/{id}/decline")
    suspend fun declineCaregiverInvitation(@Path("id") id: Int): Response<CaregiverActionResponse>

    @DELETE("caregivers/{id}")
    suspend fun leaveCaregiverAccess(@Path("id") id: Int): Response<CaregiverActionResponse>

    @GET("pets/{petId}/caregivers")
    suspend fun getPetCaregivers(@Path("petId") petId: Int): Response<PetCaregiverListResponse>

    @POST("pets/{petId}/caregivers")
    suspend fun invitePetCaregiver(
        @Path("petId") petId: Int,
        @Body request: CaregiverInviteRequest
    ): Response<CaregiverActionResponse>

    @PATCH("pets/{petId}/caregivers/{id}")
    suspend fun updatePetCaregiverPermission(
        @Path("petId") petId: Int,
        @Path("id") id: Int,
        @Body request: CaregiverPermissionRequest
    ): Response<CaregiverActionResponse>

    @POST("pets/{petId}/caregivers/{id}/resend")
    suspend fun resendCaregiverInvitation(
        @Path("petId") petId: Int,
        @Path("id") id: Int
    ): Response<CaregiverActionResponse>

    @DELETE("pets/{petId}/caregivers/{id}")
    suspend fun revokePetCaregiver(
        @Path("petId") petId: Int,
        @Path("id") id: Int
    ): Response<CaregiverActionResponse>

    @GET("pets/{petId}/care-summary")
    suspend fun getCareSummary(@Path("petId") petId: Int): Response<CareSummaryResponse>

    @GET("pets/{petId}/medical-records")
    suspend fun getMedicalRecordsByPet(@Path("petId") petId: Int): Response<MedicalRecordsResponse>

    // ============= OWNER PORTAL =============
    @GET("medical-records/{id}/amendments")
    suspend fun getMedicalRecordAmendments(@Path("id") id: Int): Response<MedicalRecordAmendmentsResponse>

    @GET("medical-records/{id}/export")
    suspend fun createMedicalRecordExport(
        @Path("id") id: Int,
        @Query("format") format: String = "pdf"
    ): Response<MedicalRecordExportResponse>

    @GET("medical-record-exports/{token}")
    suspend fun downloadMedicalRecordExport(@Path("token") token: String): Response<ResponseBody>

    @GET("privacy-requests")
    suspend fun getPrivacyRequests(): Response<PrivacyRequestsResponse>

    @POST("privacy-requests")
    suspend fun createPrivacyRequest(@Body request: PrivacyRequestCreateRequest): Response<PrivacyRequestResponse>

    @GET("privacy-requests/{id}/response")
    suspend fun downloadPrivacyResponse(@Path("id") id: Int): Response<ResponseBody>

    // ============= DEVICE TOKEN =============
    @POST("device-token")
    suspend fun saveDeviceToken(@Body request: DeviceTokenRequest): Response<DeviceTokenResponse>

    @HTTP(method = "DELETE", path = "device-token", hasBody = true)
    suspend fun removeDeviceToken(@Body request: DeviceTokenRequest): Response<DeviceTokenResponse>

    // ============= NOTIFICATIONS =============
    @GET("notifications")
    suspend fun getNotifications(@Query("limit") limit: Int = 50): Response<NotificationsResponse>

    @POST("notifications/{id}/read")
    suspend fun markNotificationRead(@Path("id") id: String): Response<ApiResponse<AppNotification>>

    @POST("notifications/read-all")
    suspend fun markAllNotificationsRead(): Response<MessageResponse>

    @DELETE("notifications")
    suspend fun clearNotifications(): Response<MessageResponse>

    // ============= PAYMENT METHODS (PUBLIC - NO AUTH) =============
    @GET("payment-methods")
    suspend fun getPaymentMethods(): Response<PaymentMethodsResponse>

    // ============= MIDTRANS PAYMENT =============
    @GET("payment/preflight")
    suspend fun checkPaymentPreflight(): Response<PaymentPreflightResponse>

    @POST("payment/snap-token")
    suspend fun createSnapToken(@Body request: SnapTokenRequest): Response<SnapTokenResponse>

    @GET("payment/transaction-status/{orderId}")
    suspend fun getTransactionStatus(@Path("orderId") orderId: String): Response<TransactionStatusResponse>

    @POST("payment/sync-status")
    suspend fun syncPaymentStatus(@Body request: PaymentSyncRequest): Response<BookingPaymentStatusResponse>

    @POST("payment/remaining/{bookingId}")
    suspend fun createRemainingPaymentSnapToken(
        @Path("bookingId") bookingId: Int,
        @Body request: RemainingPaymentRequest
    ): Response<SnapTokenResponse>

    @GET("payment/booking/{bookingId}")
    suspend fun getBookingPaymentStatus(@Path("bookingId") bookingId: Int): Response<BookingPaymentStatusResponse>

    // ============= PET SHOP =============
    // Katalog lintas klinik: setiap produk membawa klinik penjualnya. Harga,
    // stok, dan total pesanan dihitung server; aplikasi tidak pernah mengirim
    // nominal ke endpoint pesanan.
    @GET("pet-shop/categories")
    suspend fun getPetShopCategories(): Response<ApiResponse<List<PetShopCategory>>>

    @GET("pet-shop/sellers")
    suspend fun getPetShopSellers(): Response<ApiResponse<List<PetShopSeller>>>

    @GET("pet-shop/products")
    suspend fun getPetShopProducts(
        @Query("search") search: String? = null,
        @Query("category") category: String? = null,
        @Query("clinic_id") clinicId: Int? = null,
        @Query("sort") sort: String? = null,
        @Query("page") page: Int = 1,
        @Query("per_page") perPage: Int = 20
    ): Response<PetShopProductsResponse>

    @GET("pet-shop/products/{id}")
    suspend fun getPetShopProduct(
        @Path("id") id: Int,
        @Query("latitude") latitude: Double? = null,
        @Query("longitude") longitude: Double? = null,
        @Query("variant_id") variantId: Int? = null,
        @Query("quantity") quantity: Int? = null
    ): Response<ApiResponse<PetShopProduct>>

    // Ketersediaan produk yang sama di klinik lain (Click & Collect).
    @GET("pet-shop/products/{id}/clinics")
    suspend fun getPetShopProductClinics(
        @Path("id") id: Int,
        @Query("latitude") latitude: Double? = null,
        @Query("longitude") longitude: Double? = null,
        @Query("variant_id") variantId: Int? = null,
        @Query("quantity") quantity: Int? = null
    ): Response<PetShopClinicsResponse>

    @GET("pet-shop/clinics/nearby")
    suspend fun getPetShopNearbyClinics(
        @Query("latitude") latitude: Double? = null,
        @Query("longitude") longitude: Double? = null,
        @Query("city") city: String? = null,
        @Query("district") district: String? = null,
        @Query("search") search: String? = null,
        @Query("product_id") productId: Int? = null,
        @Query("variant_id") variantId: Int? = null,
        @Query("quantity") quantity: Int? = null
    ): Response<PetShopClinicsResponse>

    @GET("pet-shop/clinics/filters")
    suspend fun getPetShopClinicFilters(): Response<PetShopClinicFiltersResponse>

    @Headers("Cache-Control: no-cache")
    @GET("pet-shop/orders")
    suspend fun getPetShopOrders(@Query("page") page: Int = 1): Response<PetShopOrdersResponse>

    @POST("pet-shop/orders")
    suspend fun createPetShopOrder(@Body request: PetShopOrderRequest): Response<PetShopOrderResponse>

    // Status pesanan dikelola dari dashboard klinik (website), bukan dari
    // aplikasi ini. `no-cache` memaksa setiap pembukaan detail membaca status
    // terbaru dari server agar tidak tertinggal di "Menunggu Konfirmasi".
    @Headers("Cache-Control: no-cache")
    @GET("pet-shop/orders/{id}")
    suspend fun getPetShopOrder(@Path("id") id: Int): Response<PetShopOrderResponse>

    @POST("pet-shop/orders/{id}/cancel")
    suspend fun cancelPetShopOrder(
        @Path("id") id: Int,
        @Body body: Map<String, String>
    ): Response<PetShopOrderResponse>

    @POST("pet-shop/orders/{id}/pay")
    suspend fun payPetShopOrder(@Path("id") id: Int): Response<PetShopPaymentResponse>

    @Headers("Cache-Control: no-cache")
    @GET("pet-shop/orders/{id}/payment-status")
    suspend fun getPetShopPaymentStatus(@Path("id") id: Int): Response<PetShopPaymentStatusResponse>

    // Sinkronkan status pembayaran dengan Midtrans setelah user selesai bayar
    // di halaman Snap (in-app WebView). Status dibaca dari provider.
    @POST("pet-shop/orders/{id}/payment/sync")
    suspend fun syncPetShopPayment(@Path("id") id: Int): Response<PetShopPaymentStatusResponse>

    // Bukti pembayaran & QR pickup pass.
    @Headers("Cache-Control: no-cache")
    @GET("pet-shop/orders/{id}/receipt")
    suspend fun getPetShopReceipt(@Path("id") id: Int): Response<PetShopReceiptResponse>

    // Catatan: endpoint PDF server sudah tidak dipakai. Bukti pembayaran PDF
    // kini dirender di perangkat (PetShopReceiptExporter.renderPdf) agar hasilnya
    // selalu sama dengan PNG dan tetap bisa diunduh saat offline.

    @Headers("Cache-Control: no-cache")
    @GET("pet-shop/orders/{id}/pickup-pass")
    suspend fun getPetShopPickupPass(@Path("id") id: Int): Response<PetShopPickupPassResponse>

    @Streaming
    @GET("pet-shop/orders/{id}/pickup-pass/qr")
    suspend fun getPetShopPickupPassQr(@Path("id") id: Int): Response<ResponseBody>

    // ============= CHAT DOKTER =============
    @GET("chat/conversations")
    suspend fun getChatConversations(): Response<ChatConversationsResponse>

    @POST("chat/conversations")
    suspend fun startChatConversation(@Body request: ChatStartRequest): Response<ChatConversationResponse>

    @GET("chat/conversations/{id}/messages")
    suspend fun getChatMessages(
        @Path("id") id: Int,
        @Query("after_id") afterId: Int? = null
    ): Response<ChatMessagesResponse>

    @POST("chat/conversations/{id}/messages")
    suspend fun sendChatMessage(
        @Path("id") id: Int,
        @Body request: ChatSendRequest
    ): Response<ChatMessageResponse>

    @GET("chat/conversations/{id}/poll")
    suspend fun pollChatMessages(
        @Path("id") id: Int,
        @Query("after_id") afterId: Int
    ): Response<ChatPollResponse>


}
