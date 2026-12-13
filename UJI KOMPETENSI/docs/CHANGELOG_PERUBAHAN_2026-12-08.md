# CHANGELOG PERUBAHAN — 2026-12-08

> Untuk menjawab "kenapa ada ratusan berkas berubah?".
> Ringkasnya: **±95% perubahan adalah format otomatis** (Laravel Pint, satu kali),
> sisanya perbaikan logika, test, konfigurasi, dan dokumen baru.
>
> Tidak ada berkas proyek yang dihapus. Tidak ada `git commit`/`push`.

> **Tambahan (permintaan fitur):** perangkat & keamanan akun — lihat bagian 7.

---

## 1. Ringkasan angka

| Kategori | Jumlah berkas | Isi |
|---|---|---|
| Format otomatis (Pint) | ±410 | Spasi, urutan import, kutip, koma, line ending — **tanpa ubah logika** |
| Perbaikan logika (backend) | 5 | Lihat bagian 2 |
| Perubahan test | 95 | Password fixture, helper 2FA, test lama yang usang |
| Konfigurasi & dependency | 8 | `phpunit.xml`, `.env.testing`, `composer.*`, `phpstan.*`, `config/*` |
| Android (logika/UI) | 9 + 4 baru | Cache offline + banner |
| Dokumen baru | 12 | `docs/INDEX.md`, `docs/CI_CD.md`, `docs/ta/*`, dll. |
| Pipeline CI | 1 baru | `.github/workflows/petheal-ci.yml` |

Verifikasi: `pint --test` lulus (621 berkas), `phpstan` level 5 lulus,
**780 test backend lulus**, **124 test Android lulus**, **8 test E2E lulus**.

---

## 2. Perbaikan logika (yang benar-benar mengubah perilaku)

| Berkas | Perubahan | Dampak |
|---|---|---|
| `app/Models/User.php` | `fill()` sekarang menghormati `forceFill()` (cek `isUnguarded()`) | **Bug kritis:** sebelumnya `forceFill()` diam-diam membuang `two_factor_secret`, `disabled_at`, `clinic_id`, `password_policy_version`. Artinya 2FA tidak benar-benar tersimpan dan menonaktifkan staf tidak berefek. Kini tersimpan, dan `update()` tetap diblokir (perlindungan C1 tetap ada) |
| `app/Services/HumanVerificationGate.php` | Menghormati `security.human_verification_enabled` | Test otomatis tidak lagi memanggil Cloudflare (deterministik, tanpa jaringan) |
| `config/security.php` | Flag `human_verification_enabled` | Pengendali di atas |
| `app/Console/Commands/SecurityCheck.php` | FATAL bila verifikasi manusia dimatikan di luar `testing`/`local` | Mencegah konfigurasi uji terbawa ke produksi |
| `app/Http/Controllers/Admin/StaffController.php` | Set `password_policy_version` saat menyetujui permintaan gabung | Staf baru tidak dipaksa ganti sandi yang baru saja ia buat |
| `app/Providers/AppServiceProvider.php` | Gate `viewApiDocs` (super admin / `API_DOCS_PUBLIC`) | `/docs/api` aman dibuka untuk demo, tertutup di produksi |

---

## 3. Konfigurasi & dependency

| Berkas | Perubahan |
|---|---|
| `phpunit.xml` | Blok `<source>` (cakupan hanya `app/`), komentar; laporan cakupan dibuat lewat flag CI |
| `.env.testing` (baru) | Lingkungan uji deterministik: DB `pet_heal_test`, array cache/mail/session, captcha mati |
| `.env.example` | `API_VERSION`, `API_DOCS_PUBLIC`, `API_DOCS_TITLE` |
| `composer.json` | `barryvdh/laravel-dompdf` `*` → `^3.1` (kompatibel `composer validate --strict`) |
| `composer.lock` | `composer update` → Laravel 12.76, Symfony/Guzzle patch. **`composer audit`: 0 celah** (sebelumnya 82 advisory) |
| `phpstan.neon` + `phpstan-baseline.neon` (baru) | Larastan level 5; 1.235 temuan lama dibekukan, kode baru wajib bersih |
| `config/scramble.php` (baru) | OpenAPI 3.1, Bearer otomatis, server eksplisit agar hasil ekspor stabil |
| `public/openapi.json` (baru) | 134 operasi / 116 path; dijaga `OpenApiContractTest` |
| `.gitignore` | Abaikan `e2e/node_modules`, hasil E2E, kredensial uji, `build/` |
| `AGENTS.md` (backend) | Perintah gerbang mutu + koreksi info akun demo + pintu masuk `docs/INDEX.md` |

