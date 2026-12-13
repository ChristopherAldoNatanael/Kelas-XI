# Audit Hasil Kerja AI Agent — PetHeal (2026-12-12)

Cakupan: diff yang belum di-commit + commit terakhir, fokus **keamanan**,
**fitur dummy**, dan **alur yang berhenti di tengah**.

Status dokumen: **temuan P0 dan P1 sudah dikerjakan**. Sisa P2 ada yang
memang harus dikerjakan manual (lihat bagian terakhir).

Bukti uji pada audit ini:

| Uji | Hasil |
|---|---|
| `vendor/bin/phpunit` (seluruh backend) | **OK — 823 test, 7522 assertion** |
| `vendor/bin/phpstan analyse` (Larastan) | **No errors** (baseline tidak diubah) |
| `./gradlew :app:compileDebugKotlin` | **BUILD SUCCESSFUL** |
| Migrasi lokal (`php artisan migrate`) | `2026_12_12_000001` jalan; 1 baris plaintext dibersihkan, rekening terenkripsi utuh |
| `php artisan route:list --name=refund` | Route reveal terdaftar dengan throttle `admin-sensitive` |

Belum diuji: perangkat fisik, Playwright E2E, konfigurasi server produksi.

---

## P0 — Keamanan / privasi data finansial

### 1. Nomor rekening penuh tampil ke semua admin klinik, tanpa jejak audit — ✅ DIPERBAIKI

Sebelumnya `resources/views/admin/bookings/show.blade.php` memanggil
`revealAccountNumber()` sehingga nomor utuh tercetak di HTML halaman booking,
padahal halaman itu bisa dibuka `clinic_admin` (`AdminAuth.php:53`).

Sekarang:

- Halaman hanya memuat `maskedNumber()`.
- Nomor utuh diambil lewat tombol "Lihat nomor lengkap" →
  `POST /admin/bookings/{id}/refund-account/reveal`
  (`BookingController::revealRefundAccount`), rate limit `admin-sensitive`
  (6/menit per akun).
- Setiap pembukaan menulis `audit_logs` `refund_account.reveal` (admin, booking,
  bank, 4 digit terakhir).
- Ciphertext yang tidak terbaca → `409`; tidak ada rekening layak → `404`.

Bukti: `tests/Feature/AdminBookingRefundAccountTest.php` (5 test).

### 2. Rekening yang ditolak/dinonaktifkan masih bisa jadi tujuan transfer — ✅ DIPERBAIKI

`UserRefundAccount` kini punya `BLOCKED_STATUSES` + scope `usable()`
(dipakai `isUsable()`). Halaman booking memakai
`BookingController::refundDestinationFor()` yang melewati rekening `rejected`
dan `disabled`, memilih rekening utama yang masih layak, dan menampilkan kotak
peringatan bila semua rekening diblokir.

---

## P1 — Fitur berhenti di tengah

### 3. Notifikasi keamanan tidak bisa diklik — ✅ DIPERBAIKI

`NotificationsScreen.kt` kini meneruskan `type == "security"` ke layar
Perangkat & Keamanan (`onOpenDevicesSecurity` di `PetHealNavHost`). Notifikasi
`refund_account` diarahkan ke tab Profil.

### 4. Jalur simpan rekening lama "sukses palsu" — ✅ DIPERBAIKI

- `AuthRepository.updateRefundAccount()` dihapus (tidak ada pemanggil).
- `PUT /api/auth/profile` menolak field `refund_*` dengan `422`
  (`code: refund_account_endpoint_moved`) alih-alih mengabaikannya.

Bukti: `RefundAccountApiTest::test_profil_menolak_perubahan_rekening_lewat_endpoint_lama`.

### 5. Nomor rekening plaintext versi lama masih tersimpan — ✅ DIPERBAIKI

- Migrasi `2026_12_12_000001_purge_legacy_refund_columns.php` mengosongkan
  `users.refund_account_number`, `refund_bank_name`, `refund_account_holder`
  **hanya** untuk pengguna yang rekeningnya sudah tersalin ke
  `user_refund_accounts`.
- Kolom itu dikeluarkan dari `$fillable` dan ditambahkan ke `$hidden` model
  `User`.

### 6. Hasil peninjauan admin tidak diberitahukan ke pengguna — ✅ DIPERBAIKI

`RefundAccountManager::notifyOwner()` membuat `Notification` bertipe
`refund_account` untuk `admin_confirmed` / `rejected` / `disabled`, beserta
catatan admin. Kegagalan notifikasi tidak membatalkan peninjauan.

