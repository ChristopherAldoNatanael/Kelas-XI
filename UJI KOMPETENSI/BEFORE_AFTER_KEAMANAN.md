# BEFORE / AFTER — Perbaikan Keamanan PetHeal

> Pasangan dari `SECURITY_GAPS.md`. Di sini isinya **apa yang berubah** dan
> **di mana harus dites** (URL web atau layar Android). Setiap baris "sesudah"
> punya bukti berkas supaya bisa dicek langsung di kode.

---

## 0. Persiapan sebelum mengetes (sekali saja)

```bash
cd PetHeal_Backend
php artisan migrate --force      # kolom 2FA, policy version, last_login_ip
php artisan config:clear
php artisan petheal:security-check
```

Terakhir dijalankan: 1 fatal (akun demo), 2 peringatan (token 30 hari di `.env`
lokal, 9 admin belum 2FA). Sesudah `.env` diubah ke 7 hari, tinggal 2 temuan.

---

## 1. Ringkasan before → after

| # | Sebelum | Sesudah | Tes di |
|---|---|---|---|
| 1 | Daftar akun bisa dibanjiri skrip (tanpa captcha) | Captcha wajib di pendaftaran | Android **Daftar**; API `POST /auth/register/request-otp` |
| 2 | Login tanpa batas setelah gagal berkali-kali | 3× gagal → captcha, 10× gagal → ditahan 15 menit | Android **Masuk**; `/admin/login`; `/doctor/login` |
| 3 | Sandi `12345678` diterima | Minimal 10 karakter, huruf besar+kecil+angka, bukan sandi umum | Android **Daftar** & **Lupa Sandi**; `/admin/settings?tab=keamanan` |
| 4 | Nama boleh berisi angka (`Admin Klinik 1`) | Nama hanya huruf, spasi, titik, apostrof, tanda hubung | Android **Daftar**; `/admin/register` |
| 5 | Email `budi@Mail.com` tidak bisa login | Email dinormalisasi otomatis (trim + huruf kecil) | Android **Masuk** |
| 6 | Admin masuk hanya dengan sandi | 2FA TOTP wajib untuk admin & superadmin | `/admin/login` → `/admin/2fa/setup` |
| 7 | Sandi lama yang lemah tetap bisa dipakai | Akun lama dipaksa ganti sandi sebelum memakai panel | Login admin → diarahkan ke `/admin/settings?tab=keamanan` |
| 8 | Token sesi tersimpan apa adanya di HP | Token terenkripsi AES/GCM + Android Keystore | Android (verifikasi via `adb`, lihat §3.5) |
| 9 | Token berlaku 30 hari | 7 hari (`SANCTUM_EXPIRATION_MINUTES=10080`) | `php artisan petheal:security-check` |
| 10 | Tidak ada cara keluar dari perangkat lain | `DELETE /api/auth/sessions` + otomatis saat reset sandi | Postman/curl |
| 11 | Login gagal tidak tercatat | Setiap kegagalan masuk `audit_logs` (email disamarkan) | `/admin/audit-logs` |
| 12 | Satu `update($request->all())` bisa menaikkan role | `User::fill()` menolak role/clinic_id pada model tersimpan | kode: `app/Models/User.php` |
| 13 | CORS wildcard | Origin dari `CORS_ALLOWED_ORIGINS`, credentials mati | kode: `config/cors.php` |
| 14 | Foto 20.000×20.000 bisa diunggah | Dibatasi 6000×6000 piksel | Android **Profil → Foto** |
| 15 | Akun demo tertulis di dokumen | Dokumen dibersihkan + `security-check` melaporkan FATAL | `php artisan petheal:security-check` |
| 16 | Tidak ada backup | `php artisan petheal:backup` (AES-256) + jadwal 02:30 | terminal |
| 17 | Audit log tumbuh tanpa batas | `petheal:prune-security-data` + jadwal 03:15 | terminal |
| 18 | Buka rekam medis tidak tercatat | Tercatat `medical_record.viewed` | `/admin/audit-logs` |

---

## 2. Tes di WEB (admin klinik & superadmin)

Semua memakai URL yang sudah ada — tidak ada alamat baru selain 4 route 2FA.

### 2.1 Verifikasi manusia di login admin — `/admin/login`