---

## 4. Test yang berubah (95 berkas)

Alasan, bukan sembarang edit:

1. **Password fixture** (`password123`, `rahasia123`, `sandi-baru-123`, …) tidak
   memenuhi kebijakan kata sandi yang sudah ada (huruf besar + bukan kata umum).
   Diganti nilai kuat yang konsisten antara `Hash::make()` dan `Hash::check()`.
2. **2FA** kini wajib; test login panel memakai helper baru
   `tests/Concerns/LogsInAsStaff.php` untuk menyelesaikan langkah TOTP.
3. **`forceFill()`** dipakai di fixture yang mengubah `clinic_id`/`disabled_at`
   (sebelumnya `update()` diblokir guard — itu benar, test-nya yang salah).
4. Test baru: `tests/Feature/OpenApiContractTest.php`.

---

## 5. Berkas baru (34)

- `.github/workflows/petheal-ci.yml`
- `PetHeal_Backend/config/scramble.php`, `phpstan.neon`, `phpstan-baseline.neon`,
  `public/openapi.json`, `tests/Concerns/LogsInAsStaff.php`,
  `tests/Feature/OpenApiContractTest.php`, `app/Console/Commands/ProvisionE2eEnvironment.php`
- `PetHeal_Backend/e2e/` (Playwright: config, 8 test, helper TOTP/login, README)
- `PetHeal_Android/.../data/local/OfflineCache.kt`,
  `ui/components/OfflineCacheBanner.kt`, `test/.../OfflineFileStoreTest.kt`,
  `androidTest/.../SecurityAndCacheInstrumentedTest.kt`, `docs/OFFLINE_CACHE.md`
- `docs/INDEX.md`, `docs/CI_CD.md`, `docs/ROADMAP_TUGAS_AKHIR.md`,
  `docs/production/MONITORING_ALERTS.md`, `docs/production/RESTORE_DRILL.md`,
  `docs/ta/` (7 berkas), `docs/CHANGELOG_PERUBAHAN_2026-12-08.md`

---

## 6. Fitur baru: Perangkat & Keamanan akun

Ditambahkan setelah permintaan: "logout dari semua perangkat, pantau perangkat
yang login, dan deteksi aktivitas mencurigakan otomatis".

**Backend (baru)**

| Berkas | Isi |
|---|---|
| `database/migrations/2026_12_08_000010_create_auth_devices_and_security_events_tables.php` | Tabel `auth_devices` & `security_events` |
| `app/Models/AuthDevice.php`, `app/Models/SecurityEvent.php` | Model + konstanta tipe/severity |
| `app/Services/SecurityMonitoringService.php` | Daftar login, aturan deteksi, cabut sesi, catat kejadian |
| `app/Http/Controllers/Api/DeviceSecurityController.php` | 5 endpoint |
| `app/Http/Middleware/TrackDeviceActivity.php` | "Terakhir aktif" (maks 1 tulis/5 menit per token) |
| `tests/Feature/AuthDeviceSecurityTest.php` | 13 test |
| `docs/SECURITY_DEVICES.md` | Dokumen sumber kebenaran fitur |

**Android (baru/ubah)**

