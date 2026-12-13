# Verifikasi Manusia — aturan tunggal (web + Android)

Dokumen ini adalah **sumber kebenaran** untuk perilaku verifikasi manusia
(Cloudflare Turnstile / captcha mandiri). Baca ini dulu sebelum menambah atau
mengubah form apa pun. Kalau ada konflik dengan dokumen lain, dokumen ini menang.

## 1. Tiga aturan yang tidak boleh dilanggar

1. **Satu pintu di server.** Semua form memanggil
   `App\Services\HumanVerificationGate::verify($request, '<purpose>')`.
   Jangan memanggil `TurnstileService` atau `CaptchaService` langsung dari
   controller.
2. **Satu komponen di klien.**
   Web: `resources/views/partials/human-verification.blade.php`.
   Android: `ui/components/TurnstileBox.kt` (Cloudflare) dan
   `ui/components/CaptchaField.kt` (cadangan).
3. **Aksi terkunci sampai verifikasi selesai.** Tombol kirim tidak boleh bisa
   ditekan sebelum token Cloudflare ada (atau soal cadangan dijawab).
   Server tetap memverifikasi ulang — kunci di klien hanya UX, bukan keamanan.

## 2. Bentuk data

`HumanVerificationGate::viewData($purpose)` mengembalikan:

| Kunci | Isi |
| --- | --- |
| `captchaMode` | `turnstile` atau `native` (provider aktif) |
| `turnstileSiteKey` | site key, atau `null` bila Turnstile tidak aktif |
| `captcha` | soal mandiri yang selalu diterbitkan (jalur cadangan) |
| `captchaFallback` | `true` bila fallback diizinkan (`TURNSTILE_ALLOW_NATIVE_FALLBACK`) |

Klien memanggil `GET /api/auth/captcha/config` untuk tahu provider yang aktif.

## 3. Titik yang dijaga

| Permukaan | Purpose | Berkas server | Berkas UI |
| --- | --- | --- | --- |
| Login admin/dokter (web) | `admin_login`, `doctor_login` | `Admin/AdminAuthController`, `Doctor/DoctorAuthController` | partial (login) |
| Daftar admin/superadmin | `admin_register` | `Admin/AdminAuthController::requestJoinOtp` | partial (join-request) |
| Lupa sandi admin | `admin_password_send` | `Admin/AdminPasswordResetController::sendCode` | partial (forgot-password) |
| Aktivasi pasien | `patient_activate` | `PatientActivationController::activate` | partial |
| Aktivasi dokter | `doctor_activate` | `Doctor/DoctorAuthController::activate` | partial |
| Aktivasi staf | `staff_activate` | `Admin/StaffController::activate` | partial |
| Login pasien (API) | `login` | `Api/AuthController::login` | `LoginScreen` |
| Login Google (API) | `login_google` | `Api/AuthController::firebaseLogin` | `LoginScreen` |
| Daftar pasien (API) | `register` | `Api/AuthController::requestRegisterOtp` | `RegisterScreen` |
| Daftar Google (API) | `register_google` | `Api/AuthController::register` | `RegisterScreen` |
| Lupa sandi pasien (API) | `forgot_password` | `Api/AuthController::forgotPassword` | `ResetPasswordSheet` |

Sengaja **tidak** dijaga (jangan ditambah tanpa keputusan baru):

- `POST /api/auth/register/resend-otp` — dilindungi `throttle:otp-send`
  (3/menit, 20/hari per email+IP); layar OTP Android belum punya tempat widget.
- Langkah verifikasi kode reset sandi (`verify-reset-code`) — kode OTP sekali
  pakai sudah menjadi gerbangnya.

## 4. Perilaku yang benar (jangan diubah tanpa alasan)

- **Android: kartu tampil sejak awal.** `LoginViewModel.init` dan
  `RegisterViewModel.init` memanggil `refreshCaptcha()` sehingga provider +
  soal sudah ada saat layar dibuka.
- **Tombol lahir dalam keadaan MATI dari server.** Setiap tombol kirim pada form
  ber-Turnstile wajib ditulis `<button type="submit" disabled data-hv-locked …>`.
  JavaScript hanya boleh membuka tombol yang punya `data-hv-locked` (lihat
  `lock()` di partial), sehingga kegagalan memuat skrip tidak pernah
  meninggalkan tombol yang bisa diklik tanpa verifikasi. Tanpa JavaScript,
  `<noscript>` menjelaskan mengapa tombol tidak bisa dipakai.
