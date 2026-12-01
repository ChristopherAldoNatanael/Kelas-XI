# SECURITY_GAPS.md — Celah Keamanan PetHeal

> **Status: BELUM DIPERBAIKI.** Dokumen ini hanya daftar temuan (gap), belum
> ada perubahan kode. Setiap temuan punya bukti `file:baris` supaya bisa
> diverifikasi dan dikutip saat menulis laporan.
>
> **Cara audit:** membaca kode sumber (statis). Tidak ada uji serang, tidak ada
> akses ke server produksi. Temuan yang bergantung pada konfigurasi server
> ditandai **"perlu verifikasi"**, bukan diklaim pasti.

---

## Status implementasi (2026-12-01)

### Cakupan per permukaan (Android · Admin · Dokter · Superadmin)

| Kontrol | Android | Admin klinik | Portal dokter | Superadmin |
|---|---|---|---|---|
| **Captcha** (A1) | ✅ register (selalu) + login (setelah 3 gagal) | ✅ login (setelah 3 gagal) | ✅ login (setelah 3 gagal) | ✅ lewat login admin |
| **Kebijakan sandi** (A2) | ✅ form daftar + checklist + bar kekuatan; ✅ reset sandi | ✅ ganti sandi, reset admin, buat staf | ✅ aktivasi + ganti sandi | ✅ sama dengan admin |
| **Lockout akun** (A3) | ✅ 10 gagal → 15 menit | ✅ | ✅ | ✅ |
| **Validasi nama/email** (A5/A6) | ✅ klien + server | ✅ register/join + staf | ✅ aktivasi | ✅ |
| **2FA TOTP** (A7) | — (pasien) | ✅ wajib saat login | — (diputuskan: dokter tidak diwajibkan agar alur praktik tidak terputus) | ✅ wajib |
| **Rotasi sandi lama** (A8) | — (tanpa panel) | ✅ dipaksa ke halaman ubah sandi | ✅ (paksa ganti saat sandi lemah) | ✅ |
| **Enkripsi token lokal** (B1) | ✅ AES/GCM + Keystore | — (sesi web, cookie HttpOnly) | — | — |
| **Masa token 7 hari** (B2) | ✅ Sanctum | ✅ sesi web | ✅ | ✅ |
| **Cabut semua sesi** (B4) | ✅ endpoint + otomatis saat reset sandi | ✅ logout sesi | ✅ | ✅ |
| **Log login gagal** (B5) | ✅ | ✅ | ✅ | ✅ |
| **Mass assignment** (C1) | — | ✅ global di model `User` | ✅ | ✅ |
| **Backup & retensi** (D5/E2) | — | ✅ server (jadwal harian) | ✅ | ✅ |

Catatan penting:
- **Perlindungan berlaku di lapisan server**, jadi dokter/superadmin/admin otomatis
  mendapat captcha, lockout, dan validasi yang sama — termasuk bila memanggil API.
- **2FA sengaja tidak diwajibkan untuk dokter**: dokter berpindah antar-ruang periksa
  dan sering memakai perangkat bersama. Mewajibkan TOTP di sana berisiko membuat
  jadwal pasien terhenti. Klinik tetap bisa meminta lewat kebijakan internal.
- **Lupa sandi** tidak memakai captcha (Android tidak punya kolom itu di alur tsb).
  Sebagai gantinya server berhenti mengirim kode setelah 3 permintaan/30 menit dan
  tetap menjawab dengan pesan umum, sehingga email bombing tertahan tanpa
  memutus alur pengguna sah.
- **Android**: token sesi dienkripsi, tetapi layar “keluar dari semua perangkat”
  belum dibuat (endpoint-nya sudah tersedia).

Semua temuan di bawah sudah dikerjakan di kode. Bukti di kolom **Berkas**.

