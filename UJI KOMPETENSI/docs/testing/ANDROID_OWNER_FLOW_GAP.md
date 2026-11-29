> **Status implementasi (29 Nov 2026):** P0 dan mayoritas P1/P2 sudah dikerjakan.
> Rincian kontrak, berkas, keputusan desain, dan sisa pekerjaan ada di
> `docs/testing/OWNER_FLOW_IMPLEMENTATION.md`. Dokumen ini tetap menjadi
> daftar kebutuhan aslinya; jangan mengklaim caregiver/chat real-time/satu
> invoice multi-hewan sudah selesai.

# Peta Flow Pemilik Hewan di Android — Titik Putus dan Kebutuhan yang Belum Ada

Dokumen ini menjawab satu pertanyaan: **di mana alur pemilik hewan berhenti, dan
kebutuhan apa yang belum punya rumah di aplikasi?**

Dasar audit: 39 layar Android, route `PetHealNavHost`, model `Models.kt`,
`ApiService`, serta endpoint `routes/api.php` dan layanan backend yang benar-benar
ada pada 29 November 2026.

---

## 1. Flow yang sudah utuh

Jangan dibongkar lagi; ini sudah punya awal, tengah, dan akhir:

| Flow | Status |
|---|---|
| Daftar / login / OTP / lengkapi profil | Utuh |
| Cari klinik, filter, banding harga, lihat dokter | Utuh |
| Booking → pilih hewan → slot → DP / lunas → Snap → status | Utuh |
| Check-in → nomor antrian → panggilan antrian | Utuh |
| Batalkan booking dan reschedule | Utuh |
| Tagihan, pelunasan, bayar tunai, kuitansi | Utuh (kecuali sinkronisasi kasir, lihat P0) |
| Rekam medis: SOAP, resep, lab, lampiran, versi, unduh PDF | Utuh |
| Berat badan, grafik tren, vaksinasi, pengingat vaksin | Utuh |
| Permintaan layanan → penawaran → setujui/tolak → booking | Utuh |
| Pet Shop: katalog → checkout → bayar → pesanan → pickup pass → kuitansi | Utuh |
| Profil, ubah email, hapus akun, privasi dasar | Utuh |
| Pusat notifikasi dan deep link booking/rekam medis/hewan/dokter | Utuh |

---

## 2. P0 — flow berhenti, pemilik mentok

### 2.1 Konfirmasi tunai kasir tidak masuk otomatis ke aplikasi
- Setelah pemilik menekan **Catat Bayar di Tempat**, status memang tetap
  “DP terbayar” sampai kasir mengonfirmasi. Itu benar.
- Masalahnya: layar **Booking → Tagihan** hanya memuat data sekali
  (`LaunchedEffect(Unit)`) dan tidak menyegarkan saat aplikasi kembali aktif.
- Akibatnya kasir sudah menekan **Simpan pembayaran** di admin, tetapi pemilik
  masih melihat **Lunas belum berubah** sampai menutup aplikasi atau menarik layar.
- Perbaikan: observer `ON_RESUME` + polling pendek pada booking yang punya
  `payment_method = cash` dan `remaining_amount > 0`.

### 2.2 Notifikasi permintaan layanan tidak membuka detail
- FCM sudah mengirim `service_request_id`, dan `MainActivity` sudah bisa
  membuka `Screen.ServiceRequests`.
- Tetapi **pusat notifikasi** (`GET /notifications`) tidak mengirim
  `service_request_id`, dan `AppNotification` tidak punya field itu.
- Akibatnya notifikasi “Penawaran baru” hanya menandai dibaca; pemilik harus
  mencari sendiri menu **Permintaan Layanan**.
- Perbaikan: tambahkan `service_request_id` di `NotificationController::transform`,
  model Android, ikon `service_request`, dan target klik.

### 2.3 Status Pet Shop tidak pernah memberi kabar
- Pesanan berubah dari `accepted` → `preparing` → `ready_for_pickup` →
  `completed`, atau `rejected`/`expired`.
