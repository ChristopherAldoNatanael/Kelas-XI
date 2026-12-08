# DOKUMEN TUGAS AKHIR (docs/ta)

Kumpulan dokumen yang dipakai saat menyusun laporan dan menghadapi sidang.
Semua isi di sini **diturunkan dari kode yang ada**, bukan template kosong.

| Berkas | Isi | Dipakai untuk |
|---|---|---|
| `SRS.md` | Kebutuhan fungsional (FR) & non-fungsional (NFR), aktor, batasan | BAB 1–3 (ruang lingkup, analisis kebutuhan) |
| `ARSITEKTUR_DAN_DIAGRAM.md` | Use case, activity, sequence, class, ERD, deployment | BAB 3 (perancangan sistem) |
| `MATRIKS_PENGUJIAN.md` | Peta FR → test otomatis + 15 kasus black-box + prosedur NFR | BAB 4 (hasil & pembahasan) |
| `INSTRUMEN_USABILITY.md` | 5 tugas, kuesioner SUS, lembar hasil | BAB 4 (pengujian pengguna) |
| `MANUAL_ADMIN.md` | Panduan staf klinik (panel web) | Lampiran / buku manual |
| `MANUAL_DOKTER.md` | Panduan dokter (portal) | Lampiran |
| `MANUAL_PEMILIK.md` | Panduan pemilik hewan (Android) | Lampiran |

## Urutan pengerjaan yang disarankan

1. Baca `SRS.md` → sesuaikan dengan rumusan masalah di proposal.
2. Salin diagram dari `ARSITEKTUR_DAN_DIAGRAM.md` ke laporan (render Mermaid
   lewat VS Code/GitHub, lalu ekspor PNG bila kampus mewajibkan gambar).
3. Jalankan tes pada `MATRIKS_PENGUJIAN.md` bagian 1, tempel tangkapan layar.
4. Lakukan usability test dengan `INSTRUMEN_USABILITY.md`, isi lembar hasil.
5. Lampirkan ketiga manual sebagai buku panduan pengguna.

## Yang TIDAK boleh dilakukan

- Menyalin angka dari dokumen ini tanpa menjalankan perintahnya sendiri
  (angka berubah bila kode berubah).
- Mengklaim fitur yang tidak ada di `SRS.md` atau tidak lulus di
  `MATRIKS_PENGUJIAN.md`.
- Menghapus kolom "Hasil" pada tabel uji manual — kolom itu bukti.
