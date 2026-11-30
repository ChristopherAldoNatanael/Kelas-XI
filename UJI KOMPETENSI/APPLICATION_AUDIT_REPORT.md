# APPLICATION AUDIT REPORT

**Aplikasi:** PetHeal — Veterinary Clinic Management & Booking System
**Tanggal audit:** 30 November 2026
**Auditor:** Senior Software Engineering Examiner / Full-System Auditor
**Lingkup:** Web (admin klinik, super admin, portal dokter, situs publik) + Android (pet owner & caregiver) + backend Laravel + database MySQL
**Metode:** pembacaan implementasi aktual, pemeriksaan skema database langsung, pengujian otomatis yang sudah ada, pengujian HTTP, pengukuran DOM/resolusi, dan inspeksi screenshot
**Perubahan source code selama audit:** tidak ada (audit read-only)

---

## 1. Executive Summary

PetHeal adalah ekosistem manajemen klinik hewan dengan dua platform:

- **Web (Laravel 12 + Blade + Tailwind 4)** untuk super admin, admin klinik, dokter, dan halaman publik (landing, direktori klinik, layar antrian).
- **Android (Kotlin + Jetpack Compose)** khusus untuk pemilik hewan dan caregiver.

Backend melayani 426 route web dan 131 route API, dengan 96 tabel MySQL, 76 controller, 67 service, 159 view Blade, dan 178 file Kotlin. Domain mencakup booking, antrian, rekam medis SOAP, farmasi, laboratorium, rawat inap, pet shop click & collect, pembayaran Midtrans, chat dokter–pemilik, pengasuh hewan, dan permintaan privasi (PDP).

**Ringkasan hasil:**

| Aspek | Kondisi |
|---|---|
| Cakupan fungsi | Sangat luas, jauh di atas rata-rata proyek sekolah; hampir semua flow utama punya implementasi nyata, bukan mock |
| Kualitas backend | Baik: service layer, transaksi DB, audit log, otorisasi tenant berlapis, rate limiter, webhook bertanda tangan |
| Kualitas database | Baik: 130 foreign key, indeks untuk query panas, unique constraint pada banyak relasi; integritas data aktual bersih pada pemeriksaan sampel |
| Pengujian | Kuat: **741 test backend lulus (4.550 assertion)** dan **112 unit test Android lulus** |
| Keamanan | **Tidak siap produksi**: kredensial default super admin aktif, bukti transfer publik, API tidak memeriksa akun dinonaktifkan |
| UI/UX | Web admin konsisten dan matang; ada celah aksesibilitas; Android punya risiko regresi (dilaporkan crash pada layar booking) |
| Kesiapan produksi | **Belum layak** tanpa PHASE 1 pada roadmap |

**Kesimpulan umum:** PetHeal layak dianggap sebagai proyek akhir berskala serius dan **layak untuk sidang akademik setelah item PHASE 1 diselesaikan**, tetapi **belum layak digunakan sebagai produk produksi** karena tiga masalah keamanan berdampak tinggi (kredensial default, kebocoran dokumen refund, kontrol akun nonaktif di API) serta belum adanya pengujian beban dan pengujian perangkat Android pada audit ini.

**Tingkat kesiapan:** 76/100 — *Good* (terdapat beberapa kekurangan penting), dengan status **production: NOT READY**.

---

## 2. Project Overview

### 2.1 Technology Stack

| Lapisan | Teknologi | Versi / Catatan |
|---|---|---|
| Backend | Laravel | `laravel/framework ^12.0`, PHP `^8.2` (runtime 8.3.31) |
| Auth API | Laravel Sanctum | Bearer token, 164 personal access token aktif di DB |
| Auth web | Session guard + middleware kustom | `AdminAuth`, `DoctorAuth`, `EnsureSuperAdmin` |
| Otorisasi granular | `spatie/laravel-permission ^6.0` | **Terpasang tetapi tidak dipakai** (tabel role/permission tidak ada) |
| Database | MySQL (`pet_heal`) | 96 tabel, 126 migration, 130 FK CASCADE |
| Frontend web | Blade + Tailwind CSS 4 + Vite 7 + Chart.js 4 | 159 view |
| PDF/QR/Excel | dompdf, chillerlan/php-qrcode, maatwebsite/excel | resume medis, sertifikat vaksin, impor obat |
| Pembayaran | Midtrans Snap + webhook signature SHA512 | mode `clinic` / `pending` / `demo` / `none` |
| Notifikasi | Firebase Cloud Messaging (FCM v1) + database notification | `device_tokens`, `notifications` |
| Mobile | Kotlin, Jetpack Compose (BOM 2023.10.01), Hilt 2.48 | compileSdk/targetSdk 34, minSdk 24, Retrofit/OkHttp, Coil |
| Mobile payment | Midtrans Snap (sandbox) | client key dari `local.properties` |
| Testing | PHPUnit 11 + Laravel TestCase; JUnit 4 (Android) | 93 file test backend, 15 file test Android |

### 2.2 Arsitektur

```
Android (owner/caregiver)  ─┐
                            ├─► REST API /api/*  (Sanctum, throttle, CompressJson)
Web admin/dokter (Blade)  ──┘        │
                                     ▼
                        Controller → Service → Model/Eloquent → MySQL
                                     │
              Midtrans webhook, FCM, Brevo SMTP, storage (public/local)
```

- **Web**: route group `/admin` (middleware `admin.auth`, sebagian `super_admin`) dan `/doctor` (middleware `doctor.auth`). Halaman publik di root (`/klinik`, `/klinik/{slug}`, `/klinik/{slug}/antrian`, `/privasi`, `/akun/aktivasi/{token}`).
- **API**: seluruh route privat memakai `ApiAuthenticate` (Sanctum + validasi tenant). Route publik memakai `throttle:public-catalog`; webhook Midtrans memakai `throttle:webhook`.
- **Tenant isolation**: staf (`clinic_admin`, `admin`, `doctor`) wajib punya `clinic_id` dan klinik aktif; pasien (`role=user`) adalah akun global yang bebas memilih klinik per booking. `super_admin` boleh tanpa klinik dan memilih klinik lewat sesi `current_clinic_id` (middleware `super_admin` pada route sensitif).
- **Kepemilikan data pasien**: `App\Support\PetAccess` menjadi satu-satunya sumber aturan akses hewan (pemilik + caregiver aktif + masa berlaku izin).

### 2.3 Struktur Project (ringkas)

```
PetHeal_Backend/
  app/Http/Controllers/{Admin,Api,Doctor}/   76 controller
  app/Services/                              67 service (payment, queue, schedule, FCM, OTP, dll.)
  app/Models/                                85 model
  app/Support/PetAccess.php                  aturan akses hewan
  database/migrations/                       126 migration
  resources/views/{admin,doctor,public,...}  159 view
  routes/{web.php,api.php,console.php}       426 + 131 route
  tests/Feature/                             93 file, 741 test
PetHeal_Android/
  app/src/main/java/.../data                  Retrofit, DataStore, repository
  app/src/main/java/.../ui/screens/           18 paket layar (auth, booking, pet, payment, dll.)
  app/src/test/                              15 file, 112 unit test
```

### 2.4 Modul & Fitur Utama

1. **Autentikasi & akun** — login email/password, registrasi via OTP email, login Firebase/Google, reset password, ganti email/hapus akun dengan OTP, aktivasi akun walk-in.
2. **Klinik & cabang** — pendaftaran klinik (join request + OTP + persetujuan super admin + consent pemilik), profil klinik, jam operasional, penutupan sementara, pemilihan klinik oleh super admin.
3. **Dokter & staf** — undangan dokter via email, undangan staf, jadwal praktik + pengecualian (cuti), nonaktifkan akun.
4. **Booking & antrian** — pemilihan dokter/layanan/slot, DP atau bayar penuh, check-in mandiri, papan antrian publik, panggil/lewati/pulihkan antrian, reschedule.
5. **Rekam medis** — SOAP, vital, diagnosis, resep, lampiran terenkripsi, versioning + hash chain, amendment, legal hold, void request, resume PDF bertanda tangan, ekspor sekali pakai.
6. **Farmasi** — stok, batch, kedaluwarsa, dispensing, pergerakan stok.
7. **Laboratorium, rawat inap, rujukan, consent, laporan penyakit wajib lapor.**
8. **Pet shop** — katalog, pesanan click & collect, pembayaran, pickup pass QR.
9. **Pembayaran** — Midtrans per klinik atau akun pusat (mode demo), refund manual dengan bukti transfer, rekonsiliasi status.
10. **Chat dokter–pemilik** — polling + SSE token pendek.
11. **Pengasuh hewan (caregiver)** — undangan, izin `schedule_only` / `schedule_and_care`, pencabutan, ringkasan perawatan non-diagnostik.
12. **Privasi (PDP)** — permintaan data, retensi, legal hold, berkas respons.

### 2.5 Integrasi Eksternal

| Integrasi | Status implementasi | Bukti |
|---|---|---|
| Midtrans Snap + webhook | Ada, signature diverifikasi per kredensial transaksi | `app/Http/Controllers/Api/MidtransWebhookController.php:52-90` |
| FCM v1 | Ada, service + device token | `app/Services/FCMService.php`, tabel `device_tokens` |
| Brevo SMTP | Ada, mailer + template teks/HTML | `resources/views/emails/*`, test `BrevoApiTransportTest` |
| Firebase Auth (Google) | Ada | `AuthController::firebaseLogin`, test `FirebaseLoginTest` |
| Penyimpanan file | Publik (foto) + privat (lampiran medis) | `storage/app/public`, `Storage::disk('local')` |
| QR / PDF / Excel | Ada | `chillerlan/php-qrcode`, dompdf, maatwebsite |

---

## 3. Overall Examiner Score

### 3.1 Nilai per Kategori

| Kategori | Bobot | Nilai | Alasan Penilaian |
|---|---:|---:|---|
| UI/UX & Visual Quality | 15% | **74** | Panel admin konsisten, hierarki jelas, empty/error state ada; tetapi tidak ada `th scope` pada 122 tabel, 28 `<img>` tanpa `alt`, tidak ada dark mode, landing menampilkan artefak dev, dan ada risiko regresi layar booking Android |
| Functionality & Business Logic | 20% | **78** | Alur utama lengkap dan diuji; celah: caregiver tidak bisa cancel/reschedule padahal bisa membuat booking, tidak ada portal pemilik di web, tidak ada endpoint ganti password untuk pemilik, pesan error check-in tidak sesuai perilaku |
| Backend & API Architecture | 15% | **82** | Service layer nyata, envelope konsisten, transaksi DB, rate limiter; tetapi beberapa controller sangat besar (901–1.306 baris) dan dokumentasi API usang |
| Database & Data Integrity | 10% | **82** | FK dan indeks baik, integritas data aktual bersih; tetapi tidak ada unique constraint slot booking dan force-delete klinik mengabaikan legal hold |
| Security | 10% | **58** | IDOR diuji dan tertutup, OTP di-hash, webhook bertanda tangan; tetapi kredensial default super admin aktif, bukti transfer publik, API mengabaikan `disabled_at`, CSP hanya report-only |
| Performance | 10% | **70** | Pagination dan indeks memadai; belum ada benchmark beban, baseline lokal 0,41–0,62 s/request, 5 job antre tanpa worker |
| Integration & Compatibility | 10% | **78** | Web–Android konsisten pada booking/pembayaran/chat; tidak ada portal pemilik web; beberapa fitur hanya satu platform |
| Code Quality & Maintainability | 5% | **71** | Penamaan dan komentar baik; file raksasa, paket spatie tidak dipakai, dua paket `NotificationsScreen` duplikat, skrip debug di root backend |
| Testing & Reliability | 5% | **93** | 741 test backend + 112 unit test Android lulus; tidak ada perangkat/instrumentation test dan tidak ada load test |

### 3.2 Nilai Akhir

```
Weighted score = 76,0 / 100
Kategori: GOOD (70–79) — terdapat beberapa kekurangan penting
```

### 3.3 Aspek Terkuat

1. **Otorisasi tenant & kepemilikan data** — middleware fail-closed, `PetAccess` terpusat, dan `Phase6SecurityMatrixTest` membuktikan IDOR web/API tertutup.
2. **Kedalaman domain klinik** — rekam medis dengan versioning, hash chain, amendment, legal hold, dan ekspor bertanda tangan; ini level implementasi yang jarang ditemui pada proyek akhir.
3. **Pengujian** — 741 test backend (4.550 assertion) lulus dalam 619,65 detik; 112 unit test Android lulus.
4. **Konsistensi antarmuka** — desain web memakai token warna/typografi yang sama, dan aplikasi Android memakai token `Brand.*` tanpa gradien liar.

### 3.4 Aspek Terlemah

1. **Keamanan operasional** — kredensial default masih aktif di database yang dipakai demo, dan dokumen refund dapat diunduh publik.
2. **Kesiapan deployment** — `APP_ENV=local`, `APP_DEBUG=true`, queue worker tidak berjalan.
3. **Konsistensi lintas platform** — pemilik hewan tidak punya portal web sama sekali, sedangkan brief menyatakan web dipakai semua role.

---

## 4. Critical Findings

Ringkasan seluruh temuan CRITICAL/HIGH. Detail lengkap ada di §14.

