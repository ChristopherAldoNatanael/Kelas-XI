# PetHeal Android — API Contracts

> Kontrak integrasi dengan backend Laravel. **Jangan ubah kontrak di sini tanpa
> menyetujui perubahan di backend lebih dulu.** Terakhir diperbarui: 2026-12-13.

---

## 1. Basis URL & header

`AppModule.normalizeApiBaseUrl()` memaksa bentuk `https://host/api/` (menambah
`/api` dan `/` bila hilang). Storage gambar: `https://host/storage/`.

Setiap permintaan yang lewat `NetworkInterceptor` membawa:

| Header | Nilai | Catatan |
|---|---|---|
| `Authorization` | `Bearer <sanctum-token>` | hanya bila ada sesi |
| `X-Clinic-Slug` | slug klinik aktif | **tidak** dikirim untuk `auth/login`, `auth/register*`, `auth/firebase-login` |
| `X-Device-Id` | UUID perangkat (stabil) | dipakai server untuk lockout & daftar perangkat |
| `X-Device-Name` | `Build.MANUFACTURER + MODEL` | label yang bisa diubah pengguna |
| `X-Platform` | `android` | — |
| `X-App-Version` | `BuildConfig.VERSION_NAME` | — |

Cache HTTP: GET `/api/**` diberi `Cache-Control: private, max-age=<ttl>` dan
`Vary: Authorization`. TTL: bookings 10s, notifications 15s, chat 5s, dashboard
30s, medical-records/privacy 30s, doctors/services/public 300s, pets 60s, lain 120s.
`pet-shop/orders*` dan `*/poll` = `no-store`.

---

## 2. Endpoint yang dipakai (ringkasan per domain)

Daftar lengkap ada di `data/remote/ApiService.kt` (139 deklarasi).

| Domain | Endpoint penting | Catatan kontrak |
|---|---|---|
| Auth | `POST auth/login`, `auth/firebase-login`, `auth/register/request-otp`, `auth/register/verify-otp`, `auth/register/resend-otp`, `GET auth/captcha`, `auth/captcha/config` | `auth/register-direct` sudah pensiun (410) |
| Sesi | `POST auth/logout`, `DELETE auth/account`, `GET auth/profile`, `PUT auth/profile`, `POST auth/profile/photo` | akun dibuat pada verifikasi OTP |
| Perangkat | `GET auth/devices`, `PATCH auth/devices/{id}`, `DELETE auth/devices/{id}`, `DELETE auth/sessions`, `GET auth/security-events` | semua scoped ke akun pemanggil |
| Refund | `GET banks`, `POST/PUT/DELETE auth/refund-accounts`, `POST .../primary` | validasi rekening di server |
| Publik | `GET public/clinics`, `public/clinics/{slug}`, `public/clinics/{slug}/reviews`, `public/service-categories`, `public/services/compare`, `public/services/{id}` | `open_now` dikirim sebagai `1/0` (bukan `true/false`) |
| Hewan | `GET/POST/PUT/DELETE pets`, `pets/with-photo`, `pets/{id}/photo`, `pets/{id}/weight-history`, `pets/{petId}/weight-records`, `pets/{petId}/vaccinations`, `pets/{petId}/vaccination-certificate` | — |
| Dokter | `GET doctors?clinic_id&clinic_slug`, `doctors/{id}?clinic_id`, `doctors/{id}/slots`, `doctors/{id}/reviews` | `clinic_id` memaksa scope klinik |
| Booking | `GET bookings?page`, `bookings/upcoming`, `bookings/{id}`, `POST bookings`, `bookings/{id}/check-in`, `cancel`, `reschedule`, `pay-at-clinic`, `DELETE bookings/{id}` | **nominal dihitung server** dari `services.price` |
| Service request | `GET/POST service-requests`, `accept`, `reject`, `cancel`, `attachments` | booking hanya dibuat setelah tawaran diterima |
| Rekam medis | `GET medical-records/summary`, `medical-records?page`, `medical-records/{id}`, `bookings/{id}/medical-record`, `medical-records/{id}/pay`, `payment-status`, `amendments`, `export`, `medical-record-exports/{token}` | scoped pemilik/pengasuh |
| Lab | `GET lab-results` | — |
| Pengasuh | `caregivers/invitations`, `pets/{petId}/caregivers`, `pets/{petId}/care-summary` | pemilik tetap `user_id` transaksi |
| Privasi | `GET/POST privacy-requests`, `privacy-requests/{id}/response` | — |
| Notifikasi | `GET notifications?limit`, `POST notifications/{id}/read`, `read-all`, `DELETE notifications`, `POST device-token` | — |
| Pembayaran | `GET payment-methods`, `payment/preflight`, `POST payment/snap-token`, `GET payment/transaction-status/{orderId}`, `POST payment/sync-status`, `POST payment/remaining/{bookingId}`, `GET payment/booking/{bookingId}` | `gross_amount` harus sama dengan tagihan; server menolak 422 bila beda |
| Pet shop | `GET pet-shop/categories|sellers|products|products/{id}|products/{id}/clinics|clinics/nearby|clinics/filters`, `GET/POST pet-shop/orders`, `orders/{id}`, `cancel`, `pay`, `payment-status`, `payment/sync`, `receipt`, `pickup-pass`, `pickup-pass/qr` | harga & stok dihitung server |
| Chat | `GET/POST chat/conversations`, `chat/conversations/{id}/messages`, `chat/conversations/{id}/poll?after_id=` | long-poll, tidak di-cache |

