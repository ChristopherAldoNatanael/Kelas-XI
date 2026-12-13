# Pengelolaan Akun Super Admin (Web)

Halaman: **`/admin/super-admins`** — khusus role `super_admin`.
Kode:

| Lapisan | Berkas |
|---|---|
| Rute | `routes/web.php` (blok `super-admins`) |
| Middleware penjaga | `app/Http/Middleware/RequireSuperAdminManagementAccess.php` |
| Aturan bisnis + audit | `app/Services/SuperAdminManagementService.php` |
| Controller | `app/Http/Controllers/Admin/SuperAdminController.php` |
| Tampilan | `resources/views/admin/super-admins/{index,unlock}.blade.php` |
| Konfigurasi | `config/superadmin.php` (env `SUPERADMIN_*`) |
| Rate limit | `app/Providers/AppServiceProvider.php` → `superadmin-management`, `superadmin-unlock` |
| Kanal log | `config/logging.php` → `security` (`storage/logs/security.log`, 90 hari) |
| Pengujian | `tests/Feature/SuperAdminManagementTest.php` (16 tes) |

---

## 1. Mengapa halaman ini ada

Sebelumnya akun `super_admin` hanya bisa dibuat lewat seeder/CLI. Untuk
presentasi dan operasional, pembuatan akun dipindah ke web **tanpa** membuka
jalur pendaftaran publik:

- `/admin/register` tetap hanya untuk **pengajuan klinik** (hasilnya
  `clinic_admin` setelah disetujui).
- Undangan staf hanya bisa menghasilkan `clinic_admin` atau `admin`
  (`StaffInvitation::ASSIGNABLE_ROLES`).
- Super admin baru hanya bisa dibuat **oleh super admin lain yang sudah
  terverifikasi**, dan setiap aksinya tercatat.

---

## 2. Lapisan keamanan (server-side, berurutan)

1. **Tidak ada pengumuman keberadaan halaman.** Bukan `super_admin` → HTTP
   **404** (bukan 403). Akun klinik/dokter yang sesinya bocor tidak mendapat
   petunjuk bahwa halaman ini ada.
2. **Akun nonaktif** → sesi dihancurkan, lalu 404.
3. **Same-origin.** `Sec-Fetch-Site: cross-site`, atau `Origin`/`Referer`
   dengan host berbeda, ditolak pada semua permintaan POST. CSRF token tetap
   wajib di lapisan Laravel.
4. **Daftar IP opsional** (`SUPERADMIN_ALLOWED_IPS`, mendukung CIDR). Kosong =
   semua IP (default demo). Untuk produksi, isi dengan IP kantor/VPN: mencuri
   cookie saja tidak cukup.
5. **2FA wajib aktif.** Super admin tanpa `two_factor_confirmed_at` tidak bisa
   mengelola apa pun (403) walau sandinya benar.
6. **Langkah tambahan (step-up).** Membuka halaman butuh **sandi + kode TOTP
   diketik ulang**. Sesi penanda diikat ke `user_id` + user agent + `APP_KEY`
   (hash SHA-256), kedaluwarsa `SUPERADMIN_REAUTH_TTL` menit (default 15), dan
   `session()->regenerate()` setiap kali dibuka (anti session fixation).
   Tombol **Kunci sekarang** menutupnya lebih awal.
7. **Anti tebakan.** `throttle:superadmin-unlock` = 5 percobaan/menit dan 30/hari
   per akun; kegagalan juga masuk `LoginSecurityService` (penguncian login) dan
   setelah 5 kegagalan sesi langsung dikeluarkan.
8. **Kata sandi tidak pernah dipilih manusia.** Sandi awal dibuat server
   (24 karakter acak, simbol, tanpa karakter ambigu), ditampilkan **satu kali**
   lewat flash session, tidak pernah masuk request body, log, audit, atau URL.
   Akun baru memakai `password_policy_version = 0` sehingga **wajib ganti sandi
   saat login pertama**, lalu mendaftarkan authenticator (2FA kosong → halaman
   setup QR).
9. **Aksi destruktif butuh konfirmasi ganda.** Reset sandi, reset 2FA, dan
   nonaktifkan akun mewajibkan **mengetik ulang email target** + centang
   pernyataan. Salah pilih baris tidak bisa berujung pada reset akun lain.
10. **Tidak ada aksi pada akun sendiri.** Sandi/2FA akun sendiri hanya lewat
    Pengaturan → Keamanan (kode OTP email) dan tombol *Kunci sekarang*.
11. **Selalu tersisa satu super admin aktif.** Pengecekan dilakukan di dalam
    transaksi dengan `lockForUpdate()` supaya dua admin tidak bisa saling
    menonaktifkan secara bersamaan.
12. **Pencabutan sesi.** Menonaktifkan, reset sandi, atau reset 2FA target
    menghapus seluruh baris `sessions` milik target (driver database) dan
    merotasi `remember_token` (mematikan cookie "ingat saya").
13. **Audit lengkap.** Setiap aksi berhasil/ditolak → `audit_logs`
    (`result` = allowed/denied, `model_type`/`model_id` = akun target, IP, user
    agent) + `storage/logs/security.log`. Sandi, secret TOTP, dan token sesi
    tidak pernah dicatat.