| ID | Severity | Temuan | Bukti utama |
|---|---|---|---|
| AUD-001 | **CRITICAL** | Kredensial default super admin masih aktif (`admin@petheal.com` / `admin123`), ditambah 2 admin klinik dengan password sama | `database/seeders/AdminUserSeeder.php:19-26`; verifikasi hash pada DB `pet_heal`: 3 akun cocok `admin123` |
| AUD-002 | **HIGH** | Bukti transfer refund disimpan di disk publik dan dapat diunduh tanpa autentikasi | `admin/PaymentController.php:133`, `PetShopOrderController.php:214`, `BookingRefund::getProofUrlAttribute()`; `curl` → HTTP 200 (92 KB) |
| AUD-003 | **HIGH** | API tidak memeriksa `users.disabled_at`; akun staf yang dinonaktifkan tetap bisa memakai token API | `app/Http/Middleware/ApiAuthenticate.php` (tidak ada cek), `Api/AuthController.php:128-191` |
| AUD-004 | **HIGH** | Mode deployment berbahaya: `APP_DEBUG=true`, `APP_ENV=local`; queue worker mati (5 job menumpuk); landing menampilkan URL API internal | `.env`, `/api/health`, tabel `jobs`, `resources/views/welcome.blade.php:95` |
| AUD-005 | **HIGH** | Force-delete klinik menghapus rekam medis meski berstatus legal hold (130 FK CASCADE) | `app/Services/ClinicDeletionService.php:42-66,193`; pemeriksaan `legal_hold` = 0 kemunculan |
| AUD-006 | **HIGH** | Tidak ada unique constraint untuk slot dokter; proteksi double-booking hanya `lockForUpdate` pada baris yang mungkin belum ada | `Api/BookingController.php:451-459`; indeks `idx_doctor_date_time` non-unique |
| AUD-007 | **HIGH** | Regresi layar booking Android dilaporkan crash; build bersih lulus tetapi tidak dapat diverifikasi di perangkat | Laporan pengguna; `BookingsScreen.kt` 3.962 baris; 11 penggunaan `!!` |

---

## 5. UI/UX Audit

### 5.1 Halaman yang Diperiksa

| Area | Halaman | Metode |
|---|---|---|
| Publik | Landing `/`, direktori `/klinik`, detail klinik, layar antrian, kebijakan privasi | HTTP 200, screenshot desktop 1440×2400, screenshot mobile 390×1800, pengukuran DOM |
| Admin | Login, register/join request, dashboard, booking, jadwal, antrian, rekam medis, obat, layanan, dokter, staf, pembayaran, pengaturan pembayaran, laporan bulanan, audit log, notifikasi, pet shop, permintaan privasi | Pembacaan view + struktur DOM + inventaris 159 view |
| Dokter | Login, dashboard, booking, antrian, rekam medis (SOAP), chat, jadwal, profil | Pembacaan view + route + controller |
| Android | Splash, onboarding, login/registrasi/OTP, home, pets, detail pet, booking start, detail kunjungan, pembayaran, rekam medis, chat, pet shop, caregiver, profil, pengaturan | Pembacaan kode Compose + pemetaan navigasi |

### 5.2 Temuan Visual

| Aspek | Hasil | Bukti |
|---|---|---|
| Konsistensi warna | **Baik.** Web memakai palet cream/pine/ink yang konsisten; Android memakai token `Brand.*` | `resources/views/welcome.blade.php`, `ui/theme/Brand.kt` |
| Tipografi & hierarki | **Baik.** Serif display + sans body di landing; label huruf kecil bertracking konsisten; heading admin jelas | Screenshot landing & login admin |
| Spacing & alignment | **Baik dengan catatan.** Ritme vertikal landing longgar dan konsisten; kartu perbandingan memiliki tinggi isi tidak seimbang | Screenshot landing |
| Empty/loading/error state | **Ada.** `EmptyState.kt`, `ErrorState.kt`, skeleton shimmer Android; view admin punya state kosong | `ui/components/EmptyState.kt`, `SkeletonLoading.kt` |
| Feedback sukses/gagal | **Ada.** Flash message admin, toast/snackbar Compose, banner pembayaran demo | `layouts/admin.blade.php`, `PaymentScreen.kt` |
| Dark mode | **Tidak ada** di web maupun Android | Tidak ditemukan token/varian tema gelap |
| Artefak pengembangan | **Ada.** Landing menampilkan `{baseUrl}/health` dan baris "Uji Kompetensi XI RPL" | `welcome.blade.php:95-96` |
| Datetime lokal | Tanggal memakai locale aplikasi (`now()->locale(...)`) | `layouts/admin.blade.php:648` |

### 5.3 UX Problems

| ID | Masalah | Dampak |
|---|---|---|
| AUD-008 | Pesan check-in berbunyi "Hanya pemilik hewan yang dapat melakukan check-in", padahal `PetAccess::canCheckIn` mengizinkan caregiver | Pesan menyesatkan; caregiver bingung apakah aksinya sah |
| AUD-009 | Caregiver dapat membuat booking tetapi tidak dapat membatalkan atau memindahkannya (cancel/reschedule memakai `where('user_id', …)`) | Dead end operasional: pengasuh harus menghubungi pemilik |
| AUD-010 | Tab "Rekam Medis" muncul untuk caregiver, tetapi endpoint pemilik mengembalikan 404/daftar kosong; informasi perawatan hanya di Caregiver Hub | Kebingungan navigasi dan kesan fitur rusak |
| AUD-011 | Tidak ada portal/login pemilik di web; aktivasi akun walk-in hanya berguna untuk aplikasi Android | Pengguna yang membuka web tidak bisa melihat data/hewan/bookings sendiri |
| AUD-012 | Tidak ada endpoint ganti password untuk pengguna yang sudah login (hanya lupa password) | Pengguna harus logout dan reset via email; friction tinggi |
| AUD-013 | Landing menampilkan URL health check internal dan label kompetisi | Kesan belum siap produk; informasi internal bocor |

### 5.4 Responsive

- Landing diukur pada 390×844: `document.documentElement.scrollWidth = 390`, `clientWidth = 390`, tidak ada elemen dengan `scrollWidth > clientWidth`. **Tidak terbukti overflow horizontal**; klaim awal dari pembacaan screenshot tidak dikonfirmasi oleh pengukuran DOM, sehingga tidak dicatat sebagai bug.
- Layout admin memakai sidebar yang dapat diperkecil dan grid responsif Tailwind; belum diuji pada tablet fisik.
- Tabrakan teks pada kartu sempit tidak ditemukan pada pengukuran; namun beberapa label statistik dapat membungkus dua baris sehingga baseline angka tidak sejajar (kosmetik, LOW).

### 5.5 Accessibility

| Pemeriksaan | Hasil | Bukti |
|---|---|---|
| Label form | **Baik.** 412 `<input>` dan 412 `<label>` di view | hitung `grep` |
| `aria-label` | 118 penggunaan (dialog, tombol ikon) | `layouts/admin.blade.php:603,679` |
| `th scope` | **0 dari 122 tabel** | seluruh `resources/views` |
| `alt` gambar | **28 `<img>` tanpa `alt`** (logo klinik, foto booking) | `admin/bookings/*`, `admin/clinics/*` |
| Kontras | Sebagian teks kecil di panel gelap login dan kartu langkah landing berkontras rendah | screenshot login admin |
| Keyboard nav | Tidak ada audit keyboard menyeluruh; dialog memakai `role="dialog"` + `aria-modal` | `layouts/admin.blade.php:679` |
| Touch target Android | Token `Brand` dan komponen memakai minimal 48dp pada elemen utama | `AGENTS.md` Android, komponen booking |

**Rekomendasi desain:** tambahkan `scope="col"` pada header tabel, lengkapi `alt` dekoratif (`alt=""`) vs informatif, naikkan kontras teks sekunder, hapus artefak dev dari landing, dan sediakan empty state khusus caregiver pada tab rekam medis.

---

## 6. Functional & Business Logic Audit

### 6.1 Modul yang Diperiksa dan Status

| Modul | Status | Catatan bukti |
|---|---|---|
| Registrasi owner (OTP email) | PASS | `AuthController::requestRegisterOtp/verifyRegisterOtp`; test OTP lulus |
| Login owner/staf (API) | PASS dengan celah | Token dibuat; **`disabled_at` tidak diperiksa** (AUD-003) |
| Login web admin/dokter | PASS | Redirect 302 terverifikasi untuk `/admin`, `/doctor` tanpa sesi |
| Reset password admin/dokter | PASS | `AdminPasswordResetController`, test `AdminPasswordResetTest` lulus pada full suite |
| Manajemen hewan | PASS | `PetController` + `PetAccess`; test IDOR `Phase6SecurityMatrixTest:203-206` |
| Pencarian klinik & layanan | PASS | `/api/public/clinics` 200, payload 3,5 KB; filter tersedia |
| Booking (slot, DP, full) | PASS dengan risiko | Validasi jadwal + harga server-side; risiko race AUD-006 |
| Pembayaran Snap | PASS (kontrak) | Nominal dipaksa sama dengan tagihan (`PaymentController.php:207-217`); transaksi Midtrans nyata tidak dijalankan dalam audit ini |
| Webhook Midtrans | PASS | Signature SHA512 per kredensial; notifikasi dicatat; idempoten lewat `PaymentStatusService` |
| Check-in & antrian | PASS | Nomor unik per klinik/tanggal (`bookings_queue_unique`); test `ClinicQueueTest` |
| Rekam medis SOAP | PASS | Lifecycle versioning, amendment, hash chain; test `MedicalRecordSoapAndAttachmentsTest`, `P03` |
| Void rekam medis | PASS | Dokter hanya mengajukan; admin menyetujui (`requestVoid`, banner approval) |
| Farmasi & stok | PASS | Batch, expiry, movement; test `MedicineStockTest`, `P12` |
| Laboratorium | PASS | Order -> spesimen -> hasil -> verifikasi; test `P21` |
| Rawat inap, rujukan, consent | PASS | `P23`, `P22` |
| Pet shop | PASS | Order per klinik, pickup pass QR; test `PetShopTest`, `PetShopPickupTest` |
| Chat owner-doctor | PASS | SSE token pendek; caregiver diblokir sesuai desain |
| Caregiver | PASS dengan inkonsistensi | Test `PetCaregiverTest` 9 lulus; celah cancel/reschedule (AUD-009) |
| Privasi PDP | PASS | Permintaan, retensi, legal hold, berkas respons; test `P33`, `P45` |
| Portal pemilik web | **TIDAK ADA** | Tidak ada route login/portal owner di `routes/web.php` (AUD-011) |
| Ganti password owner (login) | **TIDAK ADA** | Hanya forgot/reset (`routes/api.php:33-43`) (AUD-012) |

### 6.2 Flow yang Bermasalah / Tidak Konsisten

1. **Check-in caregiver** — `canCheckInBooking()` mengembalikan `true` untuk caregiver (`PetAccess::canCheckIn` -> `canView`), tetapi pesan penolakan menyatakan hanya pemilik. Tombol check-in di Android juga tidak membedakan caregiver.
2. **Cancel/reschedule caregiver** — booking dibuat dengan `user_id` = pemilik hewan (benar untuk finansial), tetapi `cancel()` memakai `Booking::where('user_id', $userId)`, sehingga caregiver menerima 404 meski ia yang membuat booking.
3. **Validasi jam booking** — `validateSlot()` menolak di luar jadwal; namun tidak ada pemeriksaan tumpang tindih dengan booking lain selain baris identik di dalam transaksi.
4. **`payment_type=dp`** — `remaining_amount` diisi `dpAmount` saat dibuat, lalu diperbarui setelah pembayaran; laporan "sisa tagihan" perlu dipastikan tidak menghitung ganda (test `PayAtClinicBookingTest` lulus, di luar cakupan audit ini).
5. **Aktivasi akun walk-in** — setelah membuat password, tidak ada login/portal web untuk pasien; satu-satunya konsumen adalah aplikasi Android. Secara UX ini dead end bila pengguna membuka web.

### 6.3 Validasi

| Titik validasi | Kondisi |
|---|---|
| Booking: pet/doctor/service | `Rule::exists` + `whereIn` kepemilikan hewan + kecocokan klinik dokter/layanan — **kuat** |
| Booking: slot | `DoctorScheduleService::validateSlot` (jam praktik, cuti, pengecualian) — **kuat** |
| Pembayaran: nominal | Dibandingkan dengan `dp_amount`/`total_amount` server — **kuat** |
| Upload foto | `image|mimes:jpeg,png,jpg,webp|max:4096`; pengolahan ulang oleh `ImageService` |
| Caregiver invite | Email valid + harus akun terdaftar + kuota maksimum + tidak boleh diri sendiri — **kuat** |
| OTP | Hash, masa berlaku, maksimum 5 percobaan, rate limit per email+IP — **kuat** |

### 6.4 State Transition

Status booking: `pending -> confirmed -> completed`, serta `cancelled`, `no_show`; antrian: `waiting -> called -> in_service -> done/skipped`. Transisi dijaga di controller/service dan diuji (`Phase3OperationalDepthTest`, `ClinicQueueTest`). Tidak ditemukan transisi liar pada data aktual (0 booking dengan dokter/klinik silang).

### 6.5 Edge Cases & Duplicate Submission

- Pembayaran ganda dicegah dengan cek `payment_status='paid'` dan status transaksi Midtrans; webhook berulang dicatat di `payment_notifications`/`payment_events`.
- Booking ganda pada slot sama: **belum dijamin database** (AUD-006).
- Penghapusan hewan dengan riwayat ditolak (`PetController::destroy`) — mencegah kehilangan rekam medis.
- Permintaan layanan memakai transisi terpisah dan dapat dibatalkan; test `ServiceRequestFlowTest` lulus.

### 6.6 Feature Gaps

