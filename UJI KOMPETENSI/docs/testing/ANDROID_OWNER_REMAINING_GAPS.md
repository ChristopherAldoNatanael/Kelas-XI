# Sisa Gap Android — Sudut Pandang Pemilik & Pengasuh

Status audit: 29 November 2026  
Metode: membaca route `routes/api.php`, controller API, `PetHealNavHost`, layar
Compose, dan `ApiService`. Bukan asumsi dari daftar fitur lama.

Dokumen ini **tidak** mengklaim fitur yang sudah selesai sebagai gap. Untuk
riwayat implementasi lihat `OWNER_FLOW_IMPLEMENTATION.md` dan `CAREGIVER.md`.


---

## 0. Status implementasi terbaru (29 November 2026, malam)

Enam gap pertama **sudah dikerjakan dan diuji**. Jangan mengerjakannya ulang.
Rincian fase 1 ada di `OWNER_GAPS_PHASE1.md`; fase 2 ada di
`OWNER_GAPS_PHASE2.md`; chat dokter ada di `CHAT_DOKTER.md`.

| # | Gap | Status |
|---|---|---|
| 1 | Rekening pengembalian dana di profil | ✅ Selesai |
| 2 | Dialog batal booking berbayar menjelaskan refund | ✅ Selesai |
| 3 | Pengasuh dapat membuat booking & permintaan layanan | ✅ Selesai (pemilik tetap pembayar) |
| 4 | Notifikasi pengasuh saat rencana perawatan berubah | ✅ Selesai |
| 5 | Pemilik dapat membatalkan permintaan layanan | ✅ Selesai |
| 6 | Kirim ulang undangan pengasuh | ✅ Selesai |
| 7 | Layar/notifikasi hasil lab | ✅ Selesai |
| 8 | Satu invoice untuk beberapa hewan | ⏳ Belum (dilewati atas permintaan) |
| 9 | Chat dokter real-time | ✅ Selesai |
| 10 | Sertifikat vaksin sekali klik | ✅ Selesai |
| 11 | Kunci biometrik rekam medis | ✅ Selesai |
| 12 | Bukti refund Pet Shop | ✅ Selesai |

### Aturan yang sudah final untuk gap 3

- `bookings.user_id` dan `service_requests.user_id` tetap **pemilik hewan**.
- `created_by_user_id` hanya mencatat pengasuh yang membuat transaksi.
- Pengasuh **tidak** diarahkan ke layar pembayaran setelah membuat booking;
  aplikasi membuka detail booking dan pemilik menerima notifikasi.
- Refund, rekam medis, dan tagihan tetap milik pemilik.
- Pengasuh dengan izin apa pun boleh membuat booking/permintaan untuk hewan
  yang dibagikan; pembayaran tetap tugas pemilik.

### Jangan diubah tanpa alasan

- Jangan mengganti `user_id` menjadi pengasuh. Itu akan memindahkan tagihan,
  refund, dan rekam medis ke orang yang salah.
- Jangan mengaktifkan pembayaran Midtrans untuk pengasuh pada booking milik
  pemilik tanpa keputusan produk baru.
- Jangan menyembunyikan nominal dari pemilik; yang disembunyikan hanya dari
  pengasuh.

---

## 1. Ringkasan

Flow utama pemilik sudah utuh: booking, reschedule, pembatalan, pembayaran,
refund, rekam medis, PDF, permintaan layanan, Pet Shop, notifikasi, caregiver.

Yang masih terasa sebagai pemilik/pengasuh:

| Prioritas | Gap | Dampak |
|---|---|---|
| P0 | Rekening pengembalian dana tidak bisa disimpan | Klinik tidak tahu harus transfer ke mana |
| P0 | Dialog batal booking berbayar tidak menjelaskan refund | Pemilik membatalkan tanpa tahu uangnya |
| P1 | Pengasuh tidak bisa membuat booking / permintaan layanan | Peran “membawa hewan” berhenti di check-in |
| P1 | Pengasuh tidak diberi tahu saat ada rekam medis/instruksi baru | Panduan obat/kontrol berubah diam-diam |
| P1 | Permintaan layanan tidak bisa dibatalkan pemilik | Menunggu sampai kedaluwarsa |
| P2 | Undangan pengasuh hanya email, tanpa kirim ulang / tautan | Undangan hilang harus dicabut dan buat ulang |
| P2 | Hasil lab tidak punya layar/notifikasi sendiri | Hanya terlihat sebagai lampiran rekam medis |
| P2 | Beberapa hewan belum satu invoice | Pemilik mengulang checkout |
| P2 | Chat dokter belum real-time | Memakai Permintaan Layanan |
| P2 | Sertifikat vaksin belum sekali klik | Lewat Permintaan Layanan |

---

## 2. P0 — berhenti di uang

### 2.1 Tidak ada tempat menyimpan rekening refund

**Kondisi sekarang**

- Admin dapat mencatat refund transfer dan mengunggah bukti.
- Pemilik dapat melihat nominal dan bukti transfer.
- Tetapi **tidak ada field rekening** di profil, booking, atau form pembatalan.
- Admin meminta nomor rekening lewat WhatsApp manual.

**Akibat**

Pemilik yang jarang membuka WhatsApp atau salah mengetik nomor rekening
menghambat refund. Bukti transfer baru bisa dibuat setelah admin tahu tujuan.

