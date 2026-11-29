# Akses Keluarga (Pengasuh) — Implementasi dan Handoff

Status: 29 November 2026  
Ruang lingkup: backend API + aplikasi Android pemilik/pengasuh  
Dokumen terkait: `docs/testing/OWNER_FLOW_IMPLEMENTATION.md`

---

## 1. Keputusan desain

Pengasuh **bukan role akun**. Satu akun tetap `user`. Izin diberikan per hewan
melalui tabel `pet_caregivers`, sehingga orang yang sama bisa menjadi:

- pemilik penuh untuk hewan sendiri;
- pengasuh terbatas untuk hewan milik orang lain.

Alasan:

1. Role global akan membuat satu akun tidak bisa menjadi pemilik dan pengasuh
   sekaligus.
2. Pemilik harus bisa mencabut izin hanya untuk satu hewan tanpa mengubah akun.
3. Kewajiban medis dan pembayaran tetap melekat pada pemilik hewan.

---

## 2. Matriks izin

| Kemampuan | Pemilik | Pengasuh `schedule_only` | Pengasuh `schedule_and_care` |
|---|---:|---:|---:|
| Melihat profil hewan | Ya | Ya | Ya |
| Melihat daftar booking hewan | Ya | Ya | Ya |
| Check-in / membawa hewan | Ya | Ya | Ya |
| Melihat nominal, metode, dan status pembayaran | Ya | **Tidak** | **Tidak** |
| Melihat rekam medis penuh | Ya | **Tidak** | **Tidak** |
| Melihat ringkasan perawatan (obat, kontrol, klinik) | Ya | **Tidak** | Ya |
| Riwayat berat & vaksinasi | Ya | **Tidak** | Ya |
| Mengubah profil hewan | Ya | Tidak | Tidak |
| Mengundang / mengubah / mencabut pengasuh | Ya | Tidak | Tidak |
| Melihat/ mengelola pembayaran | Ya | Tidak | Tidak |
| Menghentikan akses sendiri | — | Ya | Ya |

Catatan: pengasuh dapat melihat jadwal dan membantu check-in, tetapi
**check-in hanya untuk booking yang sudah ada**. Pengasuh tidak dapat membuat
booking baru atas nama pemilik.

---

## 3. Alur pengguna

### Pemilik mengundang

1. **Hewan → pilih hewan → Akses Keluarga**
2. Isi email akun PetHeal pengasuh.
3. Pilih salah satu:
   - **Jadwal & check-in**
   - **Jadwal, check-in & panduan** (termasuk daftar obat dan jadwal kontrol)
4. **Kirim Undangan**.

Undangan berlaku 14 hari. Maksimal 5 pengasuh aktif/menunggu per hewan.
Email harus sudah terdaftar; pemilik tidak bisa mengundang dirinya sendiri.

### Pengasuh menerima

1. Notifikasi `caregiver_invitation` → **Akses Keluarga**, atau
2. **Profil → Akses Keluarga**.
3. Kartu undangan menampilkan hewan, pemilik, dan izin yang diminta.
4. **Terima Undangan** atau **Tolak**.

Setelah diterima, hewan muncul di tab **Hewan** dengan label
“Akses keluarga · jadwal & perawatan” dan nama pemilik.

### Pemilik mencabut / pengasuh berhenti

- Pemilik: kartu pengasuh → **Cabut akses**.
- Pengasuh: kartu hewan → **Hentikan**.
- Akses langsung hilang pada request berikutnya karena server selalu membaca
  tabel, bukan cache token.

---

## 4. Kontrak API

Semua endpoint memakai `auth:sanctum` dan mengembalikan `success`, `message`,
`data` seperti endpoint lain.

| Method | Path | Akses | Keterangan |
|---|---|---|---|
| GET | `/api/pets/{petId}/caregivers` | pemilik | Daftar pengasuh + batas kuota |
| POST | `/api/pets/{petId}/caregivers` | pemilik | Undang berdasarkan email |
| PATCH | `/api/pets/{petId}/caregivers/{id}` | pemilik | Ubah izin |
| DELETE | `/api/pets/{petId}/caregivers/{id}` | pemilik | Cabut akses |
| GET | `/api/caregivers/invitations` | pengasuh | Undangan masuk + hewan aktif |
| POST | `/api/caregivers/invitations/{id}/accept` | pengasuh | Terima undangan |
| POST | `/api/caregivers/invitations/{id}/decline` | pengasuh | Tolak undangan |
| DELETE | `/api/caregivers/{id}` | pengasuh | Hentikan akses sendiri |
| GET | `/api/pets/{petId}/care-summary` | pemilik / `schedule_and_care` | Ringkasan non-diagnostik |

