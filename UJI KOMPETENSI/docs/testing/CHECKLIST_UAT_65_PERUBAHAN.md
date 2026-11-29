# Checklist UAT — 65 Perubahan Belum Di-commit

Status: 29 November 2026  
Cakupan: 43 file diubah, 21 file baru, 1 file dihapus.  
Catatan: alur **bayar di tempat** sudah masuk commit `b092765`, jadi tidak dihitung
dalam 65 perubahan ini.

Dokumen rujukan: `docs/testing/OWNER_FLOW_IMPLEMENTATION.md`,
`docs/testing/CAREGIVER.md`, `docs/testing/OWNER_GAPS_PHASE1.md`, `docs/testing/OWNER_GAPS_PHASE2.md`, dan
`docs/testing/CHAT_DOKTER.md`.

Pemeriksaan tambahan untuk gap pemilik fase 1:

- Profil → **Rekening pengembalian dana**: simpan 3 kolom sekaligus; isi
  sebagian harus ditolak.
- Booking berbayar → **Batalkan**: panel nominal refund muncul.
- Akun pengasuh → buat booking untuk hewan yang dibagikan: setelah dibuat,
  aplikasi membuka detail (bukan pembayaran), pemilik menerima notifikasi.
- Akun pengasuh → buat permintaan layanan; pemilik melihatnya di daftar.
- Permintaan layanan → **Batalkan permintaan** sebelum menjadi booking.
- Akses Keluarga → undangan pending → **Kirim ulang**.
- Profil → **Hasil laboratorium**: hanya hasil terverifikasi yang tampil;
  nilai rendah/tinggi berlabel teks.
- Profil hewan → Vaksinasi → **Sertifikat**: PDF tersimpan dan notifikasi
  Buka/Bagikan muncul.
- Privasi & Keamanan → **Kunci rekam medis**: buka tab Rekam Medis, muncul
  permintaan sidik jari/PIN; daftar tidak terlihat sebelum berhasil.
- Pet Shop → pesanan dengan refund → detail menampilkan **Bukti transfer dari
  klinik**; gambar bisa dipratinjau, PDF terbuka di penampil perangkat.
- Booking → Detail → **Chat dokter di aplikasi**: kirim pesan, lalu balas dari
  portal dokter web **Pesan Pemilik**; pesan harus muncul di Android tanpa
  reload.
- Profil → **Pesan dokter**: daftar percakapan, jumlah belum dibaca, dan riwayat
  tetap ada setelah aplikasi ditutup.
- Akun pemilik lain tidak boleh membuka percakapan lewat URL langsung.
- Chat list Android menampilkan foto profil dokter; chat list web menampilkan
  foto pemilik.
- Setelah dokter membuka percakapan, pesan terakhir pemilik berubah menjadi
  **✓✓ Dibaca · jam** tanpa reload.

---

## Ringkasan halaman yang perlu dicek

| No | Halaman | Platform | Prioritas |
|---:|---|---|---|
| 1 | Beranda | Android | Tinggi |
| 2 | Daftar Booking | Android | Tinggi |
| 3 | Detail Booking | Android | Sangat tinggi |
| 4 | Invoice Center | Android | Tinggi |
| 5 | Detail Klinik | Android | Sedang |
| 6 | Rekam Medis | Android | Tinggi |
| 7 | Permintaan Layanan | Android | Sangat tinggi |
| 8 | Notifikasi | Android | Tinggi |
| 9 | Daftar Hewan | Android | Tinggi |
| 10 | Profil Hewan | Android | Sangat tinggi |
| 11 | Akses Keluarga — pemilik | Android | Sangat tinggi |
| 12 | Akses Keluarga — pengasuh | Android | Sangat tinggi |
| 13 | Profil | Android | Sedang |
| 14 | Bantuan & Dukungan | Android | Sedang |
| 15 | Admin — detail Permintaan Layanan | Web admin | Tinggi |
| 16 | Dokter — detail Permintaan Layanan | Web dokter | Tinggi |

---

## 1. Beranda (Android)

**Sebelum:** chip perhatian (vaksin, kontrol, tagihan) hanya menampilkan
informasi; ditekan tidak membuka apa pun.

**Sesudah:** setiap chip punya tujuan:
- vaksin → tab **Hewan**
- kontrol/follow-up → tab **Rekam Medis**
- tagihan/booking → tab **Booking**

**Cek:** tekan setiap chip, pastikan pindah ke halaman yang benar dan tidak
ada tab ganda di back stack.

---

## 2. Daftar Booking (Android)

**Sebelum:** daftar hanya berubah setelah pengguna membuka ulang layar.

