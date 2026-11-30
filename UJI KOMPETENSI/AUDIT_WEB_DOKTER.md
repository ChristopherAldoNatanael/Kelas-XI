# Audit Web Portal Dokter — PetHeal

Diperbarui: 30 November 2026 (putaran perbaikan selesai)
Cakupan: seluruh halaman `/doctor/*` — login, aktivasi, dasbor, booking, antrian, rekam medis, jadwal, chat, permintaan layanan, profil, notifikasi.
Sudut pandang: **dokter hewan di satu klinik**, bekerja dari laptop/tablet antara jam praktik.

---

## 1. Cara audit

1. Membaca 11 controller portal dokter dan 13 view (± 5.700 baris).
2. Membuat akun dokter sementara + booking hari ini di DB pengembangan, lalu **menjelajah semua halaman dengan sesi login nyata** (`curl` + cookie).
3. Mencoba alur berisiko: menutup kunjungan tanpa rekam medis, login akun nonaktif, cuti + booking bentrok, pengajuan void, check-in pasien.
4. Membandingkan perilaku portal dokter dengan standar panel admin/pemilik klinik (`AUDIT_WEB_PEMILIK_KLINIK.md`).
5. Akun & data uji dihapus kembali setelah audit; semua perubahan diverifikasi lewat test otomatis.

Waktu render halaman dokter 2,1–2,4 dtk di server lokal satu-worker — setara halaman admin, bukan anomali.

| URL | Isi |
|---|---|
| `/doctor/login` | Login dokter |
| `/doctor/activate` | Panduan aktivasi tautan email |
| `/doctor` | Dasbor praktik hari ini |
| `/doctor/bookings` | Daftar booking + filter tanggal/status/cari |
| `/doctor/bookings/{id}` | Detail booking + pembayaran + aksi |
| `/doctor/queue` | Antrian praktik (panggil, mulai, lewati, batalkan lewati, check-in) |
| `/doctor/medical-records` | Daftar rekam medis |
| `/doctor/medical-records/create/{booking}` | Form rekam medis (SOAP, vital, resep, lampiran) |
| `/doctor/medical-records/{id}` | Detail rekam medis + resume + ajukan void |
| `/doctor/schedule` | Cuti & jam khusus + jadwal mingguan (baca saja) |
| `/doctor/chats` | Kotak masuk pemilik |
| `/doctor/service-requests` | Evaluasi permintaan layanan |
| `/doctor/profile` | Profil + ganti kata sandi (OTP email) |
| `/doctor/notifications` | Riwayat notifikasi dokter |

---

## 2. Ringkasan

| Tingkat | Temuan | Diperbaiki |
|---|---|---|
| Kritis (data klinis / keamanan) | 2 | 2 |
| Tinggi (alur berhenti / membingungkan) | 4 | 3 (reschedule ditunda, butuh keputusan) |
| Sedang (UX & konsistensi) | 7 | 7 |
| Rendah (kerapian teknis) | 4 | 4 |

Seluruh temuan lain sudah dikerjakan; satu item (reschedule oleh dokter) sengaja ditunda karena butuh keputusan kebijakan — lihat §6. Tidak ada perubahan pada aplikasi Android; semua pekerjaan berada di server + tampilan web.

---

## 3. Temuan kritis — DIPERBAIKI

### D-1. Booking bisa ditutup tanpa rekam medis
**Dulu:** `POST /doctor/bookings/{id}/complete` langsung mengubah status menjadi `completed` tanpa rekam medis, tanpa konfirmasi.
**Sekarang:** ditolak bila belum ada rekam medis **atau** tagihan belum lunas, kecuali dokter mencentang konfirmasi di halaman detail. Audit log mencatat `(tanpa rekam medis, disetujui dokter)` / `(belum lunas, disetujui dokter)`.
File: `DoctorBookingController::complete()`, `resources/views/doctor/bookings/show.blade.php`.

### D-2. Akun dokter nonaktif tetap bisa login & sesi lama tetap hidup
**Sekarang:** login menolak `disabled_at`, middleware `doctor.auth` memutus sesi berjalan, dan `last_login_at` dicatat.
File: `DoctorAuthController`, `app/Http/Middleware/DoctorAuth.php`.

