# Checklist Uji Manual — Perubahan per 12 Desember 2026

Dibuat dari `git status` (bukan tebakan). Hanya halaman/layar yang **berubah**
yang perlu diuji ulang; sisanya cukup regression singkat di bagian E.

Role yang dipakai:
- **super_admin** — `Administrator` atau `Christopher Aldo Natanael`
- **clinic_admin** — `Admin Klinik PetHeal Pusat` (klinik 1), `QA Admin Antrian` (klinik 1),
  admin klinik 2577
- **owner (Android)** — akun yang Anda pakai untuk uji aplikasi

---

## 0. Persiapan (wajib, ±5 menit)

- [ ] Backend jalan: `php artisan serve` **atau** `start-https.bat` (sesuai ngrok Anda)
- [ ] **Build ulang APK**: `cd PetHeal_Android && .\gradlew assembleDebug`
      → APK di `app/build/outputs/apk/debug/app-debug.apk` masih 11 Des 21:06,
        sedangkan kode notifikasi diubah 12 Des 22:06. Tanpa rebuild, uji
        notifikasi (B-6) akan gagal padahal kodenya benar.
- [ ] Buka DevTools browser di tab Console (untuk memastikan tidak ada error JS)

---

## A. WEB — halaman yang berubah

### A-1. `/admin/refund-accounts` (baru, super_admin)
- [ ] Login super_admin → sidebar grup **Administrasi** → klik **Rekening Refund**
- [ ] Halaman terbuka: 4 kartu statistik (Total / Menunggu tinjauan / Dikonfirmasi / Ditolak)
- [ ] Nomor rekening tampil **tersamar** (`••••••1234`), tidak ada nomor utuh
- [ ] Coba cari nama/email pengguna, lalu filter status → daftar ikut berubah
- [ ] Ubah satu rekening: pilih status + isi catatan → **Simpan status** → muncul toast sukses,
      status di baris ikut berubah
- [ ] Login sebagai **clinic_admin**, buka URL yang sama → harus **403** (bukan tampil)

### A-2. `/admin/banks` (baru, super_admin)
- [ ] Sidebar grup **Administrasi** → **Katalog Bank** → daftar bank dengan kolom panjang (min/maks), status aturan, aktif
- [ ] Cari nama bank + filter kategori → hasil menyempit
- [ ] Ubah satu bank (mis. `sort_order`) → **Simpan** → toast "Pengaturan bank … disimpan."
- [ ] Kosongkan centang **Aktif di aplikasi** lalu simpan → bank jadi non-aktif (cek badge di baris)
      **kembalikan ke aktif setelah uji**
- [ ] clinic_admin membuka URL yang sama → **403**

### A-3. `/admin/super-admins` (baru, super_admin) — pengelolaan akun super admin
Dokumentasi keamanan lengkap: `PetHeal_Backend/docs/SUPER_ADMIN_MANAGEMENT.md`.
Prasyarat: super_admin sudah punya 2FA aktif (authenticator di ponsel).

- [ ] Sidebar **Administrasi → Akun Super Admin** hanya tampil untuk super_admin
- [ ] Buka halaman → **terkunci**: diarahkan ke `/admin/super-admins/unlock`
- [ ] Isi sandi benar + kode 6 digit **salah** → pesan "Sandi atau kode 2FA tidak cocok" +
      sisa percobaan berkurang, halaman tetap terkunci, baris baru muncul di `/admin/audit-logs`
- [ ] Isi sandi + kode **benar** → halaman terbuka, muncul badge sisa menit sesi sensitif
- [ ] Kartu statistik tampil (Total / Aktif / Belum 2FA / Nonaktif) dan tabel akun super admin
- [ ] Tambah super admin (nama + email + centang pernyataan) → muncul kartu hijau
      **sandi sementara sekali tampil** + tombol Salin; tutup/refresh halaman → sandi hilang
- [ ] Login dengan akun baru itu → langsung ke halaman **setup 2FA**, lalu dipaksa
      ganti sandi (bukan langsung masuk dasbor)
- [ ] Baris akun lain → **Kelola**: reset sandi / reset 2FA / nonaktifkan. Ketiga form
      menolak bila email target **tidak diketik ulang sama persis**