**Usulan minimum**

- Tambah bagian **Rekening pengembalian dana** di Profil / Privasi:
  bank, nomor rekening, nama pemilik rekening.
- Tampilkan data itu di halaman admin refund.
- Jangan tampilkan ke pengasuh.

### 2.2 Dialog batal booking berbayar tidak memperingatkan refund

**Kondisi sekarang**

Dialog hanya berbunyi “Yakin ingin membatalkan janji temu ini?” dan kolom
alasan. Tidak ada nominal yang sudah dibayar, tidak ada penjelasan bahwa refund
diproses klinik.

**Akibat**

Pemilik mengira uang hilang, atau baru menyadari setelah status berubah.

**Usulan minimum**

- Bila `paid_amount > 0`, tampilkan:
  - nominal yang sudah dibayar;
  - “Pengembalian dana diproses klinik setelah pembatalan”;
  - tujuan rekening bila sudah diisi.
- Tetap izinkan batal, jangan jadikan bloker.

---

## 3. P1 — peran pengasuh masih setengah

### 3.1 Pengasuh tidak bisa membuat booking

`BookingController::store` memakai `$request->user()->pets()->find(...)`,
sehingga hanya hewan milik akun sendiri. Pengasuh mendapat 422/404 saat mencoba
membuat booking untuk hewan yang dibagikan.

**Sekarang pengasuh hanya bisa:**

- melihat jadwal hewan;
- check-in booking yang sudah dibuat pemilik.

**Belum bisa:**

- membuat booking baru;
- memilih dokter/jadwal;
- meminta layanan.

**Keputusan produk yang perlu diambil:** siapa yang membayar dan menerima
notifikasi refund bila pengasuh membuat booking? Pilihan aman:

1. Pengasuh boleh membuat booking, tetapi pembayaran dan refund tetap ke
   pemilik. Perlu penanda `created_by` di booking.
2. Pengasuh hanya boleh mengirim “permintaan jadwal” ke pemilik, bukan booking
   langsung.

Jangan membuka akses tanpa menyelesaikan kepemilikan pembayaran.

### 3.2 Pengasuh tidak diberi tahu saat rekam medis final

`MedicalRecordLifecycleService::finalize` hanya mengirim
`sendMedicalRecordReady` ke `$record->pet->user_id` (pemilik).

Pengasuh dengan izin `schedule_and_care` melihat `care-summary`, tetapi tidak
mendapat notifikasi saat obat atau jadwal kontrol berubah. Mereka baru tahu bila
membuka profil hewan.

**Usulan:** kirim notifikasi ke pengasuh aktif dengan izin
`schedule_and_care`, tanpa isi diagnosis, hanya “Panduan perawatan diperbarui”.

### 3.3 Permintaan layanan tidak bisa dibatalkan

Endpoint yang ada:

- `POST /service-requests` — buat
- `POST /service-requests/{id}/accept` — setujui penawaran
- `POST /service-requests/{id}/reject` — tolak penawaran

Tidak ada `cancel` untuk permintaan yang masih `submitted`/`offered`.
Pemilik yang berubah pikiran harus menunggu kedaluwarsa.

**Usulan:** status `cancelled` oleh pemilik selama belum menjadi booking.

---

## 4. P2 — penting, tetapi tidak memblokir

1. **Undangan pengasuh hanya lewat email.** Tidak ada kirim ulang atau tautan
   WhatsApp. Bila undangan kedaluwarsa 14 hari, pemilik harus cabut lalu undang
   ulang.
2. **Hasil laboratorium tidak punya layar sendiri.** Tidak ada route API lab
   untuk pemilik; hasil hanya muncul sebagai lampiran rekam medis. Tidak ada
   notifikasi “hasil lab siap” terpisah.
3. **Satu invoice untuk beberapa hewan belum ada.** Booking masih satu hewan
   per transaksi.
4. **Chat dokter real-time belum ada.** Pertanyaan memakai Permintaan Layanan.
5. **Sertifikat vaksin/passport belum sekali klik.** Harus lewat permintaan
   layanan `vaccination_certificate`.
6. **Tidak ada kunci biometrik untuk rekam medis.** Siapa pun yang memegang
   ponsel terbuka dapat melihat rekam medis.
7. **Pet Shop belum punya bukti transfer refund** seperti booking. Status refund
   terlihat, tetapi tidak ada lampiran bukti.
8. **Pengasuh tidak bisa mengubah/menambah berat atau vaksinasi.** Saat ini
   hanya baca; keputusan produk belum ditetapkan.

---

## 5. Yang sengaja tidak ada di Android

- Pendaftaran walk-in dan darurat mandiri: hanya web admin/dokter.
- Mengubah rekam medis final: hanya lewat permintaan koreksi.
- Pengasuh melihat diagnosis, pembayaran, dan rekam medis penuh: dilarang.
- Pet Shop delivery: modelnya pickup di klinik.

---

## 6. Urutan yang disarankan

1. Rekening refund + peringatan pembatalan berbayar.
2. Notifikasi rekam medis baru untuk pengasuh `schedule_and_care`.
3. Keputusan produk + implementasi booking oleh pengasuh.
4. Pembatalan permintaan layanan.
5. Kirim ulang undangan / tautan undangan.
6. Hasil lab dan sertifikat vaksin.
7. Multi-hewan satu invoice, chat real-time, kunci biometrik.
