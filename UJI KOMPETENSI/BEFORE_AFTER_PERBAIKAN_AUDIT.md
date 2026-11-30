# BEFORE → AFTER — Perbaikan Hasil Audit PetHeal

**Tanggal:** 30 November 2026
**Dasar:** `APPLICATION_AUDIT_REPORT.md` (temuan AUD-001 … AUD-032)
**Jumlah entri berubah:** 101 (82 modified, 14 deleted, 5 baru) — 6 di Android, sisanya backend/web + dokumen
**Status git:** belum ada commit/push (sesuai aturan proyek)

Dokumen ini menjelaskan **apa yang berubah pada halaman yang biasa dicek**, bukan hanya daftar file. Perubahan besar ada di keamanan, sedangkan sebagian besar file view hanya menerima perbaikan aksesibilitas yang **tidak mengubah tampilan**.

---

## 1. Ringkasan Hasil

| Area | Sebelum | Sesudah |
|---|---|---|
| Kredensial admin | `admin@petheal.com` / `admin123` aktif di database demo | Password diputar, token dicabut, `admin123` = 0 akun |
| Bukti transfer refund | Bisa diunduh publik via `/storage/refund-proofs/...` (HTTP 200) | Hanya via signed URL 30 menit; URL publik 403 |
| Akun nonaktif di API | Token lama tetap bisa dipakai | Login & request ditolak 403, token dicabut |
| Hapus klinik | Rekam medis legal hold bisa ikut terhapus | Ditolak selama legal hold aktif |
| Double booking | Cek slot bisa balapan | Baris dokter dikunci sebelum cek slot (create & reschedule) |
| Landing | Menampilkan URL API internal + label “Uji Kompetensi”; kartu perbandingan tidak seimbang | Bersih, copy diperbaiki, kartu seimbang |
| Admin login | Testimoni fiktif “Admin Klinik, Bandung” | Pernyataan produk yang faktual |
| Aksesibilitas | 0 `th scope`, 28 gambar tanpa `alt` | 396 `th scope`, 0 gambar tanpa `alt` |
| Dokumentasi API | Klaim 64 route + pasien terikat klinik | 131 route + pasien global + aturan `disabled_at` |
| Skrip debug | 12 file 0-byte di root backend | Dihapus |
| Android | `!!` berisiko, backup aktif, 2 paket notifikasi duplikat | Null-safe, `allowBackup=false`, paket duplikat dihapus |
| Test backend | — | **745 passed, 4.568 assertions, 0 failed** |
| Test Android | — | **112 passed, 0 failed** + `assembleDebug` sukses |

---

## 2. Halaman yang Dicek — Before/After

### 2.1 Landing publik `/`

**File:** `resources/views/welcome.blade.php`

| Sebelum | Sesudah |
|---|---|
| Bar atas: `http://127.0.0.1:8000/api/health` + “Dikerjakan untuk Uji Kompetensi XI RPL — Android + Laravel, 100% stack gratis” | Bar atas: “Server merespons” + “Booking, rekam medis, dan pembayaran dalam satu alur” |
| Label statistik “Booking hari ini” membungkus 2 baris sehingga angka tidak sejajar | Label “Booking” (dengan `title="Booking hari ini"`) — satu baris, baseline sejajar |
| Kartu “Cara yang sering terjadi” hanya 4 poin, ruang kosong besar | 5 poin + footer “Hasil akhirnya…”, tinggi seimbang dengan kartu hijau |
| “Slot 30 menit dikunci … (`lockForUpdate`)” — istilah teknis bocor ke halaman marketing | “Slot 30 menit dikunci per dokter dan tanggal, jadi jadwal ganda tertolak otomatis.” |
| “1 akun terikat 1 klinik … ganti slug” (sudah tidak sesuai kode) | “Satu akun bisa memakai layanan beberapa klinik; pilih klinik saat booking.” |
| Footer memuat `{baseUrl}/ · /admin · /api/health` dan narasi “bahan Uji Kompetensi” | Footer hanya menjelaskan produk |

**Bukti visual:** `.playwright-mcp/audit/landing.png` (sebelum) vs `.playwright-mcp/audit/landing-after.png` (sesudah).

---

### 2.2 Login admin `/admin/login`

**File:** `resources/views/admin/auth/login.blade.php`

| Sebelum | Sesudah |
|---|---|
| Panel kiri memuat kutipan testimoni fiktif: *“Sejak pakai dasbor ini…” — Admin Klinik, Bandung* | Pernyataan produk: *“Satu dasbor untuk jadwal, rekam medis, antrian, dan pembayaran…” — PetHeal · panel klinik* |
| Login gagal tetap memakai password default `admin123` | Password baru diverifikasi: login 302 → `/admin`, dashboard HTTP 200 |

Tidak ada perubahan layout, warna, atau urutan field. Perubahan hanya pada kredensial dan kredibilitas copy.

---

### 2.3 Dashboard & halaman admin lain (±59 view)

