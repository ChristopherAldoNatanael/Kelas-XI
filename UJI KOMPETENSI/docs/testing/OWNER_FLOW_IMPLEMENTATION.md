# Implementasi Flow Pemilik Hewan — P0/P1/P2

Status: 29 November 2026. Dokumen ini adalah handoff teknis untuk agent
berikutnya. Rujukan kebutuhan ada di `docs/testing/ANDROID_OWNER_FLOW_GAP.md`.

---

## 1. Ringkasan yang sudah dikirim

### P0 — flow yang tadinya berhenti

| Kebutuhan | Implementasi |
|---|---|
| Status tunai setelah kasir konfirmasi | `BookingsScreen` menyegarkan data saat `ON_RESUME` dan memantau booking tunai yang belum lunas setiap 20 detik |
| Notifikasi permintaan layanan | `NotificationController::transform` mengirim `service_request_id`; model Android + target klik + ikon |
| Notifikasi Pet Shop | `FCMService::sendPetShopOrderUpdate`; dipanggil setelah commit `ProductOrderService`; payload `pet_shop_order_id` |
| Refund terlihat | `Booking` mengirim `refunded_amount` dan `refund_pending_amount`; kartu refund di detail booking; filter **Pengembalian dana** di Invoice Center |
| Bukti transfer refund | `GET /api/bookings/{id}` mengirim `refund_proofs`; kartu **Bukti transfer dari klinik** + pratinjau di Android. Detail: `docs/testing/REFUND_PROOF_ANDROID.md` |
| Booking batal punya jalan keluar | Tombol **Cari Jadwal Pengganti** di detail booking batal |
| Chip Beranda bisa ditekan | Vaksin → Hewan, follow-up → Rekam Medis, pembayaran/booking → Booking |
| Rekam medis siap | `FCMService::sendMedicalRecordReady`, dipanggil setelah finalisasi rekam medis ter-commit |

### P1 — kebutuhan pasien

| Kebutuhan | Implementasi |
|---|---|
| Hubungi klinik | **Chat Klinik** dan **Saya Terlambat** di detail booking, memakai nomor klinik dan pesan otomatis |
| Pengingat obat | `MedicationReminderScheduler` + `MedicationReminderReceiver`; jadwal harian dari item resep, memakai alarm inexact agar tidak meminta izin alarm eksak |
| Persiapan kontrol | Checklist lokal per rekam medis (`petheal_follow_up`), aman dipakai offline |
| Foto permintaan layanan | Foto dipilih di form sebelum kirim, lalu diunggah otomatis; maksimal 5 foto × 5 MB; disk privat; admin & dokter melihat inline; pemilik lain mendapat 404. Detail: `docs/testing/SERVICE_REQUEST_PHOTOS.md` |
| Beberapa hewan | Tombol **Bawa hewan lain ke klinik ini** membuka alur booking baru dengan klinik yang sama (slot terpisah; bukan satu invoice gabungan) |
| Tanya dokter / resep ulang / dokumen | Memakai **Permintaan Layanan** yang sudah punya audit, penawaran, dan persetujuan klinik. Jenis baru: `prescription_refill`, `insurance_document`, `vaccination_certificate` |
| Darurat | Kartu **Butuh bantuan mendesak?** di Bantuan: telepon dan chat darurat ke klinik + panduan singkat |
| Ulasan klinik | Tabel `clinic_experience_reviews`; satu ulasan per booking selesai; rata-rata dan 3 ulasan terbaru tampil di detail klinik. Bila belum ada ulasan, kartu tetap tampil dengan empty state agar fitur tidak terlihat hilang |

### P2 — kepatuhan dan polish

