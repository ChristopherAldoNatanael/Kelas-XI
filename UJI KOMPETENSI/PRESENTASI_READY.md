# PRESENTASI READY — PetHeal (besok)

Dokumen ini adalah contekan terakhir sebelum presentasi: URL, akun, alur demo,
dan daftar hal yang **jangan** didemokan.

Diperbarui: 30 November 2026, setelah audit, perbaikan keamanan, dan optimasi.

---

## 1. Status saat ini (sudah dicek)

| Komponen | Status |
|---|---|
| Web lokal `http://127.0.0.1:8000` | 200 |
| Ngrok `https://envious-reselect-darn.ngrok-free.dev` | 200 (landing, `/api/health`, `/admin/login`) |
| Database | 5 klinik, 21 dokter, 42 layanan, 61 booking |
| Klinik demo utama | **Klinik PetHeal Pusat** (5 dokter aktif, 10 layanan, 43 booking) |
| Pembayaran | Mode **demo pusat** (Midtrans sandbox) — banner hijau di `/admin/payments` |
| APK | `PetHeal_Android/app/build/outputs/apk/debug/app-debug.apk` (31 MB, build 30-11 11:02) |
| Test backend | **749+ passed, 0 failed** |
| Test Android | **112 passed, 0 failed** |
| Performa warm | landing ±30 ms, admin ±60–90 ms |

---

## 2. URL yang dipakai

| Halaman | URL |
|---|---|
| Landing publik | `http://127.0.0.1:8000/` |
| Direktori klinik | `http://127.0.0.1:8000/klinik` |
| Antrian publik | `http://127.0.0.1:8000/klinik/petheal-pusat/antrian` |
| Login admin | `http://127.0.0.1:8000/admin/login` |
| Login dokter | `http://127.0.0.1:8000/doctor/login` |
| Ngrok (HP) | `https://envious-reselect-darn.ngrok-free.dev` |

Cek URL ngrok terbaru: buka `http://127.0.0.1:4040` di browser.

---

## 3. Akun demo (password sudah diset ulang)

| Peran | Email | Password | Catatan |
|---|---|---|---|
| Super admin | `admin@petheal.com` | `PetHeal#2026!Secure` | lintas klinik, audit log |
| Admin klinik | `petheal.klinik@gmail.com` | `PetHeal#2026!Demo` | **Klinik PetHeal Pusat** |
| Dokter | `limzyy9@gmail.com` | `PetHeal#2026!Demo` | drh. Christopher, klinik 1 |
| Pemilik hewan | `christaldonatanael@gmail.com` | `PetHeal#2026!Demo` | 4 hewan, 41 booking |

*Booking demo sudah disiapkan: hari ini **#1253 14:20** dan **#1254 14:50**, besok **#1251 10:50** dan **#1252 11:20** (dokter drh. Christopher, pasien Budii, status `pending`). Halaman admin & dokter tidak kosong walau booking live gagal.*

> Password ini hanya untuk presentasi. Setelah presentasi, ganti kembali.

---

## 4. Skrip demo 8 menit

**0:00 — Landing & direktori (web)**
Buka `/` → tunjukkan alur 5 langkah, kartu contoh booking, statistik nyata.
Klik “Direktori klinik” → `/klinik` → buka Klinik PetHeal Pusat.

**1:00 — Pemilik hewan (Android, HP)**
1. Login `christaldonatanael@gmail.com`.
2. Tab **Booking → Booking baru** → pilih hewan → pilih **Klinik PetHeal Pusat**.
3. Pilih dokter (drh. Christopher) → layanan → slot hari ini.
4. Pilih **Bayar di klinik** atau DP; selesaikan booking.
5. Tunjukkan detail booking + kode/antrian.

**3:00 — Admin klinik (web)**
1. Login `petheal.klinik@gmail.com`.
2. `/admin/bookings` → booking baru muncul → **Konfirmasi**.
3. `/admin/queue` → tunjukkan papan antrian.

**4:30 — Check-in (Android)**
Buka detail booking → **Check-in** → nomor antrian muncul.
Kembali ke web `/admin/queue` → panggil antrian.

**5:30 — Dokter (web)**
1. Login `limzyy9@gmail.com` → `/doctor`.
2. Buka booking → isi rekam medis SOAP + resep → simpan.
3. Tunjukkan versi rekam medis + audit trail.