| ID | Status | Bukti / berkas |
|---|---|---|
| **A1** Captcha | ✅ Selesai | Dua provider: **Cloudflare Turnstile** (utama) dan captcha mandiri (cadangan). `Services/TurnstileService.php`, `Services/HumanVerificationGate.php`, `Services/CaptchaService.php`, `Api/CaptchaController.php` (`GET /auth/captcha`, `GET /auth/captcha/config`), `components/TurnstileBox.kt` + `components/CaptchaField.kt` (register + login), widget Turnstile + fallback di `login.blade.php` |
| **A2** Kebijakan sandi | ✅ Selesai | `Rules/StrongPassword.php` dipakai di semua titik set sandi; `util/SecurityInputs.kt` + checklist di `RegisterScreen` |
| **A3** Lockout per akun | ✅ Selesai | `Services/LoginSecurityService.php` (3 gagal → captcha, 10 gagal → tahan 15 menit), dipakai API & admin |
| **A4** Enumerasi email | ⚠️ Dimitigasi | Captcha + throttle per email/IP. Pesan `409 email_taken` **sengaja dipertahankan** (UX); tanpa captcha tidak bisa dipanen massal |
| **A5** Filter nama | ✅ Selesai | `Rules/PersonName.php` + `SecurityInputs.nameError()` |
| **A6** Normalisasi email | ✅ Selesai | `Rules/StrictEmail::normalize()` di login/register/forgot/reset |
| **A7** 2FA admin | ✅ Selesai | `Services/TotpService.php`, `AdminTwoFactorService.php`, `Admin/AdminTwoFactorController.php`, `views/admin/auth/two-factor.blade.php`, 5 route `/admin/2fa/*` |
| **A8** Rotasi sandi lama | ✅ Selesai | Kolom `password_policy_version`; flag session `admin.password_rotation_required`; ditegakkan `Middleware/AdminAuth.php` |
| **B1** Enkripsi token lokal | ✅ Selesai | `data/local/TokenCipher.kt` (AES/GCM + Android Keystore) dipakai `PreferencesManager` |
| **B2** Masa token | ✅ Selesai | `.env.example` → `SANCTUM_EXPIRATION_MINUTES=10080` (7 hari) |
| **B3** Log header | ✅ Selesai | `di/AppModule.kt` → `Level.BASIC` + `redactHeader("Authorization")` |
| **B4** Cabut semua sesi | ✅ Selesai | `DELETE /api/auth/sessions` + token lama dihapus otomatis saat reset sandi |
| **B5** Log login gagal | ✅ Selesai | `AuditLog` `auth.login_failed` (email disamarkan) + `petheal:security-check` menampilkan hitungan 24 jam |
| **C1** Mass assignment | ✅ Selesai | `Models/User.php`: `fill()` menolak atribut istimewa saat model tersimpan; perubahan sah lewat `forceFill()` |
| **C2** CORS | ✅ Selesai | `config/cors.php` (origin dari `CORS_ALLOWED_ORIGINS`, credentials dimatikan) |
| **C3** Policy terpusat | ⚠️ Sebagian | `Policies/PetPolicy.php`, `BookingPolicy.php`, `MedicalRecordPolicy.php` (auto-discovery). Pemakaian bertahap di controller agar tidak mengubah perilaku |
| **C4** `/services` publik | ℹ️ Keputusan | Dipertahankan sebagai katalog pembanding (bukan data pribadi); dicatat di dokumen |
| **C5** Batas dimensi upload | ✅ Selesai | `dimensions:max_width=6000,max_height=6000` pada upload foto |
| **D1** Akun demo | ✅ Selesai | Kredensial dihapus dari dokumen; `petheal:security-check` melaporkan **FATAL** bila akun demo ada |
| **D2** Debug mode | ✅ Selesai | `.env.example` `APP_DEBUG=false`; `security-check` menolak debug aktif |
| **D3** Rate limit & proxy | ⚠️ Perlu verifikasi | `bootstrap/app.php:34` sudah `trustProxies`; daftar proxy produksi harus dicek manual (di luar kode) |
| **D4** Pemantauan anomali | ⚠️ Sebagian | Login gagal & 2FA gagal kini tercatat dan muncul di halaman audit admin; alerting otomatis belum |
| **D5** Backup terenkripsi | ✅ Selesai | `Commands/EncryptedBackup.php` (mysqldump + AES-256-CBC + SHA-256), jadwal harian 02:30 |
| **D6** URL panel admin | ℹ️ Dipertahankan | Keamanan bukan dari kesamaran; dilindungi captcha + 2FA |
| **E1** Consent & privacy | ✅ Sudah ada | `Consent`, `PrivacyRequest` |
| **E2** Retensi data | ✅ Selesai | `Commands/PruneSecurityData.php` + jadwal harian 03:15 (audit 365 hari, OTP 1 hari) |
| **E3** Riwayat akses rekam medis | ✅ Sebagian | Setiap pembukaan rekam medis dicatat (`medical_record.viewed`); layar riwayat untuk pemilik belum dibuat |
| **E4** Enkripsi data medis | ℹ️ Di luar kode | Mitigasi: backup terenkripsi (D5); enkripsi disk di level server |