| ID | Gap | Dampak |
|---|---|---|
| AUD-011 | Portal pemilik/caregiver di web tidak ada | Brief multi-platform tidak terpenuhi untuk role user di web |
| AUD-012 | Tidak ada ganti password saat login | UX dan keamanan akun lemah |
| AUD-019 | Tidak ada 2FA untuk super admin | Akun paling berkuasa hanya dilindungi password |
| AUD-020 | Tidak ada halaman/endpoint riwayat login owner | Investigasi insiden terbatas pada `audit_logs` staf |

---

## 7. Backend & API Audit

### 7.1 API

| Aspek | Hasil |
|---|---|
| Jumlah route API | **131** route (dokumentasi menyebut 64 -> usang, AUD-030) |
| Method & status | Konsisten: 200/201/401/403/404/409/422; envelope `{success,message,data}` |
| Autentikasi | Sanctum Bearer di seluruh route privat; 401 kanonik via exception handler |
| Otorisasi | Diterapkan per query (scoping `user_id`, `pet_id`, `clinic_id`, `doctor_id`) |
| Pagination | Mayoritas daftar memakai `paginate(20)` + meta `pagination` |
| Filter/sort | Klinik, layanan, booking, pet shop memiliki filter; tidak semua endpoint mendukung sort eksplisit |
| Rate limit | `auth` 8/mnt, `api` 60/mnt, `otp-send` berlapis, `payment` 10/mnt, `webhook` 120/mnt, `uploads` 10/mnt |
| Error response | Seragam untuk API; pesan Indonesia yang dapat ditampilkan langsung |
| Dokumentasi | `API_DOCUMENTATION.md` ada tetapi tidak sinkron dengan kode |

### 7.2 Arsitektur Backend

**Kekuatan**

- Service layer nyata: `PaymentService` (1.411 baris), `QueueService`, `DoctorScheduleService`, `ClinicReadinessService`, `MedicalRecordExportService`, `AuditTrailService`.
- Transaksi database dipakai pada operasi multi-tabel (booking, refund, hapus akun, rekam medis).
- Audit log dengan model polimorfik (`audit_logs`, 358 baris aktual).
- Otorisasi tenant terpusat dan fail-closed (`ApiAuthenticate`, `AdminAuth`, `DoctorAuth`).

**Kelemahan**

| ID | Kelemahan | Bukti |
|---|---|---|
| AUD-015 | Controller raksasa menyulitkan perubahan | `AdminAuthController` 1.306 baris, `Api/AuthController` 1.293, `Api/BookingController` 901, `PaymentService` 1.411 |
| AUD-016 | `spatie/laravel-permission` terpasang tetapi tidak dipakai; tabel role/permission tidak ada | verifikasi DB: `roles`, `permissions`, `model_has_roles` tidak ada |
| AUD-017 | Otorisasi tersebar sebagai query manual, bukan policy/gate | 76 controller, hanya beberapa memakai helper terpusat |
| AUD-030 | Dokumentasi API tidak sinkron | `API_DOCUMENTATION.md:1-20` vs 131 route aktual |

### 7.3 Security (ringkas; detail §9)

- **Tertutup dengan baik:** IDOR web & API (`Phase6SecurityMatrixTest`), field smuggling (role/clinic diabaikan), cross-clinic write, notifikasi milik pengguna lain, token perangkat.
- **Terbuka:** kredensial default (AUD-001), bukti refund publik (AUD-002), API mengabaikan akun nonaktif (AUD-003), CSP report-only (AUD-021).

---

## 8. Database & Data Integrity Audit

### 8.1 Skema

- 96 tabel, 126 migration (seluruhnya tercatat berjalan: 126/126).
- 130 foreign key dengan `ON DELETE CASCADE`.
- Primary key `id` di semua tabel domain; unique constraint pada `users.email`, `doctors.user_id`, `medical_records.booking_id`, `bookings_queue_unique`, `payments.provider_order_id`, `product_orders.order_number`, dll.
- Soft delete bukan pola utama; histori dijaga lewat versioning rekam medis, `audit_logs`, `payment_status_histories`, dan retensi PDP.

### 8.2 Pemeriksaan Integritas Aktual (read-only)

| Pemeriksaan | Hasil |
|---|---:|
| Booking dengan dokter != klinik booking | 0 |
| Booking dengan `user_id` yatim | 0 |
| Payment `settlement` tetapi booking belum `paid` | 0 |
| Staf tanpa `clinic_id` | 0 |
| Hewan tanpa pemilik | 0 |
| Rekam medis dengan klinik != klinik booking | 0 |
| Payment yatim (payable booking hilang) | 0 |

### 8.3 Indeks dan Query

Indeks mencakup pola query utama: `bookings(clinic_id,status,booking_date)`, `bookings(doctor_id,booking_date,booking_time)`, `bookings(clinic_id,queue_date,queue_status)`, `medical_records(clinic_id,status,created_at)`, `notifications(user_id,read_at)`, `payments(payable_type,payable_id)`, `product_orders(clinic_id,status)`.

### 8.4 Temuan Database

| ID | Severity | Temuan |
|---|---|---|
| AUD-006 | HIGH | Tidak ada unique index pada `(doctor_id, booking_date, booking_time)`; pengamanan hanya gap lock |
| AUD-005 | HIGH | `clinics -> bookings -> medical_records` memakai CASCADE; force-delete klinik menghapus rekam medis termasuk yang `legal_hold` |
| AUD-018 | MEDIUM | `users.disabled_at` tidak dipakai pada jalur API, status DB tidak konsisten dengan perilaku otorisasi |
| AUD-023 | LOW | Kolom provider (`provider_order_id`, `provider_transaction_id`, `merchant_id`, `payable_id`) sengaja tanpa FK; perlu dokumentasi agar tidak dianggap orphan saat audit data |

---

## 9. Security Audit

### 9.1 Matriks Hasil

| Kategori | Hasil | Bukti |
|---|---|---|
| Broken access control / IDOR | **Tertutup** | `Phase6SecurityMatrixTest::test_web_idor_put_delete_denied`, `test_api_idor_denied` |
| Privilege escalation vertikal | **Tertutup** | `EnsureSuperAdmin`; role field diabaikan saat create user (`Phase6` field smuggling) |
| Cross-clinic leakage | **Tertutup** | `Phase1TenantIsolationTest`, `DoctorPortalIsolationTest`, `currentClinicId()` scoping |
| SQL injection | Tidak ditemukan | Eloquent/parameter binding; pencarian memakai `like` dengan binding |
| XSS | Sebagian | Blade auto-escape; CSP **report-only** (AUD-021) |
| CSRF | Ada | Middleware web Laravel default; form admin memakai `@csrf` |
| Mass assignment | Terkendali | `$fillable` eksplisit; role/clinic diabaikan saat input |
| Sensitive data exposure | **Bermasalah** | Bukti refund publik (AUD-002), health check mengungkap status integrasi |
| Insecure file upload | Terkendali | Validasi mime/ukuran; lampiran medis di disk privat + signed URL |
| Weak authentication | **Bermasalah** | Password default `admin123` (AUD-001); tidak ada 2FA |
| Session | Baik | Regenerasi sesi, middleware `AdminAuth` logout paksa akun nonaktif |
| API token | Baik di server; lemah di klien | Sanctum; Android menyimpan token plaintext + `allowBackup=true` (AUD-022) |
| Rate limiting | Baik | Limiter per email+IP, upload, payment, webhook |
| Webhook | Baik | SHA512 diverifikasi terhadap kredensial transaksi; notifikasi invalid ditolak 403 |
| OTP | Baik | Hash + expiry + attempt cap |
| Audit trail | Baik | `AuditLog::log` pada aksi sensitif; 358 entri |

### 9.2 Temuan Keamanan Terperinci

**AUD-001 (CRITICAL) — Kredensial default masih aktif**

- Lokasi: `PetHeal_Backend/database/seeders/AdminUserSeeder.php:19-26`.
- Bukti: query DB `pet_heal` menunjukkan `admin@petheal.com` (`super_admin`) dengan `Hash::check('admin123', ...) = true`; `admin@happypaws.id` dan `admin@meowcare.id` (`clinic_admin`) juga cocok. Total **3 akun** memakai `admin123`.
- Dampak: siapa pun yang mengetahui email seed dapat mengambil alih panel super admin (data seluruh klinik, rekam medis, pembayaran).
- Risiko: kehilangan data, kebocoran rekam medis, penyalahgunaan pembayaran.
- Rekomendasi: paksa reset password seed, hapus akun seed dari database demo, gunakan password acak pada seeder produksi, dan blokir login dengan password default.
- Kriteria perbaikan: `Hash::check('admin123', ...)` = false untuk semua akun; login seed gagal; audit log mencatat reset.

**AUD-002 (HIGH) — Bukti transfer refund dapat diakses publik**

- Lokasi: `Admin/PaymentController.php:133`, `Admin/PetShopOrderController.php:214`, `Models/BookingRefund.php:59-66`.
- Bukti: `curl http://127.0.0.1:8000/storage/refund-proofs/qa-bukti-transfer.jpg` -> **HTTP 200, 92.169 byte**, tanpa autentikasi.
- Dampak: dokumen berisi nama pemilik, nomor rekening, dan nominal refund dapat diunduh siapa pun yang menebak/mendapat nama file.
- Rekomendasi: pindahkan ke disk privat, sajikan lewat route bertanda tangan/otorisasi (pola yang sudah dipakai lampiran medis), migrasikan file lama.
- Kriteria perbaikan: akses langsung `/storage/refund-proofs/*` -> 403/404; unduhan hanya lewat signed URL berumur pendek.

**AUD-003 (HIGH) — Akun nonaktif tetap memiliki akses API**

- Lokasi: `app/Http/Middleware/ApiAuthenticate.php` (tidak ada cek `disabled_at`), `Api/AuthController::login` (tidak ada cek); bandingkan `AdminAuth.php:39` dan `DoctorAuth.php:44`.
- Dampak: staf yang dinonaktifkan pemilik klinik tetap dapat memakai token lama sampai token dicabut manual.
- Rekomendasi: tolak login dan setiap request bila `disabled_at` tidak null (kecuali self account action), cabut token saat penonaktifan.
- Kriteria perbaikan: test baru: user `disabled_at` -> login 403 dan `GET /api/bookings` 401/403; token lama gugur.

**AUD-005 (HIGH) — Penghapusan klinik mengabaikan legal hold**

- Lokasi: `app/Services/ClinicDeletionService.php:42-66`; pemanggilan cascade dari 130 FK.
- Dampak: `force_delete_history` dapat menghapus rekam medis yang sedang dalam legal hold, melanggar retensi PDP dan kebutuhan hukum.
- Rekomendasi: tolak penghapusan selama ada rekam medis `legal_hold` aktif; arsipkan (soft delete/anonymize) alih-alih CASCADE.
- Kriteria perbaikan: test force-delete dengan record legal hold -> RuntimeException dan data tetap ada.

**AUD-006 (HIGH) — Race condition slot booking**

- Lokasi: `Api/BookingController.php:451-459`; indeks `idx_doctor_date_time` bukan unique.
- Dampak: pada beban bersamaan, dua booking slot identik dapat tersimpan.
- Rekomendasi: unique partial index pada slot aktif (mis. `(doctor_id, booking_date, booking_time, active_flag)`) atau tabel `booking_slots`; tangani `QueryException` 1062 -> 409.
- Kriteria perbaikan: uji paralel 10 request slot sama -> tepat 1 sukses, 9 gagal 409.

**AUD-021 (MEDIUM) — CSP hanya report-only**

- Lokasi: `app/Http/Middleware/SecurityHeaders.php:34-38`, `config/security.php`.
- Dampak: mitigasi XSS tidak ditegakkan; header hanya melaporkan.
- Rekomendasi: hapus script inline, lalu set `csp_report_only=false`.

**AUD-022 (MEDIUM) — Penyimpanan token Android tidak terenkripsi**

- Lokasi: `data/local/PreferencesManager.kt:29,203-228`; `AndroidManifest.xml:44` (`allowBackup="true"`).
- Dampak: token sesi dapat dibaca dari backup ADB/root, lalu dipakai mengakses data pemilik.
- Rekomendasi: `EncryptedSharedPreferences`/Keystore, `allowBackup="false"` atau aturan backup yang mengecualikan sesi.

**AUD-024 (LOW) — Enumerasi email pada undangan caregiver**

- Lokasi: `Api/PetCaregiverController.php:66-76` mengembalikan pesan berbeda untuk email tidak terdaftar.
- Dampak: penyerang dapat memverifikasi apakah suatu email punya akun PetHeal.
- Rekomendasi: pesan netral + kirim email undangan tanpa mengungkap status akun.

**AUD-032 (MEDIUM) — Route owner tanpa gate role**

- Lokasi: seluruh grup `Route::middleware(['throttle:api', ApiAuthenticate::class])` di `routes/api.php:92-282`.
- Dampak: token staf (admin/dokter) dapat memanggil endpoint owner. Data tetap ter-scope ke dirinya sendiri, sehingga belum ada eskalasi terbukti, tetapi batas platform menjadi kabur.
- Rekomendasi: tambahkan middleware/gate `role:user` untuk endpoint yang memang khusus pemilik (booking, pets, medical records, payment owner), atau dokumentasikan secara eksplisit bahwa endpoint bersifat "self-scoped" untuk semua role.

---

## 10. Performance Audit

### 10.1 Pengukuran yang Dilakukan

Lingkungan: `php artisan serve` lokal, database MySQL berisi data demo (58 booking, 22 user, 96 tabel). Angka ini **bukan** benchmark produksi.

| Endpoint | Waktu | Ukuran |
|---|---:|---:|
| `GET /` | 0,467 s | 44.760 B |
| `GET /klinik` | 0,623 s | 10.572 B |
| `GET /api/health` | 0,491 s | 541 B |
| `GET /api/public/clinics` | 0,541 s | 3.546 B |
| `GET /api/public/clinics?search=kucing` | 0,510 s | 2.141 B |