- [ ] Nonaktifkan akun target → status jadi **Nonaktif**, akun itu tidak bisa login,
      sesinya keluar; aktifkan kembali → bisa login lagi
- [ ] Baris **akun Anda sendiri** tidak menampilkan form aksi (hanya teks pengarahan)
- [ ] Klik **Kunci sekarang** → kembali ke halaman kunci
- [ ] Login sebagai **clinic_admin**, buka `/admin/super-admins` → **404** (bukan 403, bukan tampil)
- [ ] Cek Log Audit: ada `super_admin.management.unlocked`, `super_admin.account.create`,
      `super_admin.account.disabled` dengan IP + user agent
- [ ] Cek `PetHeal_Backend/storage/logs/security-*.log` → kejadian yang sama tercatat
- [ ] Tunggu 15 menit (atau set `SUPERADMIN_REAUTH_TTL=1` + `php artisan config:clear`)
      → halaman terkunci otomatis

### A-4. `/admin/bookings/{id}` — kotak rekening refund (paling penting)
Prasyarat: booking berstatus **cancelled** dengan **paid_amount > 0**, dan pemiliknya
punya rekening refund. Data lokal sekarang belum punya kombinasi itu — lihat bagian C.

- [ ] Kotak hijau **Rekening pengembalian dana** muncul dengan nomor **tersamar** + status
- [ ] Ada tombol **Lihat nomor lengkap** dan teks kecil "Setiap pembukaan tercatat di audit log"
- [ ] Klik tombol → nomor berubah jadi **nomor penuh**, tombol hilang, tidak ada reload halaman
- [ ] Cek tidak ada nomor utuh di **View Source / Ctrl+U** sebelum tombol diklik (hanya `••••`)
- [ ] Klik 7 kali pada 2 booking berbeda dalam 1 menit → muncul pesan batas percobaan
      (rate limit 6/menit), bukan error 500
- [ ] Ubah rekening itu ke **Ditolak** (lewat A-1), lalu buka booking lagi →
      muncul kotak kuning "Rekening tujuan refund tidak tersedia" **tanpa** tombol reveal
- [ ] Buka booking milik pemilik tanpa rekening → bagian rekening tidak tampil, tapi blok
      kontak WhatsApp tetap ada

### A-5. `/privasi` (publik)
- [ ] Buka tanpa login → bagian **1. Data yang dikumpulkan** memuat butir
      "Rekening pengembalian dana (opsional)…"
- [ ] Bagian **2** memuat butir pengembalian dana, bagian **3** menjelaskan staf klinik hanya
      membuka nomor lewat tindakan sengaja + audit, bagian **4** menyebut rekening ikut terhapus

### A-6. Layout admin (menu + command palette)
- [ ] Sidebar super_admin menampilkan 2 menu baru; clinic_admin **tidak** melihatnya
- [ ] `Ctrl+K` / `Cmd+K` → command palette terbuka dan bisa mencari booking (regresi
      dari perubahan JSON di layout)
- [ ] Simpan sesuatu yang memunculkan toast → toast tetap muncul (tidak ada error di Console)
- [ ] Ganti bahasa ID ↔ EN di halaman booking & rekening refund → tidak ada teks `admin.xxx`
      yang muncul mentah
- [ ] Mode gelap: kotak rekening, tombol, dan kotak peringatan tetap terbaca

---

## B. ANDROID — layar yang berubah

Prasyarat: APK baru (bagian 0) dan login sebagai owner.

### B-1. Profil — baris rekening refund
- [ ] Tab **Profil** → baris **Rekening pengembalian dana**
- [ ] Belum ada rekening → teks ajakan mengisi; sudah ada → ringkasan bank + nomor tersamar + status

### B-2. Sheet rekening refund (`RefundAccountSheet`)
- [ ] Tap baris di B-1 → sheet terbuka, daftar bank bisa dicari
- [ ] Pilih bank, isi nomor terlalu pendek → error panjang **sebelum** menekan tombol periksa
- [ ] Nomor benar → **Periksa** → status valid, centang konfirmasi kepemilikan → **Simpan** berhasil
- [ ] Isi nama pemilik berbeda dari nama profil → muncul peringatan (tetap boleh simpan,
      status jadi "menunggu peninjauan")
