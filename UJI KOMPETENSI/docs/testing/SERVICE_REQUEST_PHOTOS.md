# Foto Permintaan Layanan — Android dan Web

Status: 29 November 2026  
Ruang lingkup: form pengajuan Android, detail permintaan Android, pratinjau admin/dokter  
Dokumen terkait: `docs/testing/OWNER_FLOW_IMPLEMENTATION.md`

---

## 1. Masalah yang diperbaiki

Sebelumnya unggah foto hanya tersedia **setelah** permintaan dibuat, di layar
detail. Pengguna yang mengira foto bisa dilampirkan saat mengajukan tidak
menemukan tombolnya.

Di web, foto sudah tampil sebagai thumbnail, tetapi tautannya memakai
`Storage::download()` yang mengirim `Content-Disposition: attachment`.
Akibatnya klik foto memicu unduhan dan pratinjau di halaman terlihat rusak.

Sekarang:

1. Foto bisa dipilih **sebelum** permintaan dikirim.
2. Setelah permintaan dibuat, foto diunggah otomatis; hasilnya dilaporkan.
3. Admin dan dokter membuka foto **inline** di tab baru.
4. Batas 5 foto × 5 MB tetap berlaku di klien dan server.

---

## 2. Alur Android

### Saat mengajukan

1. Buka **Profil → Permintaan Layanan → Ajukan**.
2. Isi klinik, hewan, jenis kebutuhan, dan keluhan.
3. Pada bagian **6. Foto pendukung**:
   - tekan **Pilih foto dari galeri**;
   - pilih maksimal 5 gambar;
   - thumbnail muncul dengan tombol hapus.
4. Tekan **Kirim Permintaan**.
5. Aplikasi membuat permintaan, lalu mengunggah foto satu per satu.
6. Pesan hasil:
   - semua berhasil → “Permintaan terkirim dengan N foto…”;
   - sebagian gagal → jumlah berhasil/gagal disebutkan;
   - semua gagal → permintaan tetap dibuat, pengguna diarahkan membuka detail
     untuk mencoba lagi.

### Setelah permintaan dibuat

Layar detail tetap punya bagian **Foto pendukung → Tambah** untuk melengkapi
foto. Bagian ini tidak dihapus karena masih dipakai untuk menambah foto
susulan.

### Batasan klien

- hanya `image/*`;
- ukuran dicek dari `openAssetFileDescriptor`; foto > 5 MB dilewati dengan
  pemberitahuan;
- maksimal 5 foto; tombol tambah hilang saat penuh;
- foto dibaca menjadi byte pada saat submit, bukan saat dipilih, agar form
  tetap ringan.

---

## 3. Alur web admin dan dokter

Halaman:

- `/admin/service-requests/{id}`
- `/doctor/service-requests/{id}`

Perubahan:

- controller memakai `Storage::disk('local')->response(...)`;
- header menjadi `Content-Disposition: inline`;
- thumbnail tetap memakai route yang sama;
- klik foto membuka gambar di tab baru, bukan mengunduh.

Pembatasan tetap:

- admin hanya bisa membuka lampiran kliniknya;
- dokter hanya bisa membuka permintaan miliknya di klinik yang sama;
- admin/dokter dari klinik lain mendapat 404.

---

## 4. Berkas yang terlibat

| Berkas | Peran |
|---|---|
| `ui/screens/servicerequest/ServiceRequestsScreen.kt` | Pemilih multi-foto, thumbnail, hapus, kirim + unggah |
| `ui/screens/servicerequest/ServiceRequestsViewModel.kt` | `submit(photoParts)` dan unggah berurutan setelah permintaan dibuat |
| `Http/Controllers/Admin/ServiceRequestController.php` | Pratinjau inline |
| `Http/Controllers/Doctor/DoctorServiceRequestController.php` | Pratinjau inline |
| `tests/Feature/ServiceRequestAttachmentViewTest.php` | Galeri admin, header inline, isolasi klinik |

Tidak ada perubahan skema database. Tabel `service_request_attachments` dan
endpoint unggah sudah ada.

---

## 5. Verifikasi

```bash
# Backend
php artisan test --filter=ServiceRequestAttachmentViewTest

# Android
gradlew assembleDebug testDebugUnitTest lintDebug
```

Hasil:

- `ServiceRequestAttachmentViewTest`: **2 passed, 7 assertions**
  - admin melihat “Foto pendukung” dan nama berkas;
  - respons ber-`Content-Type: image/jpeg` dan `Content-Disposition: inline`;
  - admin klinik lain mendapat 404.
- Android `assembleDebug`, `testDebugUnitTest`, `lintDebug`: **BUILD SUCCESSFUL**.
- Emulator Pixel 7 API 35:
  - pilih 1 foto dari galeri pada form;
  - kirim permintaan;
  - pesan “Permintaan terkirim dengan 1 foto”;
  - database mencatat 1 lampiran `image/jpeg` pada `SR-20261129-0004`.

---

## 6. Batas yang diketahui

1. Unggahan berjalan setelah permintaan dibuat. Bila jaringan putus di tengah,
   sebagian foto bisa gagal; detail menyediakan tombol **Tambah** untuk
   mengulang.
2. Tidak ada progress bar per foto; tombol submit menampilkan status memproses.
3. Foto disimpan di disk privat `local`; hanya route berautentikasi yang bisa
   membukanya.
4. Batas 5 MB adalah batas per berkas, bukan total.