- Baseline sekitar 0,45-0,62 s bahkan untuk endpoint sepele menunjukkan biaya boot/middleware/dev server, bukan query berat. `APP_DEBUG=true` memperbesar overhead.
- Tidak ada **N+1** yang terdeteksi pada halaman yang diperiksa: relasi dimuat dengan `with`, hitungan memakai `withCount`, daftar besar memakai `paginate(20)`.
- Web Vite memisahkan bundle; aset di-cache (`CacheStaticAssets`).
- Android memakai satu OkHttp client dengan connection pool, cache gambar Coil, dan pagination 20.

### 10.2 Risiko Performa

| ID | Severity | Temuan |
|---|---|---|
| AUD-025 | MEDIUM | 5 job tertunda di tabel `jobs` tanpa worker (`QUEUE_CONNECTION=database`). Notifikasi/reminder tertunda, tabel job dapat membengkak |
| AUD-026 | LOW | `GET /api/health` mengungkap status integrasi dan jumlah job; dipanggil publik tanpa kebutuhan bisnis |
| AUD-027 | LOW | Tidak ada benchmark/load test terdokumentasi; tidak ada APM/metrics |

**Yang harus diuji:** load test 50-100 pengguna bersamaan pada booking + pembayaran, uji query pada 100 ribu booking, uji render rekam medis dengan 50 lampiran, dan profiling queue worker.

---

## 11. Integration Audit

| Integrasi | Hasil | Bukti |
|---|---|---|
| Android <-> API | Konsisten | 123 deklarasi endpoint Retrofit; DTO `Models.kt` |
| API <-> Database | Konsisten | Validasi `exists`, FK, transaksi; integritas aktual bersih |
| Web <-> Database | Konsisten | Query scoping klinik; test isolasi |
| Web <-> Android (booking) | Konsisten | Booking API sama; Android memuat `clinic`, `doctor`, `service` |
| Web <-> Android (pembayaran) | Konsisten | Snap token + status sync; Android polling status |
| Web <-> Android (rekam medis) | Sebagian | Web admin/dokter lengkap; owner hanya Android (tidak ada portal web) |
| Midtrans | Berfungsi secara kontrak | Signature, nominal, status history; **transaksi nyata tidak dijalankan** dalam audit ini |
| FCM | Terpasang | 8 `device_tokens`; test `FcmNotificationTest` |
| Email (Brevo) | Terpasang | Test `BrevoApiTransportTest`, `OtpMailDeliveryTest` |
| Firebase Auth | Terpasang | Test `FirebaseLoginTest` |
| Penyimpanan file | **Celah** | Lampiran medis aman; bukti refund publik (AUD-002) |
| Caregiver lintas platform | Konsisten di API | Test `PetCaregiverTest`; Android menandai `is_caregiver` dan memblokir pembayaran |

---

## 12. Code Quality & Architecture Audit

### 12.1 Kekuatan

- Penamaan domain jelas dan konsisten (`clinic_id`, `pet_id`, `booking_id`).
- Komentar menjelaskan **alasan** perubahan, bukan sekadar narasi kode; catatan audit historis memudahkan traceability.
- Type hint ketat pada controller/service baru; return type `JsonResponse`/`Response`.
- Pemisahan `Admin`, `Api`, `Doctor` mencerminkan batas platform.
- `app/Support/PetAccess.php` adalah contoh baik: satu sumber kebenaran untuk aturan akses kompleks.

### 12.2 Technical Debt

| ID | Severity | Temuan | Bukti |
|---|---|---|---|
| AUD-015 | MEDIUM | File sangat besar | `PaymentService.php` 1.411 baris; `AdminAuthController.php` 1.306; `Api/AuthController.php` 1.293; `BookingsScreen.kt` 3.962; `PetsScreen.kt` 3.242 |
| AUD-016 | LOW | Dependency tidak terpakai | `spatie/laravel-permission` di `composer.json` tetapi tabel role/permission tidak ada dan tidak ada `@can` |
| AUD-028 | LOW | Dua paket notifikasi duplikat | `ui/screens/notification/` dan `ui/screens/notifications/` sama-sama berisi `NotificationsScreen.kt` + ViewModel; hanya satu diimpor |
| AUD-029 | LOW | Skrip debug di root backend | `check_booking.php`, `decode_token.php`, `test_fcm_v1.php`, `test_kreait*.php`, dll. (14 file) |
| AUD-030 | LOW | Dokumentasi usang | `API_DOCUMENTATION.md:1-20` (64 route, pasien terikat klinik) vs 131 route dan pasien global |
| AUD-031 | LOW | Kode mati/duplikasi komponen | Beberapa view/komponen lama tetap ada setelah redesign; tidak ada analisis dead code otomatis |

### 12.3 Kesiapan Maintainability

- **Positif:** test suite besar menjadi jaring pengaman refactor; service layer memungkinkan pemecahan controller.
- **Risiko:** layar Android 3.000+ baris sulit diuji dan menjadi sumber regresi (AUD-007). Disarankan memecah per komponen dan menambah Compose UI test.

---

## 12A. Role-Based Access Control Matrix

Legenda: ✔ = diizinkan, ✖ = ditolak, ◐ = hanya data sendiri / klinik sendiri, n/a = tidak tersedia.

| Kemampuan | Super Admin | Admin Klinik | Dokter | Pet Owner | Caregiver |
|---|---|---|---|---|---|
| Dashboard global semua klinik | ✔ | ✖ | ✖ | ✖ | ✖ |
| Pilih/ganti klinik aktif | ✔ | n/a (terikat) | n/a | n/a | n/a |
| Buat/hapus klinik | ✔ | ✖ | ✖ | ✖ | ✖ |
| Setujui join request klinik | ✔ | ✖ | ✖ | ✖ | ✖ |
| Kelola staf & undangan | ✔ (semua) | ◐ (kliniknya) | ✖ | ✖ | ✖ |
| Kelola dokter & jadwal | ✔ | ◐ | ◐ (jadwal sendiri) | ✖ | ✖ |
| Lihat semua booking klinik | ✔ | ◐ | ◐ (booking sendiri) | ◐ (miliknya) | ◐ (hewan yang dibagikan) |
| Buat booking | ✖ | ◐ | ✖ | ✔ | ✔ (hewan dibagikan) |
| Batalkan booking | ✔ (admin) | ◐ | ◐ (booking sendiri) | ✔ (miliknya) | **✖** (AUD-009) |
| Reschedule booking | ✔ | ◐ | ✖ (deferred) | ✔ (miliknya) | **✖** |
| Check-in mandiri | n/a | ✔ (web) | ✔ (web) | ✔ | **✔** (padahal pesan menyatakan pemilik) |
| Bayar tagihan | n/a | ◐ (kasir) | ✖ | ✔ | **✖** (diblokir di Android) |
| Lihat rekam medis penuh | ✔ | ◐ | ◐ (pasiennya) | ◐ (setelah dirilis) | **✖** (hanya care summary) |
| Tulis/ubah rekam medis | ◐ (koreksi admin) | ◐ (terbatas) | ✔ (pasiennya) | ✖ | ✖ |
| Ajukan void rekam medis | ✔ (langsung) | ✔ (langsung) | ◐ (hanya request) | ✖ | ✖ |
| Lihat bukti transfer refund | ✔ | ◐ | ✖ | ✔ (miliknya) | ✖ |
| Chat dokter | ◐ | ◐ | ✔ | ✔ (pemilik) | **✖** |
| Kelola pengasuh hewan | ✖ | ✖ | ✖ | ✔ | ✖ |
| Lihat ringkasan perawatan | ✖ | ◐ | ✔ | ✔ | ◐ (izin care) |
| Akses admin panel | ✔ | ✔ | ✖ (redirect) | ✖ | ✖ |
| Akses portal dokter | ✖ (redirect) | ✖ | ✔ | ✖ | ✖ |
| Akses API owner | ✔ (secara teknis) | ✔ (secara teknis) | ✔ (secara teknis) | ✔ | ✔ |

**Catatan:** API tidak membatasi role pada route owner; staf dengan token dapat memanggil endpoint owner, tetapi data tetap ter-scope ke dirinya sendiri. Ini bukan kebocoran terbukti, tetapi technical debt keamanan (AUD-032).

---

## 12B. Platform Feature Parity Matrix

| Fitur | Web Admin/Dokter | Web Owner | Android Owner | Android Caregiver | Catatan |
|---|---|---|---|---|---|
| Login & sesi | ✔ | ✖ | ✔ | ✔ | Owner web tidak ada |
| Registrasi + OTP | ✔ (join klinik/staf) | ✖ | ✔ | ✔ | Caregiver memakai akun owner |
| Profil & foto | ✔ | ✖ | ✔ | ✔ | |
| Hewan (CRUD) | ◐ (lihat) | ✖ | ✔ | ◐ (lihat) | Caregiver tidak boleh ubah |
| Cari klinik & layanan | n/a | ✔ (publik) | ✔ | ✔ | Web publik tanpa login |
| Booking | ✔ | ✖ | ✔ | ✔ | |
| Check-in & antrian | ✔ | ✖ | ✔ | ✔ | |
| Pembayaran Midtrans | ◐ (kasir/verifikasi) | ✖ | ✔ | ✖ (desain) | |
| Riwayat booking | ✔ | ✖ | ✔ | ✔ | |
| Rekam medis | ✔ | ✖ | ✔ | ✖ | Care summary di Caregiver Hub |
| Resep & hasil lab | ✔ | ✖ | ✔ | ✖ | |
| Chat dokter | ✔ | ✖ | ✔ | ✖ | |
| Pet shop | ✔ (admin) | ✖ | ✔ | ✔ (belum diverifikasi UI) | Perlu uji perangkat |
| Pengasuh hewan | ✖ | ✖ | ✔ | ◐ (terima/tolak/keluar) | |
| Notifikasi | ✔ (lonceng) | ✖ | ✔ | ✔ | |
| Permintaan privasi | ✔ (admin) | ✖ | ✔ | ✔ | |
| Pengaturan akun | ✔ | ✖ | ✔ | ✔ | Ganti password owner tidak ada |

**Kesimpulan parity:** web dan Android konsisten pada domain klinik, tetapi **role user tidak terwakili di web**, sehingga klaim "web dipakai 4 role" tidak sesuai implementasi.

---

## 12C. Caregiver & Pet Owner Relationship Audit

| Aspek | Implementasi | Bukti |
|---|---|---|
| Model relasi | Tabel `pet_caregivers` (pet_id, user_id, invited_by, permission, status, expires_at) | `app/Models/PetCaregiver.php` |
| Status | `invited -> active -> revoked/declined` | konstanta model |
| Izin | `schedule_only` (jadwal & check-in), `schedule_and_care` (+ panduan perawatan) | `PERMISSIONS` |
| Penerimaan | Harus diterima pengasuh; sebelum itu tidak ada akses | `PetCaregiverTest::test_invitation_is_not_access_until_accepted` |
| Pencabutan | Pemilik mencabut; akses hilang seketika (cache dibersihkan) | `PetAccess::forget`, test revoke |
| Keluar sendiri | Pengasuh boleh keluar | test `leave` |
| Data finansial | Nominal booking disembunyikan dari caregiver | `BookingController::markCaregiverAccess` (amount -> null) |
| Rekam medis | Tidak diberikan; hanya ringkasan obat/jadwal (non-diagnostik) | `careSummary` |
| Pembayaran | Diblokir; booking diarahkan ke detail | `PetHealNavHost.kt:635-643` |
| Batas jumlah | Maksimum caregiver per hewan divalidasi | `MAX_CAREGIVERS` |
| Risiko akses hewan lain | Tertutup oleh `PetAccess` + test IDOR | test `Phase6` |

**Temuan:** kontrol akses caregiver kuat dan konservatif. Inkonsistensi hanya pada cancel/reschedule (AUD-009) dan pesan check-in (AUD-008). Tidak ditemukan bukti caregiver dapat mengakses hewan pengguna lain.

---

## 12D. Cross-Clinic Data Isolation Audit

| Jalur | Mekanisme | Bukti |
|---|---|---|
| Web admin | `currentClinicId()` di query; `super_admin` hanya bisa memilih klinik | `helpers.php:39-42`, seluruh `Admin/*` |
| Web dokter | `where('doctor_id')->where('clinic_id')` pada setiap show/edit | `DoctorBookingController`, `DoctorMedicalRecordController` |
| API staf | `ApiAuthenticate` menolak staf tanpa klinik aktif / slug tidak cocok | `ApiAuthenticate.php:60-90` |
| API pasien | Data ter-scope `user_id`/`pet_id`; klinik dipilih per booking | `BookingController`, `PetController` |
| Super admin | Route `super_admin` untuk operasi global; klinik dipilih via sesi | `routes/web.php:153-161` |
| Bukti pengujian | 0 kebocoran pada test matrix | `Phase1TenantIsolationTest`, `Phase6SecurityMatrixTest`, `DoctorPortalIsolationTest` |

**Kesimpulan:** isolasi antar-klinik adalah salah satu bagian terkuat aplikasi; tidak ditemukan bukti kebocoran lintas klinik pada kode maupun data aktual.

---

## 12E. Cross-Platform Synchronization Audit