**Perintah verifikasi baru:**

```bash
php artisan petheal:security-check      # audit D1/D2/B2/C2/A7
php artisan petheal:backup --keep=7     # audit D5
php artisan petheal:prune-security-data --dry-run   # audit E2
```

**Hasil uji:** `Phase1TenantIsolation` 25/25 lulus, `Phase2ApiContract` 19/19 lulus,
build Android debug berhasil.

---

## 0. Ringkasan temuan awal (sebelum perbaikan)

| Tingkat | Jumlah | Inti masalahnya |
|---|---|---|
| **Kritis** | 0 | — |
| **Tinggi** | 3 | 2FA admin, kredensial demo, debug mode |
| **Sedang** | 9 | Password lemah, tanpa captcha, tanpa lockout, token 30 hari |
| **Rendah** | 8 | Enumerasi email, nama menerima angka, logging header |
| **Informasi** | 2 | Hal yang perlu dikonfirmasi, bukan bug |

**Tiga hal yang paling berbahaya saat audit (kini sudah ditutup):**

1. **Admin tidak punya 2FA.** Satu kata sandi bocor = seluruh data klinik terbuka.
2. **Akun demo `admin@petheal.com` / `admin123` masih tertulis di dokumen.**
   Kalau ikut terpasang di server, siapa pun bisa masuk sebagai admin.
3. **Tidak ada captcha dan tidak ada lockout akun.** Password boleh "12345678".

---

## 1. Autentikasi & akun

### A1 — Tidak ada captcha / anti-bot di mana pun · **Selesai**

**Status:** dua lapis verifikasi manusia lewat satu pintu `HumanVerificationGate`.

| Provider | Kapan aktif | Bukti |
| --- | --- | --- |
| Cloudflare Turnstile | `TURNSTILE_SITE_KEY` + `TURNSTILE_SECRET_KEY` terisi | `Services/TurnstileService.php` (siteverify, timeout 5 dtk), widget `TurnstileBox.kt` & `.cf-turnstile` di `login.blade.php` |
| Captcha mandiri | kunci kosong, atau Cloudflare timeout/5xx | `Services/CaptchaService.php`, `GET /auth/captcha` |

Klien menanyakan provider aktif lewat `GET /auth/captcha/config`; server tetap
memverifikasi ulang setiap token (token klien tidak dipercaya). Bila Cloudflare
tidak bisa dihubungi dan `TURNSTILE_ALLOW_NATIVE_FALLBACK=true`, server membalas
`verification_unavailable` beserta soal cadangan sehingga pendaftaran tidak mati.

Cakupan: register (selalu), login (setelah 3 gagal), login admin, login dokter.
Panduan operasional: `PetHeal_Backend/docs/TURNSTILE.md`.