- Tidak ada FCM maupun notifikasi in-app untuk perubahan itu.
- Pemilik harus membuka **Pesanan** berulang kali untuk tahu barang siap diambil.
- Perbaikan: notifikasi `pet_shop_order` + deep link ke detail pesanan.

### 2.4 Refund tidak terlihat sebagai status
- Saat booking dibatalkan setelah dibayar, backend menulis `refund_due` dan
  mengirim notifikasi.
- Model `Booking` Android tidak membawa informasi refund, dan Invoice Center
  tidak punya filter **Refund**.
- Akibatnya pemilik hanya melihat booking “Dibatalkan” lalu kehilangan jejak
  uangnya.
- Perbaikan: bawa `refund_amount`, `refund_status`, `refunded_at`; tambahkan
  kartu status di detail booking dan filter **Pengembalian dana**.

### 2.5 Booking batal oleh klinik tidak punya jalan keluar
- Notifikasi pembatalan masuk, tetapi detail booking hanya menampilkan status.
- Tidak ada tombol **Cari jadwal pengganti** dengan dokter/klinik yang sama.
- Perbaikan: satu CTA di detail booking batal → `BookingStart` membawa
  `clinicSlug` dan `petId`.

### 2.6 Chip “Perlu perhatian” di Beranda tidak bisa ditekan
- Chip **vaksin terlambat**, **vaksin jatuh tempo**, **follow-up**, **pembayaran**,
  dan **booking menunggu** hanya tampilan.
- Pemilik melihat angka, tetapi tidak bisa langsung menuju daftar yang dimaksud.
- Perbaikan: setiap chip membawa tujuan:
  - vaksin → detail hewan bagian vaksinasi;
  - follow-up → rekam medis dengan kontrol berikutnya;
  - pembayaran → tab Tagihan;
  - booking → tab Jadwal.

### 2.7 Rekam medis selesai / hasil lab siap tidak memberi notifikasi
- Endpoint rekam medis ada, deep link rekam medis ada, tetapi tidak ada
  pemanggilan FCM saat dokter memfinalkan rekam medis atau mengunggah hasil lab.
- Pemilik harus membuka tab **Rekam Medis** sendiri.
- Perbaikan: notifikasi `medical_record_ready` dengan `medical_record_id`.

---

## 3. P1 — kebutuhan pasien yang belum punya fitur

### 3.1 Hubungi klinik dari booking
Saat hari-H, pemilikbutuh telepon/WhatsApp klinik dari detail booking, bukan
mencari lewat menu Bantuan. Tambahkan aksi **Hubungi klinik** dan **Saya terlambat**.

### 3.2 Pengingat obat dan jadwal minum
Yang ada baru pengingat vaksin. Resep punya aturan pakai, tetapi tidak menjadi
pengingat harian. Pasien sering berhenti minum obat karena ini.
Perlu: jadwal obat dari resep, notifikasi lokal, dan tanda “sudah diminum”.

### 3.3 Rencana kontrol sebagai daftar tugas
`next_visit_date` hanya ditampilkan sebagai tanggal. Belum ada daftar
“yang harus dilakukan sebelum kontrol” (puasa, bawa sampel, kontrol luka,
hentikan obat). Perlu checklist per rekam medis.

### 3.4 Lampiran foto pada permintaan layanan
Permintaan layanan hanya teks. Untuk gejala kulit, luka, mata, atau BAB,
klinik perlu foto. Belum ada endpoint upload lampiran permintaan layanan.

### 3.5 Booking beberapa hewan dalam satu kunjungan
Satu booking = satu hewan. Pemilik dengan 2–3 hewan harus mengulang seluruh
flow. Perlu “tambahkan hewan lain di jam yang sama” saat checkout booking.

