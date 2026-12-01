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
   di dalam `<form>`, sebelum tombol submit.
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
