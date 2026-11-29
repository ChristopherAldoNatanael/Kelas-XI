# Unduh Rekam Medis PDF — Notifikasi, Buka, dan Bagikan

Status: 29 November 2026  
Platform: Android  
Dokumen terkait: `docs/testing/OWNER_FLOW_IMPLEMENTATION.md`

---

## 1. Yang berubah

Sebelumnya setelah menekan **Unduh salinan PDF**, aplikasi hanya menampilkan
Toast. Berkas tersimpan dengan nama tetap `rekam-medis-{id}.pdf`, sehingga:

- pengguna harus mencari sendiri di Downloads/PetHeal;
- berkas lama dan baru bisa tampak sama;
- untuk mengirim ke WhatsApp pengguna harus membuka file manager.

Sekarang:

1. Berkas disimpan ke **Downloads/PetHeal** dengan nama unik dan mudah dikenali.
2. Notifikasi lokal muncul dengan aksi **Buka** dan **Bagikan**.
3. Berkas tercatat sebagai berkas terbaru di MediaStore, sehingga muncul paling
   atas di pemilih berkas WhatsApp/email.
4. Pengguna tidak perlu mencari folder Downloads.

---

## 2. Nama berkas

Format:

```
RekamMedis-{nama-hewan}-{yyyyMMdd-HHmm}.pdf
```

Contoh:

```
RekamMedis-Mochi-QA-20261129-1315.pdf
```

Aturan:

- nama hewan dibersihkan menjadi huruf/angka dan tanda hubung;
- bila nama hewan kosong, dipakai `Rekam-{recordId}`;
- stempel waktu membuat nama selalu baru, sehingga MediaStore tidak memakai
  entri lama;
- bila dua unduhan terjadi pada menit yang sama, MediaStore menambahkan akhiran
  `(1)` secara otomatis.

Helper nama ada di `medicalRecordPdfFileName()` dan diuji oleh
`MedicalRecordPdfNameTest`.

---

## 3. Notifikasi

Channel: `petheal_documents` — **Dokumen & rekam medis**.

Isi:

- judul: **Rekam medis siap dibuka**
- teks: lokasi berkas + nama berkas
- aksi:
  - **Buka** → `ACTION_VIEW` `application/pdf` memakai URI MediaStore;
  - **Bagikan** → `ACTION_SEND` + chooser, membawa URI berkas dan izin baca.
- ketuk badan notifikasi = aksi **Buka**.

Privasi:

- `VISIBILITY_PRIVATE`;
- versi kunci layar hanya menampilkan “Rekam medis tersedia”.

ID notifikasi: `30_000 + recordId` agar tidak bentrok dengan pengingat obat
(`10_000 + recordId`) atau notifikasi push.

---

## 4. Izin notifikasi

- Android 13+ membutuhkan `POST_NOTIFICATIONS`; aplikasi sudah meminta izin ini
  saat mulai.
- Bila izin ditolak, PDF tetap tersimpan dan Toast memberi tahu lokasinya.
- Bila notifikasi dinonaktifkan pengguna, `notify()` tidak dipaksa; aplikasi
  tidak crash dan tetap menyimpan berkas.

---

## 5. Berkas yang terlibat

| Berkas | Peran |
|---|---|
| `util/MedicalRecordPortalFiles.kt` | Nama berkas, simpan MediaStore, notifikasi buka/bagikan |
| `service/NotificationChannels.kt` | Channel `DOCUMENTS` |
| `res/values/strings.xml` | Nama dan deskripsi channel |
| `ui/screens/medicalrecord/MedicalRecordsScreen.kt` | Mengirim nama hewan + Toast sesuai status notifikasi |
| `test/.../MedicalRecordPdfNameTest.kt` | Uji nama unik, sanitasi, fallback |

Tidak ada perubahan backend. Ekspor PDF dan token sekali pakai tetap memakai
alur yang sudah ada.

---

## 6. Verifikasi

```bash
gradlew assembleDebug testDebugUnitTest lintDebug
```

Hasil:

- `assembleDebug`, `testDebugUnitTest`, `lintDebug`: **BUILD SUCCESSFUL**;
- emulator Pixel 7 API 35:
  - unduh rekam medis record 151;
  - berkas muncul: `Download/PetHeal/RekamMedis-Mochi-QA-20261129-1315.pdf`;
  - MediaStore mengurutkannya sebagai `date_added` terbaru;
  - notifikasi **Rekam medis siap dibuka** muncul;
  - aksi **Buka** membuka `PdfViewerActivity`;
  - aksi **Bagikan** membuka chooser “Sharing 1 file”.

---

## 7. Batas yang diketahui

1. Android 7–9 tidak memiliki `MediaStore.Downloads`; berkas dibuka langsung
   dari cache lewat FileProvider dan tidak ditampilkan di Downloads.
2. Notifikasi bersifat lokal. Tidak ada notifikasi push dari server saat unduhan
   selesai.
3. Bila pengguna menolak izin notifikasi Android 13+, hanya Toast yang tampil.
4. Nama berkas memakai waktu perangkat, bukan waktu server.