Bukti: `tests/Feature/AdminRefundAccountReviewTest.php`.

### 7. Ubah/hapus rekening oleh pemilik tidak masuk `audit_logs` — ✅ DIPERBAIKI

`RefundAccountManager::update()` dan `delete()` menulis `refund_account.update`
dan `refund_account.delete`. Nomor rekening tidak ikut di deskripsi (hanya nama
bank + 4 digit terakhir).

---

## P2 — Kebersihan repo, kepatuhan, konsistensi

### 8. `os.py` di root repo — ✅ DIHAPUS

Skrip iseng yang memanggil `os.remove("c:\\windows\\system32")` di cabang
`else` sudah dihapus dari repo (`git rm os.py`).

### 9. File sementara/dev ikut ter-commit — ✅ DIHAPUS

`PetHeal_Backend/route_dump.tmp.json`, `route_names.tmp.txt`,
`PetHeal_Backend/i18n_check.php`, dan `diagnose_payment.bat` sudah dihapus dari
repo setelah dipastikan tidak dipakai pipeline/CI mana pun. Tidak ada perubahan
`.gitignore` pada sesi ini; bila skrip dump rute dijalankan lagi, tambahkan
`route_*.tmp.*` ke `.gitignore` agar tidak ikut ter-commit.

### 10. Kebijakan privasi belum menyebut data rekening bank — ✅ DIPERBAIKI

`resources/views/privacy/public.blade.php` kini menyebut: jenis data rekening
(nomor + nama pemilik), tujuan (pengembalian dana), siapa yang melihat (staf
klinik, hanya setelah aksi sengaja + audit), enkripsi, dan ikut terhapus saat
akun dihapus.

### 11. Klaim dokumen vs kode — ✅ DIPERBAIKI

- Komentar `AuthController::revokeSessions` diperbaiki (token perangkat ini
  dipertahankan, bukan dibuat ulang).
- `docs/REFUND_ACCOUNT.md` diperbarui: alur reveal + audit, penolakan field
  `refund_*` (422), notifikasi hasil peninjauan, migrasi pembersihan plaintext,
  daftar tes baru.
- Bagian 9 baru di `docs/CHANGELOG_PERUBAHAN_2026-12-08.md` mencatat semua
  perbaikan ini dan menyebut angka lama (793 test / 120 path) sebagai catatan
  historis.

### 12. String hardcode di `PrivacySecurityScreen.kt` — ⚪ TIDAK DIUBAH (sengaja)

Seluruh layar itu memang memakai teks Indonesia inline (gaya berkasnya sejak
awal). Mengubah hanya satu-dua baris akan membuat berkas tidak konsisten.
Layar baru (`DevicesSecurityScreen`, `RefundAccountSheet`) sudah memakai
`strings.xml`.

### 13. Cookie sesi admin belum dipaksa `Secure` — ✅ DIPERBAIKI

`config/session.php`: `'secure' => env('SESSION_SECURE_COOKIE', str_starts_with((string) env('APP_URL'), 'https://'))`.
Instalasi https otomatis memakai cookie Secure; pengembangan lokal
(`http://127.0.0.1`) tetap bisa login. Override didokumentasikan di
`.env.example`. **Tetap perlu dicek di server produksi** bahwa `APP_URL` sudah
`https://`.

---

## Berkas yang berubah pada perbaikan ini

Backend:

- `app/Http/Controllers/Admin/BookingController.php` — `refundDestinationFor()`,
  `revealRefundAccount()`, `scopedBookingQuery()`.
- `app/Http/Controllers/Api/AuthController.php` — tolak field `refund_*` di
  `updateProfile`; komentar `revokeSessions`.
- `app/Models/User.php` — `refund_*` keluar dari `$fillable`, masuk `$hidden`.
- `app/Models/UserRefundAccount.php` — `BLOCKED_STATUSES`, scope `usable()`.
- `app/Services/BankAccount/RefundAccountManager.php` — notifikasi hasil
  peninjauan, audit ubah/hapus.
- `app/Providers/AppServiceProvider.php` — rate limiter `admin-sensitive`.
- `routes/web.php` — route reveal (di grup `admin.auth`).
- `resources/views/admin/bookings/show.blade.php` — nomor tersamar + tombol
  reveal + kotak peringatan rekening diblokir.
