# SRS — Spesifikasi Kebutuhan Perangkat Lunak PetHeal

> Dokumen ini menuliskan **apa** yang harus dilakukan sistem, bukan **bagaimana**
> kode ditulis. Rujukan teknis ada di `docs/ARSITEKTUR_DAN_DIAGRAM.md`;
> bukti otomatis ada di `docs/ta/MATRIKS_PENGUJIAN.md`.
>
> Versi: 1.0 · Basis kode: `PetHeal_Backend` (Laravel 12) + `PetHeal_Android` (Kotlin/Compose).

---

## 1. Tujuan dan ruang lingkup

PetHeal menghubungkan **pemilik hewan** dan **klinik hewan** dalam satu alur data:
dari mencari klinik, memesan jadwal, membayar, sampai rekam medis yang dapat
diaudit. Satu aplikasi Android melayani banyak klinik (multi-tenant); klinik
mengelola operasionalnya lewat panel web.

**Di dalam ruang lingkup**

1. Pendaftaran & masuk akun (pemilik, staf klinik, dokter, super admin).
2. Pencarian klinik, dokter, layanan, dan produk.
3. Booking (pilih dokter/jadwal/layanan), antrean harian, check-in.
4. Pembayaran (Midtrans, bayar di klinik, pelunasan, refund).
5. Rekam medis hewan: SOAP, tanda vital, diagnosis, resep, laboratorium,
   rawat inap, persetujuan (consent), ekspor PDF, amendemen, audit.
6. Apotek: stok obat, batch/kedaluwarsa, dispensing, administrasi obat.
7. Toko hewan (pet shop) dalam klinik: katalog, pesanan, ambil di klinik.
8. Komunikasi: chat pemilik–klinik, notifikasi push (FCM), pengingat.
9. Pengelolaan klinik: profil, jam buka, dokter & jadwal, staf, laporan, ekspor.
10. Kepatuhan: persetujuan privasi, permintaan hapus data, laporan penyakit wajib.

**Di luar ruang lingkup (disengaja)**

- Telemedicine/video call, resep elektronik lintas-apotek nasional, akuntansi
  penuh, payroll, integrasi asuransi hewan.

---

## 2. Glosarium

| Istilah | Arti |
|---|---|
| **Tenant / klinik** | Satu unit usaha klinik; semua data operasional terikat `clinic_id` |
| **Pemilik** | Pengguna `role=user`; akun global, memilih klinik per transaksi |
| **Staf klinik** | `clinic_admin` / `admin`; terikat satu klinik |
| **Dokter** | `role=doctor`; punya portal sendiri, terikat satu klinik |
| **Super admin** | `role=super_admin`; lintas klinik, tanpa data pasien operasional |
| **Caregiver** | Anggota keluarga yang diberi akses terbatas ke hewan milik orang lain |
| **Encounter** | Satu pertemuan klinis; rekam medis terhubung ke booking/encounter |
| **SOAP** | Subjective, Objective, Assessment, Plan — format catatan klinis |

---

## 3. Aktor dan hak akses

| Aktor | Masuk lewat | Boleh |
|---|---|---|
| Pemilik hewan | Aplikasi Android | Daftar, kelola hewan, booking, bayar, lihat rekam medis, chat, beli produk |
| Caregiver | Aplikasi Android (undangan) | Lihat hewan & rekam medis sesuai izin yang diberikan pemilik |
| Staf klinik | Panel web `/admin` | Kelola booking, antrean, pasien, rekam medis, stok, pesanan, laporan |
| Dokter | Portal `/doctor` | Lihat antrean, isi rekam medis, resep, lab, jadwal praktik |
| Super admin | Panel web `/admin` | Kelola daftar klinik, permintaan gabung, audit lintas klinik, monitoring |
| Sistem | Cron/queue | Pengingat, kedaluwarsa pesanan, rekonsiliasi pembayaran, backup |

Aturan akses inti (fail-closed):

- Staf tanpa klinik aktif **ditolak**, bukan diberi tampilan semua data.
- Super admin tidak bisa menyetujui akses staf klinik sendirian (butuh pemilik klinik).
- Pemilik hanya melihat data miliknya; caregiver hanya sesuai izin.

---

## 4. Kebutuhan fungsional

Prioritas: **M** = wajib (must), **S** = sebaiknya (should), **C** = bisa (could).

