# Gap Pemilik — Fase 1 (Selesai)

Tanggal: 29 November 2026  
Cakupan: gap 1–6 dari `ANDROID_OWNER_REMAINING_GAPS.md`.  
Gap 7–12 belum dikerjakan dan tetap tercatat di dokumen itu.

Dokumen ini untuk agen berikutnya: apa yang berubah, kenapa, file mana, dan
apa yang tidak boleh diubah.

---

## Ringkasan

| # | Perbaikan | Backend | Android |
|---|---|---|---|
| 1 | Rekening pengembalian dana | migrasi + profil API + admin | dialog profil |
| 2 | Peringatan refund saat batal | — | dialog batal |
| 3 | Pengasuh membuat booking/permintaan | akses hewan + pencatat pembuat | arahkan ke detail, bukan bayar |
| 4 | Notifikasi rencana perawatan | FCM ke pengasuh | buka profil hewan |
| 5 | Batalkan permintaan layanan | service + route + `can_cancel` | tombol + konfirmasi |
| 6 | Kirim ulang undangan pengasuh | route resend | tombol di kartu pending |

Verifikasi akhir:

- Backend: **693 passed, 4.307 assertions**.
- Android: `assembleDebug`, `testDebugUnitTest`, `lintDebug` — **BUILD SUCCESSFUL**.
- Migrasi dijalankan di DB utama dan `pet_heal_test`.

---

## 1. Rekening pengembalian dana

### Perilaku

Pemilik membuka **Profil → Rekening pengembalian dana**, mengisi:

- nama bank;
- nomor rekening (hanya angka);
- nama pemilik rekening.

Data disimpan di `users`. Admin melihatnya di halaman booking sebelum
menghubungi pemilik untuk refund.

### Aturan

- Ketiganya harus diisi bersama. Isi sebagian → **422**, bukan data setengah.
- Nomor rekening disimpan sebagai string, bukan angka, agar nol di depan aman.
- Pengasuh tidak menerima data ini di API mana pun.
- Rekening tidak wajib. Pemilik boleh mengosongkannya.
- Refund tetap harus dikonfirmasi admin; menyimpan rekening **bukan** klaim
  bahwa uang sudah ditransfer.

### File

Backend:

- `database/migrations/2026_11_29_143429_add_refund_account_to_users_table.php`
- `app/Models/User.php`
- `app/Http/Controllers/Api/AuthController.php`
- `resources/views/admin/bookings/show.blade.php`

Android:

- `data/model/Models.kt` (`User.refundBankName`, `refundAccountNumber`,
  `refundAccountHolder`, `refundAccountComplete`)
- `data/repository/AuthRepository.kt` (`updateRefundAccount`)
- `ui/screens/profile/ProfileViewModel.kt`
- `ui/screens/profile/ProfileScreen.kt` (`RefundAccountDialog`)

### Kontrak API

`PUT /api/auth/profile`

```json
{
  "refund_bank_name": "BCA",
  "refund_account_number": "1234567890",
  "refund_account_holder": "Nama Pemilik"
}
```

Respons profil menambahkan:

```json
{
  "refund_bank_name": "BCA",
  "refund_account_number": "1234567890",
  "refund_account_holder": "Nama Pemilik",
  "refund_account_complete": true
}
```

---

## 2. Dialog batal booking berbayar

Bila `booking.paid_amount > 0`, dialog pembatalan menampilkan panel peringatan:

- nominal yang sudah dibayar;
- penjelasan bahwa klinik memproses pengembalian dana;
- pengingat mengisi rekening di Profil.

Pembatalan **tetap diizinkan**. Panel hanya informasi, bukan bloker.

File: `ui/screens/booking/BookingsScreen.kt`.

---

## 3. Pengasuh membuat booking dan permintaan layanan

### Keputusan produk

Pemilik hewan tetap pemilik transaksi. Pengasuh hanya bertindak sebagai
perwakilan yang membawa hewan.

- `bookings.user_id` = pemilik.
- `service_requests.user_id` = pemilik.
- `created_by_user_id` = pengasuh, bila berbeda dari pemilik.
- Tagihan, refund, rekam medis, dan hak privasi tetap di pemilik.

### Booking

- Pengasuh dapat memilih hewan yang dibagikan di layar booking.
- Server memvalidasi lewat `PetAccess::accessiblePetIds()`.
- Setelah booking dibuat, Android **tidak** membuka layar pembayaran untuk
  pengasuh. Aplikasi membuka detail booking; pemilik menerima notifikasi
  booking baru dan membayar dari akunnya.
- Server mengirim notifikasi booking ke `booking.user_id` (pemilik), bukan ke
  aktor yang membuat booking.

### Permintaan layanan