| Kebutuhan | Implementasi |
|---|---|
| Jenis permintaan privasi | Ditambah pembatasan, portabilitas, keberatan, dan penarikan persetujuan |
| Tarik persetujuan | Dikirim sebagai `consent_withdrawal` lewat alur permintaan privasi |
| Sertifikat vaksin | Diminta lewat Permintaan Layanan `vaccination_certificate` agar klinik menerbitkan dokumen resmi |
| Kalender / bagikan | Tombol **Kalender** dan **Bagikan** di detail booking, memakai Intent Android |
| Filter refund | Filter baru dan kartu nominal refund |
| Dokumen asuransi | Permintaan Layanan `insurance_document` |

---

## 2. Kontrak API penting

### Booking
`GET /api/bookings`, `GET /api/bookings/{id}`, `GET /api/bookings/upcoming` sekarang juga mengirim:

```json
"refunded_amount": 0,
"refund_pending_amount": 100000,
"refund_proofs": [
  {
    "amount": 100000,
    "method": "transfer",
    "method_label": "Transfer bank",
    "reference": "TRF-2026-0001",
    "proof_url": "http://host/storage/refund-proofs/bukti.jpg",
    "proof_type": "image"
  }
]
```

Nilai dihitung dari `booking_refunds`; daftar memakai `withSum` agar tidak N+1.
`refund_proofs` hanya ada di detail booking pemilik dan selalu kosong untuk
pengasuh.

### Notifikasi
`GET /api/notifications` sekarang mengirim:

```json
"service_request_id": 41,
"pet_shop_order_id": 77
```

### Foto permintaan layanan
```
POST /api/service-requests/{id}/attachments   (multipart: photo)
GET  /api/service-requests/{id}/attachments/{attachmentId}
```
Berkas disimpan di disk `local` (`service-requests/{id}/...`). Route admin:
`admin.service-requests.attachment`; route dokter: `doctor.service-requests.attachment`.

### Ulasan klinik
```
GET  /api/public/clinics/{slug}/reviews
POST /api/bookings/{id}/clinic-review
```
POST hanya untuk booking `completed` milik pengguna, satu ulasan per booking.

### Jenis permintaan layanan baru
`prescription_refill`, `insurance_document`, `vaccination_certificate` — semuanya
masuk ke `ServiceRequest::NEED_TYPES` dan pilihan UI Android.

---

## 3. Berkas utama

### Backend baru
- `app/Http/Controllers/Api/ClinicReviewController.php`
- `app/Models/ClinicExperienceReview.php`
- `app/Models/ServiceRequestAttachment.php`
- `database/migrations/2026_11_29_000001_create_service_request_attachments_table.php`
- `database/migrations/2026_11_29_000002_create_clinic_experience_reviews_table.php`
- `tests/Feature/OwnerFlowGapTest.php`

### Backend diubah
- `app/Models/Booking.php` — `refunded_amount`, `refund_pending_amount`
- `app/Http/Controllers/Api/BookingController.php` — `withSum('refunds')`, `refund_proofs`
- `app/Http/Controllers/Api/NotificationController.php` — deep link layanan/Pet Shop
- `app/Services/FCMService.php` — notifikasi Pet Shop & rekam medis siap
- `app/Services/ProductOrderService.php` — notifikasi setelah commit
- `app/Services/MedicalRecordLifecycleService.php` — notifikasi rekam medis final
- `app/Http/Controllers/Api/ServiceRequestController.php` — unggah/unduh lampiran
- `app/Http/Controllers/Admin/ServiceRequestController.php` — lampiran admin
- `app/Http/Controllers/Doctor/DoctorServiceRequestController.php` — lampiran dokter
- `app/Models/ServiceRequest.php` — relasi lampiran + jenis kebutuhan baru
- `routes/api.php`, `routes/web.php`
- view admin/dokter service request — galeri foto

### Android baru
- `service/MedicationReminderScheduler.kt`
- `service/MedicationReminderReceiver.kt`