| Berkas | Isi |
|---|---|
| `data/model/DeviceSecurityModels.kt` | DTO + envelope |
| `data/repository/SecurityRepository.kt` | Akses API |
| `ui/screens/settings/DevicesSecurityViewModel.kt` | State & aksi |
| `ui/screens/settings/DevicesSecurityScreen.kt` | UI daftar perangkat + riwayat aktivitas |
| `ui/screens/settings/PrivacySecurityScreen.kt` | Menu "Perangkat & Keamanan" + teks status diperbarui |
| `data/remote/NetworkInterceptor.kt` | Header `X-Device-Name`, `X-Platform`, `X-App-Version` |
| `util/Formatters.kt` | `formatRelativeTime` |
| `app/src/test/.../DeviceSecurityFormattingTest.kt` | 5 test JVM |

**Perubahan perilaku yang menyentuh fitur lama**

- `AuthController` memanggil `registerLogin` pada 4 titik pembuatan token
  (login, verifikasi OTP daftar, Firebase login, daftar Google).
- Logout menandai perangkat `revoked_at` (tidak dihapus).
- `DELETE /auth/sessions` mencabut token **dan** perangkat lain, lalu mencatat
  kejadian keamanan.
- Reset kata sandi mencabut semua perangkat + mencatat kejadian.

**Verifikasi terakhir:** 793 test backend, 129 test Android, 8 test E2E lulus;
Pint & Larastan hijau; `public/openapi.json` berisi 120 path (termasuk 5 endpoint
baru) dan `OpenApiContractTest` lulus.

---

## 6b. Fitur: Rekening refund dengan Bank Account Inquiry Flip

| Berkas | Isi |
|---|---|
| `database/data/indonesian_banks.php` | 133 bank & e-wallet dari daftar resmi Flip |
| `database/migrations/2026_12_09_000001_*` | Tabel `banks` + kolom verifikasi |
| `database/migrations/2026_12_09_000002_switch_refund_inquiry_to_flip.php` | Rename `provider_code`, kolom status/provider/ref, sinkron bank, remap kode lama |
| `app/Services/BankInquiry/*` | `FlipBankAccountInquiry` + `UnavailableInquiry` |
| `app/Services/RefundAccountService.php` | Normalisasi, cache, verifikasi ulang, simpan transaksional |
| `app/Http/Controllers/Api/RefundAccountController.php` | `GET /api/banks`, verify, save |
| `app/Console/Commands/SyncBankList.php` | `petheal:sync-banks` |
| `tests/Feature/RefundAccountTest.php`, `tests/Feature/FlipBankInquiryTest.php` | 18 test |
| `RefundAccountSheet.kt`, `RefundAccountViewModel.kt`, `RefundAccountRepository.kt` | UI: pilih bank, Verifikasi Rekening, nama read-only |
| `docs/REFUND_ACCOUNT.md` | Dokumen sumber kebenaran |

Rencana Midtrans Iris/Disbursement dibatalkan: yang dibutuhkan hanya inquiry
rekening, bukan payout. Tidak ada nama pemilik yang diisi manual — nama hanya
berasal dari respons Flip, dan rekening tidak bisa disimpan bila verifikasi
belum tersedia.

---

## 6c. Perubahan: verifikasi rekening pindah dari Flip ke Xendit

Bagian 6b di atas dipertahankan sebagai catatan historis. Penyedia inquiry
rekening sekarang **Xendit Bank Validator / Name Validator**
(`POST /v1.2/identity/bank_account_validation_details`).

| Berkas | Isi |
|---|---|
| `app/Services/BankInquiry/XenditBankAccountInquiry.php` | Driver Xendit: Basic auth (API key sebagai username), polling `PENDING`, pemetaan `COMPLETED`/`FAILED` |
| `app/Services/BankInquiry/FlipBankAccountInquiry.php` | Dihapus |
| `database/data/indonesian_banks.php` | `provider_code` diganti kode resmi (`harda`→`allo`, `agris`→`ibk`, `mutiara`→`jtrust`, `bsm`→`bsi`, `artos`→`jago`, `yudha_bakti`→`bnc`, `kesejahteraan_ekonomi`→`seabank`, `royal`→`bca_digital`) |
| `database/migrations/2026_12_09_000003_*` | Nilai `refund_account_provider` lama (`flip` dan nilai antar) → `xendit` |
| `database/migrations/2026_12_10_000001_*` | Menyegarkan `provider_code` pada database yang sudah berjalan (idempoten) |
| `config/refund_account.php`, `.env.example` | `BANK_INQUIRY_DRIVER=xendit`, `XENDIT_API_KEY`, timeout, polling |
| `tests/Feature/XenditBankValidatorTest.php` | 16 kasus (menggantikan `FlipBankInquiryTest`) |
| `docs/REFUND_ACCOUNT.md` | Dokumen sumber kebenaran fitur |