- Pengasuh dapat mengirim permintaan untuk hewan yang dibagikan.
- Daftar permintaan menampilkan milik pemilik **dan** yang dibuat pengasuh.
- Detail, terima penawaran, tolak, dan batal memakai akses yang sama.
- Notifikasi permintaan baru tetap dikirim ke pemilik.
- Admin melihat label halus "Dibuat oleh pengasuh" / "Diajukan pengasuh"
  pada detail booking dan permintaan layanan, tanpa mengubah data pemilik.

### File

Backend:

- `database/migrations/2026_11_29_144528_add_created_by_to_bookings_and_service_requests.php`
- `app/Models/Booking.php`, `app/Models/ServiceRequest.php`
- `app/Http/Controllers/Api/BookingController.php`
- `app/Http/Controllers/Api/ServiceRequestController.php`
- `app/Services/ServiceRequestService.php`

Android:

- `ui/screens/booking/BookingsScreen.kt` — callback pembuatan booking membawa
  penanda pengasuh.
- `ui/navigation/PetHealNavHost.kt` — pengasuh diarahkan ke detail booking.

### Yang tidak boleh diubah

- Jangan mengganti `user_id` menjadi pengasuh.
- Jangan mengaktifkan pembayaran Midtrans pengasuh untuk tagihan pemilik tanpa
  keputusan produk baru.
- Jangan mengirim notifikasi booking hanya ke aktor; pemilik harus tahu.

---

## 4. Notifikasi pengasuh saat rencana perawatan berubah

Saat dokter memfinalisasi rekam medis, pengasuh aktif dengan izin
`schedule_and_care` menerima notifikasi:

- judul/netral, **tanpa diagnosis**;
- berisi nama hewan dan tautan ke profil hewan;
- tipe `caregiver_care_plan`.

Pengasuh dengan `schedule_only` tidak menerima, karena mereka memang tidak
boleh membaca ringkasan perawatan.

File:

- `app/Services/FCMService.php` (`sendCaregiverCarePlanUpdated`)
- `app/Services/MedicalRecordLifecycleService.php`
- `ui/screens/notification/NotificationsScreen.kt`

Catatan keamanan: isi notifikasi sengaja tidak memuat diagnosis, obat, atau
nominal. Pengasuh membuka aplikasi untuk melihat ringkasan sesuai izin.

---

## 5. Pemilik/pengasuh dapat membatalkan permintaan layanan

### Status yang boleh dibatalkan

`submitted`, `under_review`, `waiting_doctor_review`, `waiting_offer`,
`offered`, `accepted`.

Tidak boleh:

- `converted` → arahkan ke pembatalan booking;
- `cancelled`, `expired`, `rejected` → sudah selesai.

### Perilaku

- Tombol **Batalkan permintaan** berwarna error, dengan dialog konfirmasi.
- Alasan disimpan di `owner_response_note`.
- Riwayat tetap tersimpan untuk audit; tidak ada penghapusan.
- Respons menyertakan `can_cancel` agar UI tidak menebak.

### File

- `app/Services/ServiceRequestService.php` (`cancel`)
- `app/Http/Controllers/Api/ServiceRequestController.php` (`cancel`)
- `routes/api.php`
- Android: `Models.kt`, `ApiService.kt`, `ServiceRequestRepository.kt`,
  `ServiceRequestsViewModel.kt`, `ServiceRequestsScreen.kt`

---

## 6. Kirim ulang undangan pengasuh

- Hanya untuk status `invited`.
- Masa berlaku diperpanjang 14 hari dari saat kirim ulang.
- Audit log: `pet.caregiver.resend`.
- Notifikasi undangan dikirim ulang lewat FCM.
- Undangan yang sudah `active`, `declined`, atau `revoked` tidak bisa dikirim
  ulang; pemilik harus mengundang baru.

File:

- `app/Http/Controllers/Api/PetCaregiverController.php` (`resend`)
- `routes/api.php`
- Android: `ApiService.kt`, `CaregiverRepository.kt`,
  `PetCaregiversViewModel.kt`, `PetCaregiversScreen.kt`

---

## Pengujian yang ditambahkan

`tests/Feature/RefundAccountAndServiceCancelTest.php` — 3 tes:

1. pemilik menyimpan dan membaca rekening refund;
2. rekening tidak bisa disimpan setengah;
3. permintaan layanan bisa dibatalkan sebelum menjadi booking.

`tests/Feature/PetCaregiverTest.php` — tambah 1 tes:

- pengasuh membuat booking dan permintaan layanan; `user_id` tetap pemilik,
  `created_by_user_id` berisi pengasuh.

---

## Sisa pekerjaan (belum dikerjakan)

7. Layar dan notifikasi hasil lab.
8. Satu invoice untuk beberapa hewan.
9. Chat dokter real-time.
10. Sertifikat vaksin sekali klik.
11. Kunci biometrik untuk rekam medis.
12. Bukti transfer refund Pet Shop.

Jangan menandai nomor 7–12 selesai sebelum ada implementasi dan tes.
