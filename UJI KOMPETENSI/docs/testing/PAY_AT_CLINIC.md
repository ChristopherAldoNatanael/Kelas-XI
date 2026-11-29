# Pelunasan di Tagihan dan Bayar Tunai di Klinik

Dokumen ini menjelaskan alur pelunasan dari tab **Tagihan** di aplikasi Android,
termasuk opsi **bayar tunai di tempat**, serta bagaimana admin mencatatnya.

## 1. Masalah yang diperbaiki

Sebelumnya tombol **Lunasi** langsung membuka halaman pembayaran Midtrans.
Pengguna tidak pernah melihat pilihan metode, dan tidak ada cara menandai
bahwa ia akan membayar tunai di klinik. Akibatnya kasir tidak punya catatan
niat bayar, sementara aplikasi seolah memaksa pembayaran online.

Sekarang tombol **Lunasi** membuka lembar pemilihan metode yang sama
kelompoknya dengan halaman Buat Booking:

1. QRIS
2. BANK TRANSFER (BCA, BRI, Mandiri, BNI, Permata, CIMB)
3. E-WALLET (DANA, GoPay, OVO, ShopeePay)
4. **Bayar di tempat (tunai)**

## 2. Alur pengguna

1. Buka **Booking → Tagihan**.
2. Pada kartu invoice bertanda **DP terbayar**, tekan **Lunasi**.
3. Pilih salah satu:
   - metode online → halaman pembayaran dibuka dan Snap langsung difokuskan
     ke kanal tersebut (`enabled_payments`);
   - **Bayar di tempat (tunai)** → dialog konfirmasi menampilkan sisa tagihan.
4. Setelah konfirmasi, aplikasi menampilkan **kartu status mengambang**
   (`PayAtClinicNoticeCard`) bergradasi emerald gelap, berisi:
   - label **BAYAR DI TEMPAT**;
   - judul **Permintaan tunai tercatat**;
   - pengingat untuk menunjukkan halaman ke kasir;
   - pil emas **MENUNGGU KONFIRMASI KASIR**;
   - tombol tutup bulat di kanan atas.

   Kartu tetap terlihat sampai ditutup, karena pemilik perlu menunjukkan status
   ini saat tiba. Bila permintaan gagal, kartu yang sama tampil dengan aksen
   merah dan judul **Permintaan belum tercatat**.

5. Status invoice **tetap belum lunas**. Ini disengaja: uang belum diterima.

## 3. Perubahan data

Endpoint baru:

```
POST /api/bookings/{id}/pay-at-clinic
Authorization: Bearer <token pemilik>
```

Yang dilakukan endpoint:

- memastikan booking milik pengguna, bukan `cancelled`, belum `paid`, dan
  `remaining_amount > 0`;
- menulis `bookings.payment_method = 'cash'`;
- membatalkan Payment berstatus `unpaid`/`pending` milik booking tersebut agar
  tidak ada dua tagihan aktif;
- menulis audit log `booking.pay_at_clinic`;
- **tidak** mengubah `payment_status`, `paid_amount`, atau `remaining_amount`.

Status lunas hanya berubah ketika admin menekan konfirmasi pembayaran.

## 4. Pencatatan di admin

- **Admin → Pembayaran** membaca daftar dari tabel `bookings`, sehingga baris
  booking langsung menampilkan metode **Tunai** (bukan nilai mentah `cash`).
- **Detail booking** juga menampilkan **Metode: Tunai**.
- Admin menekan **Konfirmasi** pada pembayaran. Baru pada titik itu
  `payment_status = paid`, `paid_amount` bertambah, dan `remaining_amount = 0`.
- Kuitansi PDF memakai label yang sama, sehingga tidak ada istilah internal
  yang bocor ke dokumen pelanggan.

Label metode diterjemahkan di satu tempat:
`App\Support\AdminStatus::paymentMethodLabel()`.

## 5. Berkas yang berubah

**Backend**

- `routes/api.php` — route `bookings/{id}/pay-at-clinic`.
- `app/Http/Controllers/Api/BookingController.php` — `payAtClinic()`.
- `app/Support/AdminStatus.php` — `paymentMethodLabel()`.
- `resources/views/admin/payments/index.blade.php`,
  `resources/views/admin/bookings/show.blade.php`,
  `resources/views/admin/payments/receipt_pdf.blade.php` — label metode.
- `tests/Feature/PayAtClinicBookingTest.php`.

**Android**

- `data/remote/ApiService.kt`, `data/repository/BookingRepository.kt`.
- `ui/screens/booking/BookingViewModel.kt` — state dan aksi bayar tunai.
- `ui/screens/booking/BookingsScreen.kt` — pemicu lembar dan dialog.
- `ui/screens/booking/InvoicePaymentMethodSheet.kt` — lembar pemilihan metode.
- `ui/screens/booking/PayAtClinicNoticeCard.kt` — kartu status tunai.
- `ui/navigation/PetHealNavHost.kt` — meneruskan metode terpilih ke halaman
  pembayaran.

## 6. Verifikasi

- `PayAtClinicBookingTest`: 3 lulus, 13 assertion.
  - permintaan tunai tidak menandai lunas;
  - konfirmasi admin adalah satu-satunya langkah yang menandai lunas;
  - pemilik lain tidak bisa memakai booking orang lain.
- Filter pembayaran: **60 lulus, 386 assertion**.
- Android `assembleDebug` berhasil, `testDebugUnitTest` berhasil.
- Diuji di emulator: lembar terbagi per kelompok, opsi tunai kontras, dialog
  konfirmasi jelas, dan setelah dikirim status invoice tetap belum lunas.

## 7. Batasan

- Permintaan tunai tidak mengunci booking dari pembayaran online. Jika pemilik
  kemudian membayar online, Payment baru dibuat dan status mengikuti hasil
  Midtrans; kasir harus memeriksa status sebelum menerima uang tunai.
- Nominal tunai mengikuti `remaining_amount` saat permintaan dibuat. Bila admin
  menambah biaya setelahnya, kasir menagih sisa terbaru dari halaman admin.