Halaman login sekarang menampilkan **widget Cloudflare Turnstile** sejak
kunjungan pertama (bila `TURNSTILE_SITE_KEY` diisi), dan tetap menyiapkan soal
aritmetika lewat tautan **"Verifikasi tidak muncul?"** sebagai jalur cadangan.

1. Buka `/admin/login` → kotak **Verifikasi keamanan** milik Cloudflare tampil
   (tanda centang muncul setelah selesai).
2. Isi email admin + sandi **salah**, kirim. Ulangi **3 kali**.
3. Percobaan ke-4: widget wajib diselesaikan sebelum permintaan diproses.
   Bila Cloudflare tidak bisa dihubungi, server membalas
   `code: verification_unavailable` dan soal cadangan langsung aktif.
4. Tanpa kunci Cloudflare, halaman otomatis kembali ke soal `7 + 4 = ?`
   lengkap dengan tombol ganti soal.
5. Isi jawaban salah → muncul pesan "Jawaban captcha salah. Coba lagi." + soal baru.
6. Isi jawaban benar + sandi benar → lanjut (ke 2FA bila admin).

**Sebelum:** tidak ada blok apa pun; penyerang bisa mencoba tanpa henti
(hanya dibatasi 5 percobaan/menit per IP).

### 2.2 2FA pertama kali — `/admin/2fa/setup`

1. Login admin dengan sandi **benar** (akun yang belum punya 2FA).
2. Dialihkan ke halaman **"Aktifkan verifikasi dua langkah"**.
3. Salin kunci yang tampil (contoh `ABCD EFGH IJKL MNOP QRST UVWX YZ23 4567`)
   ke Google Authenticator / Microsoft Authenticator → *Enter a setup key*.
4. Masukkan 6 digit → tombol **"Aktifkan & masuk"**.
5. Berhasil → masuk ke dashboard. (`two_factor_confirmed_at` terisi.)

**Sebelum:** setelah sandi benar langsung masuk dashboard.

### 2.3 2FA pada login berikutnya — `/admin/2fa/challenge`

1. Logout (`/admin/logout`), lalu login lagi.
2. Setelah sandi benar, muncul **"Verifikasi dua langkah"** hanya berisi kolom 6 digit.
3. Kode salah → "Kode tidak valid atau sudah dipakai."
4. Kode benar → masuk dashboard.

### 2.4 Kebijakan sandi — `/admin/settings?tab=keamanan`

Di halaman ini sekarang ada **meter kekuatan langsung** di bawah kolom sandi baru:
3 batang warna + label **Belum diisi → Lemah → Sedang → Aman**, plus 5 baris syarat
yang berubah hijau saat terpenuhi (minimal 10 karakter, huruf besar, huruf kecil,
angka, bukan kata sandi umum). Tombol simpan menolak sebelum semua syarat hijau.

Uji berurutan, setiap kali perhatikan label + pesan yang muncul:

| Coba sandi | Meter | Hasil yang diharapkan |
|---|---|---|
| (kosong) | Belum diisi | Tombol tidak memproses |
| `12345678` | **Lemah** | Ditolak — minimal 10 karakter |
| `petheal1234` | **Lemah** | Ditolak — harus ada huruf besar |
| `Petheal1234` | **Lemah** | Ditolak — memuat "petheal" (kata umum) |
| `KucingOren26` | **Sedang** | Semua syarat hijau, bisa disimpan |
| `KucingOren2026!` | **Aman** | Panjang ≥14 → bar ketiga hijau penuh |

**Sebelum:** `12345678` diterima.

### 2.5 Sandi lama dipaksa diganti

1. Pakai akun admin yang dibuat sebelum perubahan (atau set
   `password_policy_version=0` langsung di DB untuk uji).
2. Login → langsung diarahkan ke `/admin/settings?tab=keamanan` dengan spanduk
   peringatan kuning.
3. Coba buka `/admin` → tetap dilempar kembali ke halaman itu.
4. Setelah sandi baru disimpan → panel bisa dipakai normal.

**Sebelum:** sandi lama dipakai terus tanpa pernah diminta berubah.
**Catatan:** perubahan sandi admin butuh kode OTP yang dikirim ke email akun
(Brevo). Jika SMTP belum aktif, lewati langkah ini.