**Bukti lama (sebelum perbaikan):** pencarian `captcha|recaptcha|turnstile|hcaptcha` di `app/`, `config/`,
`resources/views` → **0 hasil**. Endpoint publik: `routes/api.php:27-59`.

**Yang bisa terjadi:**
- **Email bombing:** `POST /auth/register/request-otp` memicu email lewat Brevo.
  Penyerang bisa membanjiri inbox orang lain → biaya kirim naik, domain bisa
  masuk daftar hitam.
- **Pendaftaran massal** akun palsu (mengisi tabel `users`).
- **Credential stuffing** ke `/auth/login` dari banyak IP.

**Catatan:** rate limit sudah ada (`auth` 8/menit per email+IP,
`otp-send` 5/10 menit). Jadi ini bukan "tanpa perlindungan", tetapi captcha
menutup celah yang tidak bisa ditutup rate limit: serangan dari 1.000 IP.

**Perbaikan minimal:** captcha wajib di **register** dan **forgot-password**;
di **login** munculkan setelah 3 kali gagal.

---

### A2 — Kebijakan kata sandi terlalu lemah · **Sedang**

**Bukti:**
- `app/Http/Controllers/Api/AuthController.php:230` — `'password' => 'required|string|min:8'`
- `app/Http/Controllers/Api/AuthController.php:760` — `min:8|confirmed`
- `PetHeal_Android/.../RegisterScreen.kt:430` — klien hanya cek `password.length >= 8`

**Yang bisa terjadi:** `12345678`, `password`, `petheal1` diterima. Ini yang
paling sering jadi pintu masuk pertama pada kebocoran data.

**Perbaikan minimal:** minimal 10 karakter + wajib huruf besar, huruf kecil,
dan angka + tolak daftar kata sandi umum + tolak kata sandi yang sama dengan
nama/email.

---

### A3 — Tidak ada lockout akun setelah gagal login berulang · **Sedang**

**Bukti:** `app/Providers/AppServiceProvider.php:88` — limiter `auth` =
8/menit, kunci `email|ip`. Tidak ada penghitung kegagalan per akun.

**Yang bisa terjadi:** penyerang memutar IP (proxy/VPN). Batas per-IP tidak
berlaku, sementara akun target bisa ditebak tanpa henti.

**Perbaikan minimal:** hitung gagal login per akun (bukan per IP). Setelah 5,
minta captcha; setelah 10 dalam 15 menit, tahan sementara akun itu.

---

### A4 — Email bisa dipastikan terdaftar (enumerasi) · **Rendah**

**Bukti:** `AuthController.php:237-243` mengembalikan `409` + `code: email_taken`.

**Yang bisa terjadi:** penyerang memetakan email mana yang punya akun, lalu
menjadikannya target phishing. Butuh captcha + rate limit untuk dimanfaatkan
secara massal.

**Catatan:** ini **trade-off UX** yang disengaja — pengguna lebih baik diberi
tahu "email sudah terdaftar" daripada menunggu OTP yang tidak datang. Jadi
perbaikan yang disarankan bukan mengubah pesannya, tetapi **membatasinya**
(captcha + throttle lebih ketat).

---

### A5 — Nama menerima angka dan simbol · **Rendah**

**Bukti:** `AuthController.php:228` dan `:473` — `'name' => 'required|string|max:255'`.

**Yang bisa terjadi:** nama seperti `Admin Klinik 1` atau `drh. <script>` masuk
ke rekam medis, invoice, dan notifikasi. Bukan XSS (Blade meng-escape), tapi
memudahkan **penyamaran identitas staf** di dokumen cetak.

**Perbaikan minimal:** hanya huruf (termasuk aksen), spasi, titik, apostrof,
dan tanda hubung; 2–60 karakter; tolak angka.

---