- **Tombol mati sampai verifikasi selesai.** `Masuk`, `Lanjutkan dengan Google`,
  `Daftar`, `Kirim kode` memakai syarat yang sama:
  Turnstile aktif → token harus ada; provider native → jawaban soal harus diisi.
- **Server memverifikasi bila klien mengirim token**, walaupun ambang adaptif
  (3 gagal) belum tercapai. Artinya token yang dikirim aplikasi **selalu**
  diperiksa dan token palsu ditolak.
- **Tidak boleh ada jalan buntu.** Bila widget gagal dimuat:
  - Web: buka `<details>` "Verifikasi tidak muncul?" lalu jawab soal → tombol
    terbuka otomatis.
  - Android: watchdog 9 detik memanggil `onError("timeout")` →
    `showNativeFallback = true` → `CaptchaField` tampil → tombol terbuka setelah
    soal dijawab. Tersedia juga tombol "Coba lagi".
- **Provider tidak pernah "menghilang".** Bila `TURNSTILE_SITE_KEY` kosong,
  sistem otomatis memakai captcha mandiri tanpa perubahan kode.

## 5. Menambah form baru (resep 5 langkah)

1. Controller aksi: panggil `verify($request, '<purpose_baru>')` paling awal,
   sebelum validasi lain. Gagal → `back()->withErrors(['captcha_answer' => pesan])`
   + `->with($gate->viewData('<purpose_baru>'))`.
2. Method GET yang merender form: kirim `$gate->viewData('<purpose_baru>')`.
3. View: `@include('partials.human-verification', ['purpose' => '<purpose_baru>'])`
   di dalam `<form>`, sebelum tombol submit, dan beri tombolnya
   `disabled data-hv-locked` (tanpa itu tombol bisa diklik sebelum verifikasi
   bila skrip gagal jalan).
4. Android (bila ada): tampilkan `TurnstileBox` saat
   `captchaConfig.isTurnstile && !showNativeFallback`, dan pakai `refreshCaptcha()`
   (lihat `RegisterViewModel`) agar soal cadangan siap.
5. Tambahkan baris ke tabel bagian 3 di dokumen ini.

## 6. Kesalahan yang pernah terjadi (jangan diulang)

| Gejala | Penyebab | Perbaikan |
| --- | --- | --- |
| Widget tidak muncul di login Android | Kartu hanya dirender setelah server meminta (3 gagal) | `refreshCaptcha()` di `init` |
| Tombol mati permanen | `enabled` mensyaratkan token, widget gagal dimuat | Watchdog 9 detik + fallback native + tombol "Coba lagi" |
| Kotak verifikasi kosong | Tinggi WebView dipotong 76dp | `heightIn(min = 84.dp)` + teks status |
| Banner "hanya untuk pengujian" | Kunci uji Cloudflare | `TurnstileService::enabled()` menolak kunci `1x0…/2x0…/3x0…` |
| Widget ditolak Cloudflare (110200) | Hostname tidak terdaftar / `BACKEND_BASE_URL` http | Daftarkan hostname; `TurnstileBox` memakai origin `BACKEND_BASE_URL` (https) |
| Tombol web bisa ditekan sebelum verifikasi | Partial belum mengunci submit | JS di partial men-disable submit + menampilkan `data-hv-gate` |

## 7. Cara memverifikasi pekerjaan

```bash
# Web: 3 halaman wajib memuat kartu + pengunci
for u in /admin/login /admin/register /admin/forgot-password; do
  curl -s "http://127.0.0.1:8000$u" | grep -c 'cf-turnstile'
done

# Server: token palsu harus ditolak meski belum 3 gagal
curl -s -X POST http://127.0.0.1:8000/api/auth/login \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"a@b.c","password":"x","turnstile_token":"palsu"}'
# harapan: 422 code=turnstile_invalid

php artisan petheal:security-check     # baris "Verifikasi manusia: ..."
./gradlew compileDebugKotlin           # Android
```

Panduan operasional Cloudflare: `docs/TURNSTILE.md`.
Dasar temuan audit: `../SECURITY_GAPS.md` bagian A1.

## 8. Kunci sementara per perangkat (seperti PIN ponsel)

Berbeda dari captcha (bagian 1–7), kunci ini **tidak** meminta verifikasi —
ia menahan percobaan berikutnya selama beberapa menit.

| Salah ke- | Kunci |
| --- | --- |
| 1–2 | tidak dikunci |
| 3 | 1 menit |
| 4 | 2 menit |
| 5 | 5 menit |
| 6 | 10 menit |
| 7 dan seterusnya | 15 menit (batas atas) |