### Android diubah
- `data/model/Models.kt` — refund, deep link notifikasi, lampiran, resep, ulasan klinik
- `data/remote/ApiService.kt`, repository terkait
- `ui/screens/booking/BookingsScreen.kt` — refresh tunai, refund, kontak, kalender/share, ulasan
- `ui/screens/booking/RefundProofCard.kt` — kartu dan pratinjau bukti transfer refund
- `ui/screens/booking/BookingViewModel.kt` — ulasan klinik
- `ui/screens/booking/InvoiceCenter.kt` — filter & status refund
- `ui/screens/home/HomeScreen.kt` — chip bisa ditekan
- `ui/screens/notification/NotificationsScreen.kt` — deep link layanan/Pet Shop
- `ui/screens/servicerequest/*` — unggah foto, jenis kebutuhan baru
- `ui/screens/medicalrecord/MedicalRecordsScreen.kt` — pengingat obat, checklist, aksi layanan, unduh PDF dengan notifikasi
- `util/MedicalRecordPortalFiles.kt` — nama berkas unik + notifikasi Buka/Bagikan (detail: `docs/testing/MEDICAL_RECORD_PDF_NOTIFICATION.md`) — pengingat obat, checklist, tindakan lanjutan, privasi lengkap
- `ui/screens/settings/HelpSupportScreen.kt` — jalur darurat
- `ui/screens/discovery/ClinicDetailScreen.kt` + ViewModel — ulasan pengalaman
- `ui/navigation/PetHealNavHost.kt`, `Screen.kt`
- `AndroidManifest.xml` — receiver pengingat obat

---

## 4. Keputusan desain yang disengaja

1. **Pengingat obat lokal, bukan server.** Tidak perlu antrean worker dan tetap
   bekerja tanpa jaringan. Alarm memakai `setInexactRepeating` agar tidak
   meminta izin alarm eksak.
2. **Checklist kontrol lokal.** Itemnya administratif, bukan instruksi medis,
   sehingga aman disimpan perangkat.
3. **Tanya dokter, resep ulang, dan dokumen memakai Permintaan Layanan.**
   Ini menjaga audit trail, persetujuan klinik, dan harga tetap di satu alur.
   Bukan chat real-time.
4. **Ulasan klinik terpisah dari ulasan dokter.** `clinics.rating` tetap milik
   dokter; pengalaman klinik punya tabel dan rata-rata sendiri.
5. **Lampiran permintaan layanan privat.** Tidak ada URL publik permanen;
   pemilik, admin klinik, dan dokter berwenang memakai endpoint berautentikasi.
6. **Multi-hewan masih sekuensial.** Tombol membuka booking baru dengan klinik
   yang sama. Satu invoice untuk beberapa hewan belum didukung.

---

## 5. Yang belum dikerjakan (jangan diklaim selesai)

1. **Akun caregiver dengan izin baca terbatas.** Membutuhkan tabel relasi,
   undangan, penerimaan, dan perubahan otorisasi di seluruh endpoint hewan.
   Belum dikerjakan agar tidak membuka data medis tanpa persetujuan yang sah.
2. **Satu checkout untuk beberapa hewan.** Booking masih satu hewan per invoice.
3. **Chat dokter real-time / thread.** Saat ini memakai Permintaan Layanan.
4. **Passport vaksin otomatis PDF.** Saat ini klinik menerbitkan lewat permintaan
   layanan `vaccination_certificate`.

---

## 6. Verifikasi

- Backend suite: **679 passed, 4.220 assertions**.
- Test baru `OwnerFlowGapTest`: refund, deep link notifikasi, privasi lampiran,
  ulasan klinik.
- Android `assembleDebug`: berhasil.
- Android `testDebugUnitTest` + `lintDebug`: berhasil.
- Emulator: kartu kontak, kalender, bagikan, dan pengingat obat tidak terpotong.

### Perintah verifikasi ulang

```bash
cd PetHeal_Backend
DB_DATABASE=pet_heal_test php artisan test

cd ../PetHeal_Android
./gradlew assembleDebug testDebugUnitTest lintDebug
```