14. **Batas jumlah akun** (`SUPERADMIN_MAX_ACCOUNTS`, default 10) agar tidak ada
    penumpukan akun cadangan yang tidak terpakai.
15. **Respons tidak di-cache** (`Cache-Control: no-store`, `X-Robots-Tag:
    noindex, nofollow`).

---

## 3. Alur pemakaian

### 3.1 Super admin pertama (provisioning, di luar web)

Akun pertama tetap dibuat lewat jalur operator, karena sistem belum punya
super admin yang bisa memverifikasi:

```bash
SEED_ADMIN_PASSWORD='SandiKuatSekali2026' php artisan db:seed --class=AdminUserSeeder
```

Login → halaman setup 2FA → pindai QR → simpan kode pemulihan.

### 3.2 Menambah super admin lain (di web)

1. Sidebar **Administrasi → Akun Super Admin**.
2. Halaman terkunci → isi **sandi** + **kode 6 digit** authenticator → *Buka kunci*.
3. Form **Tambah super admin**: nama, email, centang pernyataan → *Buat akun*.
4. Sandi sementara muncul **sekali**. Sampaikan lewat kanal aman.
5. Penerima login → wajib ganti sandi → pindai QR 2FA → masuk.

### 3.3 Ponsel hilang / sandi lupa

- Ponsel hilang → **Reset 2FA** (dari akun super admin lain) → target mendaftar
  authenticator baru saat login.
- Sandi lupa → **Reset sandi** → sandi sementara baru + wajib ganti saat login.
- Keduanya mencabut sesi target dan tercatat di audit.

---

## 4. Konfigurasi (opsional, `.env`)

```dotenv
# Menit sesi sensitif tetap terbuka sebelum minta sandi + TOTP lagi.
SUPERADMIN_REAUTH_TTL=15

# Batasi halaman ke jaringan tertentu (dipisah koma, CIDR didukung).
# Kosong = semua IP (hanya untuk demo lokal).
SUPERADMIN_ALLOWED_IPS=103.28.14.7,10.10.0.0/16

SUPERADMIN_MAX_ACCOUNTS=10
SUPERADMIN_MAX_UNLOCK_FAILURES=5
SUPERADMIN_MIN_PASSWORD_LENGTH=20
```

Setelah mengubah `.env` di server: `php artisan config:clear` (atau
`config:cache` bila memakai cache konfigurasi).

---

## 5. Pengujian otomatis

```bash
php artisan test tests/Feature/SuperAdminManagementTest.php
```

Mencakup: 404 untuk akun klinik, guest → login, 2FA wajib, halaman terkunci,
kunci hanya terbuka dengan sandi + TOTP yang benar, allowlist IP, pembuatan akun
(role/2FA/sandi acak/audit), penolakan duplikat & limit, larangan aksi pada akun
sendiri, konfirmasi email target, target non-super_admin → 404, serta pencabutan
sesi + audit saat nonaktifkan/reset.

---

---

## 6. Tampilan (UI/UX)

Tangkapan layar ada di `docs/qa/`:

| Berkas | Isi |
|---|---|
| `super-admins-index-desktop.png` | Hero, chip status sesi, metrik |
| `super-admins-index-accounts.png` | Daftar akun + badge + form tambah + kartu proteksi |
| `super-admins-index-mobile.png` | Tampilan ponsel 430 px |
| `super-admins-unlock-desktop.png` | Halaman kunci (panel ganda) |
| `sidebar-overview.png` | Sidebar super admin mode ringkasan sistem |

### 6.1 `/admin/super-admins` (daftar & aksi)

Urutan baca dari atas ke bawah, satu jalur: **status → akun → aksi → tambah**.

1. **Hero gelap** berisi identitas halaman, chip *2FA wajib* & *setiap aksi
diaudit*, chip sisa waktu sesi sensitif, tombol **Tambah super admin**
(primary) dan **Kunci sekarang** (sekunder).
2. **Kartu sandi sementara** muncul hanya setelah membuat akun atau reset sandi:
sandi monospace, tombol salin (dengan cadangan `execCommand` untuk panel http),
lalu tiga langkah "apa yang harus dilakukan sekarang".
3. **Empat metrik** dengan ikon dan warna status: total, aktif, belum 2FA
(amber), nonaktif (rose) — masing-masing dengan satu baris keterangan.
4. **Daftar akun (2/3 lebar)**: avatar inisial, nama + badge *akun Anda*,
email, telepon, login terakhir + IP, dua badge berlabel jelas (**2FA aktif /
2FA belum aktif** dan **Akun aktif / Akun nonaktif**) sehingga tidak ada lagi
pasangan badge yang terlihat bertentangan.
5. **Kelola** membuka panel tiga aksi berdampingan (Reset sandi / Reset 2FA /
Nonaktifkan-aktifkan). Setiap aksi punya satu kalimat konsekuensi, kolom
"ketik ulang email target", centang konfirmasi, dan tombol yang warnanya
mengikuti risiko (rose untuk mematikan akses). Baris akun sendiri tidak punya
form apa pun — hanya pengarahan ke Pengaturan → Keamanan.
6. **Kolom kanan (1/3)**: form tambah akun (tetap terlihat saat daftar
mem panjang) dan kartu **"Bagaimana halaman ini dijaga"** berisi empat kontrol
utama + tautan ke log audit.