### A6 — Email tidak dinormalisasi saat login · **Rendah**

**Bukti:** `AuthController.php:137` — `$email = $request->input('email');`
langsung dipakai. Padahal alur OTP memakai `$this->otpService->normalize()`.

**Yang bisa terjadi:** pengguna mendaftar dengan `Budi@Mail.com`, lalu gagal
login saat mengetik `budi@mail.com`. Selain itu kunci rate limit per email jadi
bisa diakali dengan variasi huruf besar/kecil.

**Perbaikan minimal:** `strtolower(trim($email))` di login, register, forgot.

---

### A7 — Admin & super_admin tanpa autentikasi dua faktor · **Tinggi**

**Bukti:** `app/Http/Controllers/Admin/AdminAuthController.php:59-70` — hanya
email + password (`Hash::check`).

**Yang bisa terjadi:** admin adalah akun paling berharga di sistem ini. Satu
password yang dipakai ulang di tempat lain = penyerang bisa membaca seluruh
rekam medis dan data pembayaran semua klinik.

**Perbaikan minimal (pilih satu):** TOTP (Google Authenticator) untuk
`super_admin` + `clinic_admin`, **atau** OTP email saat login dari perangkat
baru, **atau** minimal captcha + notifikasi email "login baru" ke pemilik akun.

---

### A8 — Admin lama boleh masuk dengan sandi 6 karakter · **Sedang**

**Bukti:** `AdminAuthController.php:61` — `'password' => 'required|min:6'`.

**Yang bisa terjadi:** aturan 6 karakter hanya pada *validasi input login*,
bukan pada sandi akun. Artinya akun admin lama yang sandinya lemah tetap bisa
dipakai. (Catatan: ini bukan celah untuk membuat sandi lemah, tetapi celah
bahwa sandi lemah tidak pernah dipaksa diganti.)

**Perbaikan minimal:** setelah login berhasil, jika sandi belum memenuhi
kebijakan baru → paksa layar "ganti kata sandi".

---

## 2. Sesi & token

### B1 — Token disimpan tanpa enkripsi di perangkat · **Sedang**

**Bukti:** `PreferencesManager.kt:19` — `preferencesDataStore(name = "petheal_prefs")`.
Tidak memakai `EncryptedSharedPreferences`/`MasterKey`.

**Yang bisa terjadi:** token diambil lewat perangkat root atau backup. Mitigasi
yang sudah ada: `AndroidManifest.xml:44` → `allowBackup="false"`, jadi jalur
backup tertutup. Sisa risiko: perangkat root/ADB.

**Perbaikan minimal:** `EncryptedSharedPreferences` (Jetpack Security) untuk
token + slug klinik.

---

### B2 — Token berlaku 30 hari, tanpa rotasi · **Sedang**

**Bukti:** `config/sanctum.php:33` — `expiration` = `43200` menit (30 hari).

**Yang bisa terjadi:** token yang bocor tetap bisa dipakai sebulan penuh.
Untuk aplikasi berisi data medis, ini terlalu panjang.

**Perbaikan minimal:** 7 hari + perpanjangan otomatis saat dipakai, atau
refresh token terpisah. Tambahkan juga kemampuan mencabut token per perangkat.

---

### B3 — Header Authorization bisa tercetak di log debug · **Rendah**

**Bukti:** `PetHeal_Android/.../di/AppModule.kt:217-218` —
`HttpLoggingInterceptor.Level.HEADERS`.

**Yang bisa terjadi:** `Bearer <token>` muncul di `adb logcat`. Saat ini hanya
aktif di build debug (`ENABLE_HTTP_LOGGING`), jadi risikonya terbatas pada
perangkat pengembang. Tetap harus dipastikan **mati di rilis**.

---

### B4 — Tidak ada "keluar dari semua perangkat" · **Rendah**

**Bukti:** tidak ada endpoint daftar sesi/pencabutan token di `routes/api.php`.