- `resources/views/privacy/public.blade.php` — kebijakan privasi.
- `resources/lang/{id,en}/admin.php` — 9 kunci teks baru.
- `config/session.php`, `.env.example` — cookie sesi.
- `database/migrations/2026_12_12_000001_purge_legacy_refund_columns.php` — baru.
- `tests/Feature/AdminBookingRefundAccountTest.php` — baru (5 test).
- `tests/Feature/AdminRefundAccountReviewTest.php` — baru (4 test).
- `tests/Feature/RefundAccountApiTest.php` — +1 test.

Android:

- `ui/screens/notification/NotificationsScreen.kt`,
  `ui/navigation/PetHealNavHost.kt` — tujuan notifikasi.
- `data/repository/AuthRepository.kt` — method mati dihapus.

Dokumen: `docs/INDEX.md`, `docs/CHANGELOG_PERUBAHAN_2026-12-08.md`,
`PetHeal_Backend/docs/REFUND_ACCOUNT.md`.

---

## Catatan untuk agent berikutnya

- Jangan mengembalikan `revealAccountNumber()` ke blade mana pun. Nomor utuh
  hanya boleh keluar dari `BookingController::revealRefundAccount()` karena
  hanya jalur itu yang tercatat di audit log.
- Jangan menambah rekening yang lolos ke tujuan transfer tanpa lewat
  `isUsable()` / scope `usable()`.
- Jangan memakai field `refund_*` di `users` untuk kode baru; sumber
  kebenarannya `user_refund_accounts` (terenkripsi).
- Dua tautan notifikasi (`security`, `refund_account`) sudah dipetakan di
  `NotificationsScreen`; tambahkan cabang baru di `when` bila menambah tipe
  notifikasi, jangan biarkan jatuh ke `else -> null`.

---

## Putaran kedua — UI/UX, performa, dependensi, security

Diminta memeriksa ulang empat dimensi. Hasil per dimensi, dengan bukti yang
dijalankan pada sesi ini.

### Security

| Cek | Hasil |
|---|---|
| `composer audit` | 2 advisory: `laravel/framework` 12.76.0 (medium, API `whereRelation/wherePivot/whereNot`) dan `laravel/pint` 1.30.4 (medium, dev-only) |
| Pemakaian API rentan | **tidak dipakai** di `app/`, `resources/`, `routes/` → tidak dapat dieksploitasi di kode ini, tetapi versi tetap perlu dinaikkan |
| `npm audit --omit=dev` | 0 kerentanan |
| `{!! !!}` tanpa escape | 4 pemakaian, semuanya `json_encode` di `<script type="application/json">`. 3 sudah `JSON_HEX_*`; **1 belum** (`admin-boot`) → diperbaiki |
| Android `network_security_config` | `cleartextTrafficPermitted="false"` (release) |
| Android backup | `allowBackup=false` + `dataExtractionRules` |
| Token Android | AES/GCM + AndroidKeyStore (`TokenCipher.kt`) |
| Debug tool | tidak ada telescope/debugbar; `APP_DEBUG=false`; `/api/health` tidak membocorkan kredensial |

**Perbaikan yang dikerjakan:** `resources/views/layouts/admin.blade.php`
(`admin-boot`) memakai `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS |JSON_HEX_QUOT`.
Dibuktikan dengan flash message berisi `</script><script>alert(1)</script>`:
HTML tidak lagi bisa ditutup lebih awal dan `JSON.parse` tetap valid.

**Perlu tindakan (belum dikerjakan, butuh keputusan):**

```bash
composer update laravel/framework --with-dependencies   # 12.77+ menutup advisory
composer update laravel/pint --with-dependencies        # 1.32.2+ (dev-only)
vendor/bin/phpunit                                      # wajib diulang setelah update
```

### Performa (diukur langsung lewat kernel, DB lokal, cache `file`)

| Halaman | Query | Waktu (hangat) |
|---|---|---|
| `/admin/bookings` | 12 | 67–178 ms |
| `/admin/bookings/{id}` | 16 | 51 ms |
| `/admin/payments` | — | 245 ms |
| `/admin` (dashboard) | — | 118 ms |
| `/admin/refund-accounts` | — | 48 ms |
| `/admin/banks` | — | 71 ms |

- Index tabel baru lengkap (`auth_devices`, `security_events`,
  `user_refund_accounts`, `banks` — termasuk rename `type`→`bank_category` yang
  tetap ter-index).
- `opcache` aktif. `config` dan `route` **belum di-cache** (wajar di mesin
  pengembang; jalankan `php artisan optimize` saat deploy).
