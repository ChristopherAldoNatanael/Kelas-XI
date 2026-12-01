# Verifikasi Manusia — Cloudflare Turnstile

Dokumen ini menjelaskan cara verifikasi manusia bekerja di PetHeal, cara
mengaktifkan Turnstile, dan apa yang terjadi bila Cloudflare tidak bisa
dihubungi.

Kode terkait:

| Lapisan | Berkas |
| --- | --- |
| Konfigurasi | `config/services.php` (blok `turnstile`) |
| Verifikasi server | `app/Services/TurnstileService.php` |
| Penentu provider | `app/Services/HumanVerificationGate.php` |
| Captcha mandiri (cadangan) | `app/Services/CaptchaService.php` |
| API | `app/Http/Controllers/Api/CaptchaController.php` (`GET /auth/captcha`, `GET /auth/captcha/config`) |
| Login web | `resources/views/admin/auth/login.blade.php` |
| Android | `ui/components/TurnstileBox.kt`, `ui/components/CaptchaField.kt` |

## 1. Dua provider, satu pintu

Semua alur login dan pendaftaran memanggil satu kelas: `HumanVerificationGate`.
Kelas itu yang memutuskan provider mana yang dipakai.

```
Klien                     Server
─────                     ──────
GET /auth/captcha/config → { provider: "turnstile", site_key: "...", native_fallback: true }
widget Cloudflare        → token
POST /auth/login         → { turnstile_token: "..." }
                         → TurnstileService::verify() → siteverify Cloudflare
                         → sukses: lanjut / gagal: code = turnstile_invalid
```

Bila `TURNSTILE_SITE_KEY` atau `TURNSTILE_SECRET_KEY` kosong, gate otomatis
memakai provider `native` (soal aritmetika) tanpa perubahan kode.

### Titik yang dijaga

| Permukaan | Purpose | Berkas |
| --- | --- | --- |
| Daftar pasien (API + Android) | `register` | `Api/AuthController::requestRegisterOtp` |
| Login pasien adaptif | `login` | `Api/AuthController::login` |
| Login admin / dokter (web) | `admin_login`, `doctor_login` | `Admin/AdminAuthController`, `Doctor/DoctorAuthController` |
| Daftar admin/superadmin (web) | `admin_register` | `Admin/AdminAuthController::requestJoinOtp` |
| Lupa sandi admin (web) | `admin_password_send` | `Admin/AdminPasswordResetController::sendCode` |
| Lupa sandi pasien (API + Android) | `forgot_password` | `Api/AuthController::forgotPassword` |
| Aktivasi pasien | `patient_activate` | `PatientActivationController::activate` |
| Aktivasi dokter | `doctor_activate` | `Doctor/DoctorAuthController::activate` |
| Aktivasi staf | `staff_activate` | `Admin/StaffController::activate` |

Blok UI-nya satu partial untuk semua halaman web:
`resources/views/partials/human-verification.blade.php`, dan satu komponen
Compose untuk aplikasi: `ui/components/TurnstileBox.kt`.

## 2. Mengaktifkan Turnstile

1. Masuk ke dashboard Cloudflare → **Turnstile** → **Add widget**.
2. Isi domain: domain ngrok Anda (mis. `abcd-1234.ngrok-free.app`). Bila domain
   sering berubah, tambahkan beberapa hostname sekaligus atau gunakan
   `localhost` untuk pengembangan.
3. Pilih widget mode **Managed**.
4. Salin Site Key dan Secret Key ke `.env`:

```env
TURNSTILE_SITE_KEY=0x4AAAAAAA...
TURNSTILE_SECRET_KEY=0x4AAAAAAA...
TURNSTILE_TIMEOUT=5
TURNSTILE_ALLOW_NATIVE_FALLBACK=true
```

5. `php artisan config:clear`
6. Cek: `php artisan petheal:security-check` → baris
   `OK Verifikasi manusia: Cloudflare Turnstile (fallback mandiri aktif)`.

### Kunci uji resmi (jangan dipakai untuk tampilan publik)

