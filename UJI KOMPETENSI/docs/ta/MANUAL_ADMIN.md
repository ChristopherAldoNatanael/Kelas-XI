# MANUAL ADMIN KLINIK — PetHeal

> Untuk **staf klinik** (`clinic_admin`/`admin`) yang memakai panel web.
> Alamat: `http://127.0.0.1:8000/admin` (lokal) atau `https://<domain>/admin`.
>
> Semua langkah di bawah sudah diuji pada data demo. Bila tampilan berbeda,
> tulis nomor langkah + tangkapan layar saat melapor.

---

## 1. Masuk pertama kali (dengan 2FA)

1. Buka `/admin/login`.
2. Isi **Email** dan **Kata sandi** dari pemilik klinik.
3. Klik **Masuk**.
4. Sistem menampilkan **halaman aktivasi 2FA** (hanya sekali):
   - Buka aplikasi authenticator (Google Authenticator/Authy).
   - Pindai QR yang tampil, atau masukkan kunci manual.
   - Ketik 6 digit yang muncul → **Aktifkan & masuk**.
5. Mulai login berikutnya, kamu hanya perlu memasukkan 6 digit dari aplikasi.

**Bila kode ditolak:** pastikan jam ponsel otomatis (Setelan → Tanggal & waktu →
Otomatis). Kode berlaku 30 detik.

**Lupa sandi:** gunakan *Lupa kata sandi* di halaman login; kode dikirim ke email.
Setelah sandi diganti, semua sesi lama otomatis keluar.

---

## 2. Mengenal halaman utama

| Menu | Kegunaan |
|---|---|
| **Dashboard** | Ringkasan hari ini: booking, antrean, pendapatan, kesiapan klinik |
| **Booking** | Daftar & detail booking, konfirmasi, jadwal ulang, batal |
| **Antrean** | Nomor antrean hari ini, panggil, selesai |
| **Rekam Medis** | Riwayat klinis per hewan, ekspor PDF |
| **Pasien & Hewan** | Data pemilik dan hewan |
| **Dokter** | Profil dokter, jadwal, cuti |
| **Obat & Stok** | Batch, kedaluwarsa, stok minimum |
| **Toko** | Produk, pesanan, pengambilan |
| **Laporan** | Ekspor booking/pendapatan (CSV/PDF) |
| **Staf & Akses** | Undang staf, setujui permintaan gabung, nonaktifkan |
| **Pengaturan** | Profil klinik, jam buka, peta, warna, keamanan |

Di ponsel, menu ada pada tombol garis tiga (drawer).

---

## 3. Mengelola booking

### 3.1 Konfirmasi booking baru
1. Buka **Booking**.
2. Gunakan filter status **pending** bila daftar panjang.
3. Klik baris booking → periksa hewan, dokter, tanggal, layanan.
4. Klik **Konfirmasi**. Status berubah menjadi `confirmed`.

### 3.2 Menjadwalkan ulang
1. Buka detail booking → **Jadwal ulang**.
2. Pilih tanggal & slot yang tersedia.
3. Simpan. Pemilik menerima notifikasi.

### 3.3 Membatalkan
1. Detail booking → **Batalkan**.
2. Tulis alasan (wajib). Riwayat tetap tersimpan untuk audit.

---

## 4. Antrean harian

1. Buka **Antrean**.
2. Saat pasien datang dan booking sudah `confirmed` → **Check-in**. Sistem
   memberi nomor antrean.
3. **Panggil** menandai nomor yang sedang dilayani (tampil juga di halaman
   antrean publik).
4. **Selesai** menutup antrean setelah pemeriksaan.

---

## 5. Rekam medis

1. Buka **Rekam Medis** → cari nama hewan/pemilik.
2. Klik rekam medis untuk melihat SOAP, tanda vital, resep, lab, lampiran.
3. Rekam medis yang sudah final **tidak boleh ditimpa**; gunakan **Amendemen**
   dan tulis alasannya.
4. **Ekspor PDF** menghasilkan dokumen untuk pemilik (ada token akses).

Setiap pembukaan rekam medis tercatat di audit (siapa, kapan, IP).

---

## 6. Obat & stok

1. Buka **Obat** → **Tambah** atau **Impor** (template Excel tersedia di root project).
2. Isi nama, satuan, harga, stok minimum.
3. Tambah **Batch** (nomor batch + kedaluwarsa). Sistem memperingatkan batch
   yang mendekati kedaluwarsa dan stok di bawah minimum.
4. Dispensing di rekam medis otomatis mengurangi stok batch terpilih.

---

## 7. Staf & akses

### 7.1 Mengundang staf
1. **Staf & Akses** → **Undang staf**.
2. Isi email + peran (admin/dokter).
3. Staf menerima tautan aktivasi; ia membuat sandi sendiri.

### 7.2 Menyetujui permintaan gabung
1. Menu **Permintaan Gabung**.
2. Periksa identitas → **Setujui** atau **Tolak** (isi alasan).
3. Hanya **pemilik klinik** yang dapat menyetujui; super admin tidak bisa
   memberi akses sendirian.

### 7.3 Menonaktifkan staf
1. Buka detail staf → **Nonaktifkan**.
2. Akses langsung tertutup pada permintaan berikutnya (sesi lama ikut ditolak).

---

## 8. Profil klinik & jam buka

1. **Pengaturan → Klinik**.
2. Ubah nama, alamat, telepon, warna, logo.
3. **Peta:** klik peta atau **Buka peta** untuk menaruh pin; koordinat terisi
   otomatis. Bila mengisi manual, isi **keduanya** (lintang & bujur) — setengah
   koordinat ditolak.
4. **Jam buka:** atur per hari; hari kosong berarti tutup.
5. Simpan. Perubahan warna/logo langsung tampil di aplikasi pemilik.

---

## 9. Laporan & ekspor

1. **Laporan** → pilih rentang tanggal.
2. Pilih **Booking** atau **Pendapatan**.
3. **Ekspor** menghasilkan CSV/PDF sesuai filter klinik aktif.

Data yang diekspor selalu hanya milik klinikmu.

---

## 10. Refund

1. Buka detail pembayaran → **Refund**.
2. Isi nominal, alasan, dan unggah bukti transfer.
3. Status refund: `requested → approved → paid`. Pemilik dapat melihat statusnya.

---

## 11. Bila ada masalah

| Gejala | Tindakan cepat |
|---|---|
| Tidak bisa masuk, pesan "klinik tidak aktif" | Hubungi super admin; klinik dinonaktifkan |
| Tidak bisa masuk, pesan "akses dinonaktifkan" | Hubungi pemilik klinik |
| Kode 2FA selalu salah | Periksa jam perangkat; minta reset 2FA ke super admin |
| Data klinik lain terlihat | **Hentikan**, laporkan sebagai bug keamanan (jangan lanjut memakai) |
| Upload logo gagal | Pastikan ukuran ≤ 2 MB, format PNG/JPG/WEBP |