Aplikasi Android **tidak berubah**: layar rekening hanya menampilkan status dari
server dan tidak menyebut nama penyedia, sehingga perpindahan penyedia tidak
memerlukan rilis APK. Perilaku yang disesuaikan dengan kontrak Xendit:
`FAILED` + `failure_reason`, `need_review` (dianggap `blocked`, bukan `pending`),
`is_virtual_account` (ditolak), dan HTTP 400
`UNSUPPORTED_BANK_CODE_ERROR` (dianggap `unavailable`, bukan salah pengguna).

### 6d. Penamaan akhir: Xendit Bank Validator

Seluruh nama internal memakai **xendit**: kelas `XenditBankAccountInquiry`,
driver `xendit`, env `XENDIT_API_KEY` / `XENDIT_BASE_URL` / `XENDIT_TIMEOUT` /
`XENDIT_CONNECT_TIMEOUT` / `XENDIT_POLL_ATTEMPTS` / `XENDIT_POLL_DELAY_MS`,
nilai `refund_account_provider = 'xendit'`, nama test, dan dokumentasi.

Produk ini memakai kredensial terpisah dari Xendit Payments: secret key
`xnd_...` tidak berlaku untuk endpoint validasi rekening, dan `XENDIT_BASE_URL`
wajib diisi host yang diberikan Xendit saat onboarding (sandbox dan produksi
berbeda). Driver tidak diaktifkan bila kunci **atau** host kosong.

Tidak ada perubahan route atau aplikasi Android. Rekening lama tetap valid;
`refund_account_provider` hanya jejak audit.

---

## 7. Cara memeriksa dengan cepat

```powershell
# hanya perubahan logika (bukan format)
git diff --stat -- "UJI KOMPETENSI/PetHeal_Backend/app/Models/User.php" `
  "UJI KOMPETENSI/PetHeal_Backend/app/Services/HumanVerificationGate.php" `
  "UJI KOMPETENSI/PetHeal_Backend/app/Http/Controllers/Admin/StaffController.php"

# daftar berkas yang berubah
git status --short

# memastikan tidak ada berkas terhapus
git status --short | Select-String "^ D"
```

Bila ingin **membatalkan** reformat Pint saja (diff jadi lebih kecil), jalankan
`vendor\bin\pint --test` untuk melihat daftar, lalu `git checkout --` pada berkas
yang **tidak** ada di bagian 2 dokumen ini. Jangan membatalkan berkas yang
memang diperbaiki logikanya.

---

## 8. Pembaruan 11 Desember 2026 — rekening refund divalidasi lokal

Seluruh integrasi inquiry rekening eksternal dihapus dan diganti validasi
Laravel murni (tanpa API, tanpa biaya, tanpa kredensial pihak ketiga).

Dihapus:

- `app/Services/BankInquiry/` (kontrak, hasil, driver Xendit, fallback).
- Binding driver di `app/Providers/AppServiceProvider.php`.
- `app/Console/Commands/SyncBankList.php` (`petheal:sync-banks`).
- Kolom `banks.provider_code` dan env `BANK_INQUIRY_*` / `XENDIT_*`.
- Endpoint `POST /api/auth/refund-account/verify` dan `PUT /api/auth/refund-account`.
- Migrasi remap provider Xendit dan penyegaran kode bank Xendit.
- Tes `XenditBankValidatorTest`, `RefundAccountTest`, dan dua kasus refund di
  `RefundAccountAndServiceCancelTest`.

Ditambah/diubah:

- Migrasi `2026_12_11_000001_rebuild_banks_catalog_schema.php`: kategori bank,
  `short_name`, status & sumber aturan, rename kolom panjang, hapus
  `provider_code`, sinkron katalog 136 bank.
- Migrasi `2026_12_11_000002_create_user_refund_accounts_table.php`: tabel
  rekening terenkripsi + backfill dari `users.refund_*`.
- `app/Services/BankAccount/{BankAccountValidator,BankAccountNormalizer,BankCatalogService,RefundAccountManager,BankAccountValidationResult}.php`.
- `RefundAccountController` baru (CRUD + validate + primary), Form Request,
  API Resource, dan `UserRefundAccountPolicy`.
- Profil `/api/auth/profile` kini mengirim `refund_accounts` (tersamar) dan
  menolak perubahan rekening lewat endpoint profil.
- Android: model/API/repository/ViewModel/layar rekening ditulis ulang; nama
  pemilik diketik pengguna, konfirmasi kepemilikan wajib, tanpa label
  "terverifikasi bank".
- Panel admin `/admin/banks` dan `/admin/refund-accounts` (super_admin).

Integrasi pembayaran Midtrans (booking, down payment, pet shop, webhook)
tidak diubah.

---

## 9. Perbaikan audit 12 Desember 2026

Audit atas perubahan sesi sebelumnya menemukan beberapa hal yang perlu
dirapikan. Tidak ada fitur baru di bagian ini; semuanya memperbaiki perilaku
yang sudah ada.

**Nomor rekening tidak lagi dicetak penuh di halaman booking**

- `resources/views/admin/bookings/show.blade.php` hanya memuat
  `maskedNumber()`. Nomor utuh diambil lewat tombol "Lihat nomor lengkap" →
  `POST /admin/bookings/{id}/refund-account/reveal`
  (`BookingController::revealRefundAccount`, rate limit `admin-sensitive`
  6/menit).
- Aksi itu menulis `audit_logs` (`refund_account.reveal`). Ciphertext yang tidak
  terbaca dibalas `409`, rekening yang tidak memenuhi syarat dibalas `404`.
- Rekening berstatus `rejected`/`disabled` tidak pernah ditawarkan sebagai
  tujuan transfer (`UserRefundAccount::BLOCKED_STATUSES` + scope `usable()`);
  halaman menampilkan peringatan agar pemilik memperbarui rekening.

**Rekening refund di API dan panel**

- `PUT /api/auth/profile` menolak field `refund_*` dengan `422`
  (`code: refund_account_endpoint_moved`). Sebelumnya field itu diabaikan
  tetapi tetap dibalas sukses — klien lama bisa mengira datanya tersimpan.
- `RefundAccountManager::adminReview` mengirim notifikasi in-app
  (`type: refund_account`) ke pemilik setiap status berubah, beserta catatan
  admin. Kegagalan notifikasi tidak membatalkan peninjauan.
- Ubah dan hapus rekening oleh pemilik menulis `audit_logs`
  (`refund_account.update` / `refund_account.delete`).
- Migrasi `2026_12_12_000001_purge_legacy_refund_columns.php` mengosongkan
  kolom plaintext lama `users.refund_account_number`, `refund_bank_name`, dan
  `refund_account_holder` **hanya** untuk pengguna yang rekeningnya sudah
  tersalin ke `user_refund_accounts`. Kolom itu juga dikeluarkan dari
  `$fillable` dan ditambahkan ke `$hidden` pada model `User`.

**Aplikasi Android**

- Notifikasi bertipe `security` kini membuka layar Perangkat & Keamanan
  (sebelumnya jatuh ke snackbar "tidak ada halaman tujuan"), dan notifikasi
  `refund_account` membuka tab Profil.
- `AuthRepository.updateRefundAccount()` dihapus. Jalur itu sudah mati sejak
  layar rekening memakai `RefundAccountRepository`.

**Konfigurasi dan dokumen**

- `config/session.php`: cookie sesi otomatis `Secure` bila `APP_URL` memakai
  `https://`. Pengembangan lokal (`http://127.0.0.1`) tidak terpengaruh.
  `SESSION_SECURE_COOKIE` didokumentasikan di `.env.example` sebagai override.