Semua teks lewat `resources/lang/{id,en}/admin.php` bagian `super_admins`
(86 kunci, ID dan EN identik — dijaga `AdminBootDataTest`). Tidak ada warna
hanya-ikon: setiap status punya label teks.

### 6.2 `/admin/super-admins/unlock` (gerbang verifikasi)

Halaman berdiri sendiri (tanpa sidebar) supaya perhatian tidak terpecah dan
tidak ada menu yang bisa diklik sebelum verifikasi.

- **Panel kiri gelap**: merek, badge *Zona terbatas*, judul, tiga alasan
  kenapa halaman dikunci (salah satunya menyebut angka TTL), lalu baris
  fakta `Metode · Masa berlaku · Pencatatan` dan identitas akun + jam.
- **Panel kanan**: judul *Verifikasi ulang*, langkah 1 (sandi dengan tombol
  tampil/sembunyi) dan langkah 2 (**enam kotak digit** — pola yang dikenal dari
  aplikasi authenticator, otomatis pindah fokus, `Backspace` kembali, tempel
  6 digit sekaligus, kirim otomatis saat lengkap, ada fallback satu kolom bila
  JavaScript mati).
- **Meter sisa percobaan** (5 batang + angka `x / 5`) berubah kuning lalu merah
  sesuai sisa percobaan; setelah habis sesi dikeluarkan.
- Footer: *Kembali ke dasbor* dan *Keluar*; catatan bahwa semua percobaan
  tercatat di log audit.
- Aksesibilitas: label eksplisit, `aria-describedby`, `aria-invalid` saat galat,
  fokus terlihat jelas, `role="alert"` untuk pesan gagal, dukungan
  `prefers-reduced-motion`, dan layout satu kolom di bawah 880 px.

Diverifikasi dengan Chrome headless (login → 2FA → kunci → buka kunci) pada
1280×940 dan 430×932 px: tidak ada scroll horizontal, enam kotak kode 49 px di
ponsel, dan tidak ada teks terpotong.

### 6.3 Struktur sidebar super admin

`resources/views/layouts/admin.blade.php`. Sebelumnya 11 tautan berdesakan di
satu label "Administrasi". Sekarang dipisah per domain, diurutkan dari yang
paling sering dipakai:

| Grup | Isi |
|---|---|
| **Ringkasan** | Ringkasan Sistem |
| **Klinik & Akses** | Klinik · Permintaan Gabung · Akun Super Admin |
| **Data & Katalog Global** | Kategori Layanan · Kategori Produk · Katalog Bank · Merchant Klinik · Rekening Refund |
| **Pengawasan Sistem** | System Monitoring · Log Audit |
| **Pengaturan** | Pengaturan Pembayaran · Pengaturan · Template Notifikasi |

Aturan tambahan:

- **Mode ringkasan sistem** (super admin belum memilih klinik) tidak menampilkan
  menu operasional per klinik, termasuk grup **Penjualan Produk**. Konfigurasi
  globalnya (Kategori Produk, Merchant Klinik) dipindahkan ke **Data & Katalog
  Global** supaya tetap terjangkau.
- **Saat super admin memilih klinik**, menu operasional klinik muncul lebih dulu
  (Ringkasan → Operasional → Klinis → Keuangan & Penjualan → Penjualan Produk),
  lalu grup platform. Jadi konteks kerja tetap di atas, administrasi platform di
  bawah.
- **Admin klinik** hanya melihat Administrasi (Log Audit, Laporan Bulanan) +
  Pengaturan; grup platform tidak pernah dirender.
- Label grup berasal dari `resources/lang/{id,en}/menu.php` (`section_*`), jadi
  ikut berubah saat bahasa diganti — sebelumnya beberapa label di-hardcode
  berbahasa Indonesia.
- Tombol **Keluar** dipisah garis dari grup Pengaturan agar terbaca sebagai aksi,
  bukan menu setelan.
- Dijaga tes `AdminSidebarMenuTest` (urutan grup + item, mode klinik, dan
  pastikan admin klinik tidak melihat grup platform).

---

## 7. Batasan yang disengaja

- **Tidak ada hapus permanen** akun super admin. Nonaktifkan saja: riwayat audit
  dan referensi data tetap utuh.
- **Tidak ada reset 2FA untuk akun sendiri** dari halaman ini (butuh super admin
  lain). Ini mencegah sesi yang dibajak langsung mematikan faktor kedua.
- **Email pemberitahuan tidak dikirim otomatis** karena SMTP pada demo tidak
  selalu aktif; sandi sementara diserahkan lewat kanal aman oleh pelaku aksi.
- Notifikasi ke super admin lain saat akun dibuat/nonaktif berada di luar
  cakupan modul ini (jalur yang disarankan: `AdminNotificationService`).