### Bentuk data penting

`GET /api/pets` dan `GET /api/pets/{id}` menambahkan:

```json
"is_caregiver": true,
"caregiver_permission": "schedule_and_care",
"owner_name": "Nama Pemilik"
```

Untuk pengasuh, `medical_records` dan `bookings` di profil hewan selalu kosong.

`GET /api/bookings` dan `GET /api/bookings/{id}` menambahkan:

```json
"is_caregiver_booking": true,
"caregiver_permission": "schedule_only",
"owner_name": "Nama Pemilik"
```

Untuk pengasuh, kolom berikut dikirim `null`:
`total_amount`, `paid_amount`, `remaining_amount`, `payment_method`,
`refunded_amount`, `refund_pending_amount`. Relasi `medical_record` juga `null`.

`care-summary` hanya mengirim:

```json
{
  "pet": { "id": 1, "name": "Mochi", "owner_name": "..." },
  "permission": "schedule_and_care",
  "record_id": 12,
  "finalized_at": "...",
  "next_visit_date": "2026-12-02",
  "next_visit_time": "10:00",
  "doctor_name": "...",
  "clinic": { "id": 3, "name": "...", "phone": "..." },
  "prescriptions": [
    {
      "medicine_name": "...",
      "dose": "...",
      "frequency": "...",
      "duration_days": 5,
      "instruction": "...",
      "quantity": 10,
      "unit": "tablet"
    }
  ]
}
```

Tidak ada diagnosis, hasil lab, catatan SOAP, atau nominal pembayaran.

---

## 5. Berkas utama

### Backend

| Berkas | Peran |
|---|---|
| `database/migrations/2026_11_29_000003_create_pet_caregivers_table.php` | Tabel izin per hewan |
| `app/Models/PetCaregiver.php` | Status, izin, label, masa berlaku |
| `app/Support/PetAccess.php` | Satu-satunya sumber kebenaran akses hewan |
| `app/Http/Controllers/Api/PetCaregiverController.php` | Undang, terima, tolak, cabut, ringkasan |
| `app/Services/FCMService.php` | `sendCaregiverInvitation`, `sendCaregiverUpdate` |
| `app/Http/Controllers/Api/PetController.php` | Daftar/detail hewan sadar pengasuh |
| `app/Http/Controllers/Api/BookingController.php` | Booking sadar pengasuh + penyembunyian nominal |
| `app/Http/Controllers/Api/WeightRecordController.php` | Riwayat berat hanya `schedule_and_care` |
| `app/Http/Controllers/Api/VaccinationController.php` | Vaksinasi hanya `schedule_and_care` |
| `routes/api.php` | 9 route pengasuh |
| `tests/Feature/PetCaregiverTest.php` | 7 test, 49 assertion |

Jangan menyalin query izin ke controller baru. Gunakan `PetAccess`.

### Android

| Berkas | Peran |
|---|---|
| `data/repository/CaregiverRepository.kt` | Semua panggilan pengasuh |
| `ui/screens/caregiver/PetCaregiversViewModel.kt` | State pengelolaan oleh pemilik |
| `ui/screens/caregiver/PetCaregiversScreen.kt` | Layar pemilik |
| `ui/screens/caregiver/CaregiverHubViewModel.kt` | State undangan/akses pengasuh |
| `ui/screens/caregiver/CaregiverHubScreen.kt` | Pusat pengasuh |
| `ui/screens/pet/PetsViewModel.kt` | Memuat `care-summary` hanya untuk pengasuh |
| `ui/screens/pet/PetsScreen.kt` | Label “Dibagikan”, kartu panduan, sembunyikan aksi pemilik |
| `ui/screens/profile/ProfileScreen.kt` | Pintu masuk **Akses Keluarga** |
| `ui/navigation/Screen.kt` | `PetCaregivers`, `CaregiverHub` |
| `ui/navigation/PetHealNavHost.kt` | Dua route baru + deep link notifikasi |

---

## 6. Keputusan UI/UX

- Istilah pengguna: **pengasuh**, **Akses Keluarga**, **izin**. Tidak ada kata
  “role”, “permission”, atau kode status mentah di layar.
- Di bawah kolom email ada petunjuk kecil: **“Pastikan email sudah terdaftar
  di aplikasi PetHeal.”** Agar pengguna tidak mengira undangan bisa dikirim ke
  email biasa.