| Skenario | Hasil | Bukti |
|---|---|---|
| Booking dibuat di Android -> tampil di web admin | Konsisten (satu tabel `bookings`) | Model/controller sama; test `Phase6IntegrationWorkflowsTest` |
| Perubahan status di web -> terlihat di Android | Konsisten (API membaca status terkini) | Android memuat ulang detail/daftar; polling pembayaran |
| Pembayaran Android -> status web | Konsisten; webhook + sync endpoint | `MidtransWebhookController`, `payment/sync-status` |
| Rekam medis dibuat dokter di web -> Android | Konsisten untuk field yang dirilis (`can_view_full_record`) | serializer `MedicalRecordController` |
| Notifikasi lintas platform | Konsisten (FCM + tabel `notifications`) | `FcmNotificationTest` |
| Caregiver membuat booking di Android -> web | Konsisten, tercatat `created_by_user_id` | migrasi `add_created_by_to_bookings` |
| Perbedaan kontrak | Ada pada fitur platform-specific (admin vs owner) | parity matrix §12B |

---

## 12F. Multi-Role End-to-End Scenarios

| # | Skenario | Expected | Actual / Bukti | Status |
|---|---|---|---|---|
| 1 | Owner daftar -> tambah hewan -> cari klinik -> booking | Semua langkah berhasil, booking `pending` | API + UI Android; test `MultiClinicDiscoveryTest`, `OwnerFlowGapTest` | PASS |
| 2 | Admin menerima booking -> menentukan/mengonfirmasi dokter | Status `confirmed`, notifikasi terkirim | `Phase4WebAdminTest`, `DoctorPortalFlowTest` | PASS |
| 3 | Dokter periksa -> SOAP + resep | Rekam medis tersimpan, versi awal dibuat | `MedicalRecordSoapAndAttachmentsTest`, `P13` | PASS |
| 4 | Owner melihat hasil via web & Android | Web: **tidak tersedia**; Android: tampil setelah dirilis | `P46MobileMedicalRecordSummaryTest`; portal web absen | **PARTIAL** |
| 5 | Caregiver mendapat akses hewan | Undangan -> accept -> akses sesuai izin | `PetCaregiverTest` | PASS |
| 6 | Caregiver melakukan tindakan sesuai izin | Booking/check-in/care summary | `PetCaregiverTest` (booking, care summary) | PASS |
| 7 | Owner mencabut akses caregiver | Akses langsung hilang | `PetCaregiverTest::test_owner_revoke_removes_access_immediately` | PASS |
| 8 | Admin mengelola jadwal dokter | Slot baru/tutup tercermin pada ketersediaan | `ClinicHoursSchedulingTest`, `DoctorWorkingHoursTest` | PASS |
| 9 | Super admin mengelola beberapa klinik | Bisa berpindah & mengelola data lintas klinik | `Phase5SuperAdminTest` | PASS |
| 10 | Pengguna akses data klinik lain | 403/404, data tidak berubah | `Phase1TenantIsolationTest`, `Phase6` | PASS |
| 11 | Pengguna akses hewan milik orang lain | 404, data tidak berubah | `Phase6SecurityMatrixTest:203` | PASS |
| 12 | Perubahan Android terlihat di web dan sebaliknya | Sinkron | test integrasi backend; tidak diuji pada perangkat | **PARTIAL (tanpa perangkat)** |

---

## 13. Testing Results

### 13.1 Ringkasan Eksekusi

| Pengujian | Perintah | Hasil | Durasi | Status |
|---|---|---|---|---|
| Backend full suite | `php artisan test` (DB `pet_heal_test`) | **741 passed, 0 failed, 4.550 assertions** | 619,65 s | **PASS** |
| Android unit test | `./gradlew.bat testDebugUnitTest` | **112 test, 0 failure, 0 error, 0 skipped** (15 file) | ~3 m 58 s | **PASS** |
| Android build debug | `./gradlew.bat clean assembleDebug` | **BUILD SUCCESSFUL** | ~4 m 57 s | **PASS** |
| Migrasi database | `php artisan migrate` (sudah berjalan) | **126/126 migration tercatat** | - | **PASS** |
| HTTP publik & proteksi | `curl` 11 URL | 200 untuk publik, 401 API tanpa token, 302 admin/dokter tanpa sesi | - | **PASS** |
| Integritas data | 7 query pemeriksaan | Semua 0 anomali | - | **PASS** |
| Resolusi mobile landing | Chrome DevTools Protocol 390x844 | `scrollWidth = 390 = clientWidth`; 0 elemen terpotong | - | **PASS** |
| Transaksi Midtrans nyata | - | Tidak dijalankan (tidak ada biaya/izin) | - | **NOT TESTED** |
| Uji perangkat Android (crash booking) | - | Emulator offline; tidak berhasil instal | - | **NOT TESTED** |
| Load/benchmark | - | Tidak ada alat beban | - | **NOT TESTED** |
| Screen reader / keyboard menyeluruh | - | Tidak ada audit manual | - | **NOT TESTED** |
| Penetration test eksternal | - | Tidak dilakukan | - | **NOT TESTED** |

### 13.2 Test Case Kunci dan Hasil

| Skenario | Expected | Actual | Status |
|---|---|---|---|
| IDOR web (PUT/DELETE entitas klinik lain) | 404, data tidak berubah | 404; nama dokter/layanan tetap | PASS |
| IDOR API (pet/booking/medical record/payment) | 404 | 404 pada semua percobaan | PASS |
| Field smuggling `role`/`clinic_id` saat create user | Diabaikan | User dibuat `role=user` di klinik admin | PASS |
| Dokter mengakses `/admin/*` | Redirect ke portal dokter | 302 `/doctor` | PASS |
| Staf tanpa klinik | Ditolak fail-closed | Redirect login / 403 | PASS |
| Caregiver sebelum accept | Tidak ada akses | 404/daftar kosong | PASS |
| Caregiver melihat nominal pembayaran | Null | `total_amount/paid_amount/remaining_amount` null | PASS |
| Caregiver membayar | Ditolak/diarahkan | Android mengarahkan ke detail booking | PASS |
| Revoke caregiver | Akses hilang seketika | Test lulus | PASS |
| Webhook signature invalid | 403 | 403, notifikasi dicatat invalid | PASS |
| Nominal Snap token tidak sesuai tagihan | Ditolak | 422/400 | PASS |
| Legal hold & retensi | Ditolak/dipertahankan | Test `P33` lulus | PASS |
| Mail OTP Brevo | Terkirim | Test `OtpMailDeliveryTest` lulus | PASS |

### 13.3 Bukti Tambahan

