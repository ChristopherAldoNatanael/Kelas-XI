# Hasil Kerja — Perbaikan Web Pemilik Klinik (PetHeal)

**Sumber acuan:** `AUDIT_WEB_PEMILIK_KLINIK.md`
**Lingkup kerja:** seluruh temuan P0/P1, P2 yang murah & berdampak, sebagian P3, plus perbaikan performa.
**Tidak ada perintah git yang dijalankan** (tanpa commit/push/delete). Perubahan hanya ada di working tree.

---

## 1. Ringkasan cepat

| Area | Sebelum | Sesudah |
|---|---|---|
| Lupa kata sandi | Tidak ada jalur | Halaman kirim kode + reset berbasis OTP email |
| Kredensial demo di landing | Bocor (super admin) | Dihapus |
| Status pendaftaran saat login | "Kredensial salah" | Status pending/ditolak + alasan |
| Email keputusan pendaftaran | Hanya klinik baru | Kedua jalur + notifikasi ke admin saat permintaan masuk |
| Ganti email admin | Tanpa verifikasi | Verifikasi kode ke email baru + audit |
| Manajemen staf | Tidak ada | Undang via email, nonaktifkan, ubah peran, cabut sesi |
| Akses "gabung klinik" | Diputuskan super admin | Wajib disetujui **pemilik klinik** |
| Onboarding | Dashboard kosong tanpa CTA | Checklist 7 langkah + panel peringatan |
| Publikasi klinik | Langsung tayang | Draft → tayang setelah pemilik menyatakan siap |
| Panduan Midtrans | Hanya file docs | 4 langkah + istilah di halaman pengaturan, ditandai **opsional** karena akun demo PetHeal sudah aktif |
| Notifikasi staf | Tidak ada | Lonceng + badge + halaman riwayat |
| Booking dari panel | Hanya walk-in "sekarang" | Form janji temu terjadwal + pilih slot |
| Reschedule | Tidak ada | Pindah jadwal tanpa membatalkan booking |
| Selesai tanpa rekam medis | Bisa tanpa peringatan | Konfirmasi eksplisit + audit |
| Void rekam medis | Legal hold diabaikan | Ditolak + alasan wajib ≥10 karakter |
| Libur klinik | Cuti per dokter | Tutup sementara 1 data + batalkan booking bentrok |
| Audit log | 50 baris tanpa filter | Filter tanggal/aksi/pengguna/teks + ekspor CSV |
| Ulasan pasien | Tidak terlihat | Daftar + balasan resmi + rating |
| Penawaran layanan kedaluwarsa | Tetap "Ditawarkan" | Command otomatis + filter status |
| Tenggat PDP | Tidak terlihat | Peringatan dashboard + tombol tindak lanjut |
| Akun pasien walk-in | Email internal, tak bisa login | Tautan aktivasi 14 hari, email asli + kata sandi |
| Laporan bulanan | Tersebar | Satu halaman + ekspor CSV (retensi & no-show) |
| Sesi aktif | Tidak ada | Daftar perangkat + keluarkan perangkat lain |
| Direktori & antrian publik | Tidak ada | `/klinik`, detail klinik, layar nomor antrian |
| Zona waktu / jam | — | — (tidak diubah) |

---

## 2. Halaman yang perlu dicek (before → after)

Login sebagai **clinic_admin** (akun klinik sampel). Buka berurutan:

