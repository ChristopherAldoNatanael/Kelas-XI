# MANUAL PEMILIK HEWAN — PetHeal (Android)

> Untuk pengguna aplikasi Android. Ditulis untuk orang yang baru pertama kali
> memakai aplikasi booking klinik.

---

## 1. Memasang aplikasi

1. Pasang berkas `app-debug.apk` (saat demo) atau unduh dari tautan yang
   diberikan klinik.
2. Bila Android meminta izin "pasang dari sumber tidak dikenal", izinkan untuk
   proses ini saja.
3. Buka aplikasi **PetHeal**.

Syarat: Android 7.0 ke atas, koneksi internet untuk sinkronisasi.

---

## 2. Pertama kali membuka

1. Layar sambutan menjelaskan 3 hal: booking, rekam medis, dan banyak klinik.
2. Pilih **klinik** yang ingin dipakai (bisa dicari berdasarkan nama/kota).
   - Nama, logo, dan warna aplikasi mengikuti klinik yang dipilih.
   - Kamu tetap bisa memakai klinik lain nanti; data hewan tetap milikmu.
3. Lanjut ke **Daftar** atau **Masuk**.

---

## 3. Membuat akun

1. Pilih **Daftar**.
2. Isi nama, email, nomor HP, dan kata sandi.
   - Kata sandi minimal 8 karakter, harus ada huruf besar, huruf kecil, dan angka.
   - Selesaikan verifikasi keamanan (captcha) bila muncul.
3. Tekan **Kirim kode**. Kode 6 digit dikirim ke email.
4. Masukkan kode → akun aktif dan kamu langsung masuk.

**Tidak menerima kode?** Tunggu 1 menit, periksa folder spam, lalu **Kirim ulang**.
Permintaan dibatasi untuk mencegah penyalahgunaan.

---

## 4. Menambah hewan

1. Buka tab **Hewan** → tombol **+**.
2. Isi nama, jenis (kucing/anjing/…), ras, jenis kelamin, tanggal lahir/usia,
   berat, dan foto (opsional).
3. Simpan. Kartu hewan muncul di beranda.

Data hewan dipakai untuk booking, rekam medis, vaksinasi, dan grafik berat.

---

## 5. Booking dokter

1. Dari beranda → **Booking** (atau tab **Dokter**).
2. Pilih **hewan** → **klinik** → **dokter** → **layanan**.
3. Pilih **tanggal** lalu **jam**.
   - Jam yang sudah lewat atau sudah terisi tidak dapat dipilih.
4. Periksa ringkasan → **Buat booking**.
5. Booking berstatus **menunggu** sampai klinik mengonfirmasi.

**Ubah atau batalkan:** buka detail booking → **Jadwal ulang** atau **Batalkan**
(sertakan alasan).

---

## 6. Membayar

| Cara | Langkah |
|---|---|
| **Online** | Detail booking → **Bayar** → pilih metode → selesaikan di halaman Midtrans → kembali ke aplikasi, status otomatis diperbarui |
| **Bayar di klinik** | Detail booking → **Bayar di klinik** → bayar saat datang |
| **DP lalu pelunasan** | Pilih DP saat booking; sisa tagihan tampil di tab **Tagihan** |

Status pembayaran: *belum bayar → DP → lunas → refund*.

Bila pembayaran online berhasil tetapi status belum berubah, tekan
**Perbarui status** (menyinkronkan ulang). Bila tetap, hubungi klinik dengan
menyebutkan nomor booking.

---

## 7. Saat datang ke klinik

1. Tunjukkan nomor booking ke resepsionis, atau
2. Buka **Antrean** untuk melihat nomor yang sedang dilayani.
3. Status booking berubah menjadi *dikonfirmasi* → *selesai* setelah dilayani.

---

## 8. Rekam medis & hasil

1. Tab **Rekam Medis** → pilih hewan.
2. Lihat ringkasan kunjungan: diagnosis, tindakan, obat, jadwal kontrol.
3. **Unduh PDF** untuk arsip pribadi.
4. Hasil laboratorium muncul di kartu terpisah begitu dokter menyimpannya.

Kamu hanya melihat rekam medis hewan milikmu. Setiap pembukaan tercatat
(audit) untuk melindungi data.

---

## 9. Vaksinasi, berat, dan pengingat

- **Vaksinasi:** catat jenis vaksin & tanggal; aplikasi mengingatkan jatuh tempo.
- **Berat:** tambahkan berat badan untuk melihat grafik perubahan.
- **Pengingat:** notifikasi muncul H-1 booking dan saat vaksin/kontrol jatuh tempo.

---

## 10. Chat dengan klinik

1. Buka **Chat** → pilih klinik.
2. Kirim pertanyaan (mis. "apakah boleh makan sebelum vaksin?").
3. Balasan muncul sebagai notifikasi.

Chat bukan pengganti pemeriksaan darurat. Untuk kondisi gawat, hubungi klinik
lewat telepon.

---

## 11. Toko hewan (opsional)

1. Tab **Toko** → pilih klinik → pilih produk.
2. Tambahkan ke pesanan → pilih **ambil di klinik**.
3. Setelah dibayar, kamu menerima kode pengambilan (pickup pass).
4. Tunjukkan kode ke staf untuk mengambil barang.

---

## 12. Berbagi access ke keluarga (caregiver)

1. Buka detail hewan → **Akses keluarga**.
2. Undang email anggota keluarga.
3. Pilih izin (mis. hanya melihat rekam medis, atau boleh booking).
4. Anggota keluarga menerima undangan; akses bisa dicabut kapan saja.

Berguna saat hewan dibawa keluarga lain ke klinik.

---

## 13. Saat internet lemah

- Daftar hewan, booking terdekat, dan rekam medis terakhir **tetap tampil**
  dari data tersimpan.
- Akan muncul banner kuning: *"Menampilkan data tersimpan per <tanggal>…"*.
- Data baru (booking/pembayaran) tetap membutuhkan internet.

---

## 14. Keamanan akun

- **Ganti kata sandi** di Pengaturan → Keamanan.
- **Keluar dari semua perangkat** mencabut sesi lain (mis. HP hilang).
- **Hapus akun:** Pengaturan → Privasi → Ajukan penghapusan. Permintaan
  diproses sesuai kebijakan retensi; data medis yang wajib disimpan tetap
  disimpan sampai batas hukumnya.

---

## 15. Pertanyaan yang sering muncul

| Pertanyaan | Jawaban |
|---|---|
| Bisa booking di klinik lain? | Bisa. Pilih klinik di awal booking; data hewan tetap sama |
| Kenapa jam tertentu tidak bisa dipilih? | Sudah lewat, sudah terisi, atau dokter tidak praktik |
| Apakah data saya terlihat klinik lain? | Tidak. Setiap klinik hanya melihat transaksi di kliniknya |
| Kenapa diminta captcha? | Setelah beberapa kali gagal masuk, untuk mencegah percobaan otomatis |
| Kenapa harus verifikasi email? | Agar notifikasi dan pemulihan akun sampai ke alamat yang benar |
| Aplikasi error saat unggah foto | Perkecil ukuran foto; format JPG/PNG |
