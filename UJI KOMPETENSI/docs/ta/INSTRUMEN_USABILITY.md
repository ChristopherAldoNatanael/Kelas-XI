# INSTRUMEN USABILITY TEST — PetHeal

> Dipakai untuk mendapatkan data BAB 4 yang tidak bisa dibantah: **berapa persen
> tugas selesai, berapa lama, dan bagaimana penilaian pengguna (SUS)**.
>
> Jalankan dengan 5–10 responden. Waktu total ±20 menit per orang.
> Jangan memberi bantuan kecuali responden benar-benar berhenti > 2 menit.

---

## 1. Persiapan

| Hal | Keterangan |
|---|---|
| Perangkat | HP Android dengan APK terpasang + laptop untuk panel admin (bila responden staf) |
| Akun uji | Satu akun baru per responden (email berbeda) |
| Data awal | Klinik demo `petheal-pusat`, minimal 2 dokter & 3 layanan |
| Pencatat | Satu orang mencatat waktu & kesalahan; satu orang memandu |
| Persetujuan | Responden menandatangani persetujuan partisipasi (tanpa data pribadi) |

---

## 2. Skenario tugas

Catat **berhasil/gagal**, **waktu**, dan **kesalahan** per tugas.

| # | Tugas | Kriteria berhasil | Batas waktu wajar |
|---|---|---|---|
| T1 | Daftar akun baru dan pilih klinik | Akun aktif, nama klinik tampil di beranda | ≤ 5 menit |
| T2 | Tambahkan satu hewan | Kartu hewan muncul dengan nama benar | ≤ 3 menit |
| T3 | Buat booking dokter untuk besok | Booking muncul di daftar dengan status menunggu | ≤ 4 menit |
| T4 | Bayar booking (pilih "bayar di klinik") | Status pembayaran berubah, sisa tagihan benar | ≤ 3 menit |
| T5 | Temukan rekam medis terakhir dan unduh PDF | PDF terbuka dan berisi nama hewan | ≤ 4 menit |

**Untuk responden staf klinik** (opsional, panel web):

| # | Tugas | Kriteria berhasil |
|---|---|---|
| A1 | Login dengan 2FA | Sampai di dashboard |
| A2 | Konfirmasi satu booking | Status berubah menjadi *confirmed* |
| A3 | Nonaktifkan satu staf | Staf tidak bisa masuk lagi |

---

## 3. Kuesioner SUS (System Usability Scale)

Berikan setelah semua tugas selesai. Skala 1–5:
**1 = sangat tidak setuju, 5 = sangat setuju.**

| # | Pernyataan | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|---|
| 1 | Saya ingin memakai aplikasi ini lagi | ☐ | ☐ | ☐ | ☐ | ☐ |
| 2 | Aplikasi ini terlalu rumit padahal seharusnya sederhana | ☐ | ☐ | ☐ | ☐ | ☐ |
| 3 | Saya merasa aplikasi ini mudah dipakai | ☐ | ☐ | ☐ | ☐ | ☐ |
| 4 | Saya akan membutuhkan bantuan teknis untuk memakainya | ☐ | ☐ | ☐ | ☐ | ☐ |
| 5 | Bagian-bagian aplikasi ini berjalan selaras | ☐ | ☐ | ☐ | ☐ | ☐ |
| 6 | Terlalu banyak hal yang tidak konsisten di aplikasi ini | ☐ | ☐ | ☐ | ☐ | ☐ |
| 7 | Saya rasa orang lain akan cepat belajar memakainya | ☐ | ☐ | ☐ | ☐ | ☐ |
| 8 | Aplikasi ini terasa membingungkan saat dipakai | ☐ | ☐ | ☐ | ☐ | ☐ |
| 9 | Saya percaya diri memakai aplikasi ini | ☐ | ☐ | ☐ | ☐ | ☐ |
| 10 | Saya perlu belajar banyak hal sebelum bisa memakainya | ☐ | ☐ | ☐ | ☐ | ☐ |

### Cara menghitung skor

1. Item **ganjil** (1,3,5,7,9): nilai − 1.
2. Item **genap** (2,4,6,8,10): 5 − nilai.
3. Jumlahkan semua (rentang 0–40), lalu **× 2,5** → skor 0–100.

Contoh: total 32 → SUS = 80.

Interpretasi (standar industri):
- < 50 = buruk
- 50–67 = cukup (marginal)
- 68–80 = baik
- > 80 = sangat baik

---

## 4. Lembar hasil (isi setelah pelaksanaan)

### 4.1 Ringkasan tugas

| Responden | Peran | T1 | T2 | T3 | T4 | T5 | Tugas selesai |
|---|---|---|---|---|---|---|---|
| R1 | Pemilik hewan | | | | | | /5 |
| R2 | | | | | | | |
| R3 | | | | | | | |
| R4 | | | | | | | |
| R5 | | | | | | | |

Isian: **B** (berhasil), **S** (berhasil dengan bantuan), **G** (gagal).

### 4.2 Waktu penyelesaian

| Responden | T1 (dtk) | T2 | T3 | T4 | T5 | Rata-rata |
|---|---|---|---|---|---|---|
| R1 | | | | | | |
| R2 | | | | | | |

### 4.3 Skor SUS

| Responden | Skor SUS |
|---|---|
| R1 | |
| R2 | |
| **Rata-rata** | |

### 4.4 Catatan masalah (paling penting)

| # | Apa yang terjadi | Tugas | Usulan perbaikan | Sudah diperbaiki? |
|---|---|---|---|---|
| 1 | | | | |

> Aturan: setiap masalah yang muncul **wajib** dicatat walaupun responden
> berhasil. Data inilah yang membuat BAB 4 dan BAB 5 punya isi nyata.

---

## 5. Kesimpulan yang harus ditulis

1. Persentase tugas selesai tanpa bantuan.
2. Rata-rata waktu vs batas wajar.
3. Skor SUS + interpretasi.
4. Tiga masalah terbesar dan perbaikan yang dilakukan (bila ada).
5. Batasan pengujian (jumlah responden, perangkat, lingkungan).