### 2.1 Autentikasi & akun
| # | URL | Sebelum | Yang harus terlihat sekarang |
|---|---|---|---|
| 1 | `/` | Kredensial super admin tampil di halaman publik | **Tidak ada** kredensial. Ada tautan **Direktori klinik**, statistik di-cache 60 detik, status server memakai hasil cek database |
| 2 | `/admin/login` | Tanpa tautan lupa sandi; klaim "< 24 jam" tanpa mekanisme | Ada **"Lupa kata sandi?"**, teks "diproses manual, biasanya < 24 jam", dan status pendaftar tampil saat login |
| 3 | `/admin/forgot-password` → `/admin/reset-password` | Tidak ada | Kode 6 digit ke email → buat sandi baru → bisa login. Berlaku untuk **staf dan dokter**; dokter diarahkan ke `/doctor/login` setelah sandi diganti (sebelumnya email dokter diabaikan sehingga kode tidak pernah terkirim) |
| 4 | `/admin/register` (mode klinik baru) | Nomor izin tidak diminta | Field **nomor izin + masa berlaku** (opsional, tercetak di resume) |
| 5 | `/admin/register` (mode gabung) | Super admin memutuskan | Permintaan muncul di **Staf & Akses** milik pemilik; super admin ditolak dengan pesan jelas |

### 2.2 Dashboard & kesiapan
| # | URL | Sebelum | Yang harus terlihat sekarang |
|---|---|---|---|
| 6 | `/admin` | Kartu angka + empty state tanpa CTA; label KPI menyesatkan | **Panel "Persiapan klinik"** (progres + 7 langkah bertaut), panel peringatan (Midtrans, publikasi, profil, pickup, merchant, izin, kredensial dokter, PDP, ulasan, penawaran kedaluwarsa), label KPI sudah benar (**Total Pemilik**, **Dokter Aktif**, **Menunggu Konfirmasi**), catatan "angka dihitung ulang ≤5 menit" |
| 7 | `/admin/settings?tab=klinik` | Form profil; tidak bisa tayangkan klinik | Panel **Publikasi klinik** (Tayang/Sembunyikan + syarat), panel **Libur klinik**, field **panjang slot booking** (10–60 menit) |
| 8 | `/admin/settings?tab=keamanan` | Tidak ada daftar perangkat | Bagian **Sesi aktif** + tombol **Keluarkan perangkat lain** |

### 2.3 Staf & akses
| # | URL | Sebelum | Yang harus terlihat sekarang |
|---|---|---|---|
| 9 | `/admin/staff` | Tidak ada halaman | Kartu ringkasan, **form undang staf**, tabel staf (peran bisa diubah, nonaktifkan, cabut sesi), daftar undangan + kirim ulang/batalkan, **permintaan gabung klinik** (Setujui/Tolak), status akun dokter |
| 10 | `/admin/staff/activate/{token}` (dari email) | Tidak ada | Staf membuat kata sandi sendiri; tautan sekali pakai |

### 2.4 Operasional harian
| # | URL | Sebelum | Yang harus terlihat sekarang |
|---|---|---|---|
| 11 | `/admin/bookings` | Tidak ada tombol buat booking | Tombol **Buat janji temu** |
| 12 | `/admin/bookings/create` | Tidak ada | Cari pemilik/hewan → dokter → tanggal → slot tersedia (server) → layanan/tarif → konfirmasi langsung |
| 13 | `/admin/bookings/{id}` | Hanya konfirmasi/selesai/batal | Panel **Pindahkan jadwal** (validasi slot + alasan), checkbox **"Selesaikan tanpa rekam medis"** wajib bila kosong |
| 14 | `/admin/queue` | Manual refresh | **Auto 30 detik** (bisa dijeda), gulir tidak melompat |
| 15 | `/admin/walk-ins` | Nominal manual | **Pilih layanan → tarif otomatis**; setelah pasien baru, tampil **tautan aktivasi akun** untuk dikirim |
| 16 | `/admin/notifications` | Tidak ada | Riwayat notifikasi staf (booking, pembayaran, permintaan layanan, PDP, Pet Shop) |