- Kebijakan privasi publik menyebut data rekening pengembalian dana, tujuan
  pemrosesan, siapa yang melihat, dan bahwa nomor disimpan terenkripsi serta
  setiap pembukaan tercatat.
- Komentar `AuthController::revokeSessions` diperbaiki: token perangkat ini
  dipertahankan, bukan dibuat ulang.

**Verifikasi**

- `phpunit` seluruh backend: 823 test / 7522 assertion lulus.
- `phpstan` (Larastan): tanpa error.
- Migrasi dijalankan pada database lokal: 1 baris plaintext dibersihkan,
  rekening terenkripsi tetap utuh.
- Angka pada bagian 6 dokumen ini ("793 test", "120 path") adalah catatan saat
  itu; jumlah path OpenAPI sekarang 126.

---

## 10. Halaman aktivasi 2FA: QR code + label akun yang jelas

Masalah yang dilaporkan: kunci manual disalin lalu ditempel ke aplikasi
authenticator, tetapi entri yang muncul tidak punya judul sehingga admin ragu,
dan kode 6 digit ditolak ("kode tidak cocok").

Penyebab yang bisa dihilangkan dari sisi halaman:

- Aplikasi authenticator **tidak** menyimpan judul dari teks kunci; pada mode
  "Enter a setup key" judul harus diketik sendiri. Karena itu halaman sekarang
  menampilkan QR: memindai QR mengisi issuer + akun + kunci sekaligus.
- Kunci yang disalin sebelumnya membawa spasi (`IHZQ CUIR …`). Tombol
  **Salin kunci** kini menyalin 32 karakter tanpa spasi; teks yang tampil tetap
  dikelompokkan 4 huruf agar mudah dibaca.

Perubahan:

- `app/Services/QrCodeService.php` (baru) — QR dibuat **di server** dengan
  `chillerlan/php-qrcode` yang sudah menjadi dependensi. Kunci TOTP tidak
  pernah dikirim ke layanan QR pihak ketiga. Bila GD/pustaka tidak tersedia,
  halaman tetap berjalan dengan kunci manual.
- `AdminTwoFactorController::setup()` — issuer mengikuti peran
  (`PetHeal Admin` / `PetHeal Superadmin`) + email akun sebagai nama akun,
  mengirim `qr`, `secretRaw`, `issuer`, dan `isSuperAdmin` ke view.
- `resources/views/admin/auth/two-factor.blade.php` — alur 3 langkah
  (pindai QR → daftar manual dengan nama akun yang harus diketik → masukkan
  kode), pratinjau nama akun di samping QR, tautan `otpauth://` untuk membuka
  aplikasi langsung dari ponsel, dan penyalinan yang aman di peramban tanpa
  Clipboard API.
- Pesan galat kode kini menyebut dua hal yang paling sering salah: kunci
  ditempel dengan spasi, dan jam perangkat tidak otomatis.

Verifikasi:

- `tests/Feature/AdminTwoFactorSetupPageTest.php` — 4 test: kunci tanpa spasi,
  label issuer + akun, **QR didekode ulang** dan isinya sama dengan URI
  otpauth, kode dari kunci tersebut diterima server (2FA aktif), halaman
  challenge tidak ikut berubah.
- `pint` dan `phpstan` bersih.

---

## 11. Ganti kata sandi panel admin tanpa kolom "Kata sandi saat ini"

Permintaan: admin yang benar-benar lupa kata sandinya tetap harus bisa
menggantinya setelah berhasil masuk, tanpa terhalang kolom kata sandi lama.

- `AdminAuthController::updatePassword()` tidak lagi meminta/memeriksa
  `current_password`. Verifikasi ulang tetap ada dan tetap wajib: **kode 6 digit
  ke email akun** (sekali pakai, batas kirim 2/menit + 10/hari) plus sesi admin
  yang sah dan kebijakan sandi kuat.