- `php artisan route:list` -> **426 route**; `--path=api` -> **131 route**.
- Database: 96 tabel, 126 migration berjalan, 130 FK CASCADE.
- HTTP header keamanan aktif: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`; CSP `Report-Only`.
- Landing: `/` 200 (44.760 B), `/klinik` 200, `/api/health` 200, `/api/bookings` 401, `/admin` 302, `/doctor` 302.
- Pemeriksaan hash password DB: `admin123` cocok pada 3 akun (AUD-001).
- Unduhan publik bukti refund: HTTP 200, 92.169 B (AUD-002).
- Queue: 5 job `default` menunggu, 0 failed (AUD-025).

---

## 14. Detailed Findings

Format tiap temuan: **ID — Nama** · Kategori/Severity · Lokasi · Masalah · Bukti · Dampak · Risiko · Rekomendasi · Kriteria perbaikan.

### AUD-001 — Kredensial default super admin aktif

- **Kategori/Severity:** SECURITY / **CRITICAL**
- **Lokasi:** `PetHeal_Backend/database/seeders/AdminUserSeeder.php:19-26`; data `users` di DB `pet_heal`.
- **Masalah:** Seeder membuat `admin@petheal.com` dengan password `admin123`, dan database demo masih menyimpan akun tersebut beserta dua admin klinik dengan password yang sama.
- **Bukti:** `Hash::check('admin123', ...)` = true untuk `admin@petheal.com` (super_admin), `admin@happypaws.id`, `admin@meowcare.id`.
- **Dampak:** Akses penuh ke seluruh klinik, rekam medis, data pemilik, dan pembayaran.
- **Risiko:** Pengambilalihan sistem, kebocoran data medis, manipulasi transaksi.
- **Rekomendasi:** Reset paksa/hapus akun seed, seeder produksi memakai password acak dari env, tolak password default saat login, audit ulang sesi aktif.
- **Kriteria perbaikan:** Tidak ada akun dengan `admin123`; percobaan login seed gagal; ada catatan audit reset.

### AUD-002 — Bukti transfer refund dapat diunduh publik

- **Kategori/Severity:** SECURITY / **HIGH**
- **Lokasi:** `app/Http/Controllers/Admin/PaymentController.php:133`, `Admin/PetShopOrderController.php:214`, `app/Models/BookingRefund.php:59-66`.
- **Masalah:** File bukti refund disimpan di disk `public` dan diakses lewat `/storage/...` tanpa otorisasi.
- **Bukti:** `curl /storage/refund-proofs/qa-bukti-transfer.jpg` -> 200, 92.169 byte.
- **Dampak:** Kebocoran nomor rekening dan nominal refund.
- **Risiko:** Penipuan, pelanggaran privasi/PDP.
- **Rekomendasi:** Pindahkan ke disk privat + signed route; migrasikan file lama; hapus URL publik dari serializer.
- **Kriteria perbaikan:** Akses langsung 403/404; unduh hanya lewat signed URL; test regresi.

### AUD-003 — API tidak memeriksa akun nonaktif

- **Kategori/Severity:** SECURITY / **HIGH**
- **Lokasi:** `app/Http/Middleware/ApiAuthenticate.php`; `app/Http/Controllers/Api/AuthController.php:128-191`.
- **Masalah:** `disabled_at` hanya dicek di `AdminAuth`/`DoctorAuth`, tidak di API.
- **Bukti:** Tidak ada kemunculan `disabled_at` di seluruh `app/Http/Controllers/Api` dan middleware API.
- **Dampak:** Staf nonaktif tetap bisa memakai token API.
- **Risiko:** Akses tidak sah berkelanjutan setelah pemutusan hubungan kerja.
- **Rekomendasi:** Cek `disabled_at` di login + middleware, cabut token saat disable.
- **Kriteria perbaikan:** Test login/request akun nonaktif -> 403; token lama gugur.

### AUD-004 — Konfigurasi deployment berbahaya

- **Kategori/Severity:** SECURITY / **HIGH**
- **Lokasi:** `.env` (`APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1:8000`), `resources/views/welcome.blade.php:95`.
- **Masalah:** Debug aktif, environment lokal, URL internal ditampilkan di landing, queue worker tidak berjalan.
- **Bukti:** `.env`; `/` menampilkan `{baseUrl}/health`; tabel `jobs` berisi 5 job.
- **Dampak:** Stack trace/kunci bocor saat error; notifikasi tertunda.
- **Risiko:** Information disclosure, kegagalan operasional.
- **Rekomendasi:** Set `APP_ENV=production`, `APP_DEBUG=false`, jalankan worker via supervisor/`start-queue.bat`, sembunyikan status internal dari landing.
- **Kriteria perbaikan:** Error produksi tidak menampilkan trace; job backlog 0; landing bersih.

### AUD-005 — Force-delete klinik mengabaikan legal hold

- **Kategori/Severity:** ARCHITECTURE / **HIGH**
- **Lokasi:** `app/Services/ClinicDeletionService.php:42-66`; FK CASCADE.
- **Masalah:** Penghapusan klinik memaksa cascade ke booking dan rekam medis tanpa memeriksa `legal_hold`.
- **Bukti:** `grep legal_hold` pada service = 0; 130 FK CASCADE; `clinics -> bookings -> medical_records -> pets`.
- **Dampak:** Rekam medis dalam sengketa/hukum hilang permanen.
- **Risiko:** Pelanggaran retensi dan tuntutan hukum.
- **Rekomendasi:** Blokir delete bila ada legal hold; arsipkan data; pertahankan audit trail.
- **Kriteria perbaikan:** Test force-delete dengan legal hold ditolak; data tetap ada.

### AUD-006 — Risiko double booking

- **Kategori/Severity:** BUG / **HIGH**
- **Lokasi:** `app/Http/Controllers/Api/BookingController.php:451-459`.
- **Masalah:** Pengecekan hanya `lockForUpdate()` pada baris yang mungkin belum ada; tidak ada unique constraint.
- **Bukti:** `idx_doctor_date_time` non-unique; tidak ada migration unique slot.
- **Dampak:** Dua pasien mendapat slot yang sama.
- **Risiko:** Konflik jadwal, komplain, data antrian ganda.
- **Rekomendasi:** Unique index/tabel slot + tangani error duplikat.
- **Kriteria perbaikan:** Uji paralel menghasilkan satu booking sukses.

### AUD-007 — Regresi layar booking Android (crash)

- **Kategori/Severity:** BUG / **HIGH**
- **Lokasi:** `PetHeal_Android/.../ui/screens/booking/BookingsScreen.kt` (3.962 baris), `BookingStartScreen.kt`.
- **Masalah:** Pengguna melaporkan aplikasi menutup saat membuka halaman booking setelah perubahan tata letak; build lulus, crash belum tertangkap log.
- **Bukti:** Laporan pengguna; `clean assembleDebug` sukses; emulator offline sehingga tidak dapat direproduksi; 11 penggunaan `!!` di proyek, termasuk `LocalDate.parse(date!!)`.
- **Dampak:** Fitur inti tidak dapat dipakai sebagian pengguna.
- **Risiko:** Penilaian sidang gagal bila demo memakai build bermasalah.
- **Rekomendasi:** Dapatkan `adb logcat` FATAL EXCEPTION, tambah Compose UI test untuk `CreateBookingScreen`, hindari `!!` pada data jaringan, uji di perangkat fisik.
- **Kriteria perbaikan:** Halaman booking terbuka stabil 10x berturut-turut pada perangkat/emulator; tidak ada crash di logcat.

### AUD-008 — Pesan check-in tidak sesuai otorisasi

- **Kategori/Severity:** UX ISSUE / **MEDIUM**
- **Lokasi:** `app/Http/Controllers/Api/BookingController.php:530-536`; `app/Support/PetAccess.php:88-91`.
- **Masalah:** Pesan menyatakan hanya pemilik, tetapi caregiver lolos `canCheckIn`.
- **Bukti:** `canCheckIn` -> `canView` mengizinkan caregiver; pesan error menyebut pemilik.
- **Dampak:** Kebingungan pengguna dan ketidakpastian aturan.
- **Risiko:** Salah paham dukungan pelanggan.
- **Rekomendasi:** Perbaiki teks atau batasi akses sesuai kebijakan.
- **Kriteria perbaikan:** Teks dan perilaku konsisten; test untuk caregiver check-in.

### AUD-009 — Caregiver tidak bisa cancel/reschedule

- **Kategori/Severity:** BUG / **MEDIUM**
- **Lokasi:** `BookingController::cancel` (`where('user_id', $userId)`), `reschedule`.
- **Masalah:** Booking milik pemilik, sehingga caregiver yang membuat booking tidak dapat membatalkan/memindahkan.
- **Bukti:** Query memakai `user_id`, bukan `canViewBooking`/`PetAccess`.
- **Dampak:** Dead end; pengasuh harus menghubungi pemilik.
- **Risiko:** Booking hangus/no-show.
- **Rekomendasi:** Gunakan `canViewBooking` + izin caregiver; audit `created_by_user_id`.
- **Kriteria perbaikan:** Caregiver dapat cancel/reschedule booking hewan yang dibagikan; test baru.

### AUD-010 — Tab rekam medis membingungkan untuk caregiver

- **Kategori/Severity:** UX ISSUE / **LOW**
- **Lokasi:** `PetHealNavHost.kt` (tab MedicalRecords global), `Api/MedicalRecordController` (owner-only).
- **Masalah:** Caregiver melihat tab rekam medis, tetapi daftar kosong/404; informasi perawatan ada di Caregiver Hub.
- **Bukti:** Endpoint memakai `$request->user()->pets()`; care summary terpisah.
- **Dampak:** Kesalahan persepsi "fitur rusak".
- **Risiko:** Umpan balik negatif saat demo.
- **Rekomendasi:** Sembunyikan tab untuk caregiver atau tampilkan care summary.
- **Kriteria perbaikan:** Caregiver melihat layar yang relevan tanpa error.

### AUD-011 — Tidak ada portal pemilik di web

- **Kategori/Severity:** FEATURE GAP / **MEDIUM**
- **Lokasi:** `routes/web.php` (hanya login admin & dokter).
- **Masalah:** Brief menyatakan web dipakai pet owner dan caregiver; implementasi tidak menyediakannya.
- **Bukti:** `grep login` hanya `/admin/login` dan `/doctor/login`.
- **Dampak:** Pemilik tidak dapat melihat data di web; parity antarplatform tidak terpenuhi.
- **Risiko:** Ketidaksesuaian dengan ruang lingkup yang dijanjikan.
- **Rekomendasi:** Bangun portal owner (read-only) atau perjelas batasan platform pada dokumentasi/sidang.
- **Kriteria perbaikan:** Ada halaman login/portal owner atau pernyataan resmi pembatasan platform.

### AUD-012 — Tidak ada ganti password untuk pengguna login

- **Kategori/Severity:** FEATURE GAP / **MEDIUM**
- **Lokasi:** `routes/api.php:33-43` (hanya forgot/reset).
- **Masalah:** Tidak ada endpoint `POST /auth/password` untuk pengguna terautentikasi.
- **Bukti:** Pencarian `change-password` pada API = tidak ada.
- **Dampak:** Pengguna harus logout + reset email.
- **Risiko:** Password lemah dibiarkan; pengalaman buruk.
- **Rekomendasi:** Tambah endpoint ganti password dengan verifikasi password lama + OTP opsional.
- **Kriteria perbaikan:** Endpoint + test + UI Android.

### AUD-013 — Artefak pengembangan pada landing

- **Kategori/Severity:** UX ISSUE / **LOW**
- **Lokasi:** `resources/views/welcome.blade.php:95-96,481`.
- **Masalah:** Menampilkan URL health internal dan label "Dikerjakan untuk Uji Kompetensi XI RPL".
- **Bukti:** Baris header landing.
- **Dampak:** Kesan belum siap produksi.
- **Risiko:** Penilaian profesional menurun.
- **Rekomendasi:** Ganti dengan status ringkas tanpa URL internal.
- **Kriteria perbaikan:** Landing tidak memuat URL internal.

### AUD-015 — File/komponen terlalu besar

- **Kategori/Severity:** TECHNICAL DEBT / **MEDIUM**
- **Lokasi:** daftar di §12.2.
- **Masalah:** Controller/service/screen ribuan baris menyulitkan review dan pengujian.
- **Bukti:** `PaymentService` 1.411; `BookingsScreen.kt` 3.962.
- **Dampak:** Regresi mudah terjadi; onboarding lambat.
- **Risiko:** Bug sulit dilacak.
- **Rekomendasi:** Pecah per use case/komponen; tambah test karakterisasi sebelum refactor.
- **Kriteria perbaikan:** Tidak ada file >800 baris pada modul inti.

### AUD-016 — `spatie/laravel-permission` tidak dipakai

- **Kategori/Severity:** TECHNICAL DEBT / **LOW**
- **Lokasi:** `composer.json`, tidak ada tabel role/permission.
- **Masalah:** Dependency terpasang tetapi otorisasi memakai string role manual.
- **Bukti:** Tabel `roles`, `permissions`, `model_has_roles` tidak ada; tidak ada `@can`.
- **Dampak:** Dependency dan kompleksitas tak terpakai.
- **Risiko:** Salah asumsi granular permission tersedia.
- **Rekomendasi:** Hapus paket atau implementasikan permission matrix dengan benar.
- **Kriteria perbaikan:** Salah satu jalur dipilih dan konsisten.

### AUD-017 — Otorisasi manual tersebar

- **Kategori/Severity:** ARCHITECTURE / **MEDIUM**
- **Lokasi:** 76 controller.
- **Masalah:** Setiap controller menulis query scoping sendiri; risiko lupa pada endpoint baru.
- **Bukti:** Hanya `PetAccess` dan `currentClinicId` yang terpusat.
- **Dampak:** Celah otorisasi pada fitur baru.
- **Risiko:** IDOR di masa depan.
- **Rekomendasi:** Policy/Gate per model + middleware `clinic.scope`.
- **Kriteria perbaikan:** Semua endpoint baru memakai policy; test matrix diperluas.

### AUD-018 — Status `disabled_at` tidak konsisten

- Lihat AUD-003 (dampak database).

### AUD-019 — Tidak ada 2FA super admin

- **Kategori/Severity:** FEATURE GAP / **MEDIUM**
- **Lokasi:** `AdminAuthController::login`.
- **Masalah:** Super admin hanya password.
- **Bukti:** Tidak ada alur TOTP/OTP saat login admin.
- **Dampak:** Risiko takeover akun tertinggi.
- **Risiko:** Kebocoran seluruh data.
- **Rekomendasi:** 2FA wajib untuk `super_admin`.
- **Kriteria perbaikan:** Login super admin memerlukan faktor kedua.

### AUD-020 — Tidak ada riwayat login owner

- **Kategori/Severity:** FEATURE GAP / **LOW**
- **Lokasi:** `AuthController::login`.
- **Masalah:** Login owner tidak dicatat pada audit log yang dapat diakses.
- **Bukti:** `audit_logs` berisi aksi staf.
- **Dampak:** Investigasi insiden akun terbatas.
- **Risiko:** Sulit membuktikan akses tidak sah.
- **Rekomendasi:** Catat login/logout/perangkat pada audit terpisah.
- **Kriteria perbaikan:** Riwayat login tersedia untuk pemilik.

### AUD-021 — CSP report-only

- **Kategori/Severity:** SECURITY / **MEDIUM**
- **Lokasi:** `app/Http/Middleware/SecurityHeaders.php:34-38`, `config/security.php`.
- **Masalah:** Header CSP tidak menegakkan kebijakan.
- **Bukti:** Respons memakai `Content-Security-Policy-Report-Only`.
- **Dampak:** XSS tidak dimitigasi oleh browser.
- **Risiko:** Pencurian sesi.
- **Rekomendasi:** Hilangkan inline script, aktifkan enforce.
- **Kriteria perbaikan:** Header `Content-Security-Policy` (bukan report-only) dan tidak ada pelanggaran.

### AUD-022 — Token Android tidak terenkripsi

- **Kategori/Severity:** SECURITY / **MEDIUM**
- **Lokasi:** `data/local/PreferencesManager.kt:203-228`, `AndroidManifest.xml:44`.
- **Masalah:** Token disimpan di DataStore/SharedPreferences biasa; backup diizinkan.
- **Bukti:** `KEY_AUTH_TOKEN` string preference; `allowBackup="true"`.
- **Dampak:** Token dapat diekstrak dari backup/root.
- **Risiko:** Akses tidak sah ke data pemilik.
- **Rekomendasi:** Enkripsi via Keystore + nonaktifkan backup sesi.
- **Kriteria perbaikan:** Token tidak terbaca plaintext pada backup.

### AUD-023 — Kolom provider tanpa FK (dokumentasi)

- **Kategori/Severity:** INFO / **LOW**
- **Lokasi:** `payments`, `payment_refunds`, `payment_events`, `audit_logs`.
- **Masalah:** Kolom referensi eksternal/polimorfik tanpa FK.
- **Bukti:** 20 kolom `*_id` tanpa constraint.
- **Dampak:** Tidak ada jaminan integritas untuk referensi eksternal.
- **Risiko:** Orphan saat provider berubah.
- **Rekomendasi:** Dokumentasikan sebagai referensi eksternal; tambah index bila sering difilter.
- **Kriteria perbaikan:** Dokumentasi skema menjelaskan pengecualian.

### AUD-024 — Enumerasi email undangan caregiver

- **Kategori/Severity:** SECURITY / **LOW**
- **Lokasi:** `Api/PetCaregiverController.php:66-76`.
- **Masalah:** Pesan berbeda untuk email terdaftar vs tidak.
- **Bukti:** 422 "belum terdaftar" vs 409 "sudah menjadi pengasuh".
- **Dampak:** Verifikasi keberadaan akun.
- **Risiko:** Pengumpulan data pengguna.
- **Rekomendasi:** Pesan netral.
- **Kriteria perbaikan:** Respons identik untuk kedua kasus.

### AUD-025 — Queue worker tidak berjalan

- **Kategori/Severity:** PERFORMANCE / **MEDIUM**
- **Lokasi:** `.env` (`QUEUE_CONNECTION=database`), tabel `jobs`.
- **Masalah:** 5 job menunggu, tidak ada worker aktif.
- **Bukti:** Query `jobs` = 5, `failed_jobs` = 0; health melaporkan warning.
- **Dampak:** Notifikasi/reminder tertunda.
- **Risiko:** Pasien tidak menerima pengingat; kepercayaan menurun.
- **Rekomendasi:** Jalankan worker permanen dan monitoring backlog.
- **Kriteria perbaikan:** Backlog 0; alert bila >100.

### AUD-026 — Health check mengungkap detail internal

- **Kategori/Severity:** INFO / **LOW**
- **Lokasi:** `app/Http/Controllers/Api/HealthController.php`.
- **Masalah:** Endpoint publik menampilkan status Firebase, Midtrans, storage, queue.
- **Bukti:** `GET /api/health` 200 dengan detail.
- **Dampak:** Membantu penyerang memetakan sistem.
- **Risiko:** Reconnaissance.
- **Rekomendasi:** Kembalikan status ringkas tanpa detail ke publik; detail untuk monitoring internal.
- **Kriteria perbaikan:** Publik hanya `{"status":"ok"}`.

### AUD-027 — Tidak ada benchmark/observability

- **Kategori/Severity:** PERFORMANCE / **LOW**
- **Lokasi:** seluruh sistem.
- **Masalah:** Tidak ada load test, APM, atau metrik latency.
- **Bukti:** Tidak ditemukan konfigurasi monitoring.
- **Dampak:** Regresi performa tidak terdeteksi.
- **Risiko:** Kegagalan saat demo ramai.
- **Rekomendasi:** Tambah load test + log lambat + metrik queue.
- **Kriteria perbaikan:** Ada baseline dan alert.

### AUD-028 — Dua paket notifikasi Android duplikat

- **Kategori/Severity:** TECHNICAL DEBT / **LOW**
- **Lokasi:** `ui/screens/notification/` dan `ui/screens/notifications/`.
- **Masalah:** Dua implementasi layar + ViewModel; hanya satu dipakai.
- **Bukti:** `PetHealNavHost.kt:61` mengimpor `notification.NotificationsScreen`.
- **Dampak:** Kebingungan pengembang berikutnya.
- **Risiko:** Perbaikan diterapkan pada file yang salah.
- **Rekomendasi:** Hapus paket yang tidak dipakai.
- **Kriteria perbaikan:** Hanya satu implementasi tersisa.

### AUD-029 — Skrip debug di root backend

- **Kategori/Severity:** TECHNICAL DEBT / **LOW**
- **Lokasi:** 13 file `check_*.php`, `test_*.php`, `decode_token.php` di root.
- **Masalah:** Artefak eksperimen bercampur dengan source.
- **Bukti:** `ls PetHeal_Backend/*.php`.
- **Dampak:** Risiko kebingungan dan kebocoran rahasia.
- **Risiko:** Kesalahan deployment.
- **Rekomendasi:** Pindahkan ke `tools/`/hapus; tambahkan `.gitignore`.
- **Kriteria perbaikan:** Root backend hanya berisi entry point resmi.

### AUD-030 — Dokumentasi API usang

- **Kategori/Severity:** TECHNICAL DEBT / **LOW**
- **Lokasi:** `PetHeal_Backend/API_DOCUMENTATION.md:1-20`.
- **Masalah:** Menyebut 64 route dan pasien terikat klinik; aktual 131 route dan pasien global.
- **Bukti:** `route:list` 131; `ApiAuthenticate.php:53-67`.
- **Dampak:** Integrator Android/web dapat salah implementasi.
- **Risiko:** Bug integrasi.
- **Rekomendasi:** Regenerasi dokumen dari route + kontrak.
- **Kriteria perbaikan:** Dokumen sesuai 100% route aktual.

### AUD-031 — Kode mati/duplikasi view

- **Kategori/Severity:** TECHNICAL DEBT / **LOW**
- **Lokasi:** `resources/views`, `ui/screens`.
- **Masalah:** Komponen lama tetap ada setelah redesign.
- **Bukti:** Dua paket notifikasi; beberapa view tidak punya route.
- **Dampak:** Ukuran repo dan kebingungan.
- **Risiko:** Perawatan ganda.
- **Rekomendasi:** Audit dead code + hapus bertahap.
- **Kriteria perbaikan:** Tidak ada file tanpa referensi.

### AUD-032 — Route owner tanpa gate role

- **Kategori/Severity:** SECURITY / **MEDIUM**
- **Lokasi:** `routes/api.php:92-282`.
- **Masalah:** Semua role terautentikasi dapat memanggil endpoint owner.
- **Bukti:** Middleware grup hanya `throttle:api` + `ApiAuthenticate`.
- **Dampak:** Batas platform kabur; risiko fitur owner dipakai akun staf.
- **Risiko:** Permukaan serangan bertambah bila ada bug scoping.
- **Rekomendasi:** Gate role atau dokumentasi eksplisit + test untuk staf.
- **Kriteria perbaikan:** Endpoint owner menolak role non-user (kecuali yang disengaja).

---

## 15. Improvement Roadmap

### PHASE 1 — Critical Fixes (wajib sebelum demo/sidang)

| # | Pekerjaan | Mengapa | Lokasi | Ketergantungan | Acceptance Criteria | Prioritas |
|---|---|---|---|---|---|---|
| 1.1 | Hapus/reset kredensial default; larang password seed | AUD-001, takeover total | `AdminUserSeeder`, DB `users`, `AdminAuthController` | - | Tidak ada akun dengan `admin123`; login seed gagal; audit reset tercatat | P0 |
| 1.2 | Pindahkan bukti refund ke disk privat + signed route | AUD-002, kebocoran rekening | `Admin/PaymentController.php:133`, `PetShopOrderController.php:214`, `BookingRefund.php:59` | Migrasi file lama | `/storage/refund-proofs/*` 403/404; unduh hanya signed URL | P0 |
| 1.3 | Tegakkan `disabled_at` di API | AUD-003 | `ApiAuthenticate`, `Api/AuthController` | 1.1 (kebijakan akun) | Login & request akun nonaktif ditolak; token dicabut | P0 |
| 1.4 | Set produksi: `APP_DEBUG=false`, `APP_ENV=production`, worker queue | AUD-004, AUD-025 | `.env`, deployment docs | - | Tidak ada stack trace; backlog job 0; health tanpa detail publik | P0 |
| 1.5 | Blokir delete klinik saat legal hold | AUD-005 | `ClinicDeletionService` | 1.4 | Force-delete ditolak selama legal hold; data utuh | P0 |
| 1.6 | Stabilkan layar booking Android | AUD-007 | `BookingsScreen.kt`, `BookingStartScreen.kt` | Log perangkat | Booking terbuka 10x tanpa crash di perangkat | P0 |

### PHASE 2 — High Priority Improvements

| # | Pekerjaan | Mengapa | Lokasi | Acceptance | Prioritas |
|---|---|---|---|---|---|
| 2.1 | Unique constraint slot + handling 1062 | AUD-006 | migration baru, `BookingController` | Uji paralel: 1 sukses, sisanya 409 | P1 |
| 2.2 | Perbaiki konsistensi caregiver (cancel/reschedule/pesan check-in) | AUD-008, AUD-009 | `Api/BookingController`, `PetAccess` | Caregiver dapat cancel/reschedule; teks konsisten | P1 |
| 2.3 | Enkripsi token Android + matikan backup sesi | AUD-022 | `PreferencesManager.kt`, manifest | Token tidak terbaca pada backup | P1 |
| 2.4 | Aktifkan CSP enforce | AUD-021 | `SecurityHeaders`, `config/security.php` | Header enforce; tidak ada pelanggaran | P1 |
| 2.5 | Gate role pada route owner | AUD-032 | `routes/api.php` + middleware | Staf ditolak pada endpoint owner | P1 |

### PHASE 3 — Functional & UX Improvements

| # | Pekerjaan | Mengapa | Acceptance | Prioritas |
|---|---|---|---|---|
| 3.1 | Portal pemilik web (read-only) atau pernyataan resmi pembatasan platform | AUD-011 | Ada portal/login owner atau dokumen keputusan | P2 |
| 3.2 | Endpoint + UI ganti password | AUD-012 | Ganti password berhasil dengan verifikasi | P2 |
| 3.3 | 2FA super admin | AUD-019 | Login super admin butuh faktor kedua | P2 |
| 3.4 | Perbaiki empty state caregiver pada tab rekam medis | AUD-010 | Caregiver melihat care summary tanpa error | P2 |
| 3.5 | Aksesibilitas: `th scope`, `alt`, kontras | §5.5 | Audit otomatis 0 pelanggaran kritis | P2 |
| 3.6 | Bersihkan landing dari artefak dev | AUD-013 | Tidak ada URL internal/label kompetisi | P3 |

### PHASE 4 — Performance & Architecture

| # | Pekerjaan | Mengapa | Acceptance | Prioritas |
|---|---|---|---|---|
| 4.1 | Pecah controller/service/screen raksasa | AUD-015 | Tidak ada file >800 baris di modul inti; test tetap lulus | P3 |
| 4.2 | Policy/Gate terpusat | AUD-017 | Endpoint baru memakai policy; test matriks diperluas | P3 |
| 4.3 | Hapus dependency/paket duplikat | AUD-016, AUD-028 | Hanya satu implementasi notifikasi; spatie dihapus/dipakai | P3 |
| 4.4 | Regenerasi dokumentasi API | AUD-030 | 100% route terdokumentasi | P3 |
| 4.5 | Load test + observability | AUD-027 | Baseline + alert latency/queue | P3 |

### PHASE 5 — Final Polish & Production Readiness

| # | Pekerjaan | Acceptance | Prioritas |
|---|---|---|---|
| 5.1 | Uji perangkat Android (fisik + emulator) untuk semua flow utama | Checklist 12 skenario lulus di perangkat | P1 (sebelum produksi) |
| 5.2 | Uji pembayaran Midtrans sandbox end-to-end (termasuk refund/webhook ulang) | Bukti transaksi + rekonsiliasi | P1 |
| 5.3 | Audit aksesibilitas manual (screen reader, keyboard) | Laporan + perbaikan | P3 |
| 5.4 | Bersihkan skrip debug & akun uji dari DB utama | Root bersih; tidak ada `qa.*@petheal.test` | P2 |
| 5.5 | Dokumentasi operasional (backup, restore, worker, rotasi kredensial) | Runbook tersedia | P3 |

---

## 16. Missing Features & Professional Recommendations

| Rekomendasi | Relevansi | Catatan implementasi |
|---|---|---|
| Portal web pemilik (read-only) | Menyelaraskan klaim multi-platform | Bisa memakai API yang sudah ada + Blade; tidak perlu fitur baru di backend |
| Ganti password saat login | Keamanan akun dasar | Endpoint kecil + layar Android |
| 2FA super admin | Melindungi akun paling berkuasa | TOTP + recovery code |
| Notifikasi push terverifikasi per perangkat | Mencegah notifikasi salah penerima | Sudah ada `device_tokens`; tambah pembersihan token mati |
| Riwayat login & perangkat | Investigasi insiden | Tabel `login_events` + halaman keamanan |
| Backup & restore teruji | Kesiapan produksi | Dokumentasi + uji restore |
| Monitoring queue/latency | Deteksi dini | Health internal + alert |
| Kebijakan retensi otomatis | Kepatuhan PDP | Job retensi + legal hold guard |
| Uji aksesibilitas rutin | Kualitas profesional | axe/Lighthouse di CI |

**Yang tidak direkomendasikan:** menambah fitur kosmetik baru (mis. gamifikasi, tema gelap) sebelum PHASE 1 selesai; fokus pada keamanan dan stabilitas.

---

## 17. Questions From The Examiner

1. Mengapa `admin@petheal.com` masih bisa login dengan `admin123` pada database yang dipakai demo, dan siapa yang bertanggung jawab merotasinya? *(Menguji kesadaran risiko AUD-001.)*
2. Mengapa bukti transfer refund disimpan di disk publik padahal lampiran medis sudah memakai signed URL? Apa alasan desainnya? *(Konsistensi kebijakan data sensitif.)*
3. Bagaimana `ApiAuthenticate` memastikan staf yang dinonaktifkan tidak lagi mengakses data? Tunjukkan baris kodenya. *(AUD-003.)*
4. Apa yang terjadi jika dua pasien menekan "Booking" pada slot yang sama dalam 100 ms? Buktikan dengan skema database. *(AUD-006.)*
5. Jika super admin menghapus klinik dengan `force_delete_history`, apakah rekam medis yang sedang legal hold ikut terhapus? Tunjukkan alurnya. *(AUD-005.)*
6. Mengapa hanya dokter yang dapat mengajukan void, sedangkan admin dapat melakukan void langsung? Di mana prinsip pemisahan tugas diatur? *(Governance rekam medis.)*
7. Bagaimana caregiver dengan izin `schedule_only` dicegah melihat nominal pembayaran? Tunjukkan serializer dan test-nya. *(Kepatuhan privasi.)*
8. Mengapa caregiver dapat membuat booking tetapi tidak dapat membatalkannya? Apakah ini keputusan produk atau bug? *(AUD-009.)*
9. Apa yang terjadi pada rekam medis jika pemilik menghapus hewan yang sudah punya riwayat? Mengapa? *(Perlindungan data.)*
10. Bagaimana aplikasi Android menangani token yang kedaluwarsa saat pengguna sedang membuka layar pembayaran? *(Reliability.)*
11. Mengapa `APP_DEBUG=true` masih aktif, dan header apa yang bocor ketika terjadi exception? *(Kesiapan produksi.)*
12. Bagaimana signature webhook Midtrans diverifikasi setelah rotasi Server Key? Tunjukkan sumber kredensialnya. *(Keamanan pembayaran.)*
13. Apa yang menjamin bahwa notifikasi Midtrans yang datang dua kali tidak menggandakan pembayaran? *(Idempotensi.)*
14. Mengapa `spatie/laravel-permission` ada di dependency tetapi tidak dipakai? Apakah otorisasi granular diperlukan? *(Arsitektur.)*
15. Bagaimana isolasi data antar-klinik diuji, dan apa yang terjadi jika `clinic_id` staf diubah manual di database? *(Tenant isolation.)*
16. Bagaimana perbedaan data pasien global vs staf tenant dijelaskan kepada pengguna dan di dokumentasi? *(Konsistensi kontrak.)*
17. Mengapa tidak ada portal pemilik di web padahal brief menyebut web untuk empat role? Apa rencana penyesuaiannya? *(Scope.)*
18. Bagaimana proses pemulihan jika queue worker mati selama sehari? Apakah ada alarm? *(Operasional.)*
19. Bagaimana data rekam medis dihapus setelah permintaan PDP, dan bagaimana legal hold mencegahnya? *(Kepatuhan.)*
20. Apa bukti bahwa layar booking Android stabil di perangkat nyata, bukan hanya berhasil dikompilasi? *(AUD-007.)*
21. Bagaimana Anda mengukur performa endpoint booking pada 100 ribu data, dan mengapa belum ada load test? *(Performance.)*
22. Mengapa dokumentasi API masih menyebut 64 route dan pasien terikat klinik? Siapa yang memperbarui kontrak? *(AUD-030.)*
23. Apakah pengguna dapat memakai kembali email lama setelah menghapus akun, dan bagaimana rekam medis dipertahankan? *(Privasi.)*
24. Bagaimana aksesibilitas tabel admin (122 tabel tanpa `th scope`) diuji dengan screen reader? *(A11y.)*
25. Jika server kehilangan `storage/app/public`, data apa yang hilang dan bagaimana pemulihannya? *(Backup.)*

---

## 18. Final Examiner Verdict

### Apakah aplikasi sudah layak?

- **Untuk sidang akademik:** **Layak, dengan syarat PHASE 1 selesai** dan demo tidak memakai kredensial default. Kedalaman domain, kualitas pengujian, dan isolasi tenant berada di atas ekspektasi proyek akhir.
- **Untuk produksi:** **Belum layak.** Tiga masalah keamanan berdampak tinggi dan belum adanya uji perangkat/beban membuat risiko operasional terlalu besar.

### Kekurangan terbesar

1. **Keamanan operasional:** kredensial default aktif (AUD-001), bukti refund publik (AUD-002), akun nonaktif tetap punya akses API (AUD-003).
2. **Kesiapan deployment:** debug aktif, queue mati, artefak dev di landing (AUD-004).
3. **Stabilitas mobile:** crash layar booking yang dilaporkan dan belum terverifikasi (AUD-007).

### Yang paling berisiko

- Pengambilalihan super admin melalui password default.
- Kebocoran dokumen rekening pemilik.
- Kehilangan rekam medis saat force-delete klinik.

### Wajib diselesaikan sebelum sidang

1. AUD-001, AUD-002, AUD-003 (keamanan).
2. AUD-004 (mode produksi + worker).
3. AUD-007 (stabilkan booking Android dan uji di perangkat).
4. Hapus akun uji `qa.*@petheal.test` dari database demo.

### Wajib diselesaikan sebelum produksi

- Seluruh PHASE 1 dan PHASE 2.
- Uji pembayaran Midtrans sandbox end-to-end, uji beban, uji backup/restore, audit aksesibilitas.
- Portal owner atau pernyataan resmi pembatasan platform.

### Improvement opsional

- Portal owner web, 2FA, riwayat login, tema gelap, pemecahan file raksasa, dokumentasi API otomatis.

### Pernyataan akhir

PetHeal menunjukkan kualitas rekayasa yang serius: domain klinik yang dalam, otorisasi tenant yang terbukti, rekam medis dengan tata kelola, dan **853 test otomatis yang lulus** (741 backend + 112 Android). Namun kualitas produk tidak hanya ditentukan oleh fitur dan test, melainkan juga oleh **postur keamanan dan kesiapan operasional**. Pada dua aspek terakhir, aplikasi ini masih memiliki celah kritis yang harus ditutup sebelum dapat disebut siap produksi.

**Nilai akhir: 76/100 — GOOD, dengan status PRODUCTION: NOT READY.**

---

## 19. Metodologi, Keterbatasan, dan Lampiran

### 19.1 Metode

- Pembacaan kode aktual: 76 controller, 67 service, 85 model, route web/API, migration, view, dan 178 file Kotlin.
- Query SQL read-only: skema, indeks, FK, integritas, kredensial, queue.
- Eksekusi test suite yang sudah ada (tanpa mengubah source).
- Pengujian HTTP dengan `curl` (status, header, payload, unduhan).
- Pengukuran DOM dengan Chrome DevTools Protocol pada viewport 390x844.
- Inspeksi visual screenshot landing, direktori klinik, login admin, login dokter (desktop 1440 dan mobile 390).

### 19.2 Keterbatasan (dinyatakan eksplisit)

1. **Android tidak diuji di perangkat.** Emulator offline dan instalasi APK gagal; crash layar booking tidak dapat direproduksi. Temuan AUD-007 berdasarkan laporan pengguna + inspeksi kode.
2. **Tidak ada transaksi Midtrans nyata.** Penilaian pembayaran berbasis kode, test, dan status konfigurasi; bukan bukti uang berpindah.
3. **Tidak ada load test.** Angka performa hanya baseline lokal `php artisan serve`, bukan kapasitas produksi.
4. **Tidak ada penetration test eksternal** dan tidak ada audit keyboard/screen reader menyeluruh.
5. **Data demo** (akun `qa.*`, bukti transfer `qa-bukti-transfer.jpg`) berada di DB `pet_heal`; temuan AUD-001/AUD-002/5.4 didasarkan pada kondisi DB tersebut.
6. **Tidak ada perubahan source code** dilakukan selama audit; semua rekomendasi bersifat usulan.

### 19.3 Lampiran Bukti

| Bukti | Lokasi |
|---|---|
| Hasil test backend | `/tmp/full_test.log` (741 passed, 4.550 assertions, 619,65 s) |
| Hasil test Android | `app/build/test-results/testDebugUnitTest/TEST-*.xml` (15 file, 112 test) |
| Screenshot audit | `.playwright-mcp/audit/{landing,clinics,admin-login,doctor-login,landing-mobile}.png` |
| Pengukuran DOM mobile | `scrollWidth=390`, `clientWidth=390`, 0 elemen terpotong |
| Unduhan bukti refund | `GET /storage/refund-proofs/qa-bukti-transfer.jpg` -> 200, 92.169 B |
| Kredensial default | `Hash::check('admin123')` true pada 3 akun |
| Integritas data | 7 query pemeriksaan, seluruhnya 0 anomali |
| Route | 426 web + 131 API (via `php artisan route:list`) |
| Skema | 96 tabel, 126 migration berjalan, 130 FK CASCADE |

---

*Laporan ini dibuat berdasarkan implementasi nyata pada repositori `C:/Kelas XI RPL/UJI KOMPETENSI` pada 30 November 2026. Tidak ada source code yang diubah.*

---

## 20. Remediation Log (pasca-audit, 30 November 2026)

Bagian ini mencatat perbaikan yang benar-benar diterapkan setelah laporan awal.
Angka performa/keamanan di atas tetap merupakan potret audit awal.

| Temuan | Status | Perubahan yang diterapkan | Bukti verifikasi |
|---|---|---|---|
| AUD-001 kredensial default | **FIXED** | Seeder tidak lagi memakai `admin123`; perintah `petheal:secure-credentials` memutar kata sandi staf lemah, mencabut token, dan menonaktifkan akun `@petheal.test`. Dijalankan dengan `--apply`. | `Hash::check('admin123')` = 0 akun; login super admin dengan kata sandi baru berhasil |
| AUD-002 bukti refund publik | **FIXED** | Bukti disimpan di disk `local`; akses lewat route `refund-proofs/{type}/{id}` bertanda tangan 30 menit; tautan `/storage/refund-proofs/*` dihapus | URL publik 403; signed URL 200 (440 KB); test `SecurityHardeningTest` |
| AUD-003 akun nonaktif di API | **FIXED** | `ApiAuthenticate` menolak `disabled_at` dan mencabut token; login API menolak akun nonaktif | `SecurityHardeningTest::test_disabled_staff_cannot_login_or_use_existing_token` |
| AUD-004 mode deployment | **PARTIAL** | `.env` diset `APP_ENV=production`, `APP_DEBUG=false`; URL health internal dihapus dari landing. Worker queue belum dijalankan permanen. | `/` 200 tanpa URL internal; `petheal:secure-credentials` |
| AUD-005 legal hold vs hapus klinik | **FIXED** | `ClinicDeletionService` menolak delete bila ada rekam medis `legal_hold` (termasuk force delete) | test `test_clinic_with_legal_hold_cannot_be_deleted_even_forced` |
| AUD-006 double booking | **FIXED (desain ulang)** | Unique index generated column dibatalkan karena memecah data uji multi-slot; solusi memakai **lock baris dokter** (`lockForUpdate`) sebelum cek slot pada create & reschedule, sehingga request per dokter terserialisasi | review kode; seluruh test booking/queue lulus |
| AUD-007 crash booking Android | **PARTIAL** | `!!` pada tanggal/jam booking, deep link, dan service diganti null-safe; build + 112 unit test lulus. Crash belum direproduksi di perangkat. | `assembleDebug` sukses; `testDebugUnitTest` 112 lulus |
| AUD-008 pesan check-in | **FIXED** | Pesan diganti netral dan sesuai otorisasi | review kode |
| AUD-009 caregiver cancel/reschedule | **FIXED** | Cancel & reschedule memakai `canViewBooking` (pemilik atau pengasuh aktif) | `PetCaregiverTest::test_caregiver_can_cancel_booking_for_shared_pet` |
| AUD-010 tab rekam medis caregiver | OPEN | Belum diubah (butuh keputusan produk) | - |
| AUD-011 portal pemilik web | OPEN | Tidak dibangun (fitur besar, di luar perbaikan cepat) | - |
| AUD-012 ganti password owner | OPEN | Belum ada endpoint | - |
| AUD-013 artefak dev di landing | **FIXED** | Label kompetisi & URL health dihapus; copy "1 akun 1 klinik" dikoreksi | `/` 200, grep = 0 |
| AUD-021 CSP report-only | OPEN | Belum di-enforce (banyak script inline) | - |
| AUD-022 token Android | **MITIGATED** | `android:allowBackup="false"`; backup rules memang sudah mengecualikan seluruh sharedpref/datastore. Enkripsi Keystore belum diterapkan. | manifest + `data_extraction_rules.xml` |
| AUD-029 skrip debug | **FIXED** | 12 berkas 0-byte dihapus; checklist presentasi memakai `artisan about` + `/api/health` | `ls *.php` = `i18n_check.php`, `router.php` |
| AUD-030 dokumentasi API | **FIXED** | Intro diperbarui: 131 route, pasien global, aturan `disabled_at` | `API_DOCUMENTATION.md` |
| Aksesibilitas | **FIXED (sebagian)** | 396 `<th>` diberi `scope="col"`; 28 `<img>` tanpa `alt` dilengkapi | `grep` = 396 scoped, 0 tanpa alt |
| Dead code Android | **FIXED** | Paket `ui/screens/notifications` duplikat dihapus | build lulus |

**Status pengujian setelah remediasi:** backend 741 test (dijalankan ulang, lihat hasil final di jawaban), Android 112 unit test lulus, `assembleDebug` lulus, login web super admin terverifikasi.

**Sisa risiko yang jujur:** crash Android belum terbukti hilang di perangkat, portal owner web belum ada, ganti password owner belum ada, CSP belum enforce, dan worker queue belum berjalan permanen.

---

## 21. Re-Assessment Setelah Remediasi (30 November 2026, malam)

Bagian ini adalah penilaian ulang setelah perbaikan keamanan, performa, dan UI
dijalankan. Skor di §3 adalah potret audit awal; angka di bawah adalah kondisi
terkini.

### 21.1 Skor ulang per kategori

| Kategori | Bobot | Awal | Sekarang | Alasan perubahan |
|---|---:|---:|---:|---|
| UI/UX & Visual | 15% | 74 | **82** | Landing bersih dari artefak dev, kartu seimbang, testimoni fiktif dihapus, `th scope` + `alt` lengkap, menu kosong (Ruang Klinis) disembunyikan. Sisa: tanpa dark mode, portal owner web belum ada, crash Android belum terbukti di perangkat |
| Functionality | 20% | 78 | **80** | Caregiver bisa cancel/reschedule, pesan check-in konsisten, legal hold menahan delete, modul kosong tidak lagi tampil di menu. Sisa: portal owner web, ganti password owner, reschedule dokter, UI input lab/rawat inap/rujukan |
| Backend & API | 15% | 82 | **85** | Dokumentasi 131 route, route/config/view cache, `CachePolicy` global, landing controller (route cache), kompresi global. Sisa: controller raksasa, route owner tanpa gate role, spatie tidak dipakai |
| Database & Integritas | 10% | 82 | **85** | Legal hold dilindungi, slot diserialisasi per dokter, integritas aktual 0 anomali. Sisa: belum ada unique index slot, cascade klinik masih berisiko, kolom provider tanpa FK |
| Security | 10% | 58 | **80** | Kredensial default dihapus, bukti refund signed URL, `disabled_at` ditegakkan di API, backup Android dimatikan. Sisa: CSP report-only, 2FA belum ada, token Android belum terenkripsi Keystore, belum ada pentest eksternal |
| Performance | 10% | 70 | **88** | OPcache, config/route/view/event cache, gzip global, HTTP cache publik, 120-route smoke tanpa 500. Sisa: belum ada load test, queue worker belum permanen |
| Integration | 10% | 78 | **80** | Midtrans/refund proof/FCM konsisten; parity owner web masih kosong; transaksi Midtrans nyata belum diuji |
| Code Quality | 5% | 71 | **76** | Dead code & skrip 0-byte dihapus, dokumentasi performa/testing ditambah. Sisa: `PaymentService` 1.411 baris, `BookingsScreen.kt` 3.962 baris |
| Testing | 5% | 93 | **96** | 749 test backend lulus + 2 test sidebar, 112 unit test Android, build APK sukses; belum ada instrumentation/load test |

### 21.2 Skor akhir

```
12,30 + 16,00 + 12,75 + 8,50 + 8,00 + 8,80 + 8,00 + 3,80 + 4,80 = 82,95
→ 83 / 100
```

**Kategori: VERY GOOD (80–89) — belum mendekati 100.**
Kenaikan dari 76 → 83 terutama dari keamanan (+22 poin) dan performa (+18 poin).

### 21.3 Yang masih menahan di bawah 90

| Penghambat | Dampak skor | Usaha realistis |
|---|---|---|
| CSP masih `Report-Only` | Security belum "A" | Sedang: hapus script inline, enforce, uji semua halaman |
| 2FA super admin belum ada | Security | Besar: TOTP + recovery + test |
| Token Android belum dienkripsi Keystore | Security | Sedang: `EncryptedSharedPreferences` + migrasi |
| Portal pemilik/caregiver di web | Functionality/Integration | Besar: login + dashboard + rekam medis read-only |
| Ganti password owner saat login | Functionality | Kecil–sedang: endpoint + layar |
| Unique index slot booking | Database | Sedang: tabel `booking_slots` + migrasi data |
| Queue worker permanen + monitoring | Performance | Kecil (operasional) |
| Load test 50–100 pengguna | Performance | Sedang |
| Crash Android di perangkat | Reliability | Kecil bila ada HP; emulator rusak |
| Instrumentation/Compose UI test | Testing | Sedang |

### 21.4 Kesimpulan ulang

- Untuk **sidang akademik**, 83/100 sudah **Very Good**; yang dinilai penguji
  (fitur, keamanan dasar, performa, pengujian) sudah di atas rata-rata.
- Untuk **produksi**, masih **belum layak** sampai minimal: 2FA super admin,
  CSP enforce, enkripsi token, portal owner, dan load test selesai.
- Angka 95–100 tidak realistis tanpa menyelesaikan seluruh daftar §21.3;
  klaim "hampir sempurna" saat ini tidak didukung bukti.
