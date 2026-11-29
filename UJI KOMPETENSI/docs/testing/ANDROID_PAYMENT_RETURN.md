# Return Pembayaran Android — Semua Metode

Tanggal: 28 November 2026

## Masalah

Hanya ShopeePay yang terlihat kembali langsung ke aplikasi. Metode lain
(VA, QRIS, transfer bank, GoPay, DANA, kartu) bisa tertahan di halaman
Midtrans karena:

- tidak semua metode memicu redirect `/finish`;
- VA/QRIS tidak membuka aplikasi lain, jadi tidak ada event kembali;
- e-wallet yang membuka aplikasi luar belum tentu mengirim callback.

## Perbaikan

### 1. Polling otomatis saat halaman pembayaran terbuka

Booking:

```text
PaymentScreen
  -> pollPaymentStatusSilently(orderId) setiap 8 detik
  -> GET /api/payment/transaction-status/{orderId}
  -> jika settlement/capture: POST /api/payment/sync-status
  -> tampilkan hasil sukses dan tutup halaman pembayaran
```

Pet Shop:

```text
PetShopOrderDetailScreen
  -> pollPaymentSilently() setiap 8 detik
  -> POST /api/orders/{id}/payment/sync
  -> jika lunas: tutup WebView dan muat ulang pesanan
```

### 2. Cek saat kembali dari aplikasi lain

Kedua layar memantau lifecycle:

- `ON_STOP` saat aplikasi pindah ke bank/e-wallet;
- `ON_RESUME` saat pengguna kembali;
- status pembayaran diperiksa sekali tanpa menutup halaman bila belum lunas.

### 3. Status pending tidak menutup halaman

Polling hanya menutup halaman jika status benar-benar sukses. VA/QRIS yang
masih menunggu tetap terbuka, sehingga pengguna bisa menyelesaikan pembayaran.

### 4. Pesan hasil pembayaran

Pesan hasil diubah ke Bahasa Indonesia:

- sukses;
- pending;
- gagal/kedaluwarsa;
- status tidak dapat dipastikan.

## Metode terpilih benar-benar dibuka di Snap

Sebelumnya aplikasi mengirim `enabled_payments`, tetapi backend selalu
menggantinya dengan daftar lengkap. Akibatnya Snap menampilkan semua kanal.

Sekarang:

1. user memilih metode di layar booking;
2. Android mengirim kode Snap metode itu;
3. backend memvalidasi kode terhadap allowlist;
4. `enabled_payments` yang sama diteruskan ke Midtrans Snap;
5. Snap langsung membuka metode tersebut.

QRIS memakai kode resmi `other_qris`. OVO dan DANA sekarang juga dipetakan.

Bila kode tidak dikenal, backend kembali ke daftar lengkap agar pembayaran
tidak gagal total.

## Metode yang tercakup

- ShopeePay
- GoPay
- DANA
- OVO
- QRIS
- BCA VA
- BNI VA
- BRI VA
- Mandiri Bill
- Permata VA
- CIMB VA
- Kartu kredit

## Batas verifikasi

Pengujian end-to-end tiap metode tetap membutuhkan akun Midtrans sandbox dan
aplikasi pembayaran nyata. Yang sudah diverifikasi di level kode:

- build Android berhasil;
- unit test Android berhasil;
- polling berjalan pada layar booking dan Pet Shop;
- lifecycle resume memicu pengecekan status.

## Verifikasi manual yang disarankan

Untuk setiap metode:

1. buat pembayaran;
2. selesaikan di simulator/aplikasi pembayaran;
3. kembali ke PetHeal;
4. pastikan halaman pembayaran tertutup otomatis;
5. pastikan status booking/pesanan berubah menjadi lunas;
6. ulangi dengan menekan tombol Back saat pembayaran belum selesai.