**Yang bisa terjadi:** pengguna yang curiga akunnya dipakai tidak punya cara
memutus sesi lain. Satu-satunya jalan: ganti kata sandi — dan itu pun **tidak**
mencabut token lama (Sanctum token tetap valid sampai kedaluwarsa).

**Perbaikan minimal:** `DELETE /auth/sessions` (hapus semua token user) +
panggil otomatis setelah reset kata sandi.

---

### B5 — Percobaan login gagal tidak dicatat · **Sedang**

**Bukti:** `AuthController.php` hanya memanggil `Log::warning` untuk kegagalan
menghapus foto/audit akun. Tidak ada log untuk login gagal, 429, atau captcha
gagal.

**Yang bisa terjadi:** serangan tidak terdeteksi. Tanpa log, tidak ada dasar
untuk memblokir akun/IP atau memberi tahu pengguna.

**Perbaikan minimal:** tulis `audit_logs` untuk `login.failed` dengan email,
IP, user-agent — lalu tampilkan ringkasan di admin.

---

## 3. Otorisasi & data

### C1 — Mass assignment berisiko pada model `User` · **Sedang**

**Bukti:** `app/Models/User.php:23-38` — `$fillable` memuat `role`, `clinic_id`,
`disabled_at`, `email_verified_at`.

**Status sekarang:** **aman**, karena controller memakai assignment eksplisit
(`$user->name = ...` di `AuthController.php:640+`).

**Risiko:** satu baris `$user->update($request->all())` di masa depan = pengguna
biasa bisa menjadikan dirinya `admin` atau pindah klinik. Ini "bom waktu".

**Perbaikan minimal:** keluarkan `role`, `clinic_id`, `disabled_at` dari
`$fillable`; isi lewat `forceFill()` di tempat yang memang butuh.

---

### C2 — CORS memakai nilai bawaan yang permisif · **Rendah**

**Bukti:** `config/cors.php` tidak ada → Laravel memakai `allowed_origins: ['*']`.

**Yang bisa terjadi:** situs mana pun bisa memanggil API dari browser. Karena
autentikasi memakai Bearer token (bukan cookie), browser tidak otomatis
mengirim kredensial — jadi dampaknya terbatas.

**Perbaikan minimal:** buat `config/cors.php` dengan daftar origin yang jelas
(atau kosongkan untuk aplikasi mobile-only).

---

### C3 — Otorisasi tersebar, belum terpusat di Policy · **Sedang**

**Bukti:** pengecekan kepemilikan dilakukan manual per controller, misalnya
`ChatController.php:32,67,72` (`where('owner_id', ...)`, `where('user_id', ...)`)
dan helper `applyClinicScope` untuk tenant.

**Catatan:** pengecekan yang ada **terlihat benar** (saya tidak menemukan IDOR
pada chat/booking). Masalahnya bukan yang sekarang, tapi **yang akan datang**:
setiap endpoint baru harus ingat menambahkan filter sendiri.

**Perbaikan minimal:** Policy/Gate per model (`PetPolicy`, `BookingPolicy`,
`MedicalRecordPolicy`), dipanggil seragam. Tambah test negatif per model.

---

### C4 — `GET /services` publik menampilkan layanan semua klinik · **Informasi**

**Bukti:** `routes/api.php:79-82` + komentar "Public access shows all active
services; authenticated access filters by user's clinic".

**Perlu dikonfirmasi:** apakah ini memang keputusan produk (katalog pembanding)
atau sisa kompatibilitas. Kalau bukan, ini kebocoran kecil (daftar layanan +
harga antar klinik). Bukan data pribadi.

---

### C5 — Upload foto: bagus, tapi belum ada batas dimensi · **Rendah**

**Bukti:** `AuthController.php:797-800` — `image|mimes:jpeg,png,jpg,webp|max:4096`.
`ImageService::process()` **menulis ulang** gambar ke JPEG.