---

## 3. Amplop respons

```jsonc
// sukses
{ "success": true, "message": "...", "data": { ... } }
// sukses berpaginasi
{ "success": true, "data": [ ... ], "pagination": { "current_page": 1, "last_page": 3, "total": 41 } }
// gagal validasi (422)
{ "success": false, "message": "...", "errors": { "field": ["pesan"] }, "code": "slot_unavailable" }
// gagal umum
{ "success": false, "message": "...", "code": "http_409" }
```

Klien membaca `message` **dan** `errorBody` (lihat `BookingRepository.errorPayload`,
`PaymentRepository.extractErrorMessage`). Jangan hanya memakai `response.body()`
pada respons error — body selalu null saat HTTP error.

Kode yang dipakai klien untuk bercabang (jangan diubah):
- `slot_conflict` (409) → minta pilih jam lain
- `slot_unavailable` (422) → tanggal cuti/jam khusus, pesan server ditampilkan
- `online_payment_unavailable` → pet shop tanpa akun Midtrans
- `firebase_token_expired` → ulangi login Google dengan token baru

---

## 4. Pagination

- `bookings` & `medical-records`: 20/halaman. Repository mengumpulkan hingga
  `MAX_PAGES = 10` (200 item) lalu berhenti; berhenti lebih awal bila
  `last_page` tercapai. Item dideduplikasi per `id`.
- `medical-records/summary` dan `pet-shop/products` memakai `page`/`per_page`.

---

## 5. Aturan integrasi yang tidak boleh dilanggar

1. **Nominal tidak pernah dipercaya dari klien.** Booking: server menghitung dari
   layanan. Pembayaran: server membandingkan `gross_amount` dengan tagihan.
2. **Status pembayaran tidak pernah diambil dari URL.** URL hanya memicu
   pemeriksaan status (`PaymentWebViewPolicy`).
3. **Tenant divalidasi server.** `clinic_slug` pada body booking + header
   `X-Clinic-Slug`; pasangan dokter/layanan harus satu klinik.
4. **Kepemilikan divalidasi server.** Pet (`PetAccess`), rekam medis, booking,
   order — klien tidak boleh menambahkan parameter `user_id`.
5. **Retry hanya untuk GET.** POST/PUT/DELETE tidak pernah diulang otomatis
   (`RetryInterceptor`) karena dapat menggandakan transaksi.
6. **Jangan mengubah bentuk respons** tanpa memperbarui DTO dan
   `ContractParsingTest`.

---

## 6. Perubahan yang sudah dilakukan (2026-12-13)

| Perubahan | Dampak backend |
|---|---|
| Menghapus `MIDTRANS_CLIENT_KEY`, `MIDTRANS_MERCHANT_ID`, `MIDTRANS_BASE_URL` dari BuildConfig | tidak ada (tidak pernah dipakai; server yang memegang kredensial Midtrans) |
| `MIDTRANS_SNAP_URL` dipindah ke build type | tidak ada (URL Snap disusun klien) |
| Menambah `clinic_slug`? (sudah ada sebelumnya) | tidak ada |
| Memvalidasi URL redirect pembayaran terhadap `*.midtrans.com` | tidak ada; bila backend mengirim host lain, klien menolak (aman) |

Tidak ada kontrak baru yang dibutuhkan dari backend untuk semua perbaikan
2026-12-13.