### 4.1 Autentikasi & akun

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-01 | Pemilik mendaftar dengan email; akun baru dibuat **setelah** kode OTP diverifikasi | M |
| FR-02 | Masuk dengan email + kata sandi; kata sandi wajib kuat (≥8, huruf besar/kecil, angka, bukan kata umum) | M |
| FR-03 | Lupa sandi lewat kode OTP; sesi lama otomatis dicabut setelah sandi berubah | M |
| FR-04 | Staf klinik & super admin wajib 2FA (TOTP) saat masuk panel | M |
| FR-05 | Captcha/Turnstile pada pendaftaran; muncul setelah 3 kali gagal masuk | M |
| FR-06 | Akun ditahan sementara setelah 10 kegagalan masuk dalam 15 menit | M |
| FR-07 | Pemilik dapat meminta penghapusan akun (diproses sesuai kebijakan retensi) | S |
| FR-08 | Login Google (Firebase) tersedia untuk pemilik | S |
| FR-10 | Pemilik memilih bank tujuan pengembalian dana dari daftar resmi penyedia (133 bank & dompet digital); sistem menolak input non-angka dan nomor di luar 6–20 digit | M |
| FR-11 | Sistem menanyakan nama pemilik rekening ke penyedia Bank Account Inquiry dan menampilkannya read-only; rekening hanya dapat disimpan setelah berstatus terverifikasi | S |
| FR-09 | Pemilik dapat melihat perangkat yang masuk ke akunnya, mengganti nama perangkat, dan mengeluarkan perangkat lain (satu per satu atau sekaligus) tanpa keluar dari perangkat yang sedang dipakai | M |

### 4.2 Penemuan klinik

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-10 | Daftar klinik publik dengan pencarian nama/kota dan info buka/tutup | M |
| FR-11 | Detail klinik: alamat, peta, dokter, layanan, ulasan, jam buka | M |
| FR-12 | Antrean publik per klinik (nomor yang sedang dilayani) | S |
| FR-13 | Aplikasi menampilkan branding klinik aktif (nama, logo, warna) | M |
| FR-14 | Katalog toko hewan per klinik dengan filter kategori & jarak | S |

### 4.3 Booking & antrean

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-20 | Pemilik memilih hewan, klinik, dokter, tanggal, slot waktu, layanan | M |
| FR-21 | Slot yang sudah lewat atau sudah terisi tidak dapat dipilih | M |
| FR-22 | Booking lintas klinik ditolak server (bukan hanya disembunyikan di UI) | M |
| FR-23 | Staf dapat mengonfirmasi, menjadwalkan ulang, membatalkan, menandai selesai | M |
| FR-24 | Check-in menghasilkan nomor antrean harian; layar antrean menampilkan status | M |
| FR-25 | Pengingat H-1 dan pengingat kontrol dikirim lewat notifikasi/email | S |
| FR-26 | Pemesanan darurat/walk-in dapat dibuat staf untuk pasien tanpa akun | S |

### 4.4 Pembayaran

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-30 | Pembayaran online (Midtrans Snap) dengan status tersinkron lewat webhook | M |
| FR-31 | Bayar di klinik (tunai/EDC) dengan pencatatan pelunasan | M |
| FR-32 | Uang muka (DP) dan sisa tagihan dihitung otomatis | M |
| FR-33 | Refund dengan bukti transfer dan status yang dapat dilacak | M |
| FR-34 | Riwayat status pembayaran tersimpan (tidak menimpa status lama) | M |
| FR-35 | Struk/invoice dapat diunduh (PDF/CSV) per klinik | S |

### 4.5 Rekam medis

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-40 | Dokter mengisi SOAP + tanda vital; tersimpan dengan versi | M |
| FR-41 | Setiap perubahan menghasilkan revisi/versi baru, bukan menimpa | M |
| FR-42 | Amendemen setelah final harus beralasan dan tercatat | M |
| FR-43 | Resep terhubung ke obat & stok; dispensing mengurangi stok | M |
| FR-44 | Permintaan laboratorium, hasil, dan rentang rujukan | S |
| FR-45 | Rawat inap: lokasi, perpindahan, administrasi obat | S |
| FR-46 | Ekspor rekam medis (PDF bertanda tangan/token) untuk pemilik | M |
| FR-47 | Setiap pembukaan rekam medis dicatat (siapa, kapan, dari mana) | M |
| FR-48 | Persetujuan (consent) dan penilaian kesejahteraan hewan tercatat | S |
| FR-49 | Laporan penyakit wajib (zoonosis) dengan tenggat eskalasi | S |

### 4.6 Operasional klinik

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-50 | Profil klinik: alamat, koordinat peta, logo, warna, jam buka | M |
| FR-51 | Kelola dokter, jadwal mingguan, dan pengecualian tanggal (cuti) | M |
| FR-52 | Kelola layanan & harga per klinik | M |
| FR-53 | Kelola obat: batch, kedaluwarsa, stok minimum, peringatan | M |
| FR-54 | Kelola staf & akses (undang, aktifkan, nonaktifkan) | M |
| FR-55 | Laporan & ekspor (booking, pendapatan, rekam medis) per klinik | S |
| FR-56 | Log audit aktivitas penting dapat dicari | M |

### 4.7 Pendaftaran klinik (multi-tenant)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-60 | Klinik dapat mendaftar sendiri lewat web; status menunggu persetujuan | M |
| FR-61 | Permintaan bergabung ke klinik yang ada harus disetujui pemilik klinik | M |
| FR-62 | Super admin dapat menonaktifkan klinik; seluruh akses staf langsung ditutup | M |
| FR-63 | Satu instalasi Android melayani semua klinik tanpa build ulang | M |