- Implementasi: `app/Services/DeviceLockout.php` (cache, tanpa tabel baru).
- Identitas perangkat: header `X-Device-Id` (Android, UUID lokal di
  `PreferencesManager.deviceId()`), cookie `petheal_device` (portal web, dipasang
  oleh `AdminAuthController::showLoginForm` / `DoctorAuthController`), atau
  cadangan IP+User-Agent.
- Ditulis saat **kata sandi salah** saja. Kegagalan captcha tidak menambah
  hitungan, supaya pengguna yang salah menjawab soal tidak ikut terkunci.
- Hitungan direset saat login berhasil (`DeviceLockout::clear`) atau setelah 30
  menit tanpa percobaan.
- Titik pemasangan: `Api/AuthController::login` (429 `device_locked` +
  `retry_after`), `Admin/AdminAuthController::login`, `Doctor/DoctorAuthController::login`
  (redirect + `session('deviceLockedSeconds')`).
- UI: web menampilkan banner hitung mundur dan menonaktifkan tombol
  (`login.blade.php`); Android menampilkan "Coba lagi dalam m:ss" dan mematikan
  tombol `Masuk` / `Lanjutkan dengan Google` (`LoginViewModel.deviceLockSeconds`).
- Uji: `php artisan test --filter=DeviceLockoutTest` (4 tes: tangga, isolasi
  antar perangkat, reset saat sukses, dan 429 lewat HTTP).

## 3a. Pengerasan server (putaran 2026-12-13 lanjutan)

Penguncian tombol di browser **hanya UX**. Keputusan akhir tetap di
`HumanVerificationGate::verify()` → `TurnstileService::verify()`. Yang ditambahkan:

| Pemeriksaan | Alasan |
| --- | --- |
| **Token sekali pakai** (`Cache` 5 menit, kunci `turnstile:used:<sha256>`) | Token yang di-replay dari tab lama / permintaan yang diulang ditolak lebih awal, tanpa memanggil Cloudflare lagi. Token ditandai terpakai **hanya setelah** siteverify menyetujui. |
| **Aksi (`action`)** | Widget web mengirim `data-action="<purpose>"`. Controller menerima `action` itu, alias halaman login bersama (`login` untuk `admin_login`/`doctor_login`), dan `auth` (widget Android). Token yang jelas milik form lain ditolak (`action_mismatch`). |
| **Hostname** | Daftar eksplisit `TURNSTILE_ALLOWED_HOSTNAMES` (koma) menang; bila kosong, dipakai host request + host `APP_URL`/`ASSET_URL`. Token dari domain lain ditolak (`hostname_mismatch`). |
| **Kegagalan jaringan** | Tetap `unavailable` (cache 60 detik) → captcha mandiri sebagai fallback, bukan memblokir semua pengguna. |

Konfigurasi baru di `config/services.php`:

```php
'turnstile' => [
    'allowed_hostnames' => env('TURNSTILE_ALLOWED_HOSTNAMES', ''), // opsional
    'extra_actions'     => env('TURNSTILE_EXTRA_ACTIONS', 'auth'), // aksi Android
],
```

Perilaku klien (`partials/human-verification.blade.php`, putaran yang sama):

- Callback Turnstile kini **unik per kartu** (`hvOk<hvUid>`), jadi dua form
  ber-Turnstile di satu halaman tidak saling membuka tombol.
- Token kedaluwarsa / widget gagal dimuat / timeout mematikan tombol lagi dan
  menampilkan pesan (`data-hv-error`), bukan diam saja.
- Tombol yang dimatikan tidak bisa dilewati dengan menekan **Enter** pada kolom
  teks (`submit` dicegat selama verifikasi belum selesai).
- Skrip lain yang membuka semua tombol (mis. hitungan kunci perangkat setelah
  salah sandi) memicu `petheal:hv-relock`, sehingga tombol form ber-Turnstile
  tetap terkunci.

Test pengunci: `tests/Feature/TurnstileHardeningTest.php` (11 test) —
replay, aksi lain, hostname lain, metadata kosong, alias login admin, aksi
`auth` Android, token palsu, markup pengunci pada halaman login & lupa sandi,
dan bukti secret tidak muncul di HTML.

## 6a. Audit nyata di browser (2026-12-13, lanjutan) — widget mati total

Diverifikasi dengan Chrome headless (`agent-browser`) pada `/admin/login`.
Temuan berurutan; semuanya sudah diperbaiki.