---

## 4. Temuan tinggi — DIPERBAIKI

### D-3. Notifikasi dokter
Lonceng notifikasi kini tampil untuk dokter (komponen sama dengan staf, URL feed berbeda). Pemicu: booking baru yang ditugaskan, pesan baru dari pemilik, permintaan layanan yang ditugaskan.
- `AdminNotificationService::notifyDoctor/bookingAssignedToDoctor/chatMessageForDoctor/serviceRequestForDoctor`
- `Doctor\DoctorNotificationController` + route `/doctor/notifications/*`
- Feed memakai `Notification` yang sudah ada (tanpa tabel baru).

### D-4 — ditunda (lihat §6)
Reschedule oleh dokter tidak ditambahkan pada putaran ini karena memerlukan keputusan kebijakan. Alasan dan rencana implementasinya ada di §6.

### D-5. Check-in pasien dari portal dokter
Tombol **Daftarkan ke antrian** muncul pada daftar "Belum Check-in" (hanya untuk booking berstatus `confirmed` pada tanggal yang dipilih). Tanggal wajib sama dengan tanggal booking.

### D-6. Pengajuan pembatalan rekam medis
Dokter dapat mengajukan void dengan alasan ≥ 10 karakter. Rekam medis tidak berubah sampai admin menyetujui. Admin melihat banner + tombol **Setujui pembatalan** di detail rekam medis; penyetujuan memakai jalur void yang sudah ada (menghormati legal hold) dan membersihkan permintaan.
- Migrasi: `2026_11_30_000006_add_void_requests_to_medical_records.php`
- `MedicalRecord::hasVoidRequest()`, `DoctorMedicalRecordController::requestVoid()`, `Admin\MedicalRecordController::destroy()`.

---

## 5. Temuan sedang & rendah — DIPERBAIKI

| # | Temuan | Perbaikan |
|---|---|---|
| D-7 | Tombol dasbor "Semua Booking=Semua Booking"; judul tab menempel | teks & judul dibersihkan |
| D-8 | Detail booking tanpa status pembayaran | panel Pembayaran (status, total, dibayar, sisa) |
| D-9 | Judul chat selalu "PetHeal" | `clinicName` dikirim controller |
| D-10 | Judul/tombol tidak konsisten | disamakan dengan pola admin |
| D-11 | Command palette admin ikut dirender di portal dokter | dibungkus `@unless($isDoctorPortal)` |
| D-12 | Tidak bisa menghapus foto profil | checkbox "Hapus foto dan kembali ke inisial" |
| D-13 | Tidak bisa memulai chat dari booking | tombol **Pesan pemilik** membuat/membuka percakapan |
| D-14 | Riwayat permintaan layanan tanpa tautan booking hasil konversi | tautan "Lihat booking hasil persetujuan" |
| D-15 | "Lewati" pasien tidak bisa dibatalkan | tombol undo → kembali ke daftar tunggu |
| D-16 | Inline `<script>` di jadwal & profil | dipindah ke `resources/js/admin/doctor-schedule.js`, `doctor-profile.js` (Vite) |
| D-17 | Kelas Tailwind dinamis pada banner flash | peta kelas eksplisit di `doctor/queue/index.blade.php` |

Catatan performa: halaman jadwal dulu menjalankan satu query booking **per tanggal cuti** (hingga 30×). Sekarang satu query untuk semua tanggal, lalu difilter di memori (`DoctorScheduleController::conflictCounts()`).

---

## 6. Yang sengaja belum diubah

| Item | Alasan |
|---|---|
| Reschedule oleh dokter | Perlu keputusan apakah dokter boleh memindahkan jadwal tanpa persetujuan admin. Bila disetujui: pakai `DoctorScheduleService` + form slot scoped dokter. |
| Dokter membatalkan (void) rekam medis langsung | Kewenangan admin; alur pengajuan sudah tersedia dan aman. |
| Dokter mengubah jadwal mingguan/spesialisasi/email | Identitas praktik dikelola admin; UI sudah menjelaskan hal ini. |
| Chat dimulai otomatis tanpa aksi dokter | Tetap eksplisit lewat tombol "Pesan pemilik" agar tidak mengirim pesan tanpa niat. |
| Statistik/ekspor bulanan khusus dokter | Belum diminta; bisa memakai laporan bulanan admin yang sudah ada. |