### 2.6 Jejak login gagal — `/admin/audit-logs`

1. Lakukan 3 login gagal di §2.1.
2. Buka `/admin/audit-logs`, cari aksi `auth.login_failed`.
3. Baris berisi email tersamar (`bu****@domain.com`), IP, dan user-agent.

**Sebelum:** tabel tidak pernah mencatat percobaan login.

### 2.7 Portal dokter — `/doctor/login`

1. Isi sandi dokter salah 3× → captcha muncul (sama seperti admin).
2. 10× salah → pesan "Terlalu banyak percobaan masuk. Coba lagi dalam N menit."
3. Login benar → masuk `/doctor` (dashboard dokter).
4. Ganti sandi di `/doctor/profile` → aturan sandi baru berlaku.

**Sebelum:** tidak ada captcha, tidak ada lockout di portal dokter.

### 2.8 Pendaftaran klinik — `/admin/register`

1. Isi form dengan nama `Klinik 123` → ditolak ("Nama tidak boleh mengandung angka").
2. Sandi `12345678` → ditolak dengan alasan yang sama seperti §2.4.

---

## 3. Tes di ANDROID

Gunakan aplikasi debug terbaru (`app-debug.apk` hasil build terakhir).

### 3.1 Daftar akun — layar **Daftar**

1. Login → ketuk **Daftar**.
2. Perhatikan blok **VERIFIKASI KEAMANAN** sudah terisi soal (mis. `6 + 3 = ?`).
3. Ketik nama `Budi 99` → muncul "Nama tidak boleh mengandung angka."
4. Ketik email `budi@mail` → muncul "Format email belum benar."
5. Ketik sandi `abc` → bar kekuatan merah + daftar syarat:
   minimal 10 karakter, huruf besar, huruf kecil, angka, bukan sandi umum.
6. Isi benar semua + jawab captcha → tombol **aktif**.
7. Jawab captcha salah → pesan error dan **soal berganti otomatis** (sekali pakai).

**Sebelum:** tidak ada captcha, tombol aktif selama 8 karakter, nama/email bebas.

### 3.2 Masuk setelah 3 gagal — layar **Masuk**

1. Masukkan email terdaftar + sandi salah 3×.
2. Percobaan ke-4: muncul **VERIFIKASI KEAMANAN** di atas tombol Masuk.
3. Tombol Masuk tetap mati sampai jawaban diisi.
4. Ketuk ikon ⟳ → soal baru.
5. Jawab benar + sandi benar → masuk ke Beranda.
6. Ulangi gagal sampai 10× → pesan akun ditahan sementara (429).

### 3.3 Lupa sandi — dialog **Lupa Kata Sandi**

1. Dari layar Masuk → **Lupa Kata Sandi** → masukkan email → kirim.
2. Masukkan kode 6 digit → isi sandi baru.
3. Checklist sandi harus hijau semua; kalau belum, tombol lanjut tidak aktif
   dan pesan menyebut syarat yang kurang.
4. Setelah berhasil, seluruh token lama dicabut → perangkat lain harus login ulang.

**Sebelum:** klien hanya mengecek 8 karakter, lalu server menolak dengan pesan
yang berbeda dari yang dilihat pengguna.

### 3.4 Unggah foto profil — **Profil → Ubah Foto**

1. Coba unggah file gambar sangat besar (> 6000 px).
2. Diharapkan: ditolak dengan pesan ukuran/dimensi.

**Sebelum:** diterima, dan server memproses gambar raksasa.

### 3.5 Enkripsi token (tanpa membuka UI)

Token tidak lagi tersimpan sebagai teks biasa. Untuk membuktikan (build debug):

```bash
adb shell run-as com.christopheraldoo.petheal \
  strings files/datastore/petheal_prefs.preferences_pb | grep -c "enc1:"
# hasil ≥ 1 → token terenkripsi
```

**Sebelum:** nilai token Sanctum terlihat mentah di berkas yang sama.

---

## 4. Tes lewat API (Postman / curl)

Ganti `BASE` dengan alamat backend Anda (ngrok atau `http://127.0.0.1:8000/api`).