- [ ] **Ubah** rekening: nomor lama tidak muncul (memang tersamar) → harus diketik ulang
- [ ] **Jadikan utama**, lalu **Hapus** rekening utama → rekening lain otomatis jadi utama

### B-3. Privasi & Keamanan — menu baru
- [ ] Profil → **Privasi & Keamanan** → ada baris **Perangkat & Keamanan**

### B-4. Layar Perangkat & Keamanan (baru)
- [ ] Terbuka dari B-3, memuat: **Perangkat ini**, **Perangkat lain**, **Aktivitas keamanan**
- [ ] Nama perangkat masuk akal (mis. "Xiaomi Redmi Note 12"), bukan kosong
- [ ] **Ganti nama** perangkat → 2–60 karakter; nama 1 karakter ditolak
- [ ] **Keluarkan** perangkat lain → konfirmasi → perangkat hilang dari daftar
- [ ] **Keluarkan semua perangkat lain** → tetap login di perangkat ini
- [ ] **Tandai sudah dibaca** → badge jumlah aktivitas baru hilang
- [ ] Putus internet → layar menampilkan pesan error yang ramah, tombol **Muat ulang** berfungsi

### B-5. Login dari perangkat "baru"
- [ ] Logout, lalu login lagi (atau login dari emulator kedua) → muncul aktivitas
      "Login dari perangkat baru" di B-4

### B-6. Notifikasi → navigasi (perlu APK hasil rebuild)
- [ ] Notifikasi keamanan ("Login dari perangkat baru") di tab Notifikasi → tap →
      **membuka layar Perangkat & Keamanan** (dulu hanya snackbar "tidak ada halaman tujuan")
- [ ] Notifikasi hasil peninjauan rekening → tap → **membuka tab Profil**
- [ ] Notifikasi lain (booking, chat, vaksin) tetap membuka halaman yang benar (regresi)

---

## C. Resep cepat menyiapkan data untuk A-3

Tujuan: booking **cancelled** + **paid** milik owner yang punya rekening refund.
Cara paling bersih (tanpa mengubah database langsung):

1. Di Android (B-2): login owner → simpan satu rekening refund.
2. Di web, login **clinic_admin** klinik 1 → **Booking** → **Buat janji temu** untuk owner
   tersebut, pilih layanan berbayar.
3. Buka booking itu → catat pembayaran penuh (menu Pembayaran / invoice → tandai lunas).
4. Buka detail booking → **Batalkan** dengan alasan.
5. Halaman booking akan memuat kotak refund → lanjutkan A-3.

Kalau hanya ingin menguji tampilan tanpa data nyata, cukup buka booking **#699**
(clinic 2577, paid 315.000) lalu batalkan — tetapi pemiliknya belum punya rekening,
jadi yang tampil adalah keadaan "tanpa rekening".

---

## D. Bukti audit log (setelah A-3)

```bash
php artisan tinker --execute="dump(DB::table('audit_logs')->where('action','refund_account.reveal')->latest('id')->limit(3)->get(['user_id','model_id','description','created_at'])->toArray());"
```

- [ ] Ada baris baru setiap kali tombol **Lihat nomor lengkap** ditekan
- [ ] Deskripsi memuat nomor booking, nama bank, dan **4 digit terakhir** saja

Cek notifikasi hasil peninjauan (setelah A-1 mengubah status):
```bash
php artisan tinker --execute="dump(DB::table('notifications')->where('type','refund_account')->latest('id')->limit(2)->get(['user_id','title','body'])->toArray());"
```

---

## E. Regression singkat (halaman yang tidak diubah tapi memakai layout sama)

- [ ] `/admin` dashboard tampil normal (angka, grafik, menu)
- [ ] `/admin/bookings` daftar + filter + ekspor PDF tetap jalan
- [ ] `/admin/payments` daftar pembayaran tampil
- [ ] Login admin (email + OTP 2FA) masih berjalan
- [ ] Aplikasi: login, Beranda, Booking, Rekam Medis, Petshop tetap normal

---

## Kalau ada yang gagal, laporkan 4 hal ini

1. Halaman/layar + URL atau nama menu
2. Role akun yang dipakai (super_admin / clinic_admin / owner)
3. Yang diharapkan vs yang terjadi (lampirkan screenshot)
4. Pesan di Console browser atau log Android (`adb logcat | grep petheal`)