### 4.8 Notifikasi & komunikasi

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-70 | Notifikasi push untuk status booking, pembayaran, hasil lab | M |
| FR-71 | Chat pemilik–klinik dengan indikator belum dibaca | S |
| FR-72 | Email transaksional (OTP, persetujuan, struk) lewat penyedia email | M |

### 4.9 Privasi & kepatuhan

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-80 | Kebijakan privasi & persetujuan tercatat dengan versi | M |
| FR-81 | Permintaan akses/koreksi/hapus data dapat diajukan dan dilacak | M |
| FR-82 | Retensi data: audit 365 hari, kode OTP 1 hari, rekam medis sesuai kebijakan | M |
| FR-83 | Backup harian terenkripsi + checksum | M |
| FR-84 | Sistem mendeteksi dan mencatat aktivitas mencurigakan (login perangkat baru, banyak IP dalam sehari, percobaan masuk gagal berulang) serta menampilkannya ke pemilik | M |
| FR-85 | Setiap pengeluaran perangkat/sesi dicatat di riwayat keamanan dan audit | M |

---

## 5. Kebutuhan non-fungsional

| ID | Aspek | Target terukur | Cara membuktikan |
|---|---|---|---|
| NFR-01 | Performa | Landing & panel hangat < 150 ms; p95 API < 500 ms pada data demo | `docs/performance/`, uji beban k6 |
| NFR-02 | Ketersediaan | Health check 5 menit; alert bila 3× gagal | `docs/production/MONITORING_ALERTS.md` |
| NFR-03 | Keamanan akses | 2FA staf, lockout, captcha, token 7 hari, sesi dapat dicabut | `docs/SECURITY_GAPS.md`, `petheal:security-check` |
| NFR-04 | Isolasi data | Semua query operasional ter-scope klinik; tanpa klinik → 403 | `Phase1TenantIsolationTest` (25 kasus) |
| NFR-05 | Auditabilitas | Perubahan rekam medis punya versi + audit chain | `MedicalRecordGovernanceTest`, `VerifyAuditChain` |
| NFR-06 | Privasi | PII disaring dari log/Sentry; backup terenkripsi | `SentrySanitizer`, `EncryptedBackup` |
| NFR-07 | Keandalan data | Migrasi berurutan, relasi FK, transaksi DB untuk operasi multi-tabel | 128 migrasi, `DataIntegrityGuardsTest` |
| NFR-08 | Usabilitas | Target sentuh ≥44dp, kontras wajar, string tidak hardcode | `docs/UI_CONVENTIONS.md`, uji SUS |
| NFR-09 | Portabilitas | Android 7.0+ (minSdk 24), browser modern untuk panel | `build.gradle.kts` |
| NFR-10 | Pemeliharaan | Pint + Larastan level 5 + 780 test + CI | `docs/CI_CD.md` |
| NFR-11 | Lokalisasi | UI berbahasa Indonesia; label di resource, bukan literal | `strings.xml`, `lang/` |
| NFR-12 | Keterlacakan | Setiap kebutuhan punya test atau prosedur uji | `docs/ta/MATRIKS_PENGUJIAN.md` |

---

## 6. Batasan dan asumsi

1. **Perangkat**: server Linux + PHP 8.3 + MySQL 8; Android 7.0+.
2. **Layanan pihak ketiga**: Midtrans (sandbox saat demo), Firebase (FCM/auth),
   Brevo (email), Sentry (opsional), Cloudflare Turnstile (opsional).
3. **Jaringan**: aplikasi harus tetap menampilkan data terakhir saat offline
   (bukan operasi tulis offline).
4. **Regulasi**: mengikuti praktik rekam medis hewan (versi, consent, audit),
   belum mengklaim sertifikasi tertentu.
5. **Skala demo**: 5 klinik, 21 dokter, 61 booking — bukan uji skala nasional.

---

## 7. Pemetaan kebutuhan → modul kode

| Kelompok FR | Modul backend | Layar Android |
|---|---|---|
| FR-01…08 | `Api/AuthController`, `Admin/AdminAuthController`, `Doctor/DoctorAuthController` | `auth/*`, `Splash`, `Onboarding` |
| FR-10…14 | `Api/PublicClinicController`, `Api/PetShopController` | `home/`, `clinic/`, `petshop/` |
| FR-20…26 | `Api/BookingController`, `Services/QueueService` | `booking/`, `home/` |
| FR-30…35 | `Api/PaymentController`, `Api/MidtransWebhookController`, `Api/PaymentMethodController` | `booking/InvoiceCenter` |
| FR-40…49 | `Api/MedicalRecordController`, `Services/*Clinical*`, `Api/LabOrder*` | `medicalrecord/`, `pet/` |
| FR-50…56 | `Admin/ClinicController`, `Admin/StaffController`, `Admin/Medicine*` | — (web) |
| FR-60…63 | `Admin/ClinicSelfRegistration`, `Admin/JoinRequest*` | `clinic/` (pemilih klinik) |
| FR-70…72 | `Api/NotificationController`, `ChatController`, `Services/FCM*` | `notification/`, `chat/` |
| FR-80…83 | `Api/PrivacyRequestController`, `Console/Commands/*Backup*` | `settings/` |