Cloudflare menyediakan kunci uji, tetapi widgetnya selalu menampilkan spanduk
**"hanya untuk pengujian, jika terlihat laporkan ke pemilik situs"** dan tidak
memverifikasi apa pun. Karena itu PetHeal **menolak kunci uji secara default**:
`TurnstileService::enabled()` menganggap kunci berpola `1x0…`, `2x0…`, `3x0…`
sebagai tidak aktif, sehingga sistem otomatis memakai captcha mandiri (tanpa
spanduk) dan `petheal:security-check` menampilkan peringatan.

Bila memang perlu untuk demo lokal:

```env
TURNSTILE_ALLOW_TEST_KEYS=true
```

**Jangan pakai kunci uji di produksi** — kunci itu tidak memverifikasi apa pun.

## 3. Perilaku saat Cloudflare bermasalah

| Kondisi | Yang terjadi |
| --- | --- |
| Secret kosong | Provider `native`, widget tidak dirender |
| Cloudflare balas `invalid-input-response` | `422` + `code: turnstile_invalid`, klien minta token baru |
| Cloudflare timeout / 5xx / `internal-error` | `422` + `code: verification_unavailable` + soal mandiri baru; klien otomatis beralih ke form cadangan |
| Widget gagal dimuat di perangkat (jaringan diblokir) | `TurnstileBox` memanggil `onError("unreachable")` setelah 12 detik, layar menampilkan tautan **Gunakan verifikasi alternatif** |
| `TURNSTILE_ALLOW_NATIVE_FALLBACK=false` | Server menolak dengan `verification_unavailable`, tanpa jalur cadangan |

Artinya pendaftaran tidak pernah mati total gara-gara satu layanan pihak ketiga,
tetapi penyerang juga tidak bisa memaksa server memakai jalur lemah kecuali
admin mengizinkannya lewat env.

## 4. Yang tidak dikirim ke Cloudflare

- Nama, email, nomor WhatsApp, password — tidak pernah ikut.
- Hanya token widget + IP klien (opsional, untuk deteksi penyalahgunaan).
- Tidak ada cookie aplikasi yang dibaca WebView Turnstile.

## 5. Catatan keamanan widget Android

`TurnstileBox` memuat satu halaman HTML internal (`loadDataWithBaseURL` ke
`https://challenges.cloudflare.com`) dengan pengaturan:

- `javaScriptEnabled = true` (wajib untuk Turnstile), `domStorageEnabled = false`
- `allowFileAccess`, `allowContentAccess`, `allowFileAccessFromFileURLs`,
  `allowUniversalAccessFromFileURLs` semuanya `false`
- jembatan JS (`PetHealBridge`) hanya punya dua metode: `onToken` dan
  `onFailure`; tidak ada metode yang bisa memicu aksi aplikasi

Token yang diterima langsung diteruskan ke request login/register, dan
dibersihkan setelah dipakai karena bersifat sekali pakai.

## 5b. Hostname harus sama dengan yang dibuka

Cloudflare mencocokkan hostname halaman dengan daftar di **widget settings**.
Bila berbeda, widget berhenti dengan kode `110200` ("invalid hostname") dan
aplikasi otomatis memakai captcha mandiri.

| Yang dibuka | Yang harus terdaftar di widget |
| --- | --- |
| `https://petheal.my.id/admin/login` | `petheal.my.id` |
| `https://abcd.ngrok-free.app` | `abcd.ngrok-free.app` (harus domain tetap) |
| Aplikasi Android | host dari `BACKEND_BASE_URL` di `local.properties` |

`TurnstileBox` memakai `loadDataWithBaseURL()` dengan origin `BACKEND_BASE_URL`,
jadi widget di aplikasi melaporkan hostname backend — bukan hostname WebView
kosong. Konsekuensinya: `BACKEND_BASE_URL` harus memakai **https** dan domainnya
sama dengan yang terdaftar.

## 6. Uji cepat

```bash
# 1. Konfigurasi terbaca
curl -s http://127.0.0.1:8000/api/auth/captcha/config | jq

# 2. Token salah ditolak
curl -s -X POST http://127.0.0.1:8000/api/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"a@b.c","password":"x","turnstile_token":"palsu"}' | jq '.code'

# 3. Login web menampilkan widget
#    buka /admin/login → kotak "Verifikasi Cloudflare" tampil
```