| Gejala di browser | Penyebab nyata | Perbaikan |
| --- | --- | --- |
| `Memuat verifikasi Cloudflare…` tidak pernah hilang, tombol **Masuk** tetap bisa diklik | `document.currentScript.closest('.hv-card')` = `null`: partial menaruh `<style>` + `<script>` **setelah** `</div>` kartu (saudara, bukan induk). Skrip keluar lebih awal → seluruh penguncian tidak pernah berjalan | `nearestCard()` menelusuri elemen sebelumnya + cadangan "satu kartu dalam form" |
| Tombol tetap hidup walau chip "Gagal" | Daftar tombol submit di-query **saat skrip berjalan**, padahal partial disisipkan **sebelum** tombol → array kosong | `submitButtons()` di-query ulang setiap kali `lock()` dipanggil |
| Pengguna menjawab soal alternatif, tombol sempat terbuka lalu mati lagi | Callback `data-error-callback` Turnstile dipanggil berulang (error 110200) dan mengunci ulang | `hvFail`/`hvExpired` tidak menurunkan status bila pengguna sedang memakai jalur alternatif (`fallbackActive`) atau sudah terverifikasi |
| `Uncaught TurnstileError: Error 110200` | **Konfigurasi Cloudflare**: hostname yang dipakai (mis. `127.0.0.1`, `localhost`, domain ngrok) belum terdaftar pada widget sitekey `0x4AAAAAAGaqhazrCknUtjrV` | Daftarkan di dashboard Cloudflare → Turnstile → widget → *Hostnames*, atau kosongkan `TURNSTILE_SITE_KEY`/`TURNSTILE_SECRET_KEY` agar sistem otomatis memakai captcha mandiri |
| CSP report-only tidak memuat domain Cloudflare | `config/security.php` hanya mengizinkan Midtrans di `script-src`/`frame-src` | `https://challenges.cloudflare.com` ditambahkan ke `script-src`, `frame-src` (aman saat CSP mulai ditegakkan) |

Bukti uji end-to-end (bukan asumsi): setelah perbaikan, mengisi soal alternatif
membuat chip menjadi `Terverifikasi` dan tombol aktif; submit menghasilkan
`POST /admin/login → 302` dengan pesan "Email atau password salah", artinya
HumanVerificationGate meloloskan verifikasi alternatif dan menolak kredensial —
bukan menolak captcha.

Konsekuensi operasional: selama hostname belum didaftarkan di Cloudflare,
pengguna tetap bisa masuk lewat soal alternatif (jalur fallback otomatis
terbuka setelah ±8 detik atau saat Turnstile melempar error). Widget Cloudflare
sendiri tidak akan tampil sampai hostname diperbaiki.

## 3b. Mengapa tombol sempat tetap aktif (perbaikan 2026-12-13, lanjutan)

Penguncian sebelumnya **hanya** dilakukan oleh JavaScript. Bila skrip tidak
menemukan kartu/form (mis. struktur markup berubah) atau halaman disajikan
tanpa menjalankan skrip, tombol tetap aktif — dan itulah yang terlihat oleh
pengguna.

Sekarang keadaan aman adalah keadaan **default HTML**, bukan hasil skrip:

| Lapisan | Fungsi |
| --- | --- |
| Server (Blade) | `<button type="submit" disabled data-hv-locked>` pada keenam form ber-Turnstile |
| `lock(true)` | Menambah `aria-disabled` + `hv-disabled`, menjaga `data-hv-locked` |
| `lock(false)` | Hanya membuka tombol yang punya `data-hv-locked` (tidak menyentuh tombol yang dimatikan kode lain) |
| Skrip kunci perangkat (login) | Melewati tombol ber-`data-hv-locked` saat hitungan selesai + memicu `petheal:hv-relock` |
| `<noscript>` | Memberi tahu pengguna bahwa verifikasi membutuhkan JavaScript |

Diuji di Chrome headless (setelah mengosongkan cache view):

| Halaman | Sebelum verifikasi | Sesudah soal alternatif dijawab |
| --- | --- | --- |
| `/admin/login` | `disabled=true`, `data-hv-locked`, chip "Gagal" (Cloudflare 110200) | `disabled=false`, chip "Terverifikasi", submit → `POST 302` |
| `/admin/forgot-password` | `disabled=true`, `data-hv-locked` | (jalur sama, satu komponen) |
| `/admin/register` (step 2) | `disabled=true`, `data-hv-locked`, skrip aktif (1 callback, 1 kartu) | (jalur sama) |

Test penjaga: `TurnstileHardeningTest` (13 test) — termasuk
`test_every_turnstile_form_ships_a_server_disabled_submit_button` yang membaca
keenam berkas Blade, sehingga form aktivasi staf/dokter/pasien (yang butuh token
di database) tetap terjaga tanpa membuat data palsu.