### 3.6 Akses keluarga / caregiver
Akun hanya milik satu pengguna. Pasangan, orang tua, atau petsitter tidak bisa
membawa hewan ke klinik dan melihat instruksi. Perlu anggota keluarga dengan
izin terbatas (lihat jadwal dan instruksi, tanpa melihat data sensitif penuh).

### 3.7 Tanya dokter setelah kunjungan
Belum ada chat/async question yang terikat ke rekam medis. Pemilik harus membuat
booking baru hanya untuk bertanya “luka ini normal atau tidak”.
Perlu thread tanya-jawab dengan dokter, dibatasi waktu dan dapat diaudit.

### 3.8 Resep ulang
Obat habis, pemilik harus booking lagi. Perlu **Minta resep ulang** dari rekam
medis; dokter tetap yang menyetujui, bukan otomatis.

### 3.9 Darurat / klinik 24 jam
Belum ada jalur “Butuh bantuan sekarang” yang menampilkan klinik buka 24 jam,
nomor darurat, atau home visit. Ini kebutuhan nyata di luar jam kerja.

### 3.10 Ulasan klinik
Ulasan hanya untuk dokter. Setelah kunjungan, pemilik tidak bisa menilai
kebersihan, waktu tunggu, atau pelayanan klinik. Perlu rating klinik yang
terpisah dari rating dokter.

---

## 4. P2 — penyempurnaan dan kepatuhan

1. **Jenis permintaan privasi belum lengkap.** Aplikasi hanya menawarkan
   salinan, koreksi, dan penghapusan. Backend sudah mendukung pembatasan,
   portabilitas, dan keberatan. Tambahkan tiga pilihan itu.
2. **Penarikan persetujuan (consent withdrawal)** belum ada di aplikasi.
3. **Sertifikat vaksin / pet passport** belum bisa diunduh dalam satu dokumen.
4. **Tambahkan ke kalender** untuk jadwal kontrol dan vaksin.
5. **Bagikan kuitansi/rekam medis** langsung ke WhatsApp, bukan hanya simpan PDF.
6. **Filter refund dan riwayat pembayaran** di Invoice Center.
7. **Dokumen klaim asuransi** (jika klinik mendukung).

---

## 5. Urutan pengerjaan yang paling masuk akal

| Urutan | Pekerjaan | Dampak |
|---|---|---|
| 1 | Sinkronisasi status tunai setelah kasir konfirmasi | Menghilangkan kebingungan “sudah bayar tapi belum lunas” |
| 2 | Deep link notifikasi permintaan layanan | Penawaran tidak terlewat |
| 3 | Notifikasi + deep link status Pet Shop | Barang siap diambil tanpa menebak |
| 4 | Status refund di detail booking dan invoice | Uang pemilik tidak hilang jejak |
| 5 | CTA booking pengganti saat dibatalkan klinik | Jadwal tidak berhenti |
| 6 | Chip Beranda bisa ditekan | Angka menjadi aksi |
| 7 | Notifikasi rekam medis siap | Pemilik tahu hasil sudah keluar |
| 8 | Hubungi klinik dari booking | Kebutuhan hari-H |
| 9 | Pengingat obat + rencana kontrol | Kepatuhan pengobatan |
| 10 | Lampiran permintaan layanan + chat dokter | Triage dan tanya jawab |
| 11 | Multi-hewan, caregiver, darurat, ulasan klinik | Kebutuhan produk jangka panjang |

---

## 6. Batasan yang disengaja

- **Walk-in dan darurat saat ini hanya di web admin/dokter**, bukan aplikasi
  pemilik. Jadi “darurat” di atas berarti jalur kontak, bukan pendaftaran mandiri.
- **Pet Shop bukan delivery**, melainkan pickup di klinik. Karena itu yang
  dibutuhkan adalah notifikasi siap diambil, bukan pelacakan kurir.
- **Rekam medis tidak boleh diubah pemilik.** Koreksi tetap lewat permintaan
  data dan persetujuan klinik.