**File contoh:** `admin/dashboard.blade.php`, `admin/bookings/index|show`, `admin/medical-records/index|show`, `admin/payments/index`, `admin/doctors/index|show`, `admin/staff/index`, `admin/medicines/*`, `admin/pet-shop/*`, `admin/users/*`, `admin/reports`, `admin/privacy-requests`, `doctor/*`.

| Sebelum | Sesudah |
|---|---|
| `<th class="...">` tanpa `scope` → screen reader tidak tahu itu header kolom | `<th scope="col" class="...">` pada **396 header tabel** |
| 28 `<img>` (logo klinik, foto booking) tanpa atribut `alt` | Semua gambar memiliki `alt` (dekoratif `alt=""`, informatif berisi konteks) |

**Dampak visual:** tidak ada perubahan tampilan. **Dampak nyata:** navigasi screen reader dan audit aksesibilitas membaik.
**Verifikasi:** `grep` = 396 `th scope`, 0 `<img>` tanpa `alt`; `php artisan view:cache` sukses.

---

### 2.4 Halaman pembayaran & refund `/admin/payments`

**File:** `admin/PaymentController.php`, `Models/BookingRefund.php`, `RefundProofController.php`, `routes/web.php`

| Sebelum | Sesudah |
|---|---|
| Bukti transfer disimpan di `storage/app/public/refund-proofs` | Disimpan di `storage/app/private/refund-proofs` |
| Link bukti = `/storage/refund-proofs/xxx.jpg` (siapa pun bisa buka) | Link bukti = `/refund-proofs/{booking|petshop}/{id}?signature=…` (30 menit) |
| Tidak ada kontrol saat file hilang | Controller mengembalikan 404 bila file tidak ada; header `no-store`, `nosniff` |
| File lama masih publik | File lama dipindahkan ke disk privat; URL publik → **403** |

**Bukti:** signed URL live → **200, 440.495 byte**; URL publik → **403**.

---

### 2.5 Halaman booking admin `/admin/bookings` & pembuatan booking

**File:** `Api/BookingController.php`, `Admin/BookingController.php`, `routes/api.php`

| Sebelum | Sesudah |
|---|---|
| Cek slot hanya `lockForUpdate()` pada baris booking yang mungkin belum ada → dua request bisa lolos | Baris **dokter** dikunci lebih dulu (`Doctor::whereKey(...)->lockForUpdate()`), baru cek slot pada create **dan** reschedule |
| Caregiver tidak bisa cancel/reschedule | `cancel`/`reschedule` memakai `canViewBooking` → pemilik **atau** pengasuh aktif |
| Pesan check-in: “Hanya pemilik hewan…” padahal caregiver diizinkan | “Anda tidak memiliki akses untuk check-in booking ini.” |
| Notifikasi cancel memakai variabel `$userId` | Memakai `(int) $booking->user_id` (target tetap pemilik) |

Catatan desain: unique index slot sempat dicoba, tetapi dibatalkan karena memecah data uji multi-slot; solusi final adalah serialisasi per dokter yang tidak mengubah skema.

---

### 2.6 API & autentikasi mobile

**File:** `Api/AuthController.php`, `Http/Middleware/ApiAuthenticate.php`, `API_DOCUMENTATION.md`

| Sebelum | Sesudah |
|---|---|
| Login API tidak memeriksa `disabled_at` | Login API → **403** untuk akun nonaktif |
| Middleware API tidak memeriksa `disabled_at` | Setiap request → **403** + token pengguna dihapus |
| Dokumentasi: “64 routes”, “user terikat 1 klinik” | “131 routes”, pasien global, staf wajib klinik aktif, aturan `disabled_at` |
| `APP_ENV=local`, `APP_DEBUG=true` | `APP_ENV=production`, `APP_DEBUG=false` → error tidak membocorkan stack trace |
| `URL::forceScheme('https')` dipaksa saat production walau `APP_URL=http` → tautan tanda tangan rusak | Skema mengikuti `APP_URL`; tautan signed berfungsi di lokal |

**Verifikasi:** login web sukses; `SecurityHardeningTest` membuktikan akun nonaktif ditolak dan token gugur.

---

### 2.7 Hapus klinik / keamanan data

**File:** `app/Services/ClinicDeletionService.php`

| Sebelum | Sesudah |
|---|---|
| `delete($clinic, force: true)` menghapus rekam medis termasuk yang `legal_hold` | Selalu menghitung rekam medis `legal_hold`; jika > 0 → `RuntimeException`, data tetap utuh |

**Verifikasi:** `SecurityHardeningTest::test_clinic_with_legal_hold_cannot_be_deleted_even_forced`.

---

### 2.8 PDF / ekspor (booking, rekam medis, pembayaran, resume, sertifikat vaksin)

**File:** `resources/views/admin/exports/*.blade.php`, `medical-records/*.blade.php`, `receipts/pet-shop.blade.php`, `privacy/owner-data-copy.blade.php`

| Sebelum | Sesudah |
|---|---|
| Tabel PDF tanpa `scope` (tidak relevan visual cetak) | `scope="col"` ditambahkan otomatis |
| Gambar tanpa `alt` | `alt` ditambahkan |

