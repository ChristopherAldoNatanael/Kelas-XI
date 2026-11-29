# Bukti Transfer Refund di Aplikasi Android

Status: 29 November 2026  
Ruang lingkup: detail booking pemilik hewan  
Dokumen terkait: `docs/testing/OWNER_FLOW_IMPLEMENTATION.md`

---

## 1. Masalah yang diselesaikan

Admin sudah bisa mengunggah bukti transfer saat mencatat refund non-Midtrans.
Sebelum perubahan ini bukti tersebut hanya terlihat di halaman admin. Pemilik
hewan hanya melihat nominal refund tanpa cara mencocokkan mutasi rekeningnya.

Sekarang, pada booking yang sudah direfund, pemilik dapat melihat:

- nominal refund;
- metode pengembalian;
- nomor referensi (bila diisi kasir);
- thumbnail bukti transfer;
- pratinjau gambar penuh di dalam aplikasi;
- tombol buka dokumen untuk file PDF.

---

## 2. Alur pengguna

1. Admin membatalkan booking dan mencatat refund metode **Transfer bank**.
2. Admin mengunggah bukti transfer (JPG/PNG/WebP/PDF, maksimal 2 MB).
3. Pemilik membuka **Booking → Detail** pada booking tersebut.
4. Di bawah kartu **Dana sudah dikembalikan** muncul kartu
   **Bukti transfer dari klinik**.
5. Pemilik menekan **Lihat**:
   - gambar → pratinjau penuh di aplikasi;
   - PDF → dibuka dengan aplikasi penampil dokumen perangkat.
6. Dari pratinjau, pemilik dapat memilih **Buka di browser**.

---

## 3. Kontrak API

`GET /api/bookings/{id}` (hanya detail, bukan daftar) menambahkan:

```json
"refund_proofs": [
  {
    "id": 12,
    "amount": 150000,
    "method": "transfer",
    "method_label": "Transfer bank",
    "reference": "TRF-2026-0001",
    "reason": "Pembatalan oleh pemilik",
    "proof_url": "http://host/storage/refund-proofs/bukti.jpg",
    "proof_type": "image",
    "created_at": "2026-11-29T10:00:00+07:00"
  }
]
```

Aturan:

- hanya refund yang punya `proof_path` yang dikirim;
- `proof_type` bernilai `image` atau `pdf`;
- `proof_path`, `recorded_by`, dan `provider_refund_id` tidak pernah dikirim;
- pengasuh selalu menerima `refund_proofs: []`;
- daftar booking tidak memuat bukti agar tidak menambah query dan transfer data.

---

## 4. Berkas yang terlibat

### Backend

| Berkas | Peran |
|---|---|
| `app/Http/Controllers/Api/BookingController.php` | Memuat refund di detail, menyusun `refund_proofs`, mengosongkannya untuk pengasuh |
| `app/Models/BookingRefund.php` | `proof_url`, `method_label` (sudah ada, dipakai ulang) |
| `app/Http/Controllers/Admin/PaymentController.php` | Upload bukti refund (sudah ada) |
| `resources/views/admin/bookings/show.blade.php` | Tautan bukti di admin (sudah ada) |
| `tests/Feature/OwnerFlowGapTest.php` | Test kontrak `refund_proofs` |

Jangan menambahkan accessor global ke `Booking`. Buat field hanya di endpoint
detail supaya daftar booking tetap ringan.

### Android

| Berkas | Peran |
|---|---|
| `data/model/Models.kt` | `RefundProof`, `Booking.refundProofs` |
| `ui/screens/booking/RefundProofCard.kt` | Kartu bukti, thumbnail, pratinjau gambar, buka PDF |
| `ui/screens/booking/BookingsScreen.kt` | Menampilkan kartu hanya saat status `refunded` dan daftar tidak kosong |

---

## 5. Keputusan UI

- Kartu bukti dipisah dari kartu nominal agar hierarki tetap jelas.
- Thumbnail 56 dp, nominal biru, metode dan referensi abu-abu.
- Tombol **Lihat** berbentuk pill, bukan teks kecil, agar jelas bisa ditekan.
- Pratinjau memakai latar hitam penuh, tombol tutup di kanan atas, dan
  informasi nominal/metode/referensi di bawah.
- `contentDescription` disediakan untuk pembaca layar.
- PDF tidak dipaksa dirender di dalam aplikasi; perangkat membuka penampil
  dokumen yang tersedia.

---

## 6. Verifikasi

```bash
# Backend
php artisan test --filter="OwnerFlowGapTest|PetCaregiverTest"

# Android
gradlew assembleDebug testDebugUnitTest lintDebug
```

Hasil:

- `OwnerFlowGapTest`: **5 passed**, termasuk
  `booking detail exposes refund transfer proof for owner`;
- `PetCaregiverTest`: **7 passed**, termasuk penyembunyian nominal untuk
  pengasuh;
- Android `assembleDebug`, `testDebugUnitTest`, `lintDebug`:
  **BUILD SUCCESSFUL**;
- emulator Pixel 7 API 35:
  booking `#693` direfund melalui transfer, kartu bukti tampil,
  pratinjau gambar terbuka, dan tidak ada crash.

---

## 7. Batas yang diketahui

1. Bukti disimpan di disk `public`, sama seperti lampiran refund admin yang
   sudah ada. URL tidak dapat ditebak karena nama file acak, tetapi siapa pun
   yang memiliki URL dapat membukanya. Bila bukti dianggap sangat sensitif,
   langkah berikutnya adalah route terautentikasi + signed URL berumur pendek.
2. Bukti hanya tampil di **detail booking**, bukan di daftar booking atau
   Invoice Center.
3. Bila PDF gagal dibuka karena perangkat tidak punya penampil dokumen,
   aplikasi menampilkan pesan dan pengguna tetap bisa memakai
   **Buka di browser** dari pratinjau gambar. Untuk PDF tanpa penampil,
   gunakan browser perangkat.
4. Refund Midtrans otomatis tidak punya bukti transfer karena dananya kembali
   ke metode pembayaran asal.