- **Catatan:** `BookingController::exportPdf()` memakai `$query->get()` tanpa
  batas. Untuk klinik dengan riwayat panjang, ekspor PDF bisa berat. Saran:
  batasi baris (mis. 2000) atau proses bertahap; perilaku ini sengaja belum
  diubah karena memengaruhi fitur laporan.

### UI/UX Android

- `lintDebug`: **1 error, 100 warning**. Error tunggal =
  `JavascriptInterface` pada `TurnstileBox.kt:301` — **false positive**: kedua
  method bridge sudah ber-`@JavascriptInterface` (baris 193 & 200), lint tidak
  membacanya karena objeknya `object {}` anonim. CI tidak menjalankan lint
  (`docs/CI_CD.md` hanya `assembleDebug` + `testDebugUnitTest`), jadi tidak
  memblokir. Bila ingin bersih: `@SuppressLint("JavascriptInterface")` pada
  baris `addJavascriptInterface` + komentar alasannya.
- Warning terbanyak: `UseTomlInstead` (36), `UnusedResources` (24),
  `PluralsCandidate` (7), `DefaultLocale` (7 — `String.format` tanpa locale di
  `Formatters.kt`). Kosmetik, bukan bug.
- Layar baru (`DevicesSecurityScreen`, `RefundAccountSheet`): 44
  `stringResource` per layar, 0 teks hardcode, 0 tombol ikon tanpa
  `contentDescription`, state loading/empty/error tersedia.

### UI/UX Web

- Smoke test seluruh halaman admin (ID + EN) lulus; kotak rekening memakai
  `dark:` lengkap, elemen `<button>` asli (bisa keyboard), pesan galat
  `role="alert"`.
- Tidak ada lagi jalur yang mencetak nomor rekening utuh di HTML.

### Kesimpulan putaran kedua

Tidak ada temuan P0 baru. Yang tersisa hanya pekerjaan pemeliharaan:
naikkan 2 paket Composer (patch), pertimbangkan batas ekspor PDF, dan opsional
membersihkan warning lint. Semua uji lain hijau: 823 test backend, PHPStan
tanpa error, Pint bersih, `compileDebugKotlin` sukses.

---

## Status akhir sebelum commit manual

Tiga pekerjaan pada permintaan terakhir (rincian di
`docs/CHANGELOG_PERUBAHAN_2026-12-08.md` §10–§12):

1. **Aktivasi 2FA** — QR dibuat di server (`App\Services\QrCodeService`, GD),
   label issuer (`PetHeal Admin` / `PetHeal Superadmin`) + email, kunci disalin
   tanpa spasi, dan tautan `otpauth://` untuk input manual.
2. **Ganti kata sandi admin** — kolom "kata sandi saat ini" dihapus di web;
   verifikasi tetap lewat kode OTP email, sama seperti portal dokter. Portal
   dokter tidak berubah karena memang sejak awal tidak meminta sandi lama.
3. **Indikator kekuatan kata sandi** — satu komponen web
   (`resources/views/components/password-strength.blade.php`) dan satu komponen
   Android (`ui/components/PasswordStrengthMeter.kt`). Daftar syarat dan daftar
   kata sandi umum diambil dari `App\Rules\StrongPassword::uiRules()` /
   `commonPasswords()`, jadi tampilan tidak bisa melenceng dari aturan server.

Verifikasi akhir, dijalankan pada keadaan file sekarang:

| Pemeriksaan | Hasil |
|---|---|
| `phpunit` (seluruh suite) | 832 test / 7585 assertion, OK |
| `phpstan analyse` | tanpa error |
| `pint --test` | bersih |
| `:app:testDebugUnitTest` | 141 test, 0 gagal |
| `:app:compileDebugKotlin` | BUILD SUCCESSFUL |
| `git diff --check` | bersih (tanpa baris kosong di akhir file) |

Catatan untuk agent berikutnya:

- `AdminTwoFactorSetupPageTest` sempat *flaky*: QR didekode ulang dari kunci
  acak tiap test, dan dekoder chillerlan gagal sesekali (`failed to read
  version`) walau gambarnya benar. Sekarang test memeriksa tautan `otpauth://`
  di halaman dan memastikan PNG-nya asli, sedangkan pembacaan QR diuji dengan
  kunci **tetap** agar deterministik. Jangan kembalikan dekode berbasis kunci
  acak.
- Jangan menambah kembali kolom "kata sandi saat ini" ke form ganti sandi admin.
- Form sandi baru (web maupun Android) wajib memakai komponen bersama di atas.