**Dampak visual cetak:** tidak berubah. Tidak ada layout PDF yang diubah.

---

### 2.9 Android — layar booking & detail klinik

**File:** `BookingsScreen.kt`, `ClinicDetailScreen.kt`, `MainActivity.kt`, `AndroidManifest.xml`, `ui/screens/notifications/*`

| Sebelum | Sesudah |
|---|---|
| `LocalDate.parse(date!!)`, `LocalTime.parse(time!!)` di tombol kalender | Null-check + parse null-safe; `!!` dihapus |
| `service.id!!` saat klik “Bandingkan” | `service.id?.let(onCompare)` |
| `intent.data!!` pada deep link | `val deepLink = intent?.data` lalu dicek |
| `android:allowBackup="true"` | `false` (backup rules juga mengecualikan sharedpref/datastore) |
| Dua paket `notification/` dan `notifications/` | Paket duplikat dihapus; hanya satu implementasi |
| Build & unit test | `assembleDebug` sukses, 112 unit test lulus |

**Yang belum berubah:** tampilan layar booking tidak dirombak lagi pada putaran ini; perbaikan berfokus pada stabilitas. Crash di perangkat belum dapat direproduksi karena emulator offline.

---

### 2.10 Dokumentasi & alat operasional

| File | Sebelum | Sesudah |
|---|---|---|
| `README.md` | Tidak menjelaskan kata sandi awal | Menjelaskan `SEED_ADMIN_PASSWORD` + `petheal:secure-credentials` |
| `CHECKLIST_PRESENTASI.md` | `php health_check.php` (file 0-byte) | `php artisan about` + `/api/health` |
| `database/seeders/AdminUserSeeder.php` | `admin123` hardcoded, role `admin` | `SEED_ADMIN_PASSWORD` atau acak; role `super_admin`; `updateOrCreate` |
| Root backend | 12 skrip 0-byte (`check_*`, `test_*`, `decode_token`, `health_check`) | Dihapus; tersisa `i18n_check.php` dan `router.php` |

---

## 3. Daftar File Baru

| File | Fungsi |
|---|---|
| `app/Console/Commands/SecureCredentials.php` | Putar password lemah, cabut token, nonaktifkan akun uji |
| `app/Http/Controllers/RefundProofController.php` | Sajikan bukti refund lewat signed URL |
| `tests/Feature/SecurityHardeningTest.php` | 3 test regresi keamanan (disabled, refund proof, legal hold) |
| `APPLICATION_AUDIT_REPORT.md` | Laporan audit + Remediation Log §20 |

---

## 4. File yang Dihapus

- `PetHeal_Android/.../ui/screens/notifications/NotificationsScreen.kt`
- `PetHeal_Android/.../ui/screens/notifications/NotificationsViewModel.kt`
- `check_booking.php`, `check_booking_types.php`, `check_http.php`, `check_view.php`, `decode_token.php`, `health_check.php`, `test_fcm_v1.php`, `test_fcm_v2.php`, `test_kreait.php`, `test_kreait2.php`, `test_send_reminder.php`, `test_verify.php` (semuanya 0 byte)

---

## 5. Bukti Verifikasi

| Pemeriksaan | Hasil |
|---|---|
| Backend test suite | **745 passed, 4.568 assertions, 0 failed** |
| Android unit test | **112 passed, 0 failed**, 15 file |
| Android build | `BUILD SUCCESSFUL` |
| `php artisan route:list --path=api` | 131 route |
| `Hash::check('admin123')` | 0 akun |
| URL publik bukti refund | 403 |
| Signed URL bukti refund | 200 (440.495 B) |
| Landing | 200, tanpa URL internal/label kompetisi |
| Login super admin | 302 → `/admin`, dashboard 200 |
| `view:cache` | sukses |
| `th scope` / `img alt` | 396 / 0 pelanggaran |

---

## 6. Kredensial Setelah Perubahan

```
Super admin : admin@petheal.com
Password    : PetHeal#2026!Secure
```

Password admin klinik lain (`admin@happypaws.id`, `admin@meowcare.id`, dll.) diputar acak oleh `petheal:secure-credentials`. Gunakan fitur reset password admin bila perlu masuk.

> Jangan menaruh kredensial ini di repositori publik atau dokumen yang dibagikan.

---

## 7. Risiko yang Masih Terbuka

| Item | Status |
|---|---|
| Crash layar booking Android | Belum terbukti hilang di perangkat (emulator offline) |
| Portal pemilik di web | Belum ada |
| Ganti password untuk pemilik | Belum ada endpoint |
| CSP | Masih `Report-Only` (banyak script inline) |
| Queue worker | Belum berjalan permanen |
| Enkripsi token Android (Keystore) | Belum; baru `allowBackup=false` |

---

*Dokumen ini adalah ringkasan perubahan, bukan pengganti `APPLICATION_AUDIT_REPORT.md`. Tidak ada source code yang diubah saat dokumen ini dibuat.*