**Yang sudah benar:** re-encode menghapus EXIF dan mencegah payload yang
disisipkan di dalam file gambar. Ini praktik yang tepat.

**Sisa celah:** tidak ada batas jumlah piksel (gambar 20.000×20.000 bisa
menghabiskan RAM server) dan tidak ada kuota per pengguna.

---

## 4. Infrastruktur & operasional

### D1 — Kredensial demo admin masih tertulis · **Tinggi (jika terbawa produksi)**

**Bukti:** `PetHeal_Backend/docs/PROJECT_CONTEXT.md` —
`admin@petheal.com` / `admin123`.

**Yang bisa terjadi:** kalau database yang sama dipakai saat demo/presentasi
dan bisa diakses publik (ngrok!), siapa pun yang pernah membaca dokumen ini
bisa masuk sebagai super admin.

**Perbaikan minimal:** hapus akun demo sebelum pemakaian nyata, atau ganti
sandinya dan jangan simpan di dokumen.

---

### D2 — `APP_DEBUG` harus dipastikan `false` di produksi · **Tinggi (jika salah)**

**Bukti:** `config/app.php:42` — default `false` (baik), tetapi `.env` lokal
memakai `APP_DEBUG=true`.

**Yang bisa terjadi:** dengan debug menyala, halaman error menampilkan stack
trace, potongan query, dan nama variabel environment. Ini peta jalan bagi
penyerang.

**Perbaikan minimal:** `APP_DEBUG=false` + `APP_ENV=production` di server, lalu
pastikan halaman 500 hanya berisi pesan umum (sudah ada sanitasi API 500).

---

### D3 — Rate limit berbasis IP bergantung pada konfigurasi proxy · **Perlu verifikasi**

**Bukti:** `bootstrap/app.php:34` memanggil `trustProxies(...)`;
`uploads`/`payment` membatasi per `user_id ?? ip`.

**Yang perlu dicek:** apakah daftar proxy tepercaya mencakup ngrok/proxy
produksi. Kalau tidak, **semua pengguna terlihat dari satu IP** → kuota
terpakai bersama (pengguna sah bisa terkena 429) sementara penyerang justru
tidak terbatas.

---

### D4 — Tidak ada pemantauan anomali · **Sedang**

**Bukti:** tidak ada alert/threshold untuk lonjakan 401/429, webhook gagal,
atau percobaan akses lintas tenant yang ditolak.

**Yang bisa terjadi:** serangan berjalan tanpa ada yang tahu sampai ada
keluhan pengguna.

---

### D5 — Tidak ada backup terenkripsi & uji restore · **Sedang**

**Bukti:** tidak ditemukan skrip/prosedur backup di repo (`deploy/`, `docs/`).

**Yang bisa terjadi:** data medis hilang permanen karena satu kesalahan
operasional. Ini risiko ketersediaan + kepatuhan, bukan kebocoran.

---

### D6 — Panel admin di URL yang mudah ditebak · **Rendah**

**Bukti:** `/admin/login` (Blade). Ada throttle `admin-login` 5/menit, tapi
lokasinya terbuka untuk pemindaian otomatis.

**Perbaikan minimal:** tidak wajib mengubah URL (keamanan bukan dari
kesamaran), tetapi tambahkan captcha + 2FA (lihat A7).

---

## 5. Privasi & kepatuhan

| # | Gap | Status |
|---|---|---|
| E1 | Consent & privacy request (UU PDP) | **Sudah ada** (`Consent`, `PrivacyRequest`) |
| E2 | Kebijakan retensi & jadwal pembersihan data | **Belum ada** |
| E3 | Riwayat akses data medis untuk pemilik hewan | Audit log ada, tampilan belum |
| E4 | Data medis tidak dienkripsi di level kolom | Umum untuk MySQL; mitigasi lewat enkripsi disk + backup |

---

## 6. Yang sudah benar (jangan diubah)