**Sesudah:**
- daftar menyegarkan diri saat aplikasi kembali aktif;
- booking tunai yang belum lunas dipantau berkala ±20 detik;
- booking batal punya tombol **Cari Jadwal Pengganti**.

**Cek:** buat booking tunai, kembali dari kasir, lihat status berubah tanpa
logout. Batalkan booking dan pastikan tombol pengganti muncul.

---

## 3. Detail Booking (Android) — halaman paling banyak berubah

**Sebelum:** hanya ringkasan booking dan status pembayaran.

**Sesudah:**
- booking **batal** → kartu refund + tombol **Cari Jadwal Pengganti**;
- booking yang sudah direfund dan punya lampiran → kartu **Bukti transfer dari klinik** dengan thumbnail, nominal, metode, referensi, dan pratinjau;
- tombol **Chat Klinik** dan **Saya Terlambat** (bila klinik punya nomor);
- tombol **Kalender** dan **Bagikan** untuk booking pending/confirmed;
- tombol **Bawa hewan lain ke klinik ini**;
- booking **selesai** → **Nilai Pengalaman Klinik** + dialog bintang 1–5;
- untuk pengasuh: nominal dan metode pembayaran kosong, rekam medis tidak
  tampil, muncul nama pemilik.

**Cek:** satu booking batal, satu selesai, satu milik hewan yang dibagikan.
Pastikan tombol tidak muncul pada status yang salah.

---

## 4. Invoice Center (Android)

**Sebelum:** filter hanya status pembayaran biasa; refund tidak terlihat.

**Sesudah:**
- filter baru **Pengembalian dana**;
- kartu nominal refund;
- status **Refund diproses** dan **Dana dikembalikan**.

**Cek:** booking batal dengan refund pending dan yang sudah refunded.

---

## 5. Detail Klinik (Android)

**Sebelum:** hanya ulasan dokter.

**Sesudah:** kartu **Pengalaman pasien** selalu muncul. Bila sudah ada ulasan,
kartu berisi rata-rata bintang dan 3 ulasan terbaru. Bila belum ada, kartu
menampilkan penjelasan cara mengirim ulasan dari booking selesai.

**Cek:** kirim ulasan dari booking selesai, lalu buka detail klinik. Pastikan
ulasan muncul dan tidak dobel.

---

## 6. Rekam Medis (Android)

**Sebelum:** hanya membaca isi rekam medis.

**Sesudah:**
- unduh salinan PDF menghasilkan notifikasi **Buka / Bagikan** dan nama berkas
  unik bertanggal di `Downloads/PetHeal`;
- **Atur Pengingat Harian** untuk obat (alarm lokal, tanpa izin alarm eksak);
- checklist persiapan kontrol (3 item, tersimpan lokal);
- empat aksi perawatan: **Tanya dokter**, **Resep ulang**,
  **Dokumen asuransi**, **Sertifikat vaksin**.

**Cek:** rekam medis dengan resep. Aktifkan pengingat, tutup aplikasi, tunggu
notifikasi. Buka tiap aksi dan pastikan jenis permintaan terisi otomatis.

---

## 7. Permintaan Layanan (Android + web)

**Sebelum:** tidak bisa melampirkan foto; jenis permintaan terbatas.

**Sesudah:**
- foto bisa dipilih **saat mengajukan** (maksimal 5, 5 MB per foto), lalu
  diunggah otomatis setelah permintaan dibuat;
- galeri foto di layar permintaan dan penambahan foto susulan;
- admin/dokter membuka foto inline di tab baru;
- jenis baru: resep ulang, dokumen asuransi, sertifikat vaksin;
- admin dan dokter dapat membuka foto dari detail permintaan.

**Cek:** buat permintaan dengan 1–2 foto, lalu buka sebagai admin dan dokter.
Pastikan akun lain tidak bisa membuka foto.

---

## 8. Notifikasi (Android)

**Sebelum:** hanya booking, pengingat vaksin, dan rekam medis.

**Sesudah:** notifikasi baru punya ikon dan tujuan:
- permintaan layanan → detail permintaan;
- pesanan Pet Shop → detail pesanan;
- rekam medis siap → detail rekam medis;
- undangan pengasuh → **Akses Keluarga**.

**Cek:** tekan tiap jenis notifikasi. Undangan pengasuh harus membuka pusat
undangan, bukan detail hewan.

---

## 9. Daftar Hewan (Android)

**Sebelum:** semua hewan tampil seolah milik akun sendiri.

**Sesudah:** hewan yang dibagikan diberi label
**“Akses keluarga · jadwal”** atau **“jadwal & perawatan”**, plus nama pemilik.