- `resources/views/admin/settings/partials/keamanan.blade.php`: field kata sandi
  lama dihapus. Formulir kini berisi kode OTP → sandi baru → konfirmasi.
- Ini menyamakan panel admin dengan **portal dokter** yang sejak awal memakai
  pola "sandi baru + kode email" tanpa sandi lama
  (`DoctorProfileController::updatePassword`).
- **Tidak diubah** karena bukan penggantian sandi: ubah email akun
  (`settings/partials/akun.blade.php`) dan re-autentikasi kredensial pembayaran
  produksi (`payment-settings`). Keduanya justru butuh bukti identitas tambahan.
- Aplikasi Android tidak berubah: tidak ada layar "ganti sandi" di sana; yang
  ada hanya alur **lupa sandi** (kode email + sandi baru) di layar masuk, tanpa
  kolom sandi lama.

Verifikasi: `AdminOtpFlowTest` (10 test) — tanpa kode email sandi tidak berubah,
dengan kode sandi berubah dan kode tidak bisa dipakai dua kali, dan halaman
keamanan tidak lagi memuat field `current_password`.

---

## 12. Satu indikator kekuatan kata sandi di semua halaman

Kebijakan sandi sudah satu sumber di backend (`App\Rules\StrongPassword`):
minimal 8 karakter, ada huruf besar, huruf kecil, angka, bukan kata sandi
umum, tidak memuat nama/email sendiri, dan tidak berulang 4 kali. Yang belum
seragam adalah **tampilannya**: baru panel admin yang punya bar kekuatan,
sementara halaman reset/aktivasi lain dan layar Android hanya berupa kolom
sandi biasa.

Perubahan web:

- `app/Rules/StrongPassword.php` — tambah `uiRules()` (kunci + label syarat)
  dan `commonPasswords()` supaya checklist UI tidak pernah berbeda dari aturan
  yang ditegakkan.
- `resources/views/components/password-strength.blade.php` (baru) — komponen
  bersama: tiga batang, label status (Belum diisi / Lemah / Sedang / Aman),
  checklist lima syarat, plus penjaga submit. Gaya ditulis scoped agar sama di
  halaman Tailwind maupun halaman auth mandiri.
- Dipakai di: `admin/settings/partials/keamanan`, `admin/auth/reset-password`,
  `admin/auth/staff-activate`, `auth/patient-activate`,
  `doctor/auth/activate`, `doctor/profile/edit`, `admin/users/create`,
  `admin/users/edit`. Indikator lama di halaman keamanan diganti komponen ini
  (satu implementasi, bukan dua).

Perubahan Android:

- `util/SecurityInputs.kt` — `PasswordRule` kini punya `key` sehingga label
  diambil dari `strings.xml`; pesan galat memakai kunci, bukan teks.
- `ui/components/PasswordStrengthMeter.kt` (baru) — tampilan sama dengan web:
  tiga batang, label status, checklist lima syarat. Dipakai
  `RegisterScreen` (mengganti bar tipis + checklist lokal) dan
  `ResetPasswordSheet` (mengganti tiga batang + satu kalimat).
- `strings.xml` — `pw_strength_*` dan `pw_rule_*`; string `reset_rule_*` yang
  tidak terpakai lagi dihapus.

Verifikasi: `PasswordPolicyConsistencyTest` (4 test) memastikan tiap syarat
menolak sandi dengan pesan yang tepat, daftar aturan UI = aturan server, dan
komponen benar-benar dipakai halaman keamanan admin; `PasswordRulesTest`
(Android, 4 test) memastikan urutan kunci dan pesan sama.

Hasil verifikasi akhir: `phpunit` 832 test / 7585 assertion lulus, PHPStan
tanpa error, Pint bersih, `:app:testDebugUnitTest` 141 test lulus,
`:app:compileDebugKotlin` sukses.

Catatan: test halaman setup 2FA sempat gagal sesekali di suite penuh karena
mendekode QR dari kunci acak. Sekarang test memeriksa tautan `otpauth://` dan
keaslian PNG, lalu membaca ulang QR dari kunci tetap sehingga hasilnya
deterministik.