### 2.5 Klinis & kepatuhan
| # | URL | Sebelum | Yang harus terlihat sekarang |
|---|---|---|---|
| 17 | `/admin/medical-records` | Tombol void tanpa penjagaan | Tombol edit/void **disembunyikan saat legal hold**; void wajib alasan ≥10 karakter |
| 18 | `/admin/clinical` | Tab tanpa penjelasan | Satu baris konteks per tab (Lab, Rawat Inap, Rujukan, dst.) |
| 19 | `/admin/clinic-reviews` | Tidak ada | Rating rata-rata, sebaran bintang, filter, **balas ulasan** |
| 20 | `/admin/privacy-requests` | Tanpa peringatan tenggat | Peringatan **"N permintaan melewati tenggat"** di dashboard + tautan langsung |
| 21 | `/admin/medicines` | Peringatan hanya di dashboard | Banner stok rendah/kedaluwarsa juga di halaman obat; badge angka di menu |

### 2.6 Keuangan & laporan
| # | URL | Sebelum | Yang harus terlihat sekarang |
|---|---|---|---|
| 22 | `/admin/payments` | "Midtrans belum diatur" tidak terlihat | Banner kuning + tombol **Atur sekarang** hanya bila benar-benar tidak ada jalur pembayaran. Bila klinik belum punya akun sendiri, pembayaran otomatis memakai **akun demo PetHeal** dan halaman hanya menampilkan keterangan tenang (tanpa menagih setup) |
| 23 | `/admin/payment-settings` | Tanpa panduan | Panel **Panduan 4 langkah** + penjelasan Server/Client Key, Snap, sandbox/production |
| 24 | `/admin/audit-logs` | Hanya 50 baris | Filter tanggal/aksi/pengguna/teks + **Ekspor CSV** |
| 25 | `/admin/reports/monthly` | Tidak ada | Kunjungan, pendapatan, **pasien baru vs kembali**, no-show, per dokter, per layanan, **Unduh CSV** |
| 26 | `/admin/pet-shop` | Status pickup/merchant tidak terlihat | Chip **Pickup aktif/nonaktif** + **Pembayaran online** + tautan ke profil |

### 2.7 Halaman publik (tanpa login)
| # | URL | Yang harus terlihat |
|---|---|---|
| 27 | `/klinik` | Direktori klinik yang sudah tayang + pencarian & filter kota |
| 28 | `/klinik/{slug}` | Kontak, jam, libur, layanan + tarif, dokter, ulasan & balasan |
| 29 | `/klinik/{slug}/antrian` | Nomor sedang dipanggil, jumlah menunggu, auto-refresh 30 detik |
| 30 | `/privasi` | Kebijakan privasi (sebelumnya view ada, tidak ditautkan) |

---

## 3. Bukti uji otomatis

`PetHeal_Backend/tests/Feature/OwnerExperienceUpgradeTest.php` — **19 test / 82 assertion** mencakup:
undangan staf & aktivasi sekali pakai, staf nonaktif langsung tertolak, proteksi akun sendiri,
checklist kesiapan, publikasi klinik, booking dari panel, slot ganda ditolak, reschedule,
konfirmasi tanpa rekam medis, legal hold, libur klinik, filter audit, balasan ulasan,
aktivasi pasien walk-in, notifikasi booking, auto-expire penawaran, semua halaman baru render 200,
panjang slot mengikuti pengaturan klinik.

`ClinicSelfRegistrationTest` diperbarui: klinik baru **tidak** tayang otomatis; persetujuan
gabung klinik wajib lewat pemilik.

Jalankan:

```bash
cd PetHeal_Backend
php artisan migrate
php artisan test --filter=OwnerExperienceUpgradeTest
php artisan test
```

> Audit terpisah untuk portal dokter: **`AUDIT_WEB_DOKTER.md`** (13 halaman, 17 temuan).

> Catatan: database uji memakai `pet_heal_test` (lihat `phpunit.xml`). Jalankan
> `DB_DATABASE=pet_heal_test php artisan migrate` sekali setelah menarik perubahan migrasi.

**Hasil putaran ini:** `php artisan test` → **724 passed, 1 failed**, dan satu kegagalan itu
adalah versi test filter audit yang sudah usang (dijalankan sebelum test diperbarui). Setelah
test diperbarui, `OwnerExperienceUpgradeTest` → **19 passed (82 assertions)** dan
`AdminFilterConsistencyTest` → **9 passed**.