- Hanya dua pilihan izin, masing-masing menjelaskan akibatnya. Tidak ada
  matriks centang yang membingungkan.
- Kartu privasi selalu tampil di layar pemilik: rekam medis, diagnosis, dan
  pembayaran tidak dibagikan.
- Pengasuh melihat label pemilik pada setiap hewan, sehingga tidak bingung
  mengapa hewan tersebut ada di akunnya.
- Aksi pemilik (ubah profil, riwayat, tambah berat/vaksin, hapus hewan)
  disembunyikan untuk pengasuh; server tetap menolak bila dipanggil langsung.
- Notifikasi pengasuh membuka **Akses Keluarga**, bukan detail hewan, agar
  undangan bisa langsung diterima/ditolak.

---

## 7. Keamanan dan audit

Setiap perubahan menulis `AuditLog`:

- `pet.caregiver.invite`
- `pet.caregiver.permission`
- `pet.caregiver.revoke`
- `pet.caregiver.accept`
- `pet.caregiver.decline`
- `pet.caregiver.leave`

Perlindungan yang sudah diuji:

- pengasuh mendapat 404 saat membuka pengelolaan pengasuh, mengubah profil
  hewan, atau membuka hewan yang tidak dibagikan;
- pengasuh tidak dapat melihat nominal pembayaran pada daftar maupun detail
  booking;
- `schedule_only` mendapat 404 pada ringkasan perawatan;
- pencabutan langsung berlaku pada request berikutnya;
- undangan kedaluwarsa tidak muncul dan tidak dapat diterima.

Yang belum ada (bila dibutuhkan nanti):

- batas laju khusus per email undangan (saat ini memakai `throttle:api`);
- audit pembacaan `care-summary` (saat ini hanya perubahan yang diaudit);
- persetujuan ulang otomatis ketika pemilik mengganti izin.

---

## 8. Verifikasi

Perintah yang sudah dijalankan:

```bash
# Backend
DB_DATABASE=pet_heal_test php artisan migrate --force
php artisan test --filter=PetCaregiverTest
php artisan test --filter="PetCaregiverTest|OwnerFlowGapTest|PayAtClinicBookingTest"
php artisan test          # suite penuh

# Android
gradlew assembleDebug
gradlew testDebugUnitTest
gradlew lintDebug
```

Hasil terakhir:

- `PetCaregiverTest`: **7 passed, 49 assertions**
- gabungan pengasuh + flow pemilik + bayar di tempat: **14 passed, 80 assertions**
- Android `assembleDebug`, `testDebugUnitTest`, `lintDebug`: **BUILD SUCCESSFUL**
- Diuji di emulator Pixel 7 API 35:
  - pemilik membuka **Akses Keluarga**, melihat 1 aktif + 1 menunggu,
    formulir undangan, dan kartu pengasuh;
  - pengasuh melihat undangan Bruno QA dan hewan aktif Mochi QA;
  - pengasuh membuka profil Mochi: tidak ada tombol ubah/riwayat/tambah/hapus,
    kartu “Panduan perawatan” tampil, dan tidak ada crash.

---

## 9. Batas yang diketahui

1. Undangan hanya lewat email akun PetHeal. Belum ada tautan undangan yang bisa
   dibagikan via WhatsApp.
2. Pengasuh belum bisa membuat booking baru; hanya mengelola booking yang sudah
   dibuat pemilik.
3. Ringkasan perawatan memakai rekam medis final terbaru. Bila belum ada rekam
   medis final, kartu menampilkan “Belum ada obat aktif”.
4. Pengingat obat tetap milik pemilik (disimpan lokal di perangkat pemilik).
   Pengasuh dengan izin panduan melihat daftar obat, bukan pengingat otomatis.
5. Satu hewan maksimal 5 pengasuh aktif/menunggu.
6. Belum ada halaman admin untuk melihat seluruh pengasuh lintas hewan; audit
   log sudah mencatat semua perubahan.

---

## 10. Langkah berikutnya yang disarankan

1. UAT dengan dua akun nyata: undang, terima, check-in, cabut, lalu pastikan
   akses hilang pada layar pengasuh tanpa logout.
2. Tambahkan tautan undangan (token sekali pakai) bila pemilik sering mengundang
   lewat WhatsApp.
3. Pertimbangkan audit pembacaan `care-summary` untuk kepatuhan PDP.
4. Bila diperlukan, tambahkan notifikasi pengingat kontrol untuk pengasuh dengan
   izin `schedule_and_care` — bukan pengingat obat.