**7:00 — Pemilik melihat hasil (Android)**
Tab **Rekam Medis** → buka rekam medis baru → diagnosis, resep, biaya.
Tunjukkan pembayaran/status.

**8:00 — Super admin (opsional, 30 detik)**
Login `admin@petheal.com` → dashboard lintas klinik → audit log.

---

## 5. Checklist 30 menit sebelum tampil

1. **Server hidup**: `cd PetHeal_Backend && php artisan serve --host=127.0.0.1 --port=8000`
2. **Cache performa**: jalankan `optimize.bat` (config/route/view/event + autoload).
3. **Warm-up**: buka `/`, `/admin/login`, `/doctor/login` sekali di browser.
4. **Ngrok** (jika dipakai): pastikan `https://...ngrok-free.dev/api/health` = 200.
   - Jika URL berubah: jalankan `PetHeal_Android/setup_ngrok.bat`, lalu rebuild APK
     (`gradlew.bat assembleDebug`) dan install ulang. Setelah itu jalankan
     `optimize.bat` lagi.
5. **HP**: install APK, izinkan notifikasi, login pemilik, buka tab Booking sekali
   (memastikan tidak crash sebelum naik panggung).
6. **Login 4 akun** sekali (admin, dokter, super admin, owner) agar sesi & cache hangat.
7. **Midtrans**: klik bayar sekali di sandbox; kalau popup gagal, gunakan
   **“Bayar di klinik”** (alur tetap jalan, tidak perlu online).
8. **Queue worker (opsional)**: `start-queue.bat` bila ingin notifikasi keluar cepat.

---

## 6. Jangan didemokan / siapkan jawaban

| Hal | Kenapa | Jawaban singkat |
|---|---|---|
| Emulator Android | Saat ini rusak (`package service not found`) | “Demo pakai HP fisik, APK sudah terpasang.” |
| Portal pemilik di web | Belum dibuat; pemilik memakai Android | “Web untuk staf; pemilik memakai aplikasi.” |
| Reschedule oleh dokter | Sengaja ditunda (butuh kebijakan) | “Admin yang memindahkan jadwal.” |
| Laboratorium / rawat inap | Ada, tetapi datanya kosong | Jangan dibuka; jelaskan sebagai modul lanjutan. |
| CSP / Keystore | Masih hardening lanjutan | Fokus ke audit & test yang sudah lulus. |

**Fallback bila Android bermasalah:** tunjukkan alur yang sama lewat web admin +
rekaman layar/screenshot yang sudah disiapkan. Jangan menghabiskan waktu
menunggu HP.

---

## 7. Angka yang bisa dikutip saat ditanya

- **749 test backend lulus, 4.589 assertion**; **112 unit test Android lulus**.
- **426 route web + 131 route API**, 96 tabel, 126 migration.
- Otorisasi tenant: IDOR/cross-clinic diuji (`Phase6SecurityMatrixTest`).
- Performa: landing 467 ms → **±30 ms**, dashboard 2.149 ms → **±60 ms**.
- Keamanan: password default dihapus, bukti refund lewat signed URL, akun
  nonaktif langsung ditolak API.

Detail lengkap: `APPLICATION_AUDIT_REPORT.md`
Before/after: `BEFORE_AFTER_PERBAIKAN_AUDIT.md`
Performa: `PetHeal_Backend/docs/performance/PERFORMANCE.md`

---

## 8. Kalau ada masalah saat presentasi

| Gejala | Tindakan cepat |
|---|---|
| Web lambat/blank | `php artisan optimize:clear` lalu `optimize.bat`; refresh |
| 502 di ngrok | Pastikan ngrok dijalankan `ngrok http 127.0.0.1:8000 --host-header=rewrite` |
| APK tidak bisa konek | Cek `local.properties` = URL ngrok aktif; rebuild bila berubah |
| Login gagal | Gunakan akun di §3; jangan pakai password lama `admin123` |
| Aplikasi Android crash | Lanjutkan demo via web + screenshot; jangan restart berulang |

---

*Semua perubahan ada di working tree, belum di-commit. Tidak ada commit/push yang dilakukan.*