---

## 7. Yang sudah baik — jangan diubah tanpa alasan

- **Isolasi data ketat**: semua query memakai `doctor_id` + `clinic_id` sesi; percobaan lintas dokter/klinik berakhir 404.
- **Aktivasi akun** lewat tautan bertoken 60 menit sekali pakai.
- **Ganti kata sandi** memakai OTP 6 digit ke email (tanpa meminta sandi lama).
- **Rekam medis**: satu booking satu rekam medis, revisi tersimpan, SOAP + vital + resep tervalidasi stok klinik, lampiran dibatasi tipe/ukuran, resume PDF dengan hash & tautan verifikasi.
- **Antrian**: transisi dijaga `QueueService`; menyimpan rekam medis menuntaskan antrian; kegagalan antrian tidak membatalkan rekam medis.
- **Jadwal**: cuti tidak membatalkan booking, tetapi menampilkan jumlah booking bentrok.
- **Chat**: long-poll 0,9 dtk, penanda dibaca, unread count teragregasi.
- **Permintaan layanan**: dokter hanya melihat yang ditugaskan dan tidak menetapkan harga.

---

## 8. Uji otomatis

`tests/Feature/DoctorPortalFlowTest.php` — **11 test / 50 assertion, semua lulus**:

1. `complete` ditolak tanpa rekam medis & tanpa konfirmasi.
2. `complete` tetap ditolak bila rekam medis ada tetapi tagihan belum lunas.
3. `complete` berhasil dengan kedua konfirmasi + tercatat di audit.
4. Dokter nonaktif tidak bisa login dan sesi lama berakhir.
5. Halaman jadwal merender + menghitung bentrok.
6. Tombol dasbor bersih (tanpa "Semua Booking=").
7. Booking baru membuat notifikasi dokter; feed mengembalikan tautan booking.
8. Check-in pasien → nomor antrian; lewati → `no_show`; undo → `waiting`.
9. Pengajuan void oleh dokter; pengajuan kedua ditolak; admin menyetujui → rekam medis void & permintaan bersih.
10. Chat dari booking membuat percakapan; balasan pemilik menambah notifikasi dokter.
11. Semua halaman dokter (booking, rekam medis, antrian, profil, notifikasi) merender 200 dengan aksi baru.

Putaran regresi: `--filter="Doctor"` → **103 passed (1.097 assertions)**; `AdminFilterConsistencyTest` + `OwnerExperienceUpgradeTest` → **29 passed**.

---

## 9. Skrip verifikasi 5 menit

1. Undang dokter baru dari `/admin/doctors` → buka email → `/doctor/activate/{token}` → buat sandi → layar sambutan.
2. Nonaktifkan dokter dari admin → login dokter ditolak; sesi yang masih terbuka terlempar ke halaman login.
3. Aktifkan kembali, login, buka `/doctor`:
   - tombol kanan atas "Semua Booking" (tanpa `=`),
   - lonceng notifikasi tampil dan menampilkan booking baru.
4. Buat booking hari ini → `/doctor/bookings/{id}`:
   - panel Pembayaran muncul,
   - **Pesan pemilik** membuka percakapan,
   - **Tandai Selesai** tanpa rekam medis ditolak; centang dua konfirmasi → selesai + audit.
5. `/doctor/queue` → pasien "Belum Check-in" punya tombol **Daftarkan ke antrian**; setelah dilewati, tombol undo mengembalikan ke daftar tunggu.
6. `/doctor/medical-records/{id}` → **Ajukan pembatalan rekam medis** → login admin membuka rekam medis yang sama → **Setujui pembatalan**.
7. `/doctor/profile` → centang **Hapus foto** lalu simpan → avatar kembali ke inisial.
