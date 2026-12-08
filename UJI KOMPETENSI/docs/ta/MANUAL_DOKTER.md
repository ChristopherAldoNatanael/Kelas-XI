# MANUAL DOKTER — PetHeal

> Untuk **dokter** yang memakai portal web di `…/doctor`.
> Portal dokter terpisah dari panel admin agar alur praktik tetap ringkas:
> antrean → pemeriksaan → catatan klinis → resep/lab → selesai.

---

## 1. Masuk

1. Buka `/doctor/login`.
2. Isi **email** dan **kata sandi** yang diberikan admin klinik.
3. Klik **Masuk**.

Dokter **tidak diwajibkan** 2FA karena sering berpindah ruang dan memakai
perangkat bersama (keputusan di `SECURITY_GAPS.md`). Klinik tetap boleh
mewajibkan lewat kebijakan internal.

Bila akun belum terhubung ke profil praktik, sistem menolak dengan pesan
"belum terhubung ke profil praktik" — hubungi admin klinik.

---

## 2. Dashboard

Menampilkan: jumlah antrean menunggu, pasien hari ini, booking mendatang,
permintaan layanan, dan pesan chat yang belum dibaca.

---

## 3. Antrean & booking

1. Buka **Antrean**.
2. Urutan sesuai nomor antrean. Klik **Panggil** saat pasien masuk ruang.
3. Buka detail booking untuk melihat: hewan, pemilik, layanan, catatan pemilik,
   dan status pembayaran (agar tidak perlu bertanya ke kasir).

---

## 4. Mengisi rekam medis (SOAP)

1. Dari antrean → **Periksa**.
2. Isi bagian:
   - **S** (Subjective): keluhan pemilik.
   - **O** (Objective): tanda vital (suhu, berat, nadi, napas), temuan fisik.
   - **A** (Assessment): diagnosis/diagnosis banding.
   - **P** (Plan): tindakan, obat, kontrol.
3. Bila perlu:
   - **Resep** → pilih obat & dosis; stok otomatis dicek.
   - **Lab** → buat permintaan pemeriksaan; hasil dapat diisi kemudian.
   - **Lampiran** → unggah foto/rontgen (gambar dienkripsi di server).
4. **Simpan**. Rekam medis mendapat versi baru; versi lama tidak hilang.

**Penting:** setelah status *final*, jangan mengedit langsung. Gunakan
**Amendemen** dan tulis alasan — ini syarat audit rekam medis.

---

## 5. Resep & dispensing

1. Di dalam rekam medis → **Tambah resep**.
2. Pilih obat, dosis, jumlah, aturan pakai.
3. Bila obat diserahkan di klinik, apoteker/admin melakukan **dispensing**;
   stok batch berkurang dan tercatat.
4. Obat yang tidak tersedia ditandai; resep tetap bisa dicetak.

---

## 6. Laboratorium

1. Rekam medis → **Permintaan Lab** → pilih jenis pemeriksaan.
2. Setelah sampel diperiksa, isi **hasil** + nilai rujukan.
3. Hasil otomatis terlihat pemilik (notifikasi + portal pemilik).

---

## 7. Jadwal praktik & cuti

1. **Jadwal** → atur hari dan jam praktik mingguan.
2. Untuk tidak hadir pada tanggal tertentu, tambahkan **Pengecualian**
   (tutup/cuti) beserta alasan.
3. Booking pada slot yang ditutup tidak bisa dibuat; booking lama perlu
   dijadwalkan ulang oleh admin.

---

## 8. Profil

1. **Profil Saya** → unggah foto, ubah nomor telepon, tanda tangan digital.
2. Tanda tangan dipakai pada PDF rekam medis/ekspor.
3. Ganti kata sandi dari menu keamanan.

---

## 9. Aturan penting

| Aturan | Alasan |
|---|---|
| Jangan bagikan akun | Semua tindakan tercatat atas nama akun |
| Jangan menyalin data pasien ke luar sistem | Data medis adalah data pribadi |
| Jangan mengubah rekam medis final tanpa amendemen | Jejak audit & tanggung jawab medis |
| Logout saat meninggalkan perangkat bersama | Mencegah penyalahgunaan sesi |
| Laporkan pasien yang datanya tidak sesuai | Kemungkinan salah tautan rekam medis |

---

## 10. Bila ada masalah

| Gejala | Tindakan |
|---|---|
| Antrean kosong padahal ada pasien | Minta admin memastikan booking sudah di-*check-in* |
| Obat tidak muncul saat resep | Cek stok/nama obat di menu Obat (admin) |
| Tidak bisa menyimpan rekam medis | Periksa kolom wajib (diagnosis/plan) dan koneksi |
| Hasil lab tidak terkirim ke pemilik | Pastikan status hasil sudah disimpan, bukan draf |