| Uji | Perintah | Hasil |
|---|---|---|
| Soal captcha | `curl "$BASE/auth/captcha"` | `data.captcha_id` + `data.prompt` |
| Daftar tanpa captcha | `curl -X POST "$BASE/auth/register/request-otp" -H "Accept: application/json" -d "name=Budi&email=budi@mail.com&password=KucingOren2026"` | 422 "Verifikasi keamanan tidak ditemukan" |
| Login 3× gagal | `curl -X POST "$BASE/auth/login" -d "email=...&password=salah"` (ulangi 3×) | ke-4 → 422 `code: captcha_required` (native) / `turnstile_invalid` (Turnstile) + `data.fallback` |
| Provider verifikasi | `curl "$BASE/auth/captcha/config"` | `data.provider` = `turnstile` atau `native` + `site_key` |
| Token Turnstile salah | `curl -X POST "$BASE/auth/login" -d "email=...&password=salah&turnstile_token=palsu"` setelah 3× gagal | 422 `code: turnstile_invalid`, `data.fallback=true` |
| Cloudflare mati | set `TURNSTILE_VERIFY_URL=http://127.0.0.1:9/siteverify` lalu ulangi tes | 422 `code: verification_unavailable` + `data.captcha` baru |
| Cabut semua sesi | `curl -X DELETE "$BASE/auth/sessions" -H "Authorization: Bearer <token>"` | 200, token lain mati |

---

## 5. Bukti di kode (untuk laporan)

| Perbaikan | Berkas |
|---|---|
| Captcha (mandiri) | `app/Services/CaptchaService.php`, `app/Http/Controllers/Api/CaptchaController.php`, `routes/api.php` (`GET /auth/captcha`, `GET /auth/captcha/config`) |
| Verifikasi Cloudflare | `app/Services/TurnstileService.php`, `app/Services/HumanVerificationGate.php`, `config/services.php` (blok `turnstile`), `ui/components/TurnstileBox.kt`, `resources/views/admin/auth/login.blade.php` |
| Aturan sandi | `app/Rules/StrongPassword.php`, dipakai di 8 controller |
| Validasi nama/email | `app/Rules/PersonName.php`, `app/Rules/StrictEmail.php` |
| Lockout + log gagal | `app/Services/LoginSecurityService.php` |
| 2FA | `app/Services/TotpService.php`, `app/Services/AdminTwoFactorService.php`, `app/Http/Controllers/Admin/AdminTwoFactorController.php`, `resources/views/admin/auth/two-factor.blade.php` |
| Rotasi sandi | `app/Http/Middleware/AdminAuth.php`, kolom `password_policy_version` |
| Enkripsi token | `data/local/TokenCipher.kt`, `data/local/PreferencesManager.kt:99` |
| Mass assignment | `app/Models/User.php` (`fill()` guard) |
| CORS | `config/cors.php` |
| Backup & retensi | `app/Console/Commands/EncryptedBackup.php`, `PruneSecurityData.php` |
| Pemeriksa instalasi | `app/Console/Commands/SecurityCheck.php` |

---

## 6. Checklist cepat (10 menit)

- [ ] `php artisan petheal:security-check` → tidak ada FATAL
- [ ] `/admin/login` 3× gagal → captcha muncul
- [ ] login benar → `/admin/2fa/setup` tampil (akun baru) / `/admin/2fa/challenge` (akun sudah 2FA)
- [ ] `/admin/settings?tab=keamanan` → `12345678` ditolak
- [ ] `/admin/audit-logs` → ada `auth.login_failed`
- [ ] `/doctor/login` 3× gagal → captcha
- [ ] Android Daftar → captcha + checklist sandi + nama/email divalidasi
- [ ] Android Masuk 3× gagal → captcha muncul
- [ ] Android Lupa Sandi → aturan sandi sama dengan server

---

## 7. Yang belum bisa dites lewat UI

| Hal | Alasan |
|---|---|
| Layar "keluar dari semua perangkat" di Android | Endpoint `DELETE /auth/sessions` sudah ada, tombolnya belum |
| 2FA dokter | Sengaja tidak diwajibkan (alur praktik) |
| Alert otomatis serangan | Butuh konfigurasi monitoring di server |
| Daftar proxy tepercaya | Konfigurasi server, bukan aplikasi |
| Riwayat "siapa membuka rekam medis saya" | Sudah dicatat di log; layar pemilik belum dibuat |