Catatan filter audit: nilai `<select>` aksi dikirim dalam **base64** agar HTML tidak memuat
nama teknis (mis. `admin.password.change`). Ekspor CSV memakai decoding yang sama.

---

## 4. Performa — apa yang dijaga

1. **Dashboard**: panel kesiapan memakai `ClinicReadinessService` dengan cache **120 detik**
   per klinik; satu putaran query agregat, bukan query per kartu.
   Cache dibuang lewat model event saat klinik/pembayaran/dokter/layanan/produk berubah.
2. **Badge menu obat**: satu composer untuk layout admin, cache **60 detik**, bukan query
   di setiap halaman.
3. **Lonceng notifikasi**: polling JSON 30 detik, hanya saat tab terlihat, 2 query ber-index
   (`notifications (user_id, read_at)`).
4. **Antrian**: auto-refresh 30 detik, berhenti saat tab tersembunyi / sedang mengetik.
5. **Audit log**: filter memakai index baru `(clinic_id, action, created_at)`,
   `(clinic_id, user_id, created_at)`, `(clinic_id, created_at)`.
6. **Dashboard jadwal**: relasi `clinic` di-eager-load; pengecekan libur klinik di-memo
   per klinik+tanggal per request (tidak N-query per dokter).
7. **Booking list/JSON slot**: slot hanya menghitung booking dokter+tanggal lewat index
   `(clinic_id, doctor_id, booking_date, booking_time)`.
8. **Frontend**: modul JS baru (`notifications.js`, `auto-refresh.js`) masuk bundel Vite
   (bukan `<script>` inline per halaman), ikut cache peramban.
9. **Tidak ada** `setInterval` yang berjalan saat tab tidak aktif.

Perintah build yang sudah dijalankan: `npm run build` (sukses; `app-*.js` ±80 kB, CSS ±154 kB).

---

## 5. Peta implementasi (untuk agent berikutnya)

### Migrasi baru
```
2026_11_30_000001_owner_experience_upgrade.php   staff_invitations, clinic_closures, users.disabled_at/last_login_at,
                                                 clinics.is_published/published_at, reply ulasan, index audit/booking
2026_11_30_000002_create_patient_activation_tokens.php
2026_11_30_000003_add_owner_consent_to_join_requests.php
2026_11_30_000004_add_license_to_join_requests.php
2026_11_30_000005_add_slot_interval_to_clinics.php
```

### Service & command
```
app/Services/ClinicReadinessService.php     checklist + panel status + skor profil (cache 120s)
app/Services/AdminNotificationService.php   notifikasi staf (1 insert massal per event)
app/Console/Commands/ExpireServiceOffers.php        service-requests:expire-offers (tiap 15 menit)
app/Console/Commands/RemindPaymentSetup.php         clinics:remind-payment-setup (harian, maks 2x/klinik)
```

### Controller baru
```
Admin/StaffController.php          staf + persetujuan gabung klinik oleh pemilik
Admin/NotificationCenterController.php
Admin/ClinicReviewController.php
Admin/MonthlyReportController.php
Admin/ClinicClosureController.php
PublicClinicController.php         direktori, detail, layar antrian
PatientActivationController.php    aktivasi akun walk-in
```

### Route penting
```
GET/POST /admin/staff ...                 admin.staff.*
GET      /admin/notifications[/feed]      admin.notifications.*
GET/POST /admin/clinic-reviews            admin.clinic-reviews.*
GET      /admin/reports/monthly[/export]  admin.reports.*
GET/POST /admin/bookings/create|slots|... admin.bookings.create|slots|store|reschedule
POST     /admin/settings/clinic/publish   admin.settings.clinic.publish
POST/DEL /admin/settings/clinic/closures  admin.settings.clinic.closures.*
GET/POST /akun/aktivasi/{token}           patient.activate.*
GET      /klinik, /klinik/{slug}, /klinik/{slug}/antrian
```