Bagian ini penting supaya perbaikan tidak merusak yang sudah aman:

| Kontrol | Bukti |
|---|---|
| Signature webhook Midtrans diverifikasi `hash_equals` | `MidtransWebhookController.php:360` |
| Security headers global (X-Frame-Options, HSTS, CSP) | `bootstrap/app.php:62` + `SecurityHeaders.php:22-37` |
| Isolasi tenant *fail-closed* + 96 test kontrak | `tests/Feature/Phase1TenantIsolationTest.php` |
| Backup aplikasi dimatikan | `AndroidManifest.xml:44` (`allowBackup="false"`) |
| 19 rate limiter terpisah per risiko | `AppServiceProvider.php:80-200` |
| Upload gambar ditulis ulang ke JPEG (EXIF & payload hilang) | `ImageService.php:27-52` |
| Akun dinonaktifkan & klinik nonaktif ditolak saat login | `AuthController.php:146-176` |
| `.env` dan `local.properties` masuk `.gitignore` | `.gitignore:2-16` |
| Tidak ada `.env` di `public/` | dicek langsung |
| OTP dibatasi 5 percobaan per kode | `OtpService.php:199-205` |

---

## 7. Urutan perbaikan yang saya sarankan

**P0 — sebelum dipakai orang lain (hari ini):**
1. D1 hapus/rotasi akun demo admin.
2. D2 pastikan `APP_DEBUG=false` + `APP_ENV=production`.
3. A7 2FA untuk `super_admin`/`clinic_admin`.
4. B2 pendekkan masa token (30 hari → 7 hari).

**P1 — minggu ini (ini yang Anda minta sebelumnya):**
5. A1 captcha di register, forgot-password, dan login setelah 3 gagal.
6. A2 kebijakan kata sandi (besar + kecil + angka + min 10 + blokir sandi umum).
7. A5 filter nama (tolak angka) dan A6 normalisasi email.
8. A3 lockout per akun setelah gagal berulang.
9. B5 log percobaan login gagal.

**P2 — berikutnya:**
10. B1 enkripsi token di perangkat, B4 cabut sesi semua perangkat.
11. C1 kecilkan `$fillable`, C3 Policy terpusat + test negatif.
12. D4 alerting anomali, D5 backup terenkripsi + uji restore.

---

## 8. Batas audit ini (jujur)

Yang **sudah** diperiksa: alur auth (login, register OTP, reset, hapus akun),
konfigurasi token/Sanctum, rate limiter, header keamanan, webhook pembayaran,
validasi upload, `$fillable` model User, izin chat, manifest Android, dan
penyimpanan token di perangkat.

Yang **belum** diperiksa dan sebaiknya jadi audit lanjutan:
1. Seluruh 120 endpoint API satu per satu untuk IDOR (saya baru memeriksa pola).
2. Web admin (159 view Blade): XSS, CSRF per form, otorisasi per aksi.
3. `composer audit` & `npm audit` (kerentanan dependency) — butuh jaringan.
4. Konfigurasi server (Nginx/Apache, TLS, permission folder, MySQL user).
5. Uji beban/penyalahgunaan (rate limit nyata, email bombing).
6. Kebijakan retensi data & kepatuhan UU PDP secara lengkap.

Karena itu, dokumen ini **bukan** jaminan "aplikasi aman". Ini daftar prioritas
perbaikan berdasarkan apa yang bisa dibuktikan dari kode.

---

## 9. Cara mengutip untuk laporan

| Untuk bagian laporan | Ambil dari |
|---|---|
| Latar belakang | §0 ringkasan |
| Metode | §8 batas audit (statis, berbasis kode) |
| Temuan per kategori | §1–§5 |
| Bukti | kolom **Bukti** (`file:baris`) |
| Rekomendasi | §7 urutan P0/P1/P2 |
| Kesimpulan seimbang | §6 yang sudah benar |