**Cek:** login sebagai pengasuh. Pastikan hewan sendiri dan hewan titipan bisa
dibedakan tanpa membuka detail.

---

## 10. Profil Hewan (Android)

**Sebelum:** semua tombol pemilik selalu tampil.

**Sesudah:**
- pemilik: tombol baru **Akses Keluarga**;
- pengasuh: tombol ubah, riwayat, tambah berat/vaksin, dan hapus disembunyikan;
- pengasuh `schedule_and_care` melihat kartu **Panduan perawatan**;
- pengasuh tidak melihat rekam medis penuh dan data pembayaran.

**Cek:** buka hewan yang sama dari akun pemilik dan akun pengasuh. Bandingkan
tombol dan isi kartu.

---

## 11. Akses Keluarga — pemilik (Android, halaman baru)

**Sebelum:** tidak ada.

**Sesudah:**
- ringkasan jumlah pengasuh aktif/menunggu;
- catatan privasi;
- undang lewat email + dua pilihan izin;
- daftar pengasuh aktif dan undangan menunggu;
- ubah izin dan cabut akses dengan dialog konfirmasi.

**Cek:** undang akun kedua, lihat status “menunggu”, ubah izin, lalu cabut.
Pastikan email tidak terdaftar dan undang diri sendiri ditolak.

---

## 12. Akses Keluarga — pengasuh (Android, halaman baru)

**Sebelum:** tidak ada.

**Sesudah:**
- daftar undangan masuk;
- tombol **Terima Undangan** dan **Tolak**;
- daftar hewan yang dibantu;
- tombol **Lihat Hewan** dan **Hentikan**;
- jalan pintas ke hewan sendiri bila belum ada undangan.

**Cek:** terima satu undangan, buka hewannya, lalu hentikan akses. Pastikan
hewan langsung hilang dari daftar pengasuh.

---

## 13. Profil (Android)

**Sebelum:** tidak ada menu pengasuh.

**Sesudah:** menu **Akses Keluarga** di bagian **Pengaturan Akun**.

**Cek:** buka dari akun pemilik dan pengasuh. Pemilik diarahkan untuk mengatur
dari profil hewan; pengasuh melihat undangan.

---

## 14. Bantuan & Dukungan (Android)

**Sebelum:** hanya bantuan umum.

**Sesudah:** kartu **Butuh bantuan mendesak?** dengan tombol **Telepon** dan
**Chat Darurat** (WhatsApp, fallback email).

**Cek:** pastikan nomor klinik terisi. Bila kosong, tombol tidak membuka
aplikasi yang salah.

---

## 15. Admin — Detail Permintaan Layanan (web)

**URL:** `/admin/service-requests/{id}`

**Sebelum:** hanya teks keluhan dan data permintaan.

**Sesudah:** bagian **Foto pendukung** berisi thumbnail; klik membuka foto asli.
Hanya foto milik klinik tersebut yang bisa diakses.

**Cek:** buka permintaan yang punya foto dari akun admin klinik yang benar.
Coba URL foto dari klinik lain, harus 404.

---

## 16. Dokter — Detail Permintaan Layanan (web)

**URL:** `/doctor/service-requests/{id}`

**Sebelum:** sama, tanpa foto.

**Sesudah:** galeri **Foto pendukung** dan tautan unduh, dibatasi ke klinik
dokter yang login.

**Cek:** buka sebagai dokter klinik pemilik permintaan. Pastikan dokter klinik
lain tidak bisa membuka lampiran.

---

## Urutan UAT yang disarankan

1. Login pemilik → **Hewan → Mochi → Akses Keluarga** → undang akun kedua.
2. Login akun kedua → **Profil → Akses Keluarga** → terima undangan.
3. Akun kedua buka **Hewan** dan **Profil Hewan** → cek pembatasan.
4. Pemilik buka **Booking** → cek refund, ulasan, kalender, chat klinik.
5. Buat **Permintaan Layanan** dengan foto → cek sebagai admin dan dokter.
6. Cek **Notifikasi** untuk setiap jenis dan deep link.
7. Cabut akses dari pemilik → pastikan akun pengasuh langsung kehilangan akses.

---

## Yang tidak perlu dicek ulang pada 65 perubahan ini

- Alur bayar di tempat dan kartu notifikasi tunai: sudah masuk commit
  `b092765`.
- Halaman pembayaran admin, kuitansi PDF, dan label **Tunai**: sudah masuk
  commit yang sama.
- Perubahan performa, sidebar, dan Ruang Klinis: sudah di commit sebelumnya.