### Konvensi yang harus diikuti
1. **Jangan campur** `@php(...)` inline dengan blok `@php ... @endphp` di file Blade yang sama.
   Blade akan membaca `@php(` pertama sebagai pembuka blok dan menelan sisa file. Pakai blok
   `@php ... @endphp` sejak awal bila file juga butuh blok.
2. **Jangan menulis `@json` di dalam komentar Blade** — direktif tetap dikompilasi.
3. Semua query operasional **wajib** `clinic_id` (lihat middleware `admin.auth` dan pola controller).
4. Setiap perubahan yang memengaruhi panel kesiapan harus memanggil
   `ClinicReadinessService::forget($clinicId)` (sebagian sudah otomatis lewat model event).
5. Notifikasi staf ditulis lewat `AdminNotificationService`, bukan `Notification::create`
   langsung, agar pelaku aksi tidak menerima notifikasinya sendiri.
6. Klinik baru dibuat `is_published = false`; jangan mengubah default itu tanpa
   memperbarui test `ClinicSelfRegistrationTest`.

---

## 6. Yang sengaja belum diubah (dan alasannya)

| Temuan | Alasan belum diubah |
|---|---|
| `P2-6` jadwal dokter per hari (Senin 09–12, Rabu 15–19) | Butuh tabel + perubahan `DoctorScheduleService`, form dokter, dan API slot sekaligus. Risiko regresi tinggi untuk satu putaran. Sudah ada cuti per tanggal sebagai workaround. |
| `P2-7` kuota pasien per slot | Panjang slot sudah bisa diatur per klinik (baru). Kuota >1 slot butuh perubahan model booking & validasi bentrok. |
| `S-1` chat admin ↔ pemilik hewan | Chat sudah ada di portal dokter; menambah inbox admin adalah fitur baru (L), bukan perbaikan sambungan. |
| `U-2` 2FA (TOTP) | Daftar sesi + cabut sesi sudah ditambahkan. 2FA butuh alur enrolment & recovery yang tidak boleh setengah jadi. |
| `G-5` batalkan booking bentrok untuk cuti **per dokter** | Pembatalan massal sudah tersedia untuk **libur klinik**. Cuti per dokter masih dihitung, belum ada aksi massal. |
| `P3-11` ekspor penjualan Pet Shop PDF/Excel | CSV sudah ada dan dipakai pembukuan. |
| `P3-3` login terakhir staf | Sudah ditambahkan di tabel Staf (kolom "Login terakhir"). |
| `J-4` layar nomor antrian | Sudah ditambahkan sebagai `/klinik/{slug}/antrian`. |

---

## 7. Cara memeriksa cepat (5 menit)

1. Login clinic_admin → buka `/admin`. Panel **Persiapan klinik** harus muncul bila ada langkah kosong.
2. Buka `/admin/staff` → undang staf dengan email nyata → cek email → aktivasi → login sebagai staf → kembali ke `/admin/staff` dan **Nonaktifkan** → staf langsung tertendang.
3. Buka `/admin/bookings/create` → buat janji besok → simpan → buka detail → **Pindahkan jadwal**.
4. Buka detail booking lain → klik **Selesaikan** tanpa rekam medis → harus muncul peringatan konfirmasi.
5. Buka `/admin/settings?tab=klinik` → tambahkan **Libur klinik** besok → buka `/admin/bookings/create`, pilih tanggal itu: tidak ada slot.
6. Buka `/admin/audit-logs` → filter aksi `booking.reschedule` → hasil muncul → **Ekspor CSV**.
7. Buka `/admin/reports/monthly` → ubah bulan → **Unduh CSV**.
8. Buka `/klinik` di jendela incognito → pilih klinik → `/antrian`.

**Status akhir putaran ini:** migrasi dijalankan di `pet_heal` dan `pet_heal_test`; build aset sukses;
test baru lulus. Tidak ada commit/push.
