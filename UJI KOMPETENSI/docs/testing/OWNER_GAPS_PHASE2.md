# Gap Pemilik — Fase 2 (Selesai)

Tanggal: 29 November 2026  
Cakupan: gap 7, 10, 11, 12 dari `ANDROID_OWNER_REMAINING_GAPS.md`.  
Gap 8 (satu invoice beberapa hewan) dan 9 (chat real-time) **belum** dikerjakan.

Dokumen ini untuk agen berikutnya: perilaku, file, kontrak API, dan batas yang
tidak boleh dilanggar.

---

## 1. Hasil laboratorium (gap 7)

### Perilaku

- Pemilik membuka **Profil → Hasil laboratorium**.
- Hanya hasil berstatus `verified`, `corrected`, atau `legacy` yang tampil.
- Hasil `pending`, `preliminary`, `cancelled`, atau `voided_at` tidak pernah
  dikirim ke aplikasi.
- Hasil hewan orang lain tidak ikut, karena endpoint memakai
  `PetAccess::ownedPetIds()`.
- Pengasuh tidak diberi akses: hasil laboratorium bagian dari rekam medis.
- Nilai abnormal diberi label awam: **Tinggi**, **Rendah**, **Abnormal**.
  Warna tidak menjadi satu-satunya penanda; teks label selalu ada.
- Notifikasi `lab_result_ready` dikirim ke pemilik setelah dokter memverifikasi
  hasil. Notifikasi tidak memuat nilai atau diagnosis.

### API

`GET /api/lab-results` (auth sanctum, pemilik)

```json
{
  "success": true,
  "data": [
    {
      "order_id": 12,
      "record_id": 151,
      "record_number": null,
      "visit_date": "2026-11-29",
      "pet": { "id": 1700, "name": "Mochi", "species": "Cat" },
      "clinic": { "id": 4, "name": "Klinik PetHeal Pusat" },
      "doctor_name": "Rani",
      "ordered_at": "...",
      "verified_at": "...",
      "priority": "routine",
      "has_abnormal": true,
      "items": [
        {
          "id": 1,
          "test_name": "Darah Lengkap",
          "parameter": "Hemoglobin",
          "value": "9.1",
          "unit": "g/dL",
          "reference_range": "12-18",
          "flag": "low",
          "status": "verified",
          "resulted_at": "...",
          "verified_at": "...",
          "notes": null
        }
      ]
    }
  ]
}
```

### File

Backend:

- `app/Http/Controllers/Api/OwnerLabResultController.php`
- `routes/api.php`
- `app/Services/FCMService.php` (`sendLabResultReady`)
- `app/Services/LabOrderService.php` (notifikasi setelah verifikasi)

Android:

- `data/model/Models.kt` (`LabResultItem`, `LabResultOrder`, `LabResultsResponse`)
- `data/remote/ApiService.kt` (`getLabResults`)
- `data/repository/LabResultRepository.kt`
- `ui/screens/lab/LabResultsViewModel.kt`
- `ui/screens/lab/LabResultsScreen.kt`
- `ui/navigation/Screen.kt`, `PetHealNavHost.kt`
- `ui/screens/profile/ProfileScreen.kt`
- `ui/screens/notification/NotificationsScreen.kt`

Tes: `tests/Feature/OwnerLabResultTest.php` (hasil preliminary & hewan lain tidak
bocor).

### Jangan diubah

- Jangan menampilkan hasil preliminary ke pemilik. Itu nilai yang belum
  diverifikasi dan bisa berubah.
- Jangan memberi akses ke pengasuh.
- Jangan mengirim nilai laboratorium di teks notifikasi.

---

## 2. Sertifikat vaksin sekali klik (gap 10)

### Perilaku

- Tombol **Sertifikat** muncul di kartu Vaksinasi pada profil hewan bila ada
  minimal satu vaksinasi.
- PDF dibuat server, bukan disusun di perangkat.
- Nama berkas unik: `SertifikatVaksin-{NamaHewan}-{yyyyMMdd-HHmm}.pdf`.
- Android menyimpan ke `Downloads/PetHeal`, lalu menampilkan notifikasi dengan
  aksi **Buka** dan **Bagikan**.
- Bila belum ada vaksinasi, server menjawab `422` dengan pesan Indonesia.
- Pemilik dan pengasuh `schedule_and_care` boleh mengunduh karena data vaksin
  memang bagian dari ringkasan perawatan mereka. Pengasuh `schedule_only` tidak.

### API

`GET /api/pets/{petId}/vaccination-certificate`

- `200` → `application/pdf`
- `404` → hewan bukan milik/akses pengguna
- `422` → belum ada data vaksinasi

### File

Backend:

- `app/Http/Controllers/Api/VaccinationController.php` (`certificate`)
- `routes/api.php`
- `resources/views/medical-records/vaccination-certificate.blade.php`

Android:

- `ApiService.kt` (`downloadVaccinationCertificate`, `@Streaming`)
- `PetRepository.kt`
- `PetsViewModel.kt` (`downloadVaccinationCertificate`, `consume...`)
- `PetsScreen.kt` (tombol + simpan + Toast)
- `util/MedicalRecordPortalFiles.kt` (`vaccinationCertificateFileName`,
  `saveVaccinationCertificate`)

Tes: `tests/Feature/VaccinationCertificateTest.php` (PDF valid, 422 tanpa data,
404 pemilik lain) dan `MedicalRecordPdfNameTest` (nama unik).

### Jangan diubah

- Sertifikat bukan surat resmi karantina. Teks disclaimer di view harus tetap.
- Jangan memakai nama berkas tetap; harus ada stempel waktu agar tidak menimpa
  berkas lama dan muncul sebagai berkas terbaru di pemilih WhatsApp/email.
- Jangan menambahkan tanda tangan/stempel palsu.

---

## 3. Kunci rekam medis (gap 11)

### Perilaku

- **Profil → Privasi & Keamanan → Kunci rekam medis**.
- Default mati; pemilik memilih sendiri.
- Bila aktif, membuka tab Rekam Medis meminta sidik jari atau PIN/pola/password
  perangkat.
- Daftar rekam medis **tidak dirender** sebelum autentikasi berhasil, jadi tidak
  ada data yang sempat terlihat di belakang dialog.
- Bila perangkat belum punya biometrik/PIN, saklar nonaktif dan menjelaskan
  caranya di pengaturan Android.
- Tidak ada data biometrik yang disimpan aplikasi. Tidak ada kunci buatan
  aplikasi.

### File

- `app/build.gradle.kts` (`androidx.biometric:biometric:1.1.0`)
- `MainActivity.kt` (`FragmentActivity`, syarat BiometricPrompt)
- `data/local/PreferencesManager.kt` (`medicalRecordLockEnabled`)
- `ui/screens/settings/SettingsViewModel.kt`
- `ui/screens/settings/PrivacySecurityScreen.kt`
- `util/BiometricLock.kt`
- `ui/screens/medicalrecord/MedicalRecordsViewModel.kt`
- `ui/screens/medicalrecord/MedicalRecordsScreen.kt` (`MedicalRecordsLocked`)

### Jangan diubah

- Jangan menampilkan daftar rekam medis di belakang tirai kunci.
- Jangan menyimpan PIN/password pengguna.
- Jangan memaksa kunci pada pengguna yang perangkatnya tidak mendukung; saklar
  harus jujur nonaktif.

---

## 4. Bukti refund Pet Shop (gap 12)

### Perilaku

- Admin mengonfirmasi refund Pet Shop dan dapat mengunggah bukti transfer
  (JPG/PNG/WebP/PDF, maks. 5 MB).
- Bukti hanya disimpan bila hasil refund `succeeded`; refund gagal tidak punya
  bukti menggantung.
- Pembeli melihat kartu **Bukti transfer dari klinik** di detail pesanan,
  dengan pratinjau gambar atau membuka PDF lewat penampil perangkat.
- `proof_path` dan data internal tidak pernah dikirim ke aplikasi.

### API

`GET /api/pet-shop/orders/{id}` (detail, milik pembeli) menambahkan:

```json
"refund_proofs": [
  {
    "id": 3,
    "amount": 100000,
    "method": "transfer",
    "method_label": "Transfer bank",
    "reference": "RFD-...",
    "reason": "Pesanan ditolak klinik.",
    "proof_url": "http://.../storage/refund-proofs/...",
    "proof_type": "image",
    "created_at": "..."
  }
]
```

### File

Backend:

- `database/migrations/2026_11_29_152448_add_proof_to_payment_refunds.php`
- `app/Models/PaymentRefund.php` (`proof_path`, `proof_type`, `proofUrl`)
- `app/Http/Controllers/Admin/PetShopOrderController.php` (`confirmRefund`)
- `resources/views/admin/pet-shop/orders/show.blade.php`
- `app/Http/Controllers/Api/PetShopOrderController.php` (`refund_proofs`)

Android:

- `data/model/PetShopModels.kt` (`refundProofs`)
- `ui/screens/petshop/PetShopOrderDetailScreen.kt` (`RefundProofCard`)
- `ui/screens/booking/RefundProofCard.kt` (dipakai ulang)

Tes: `PetShopTest::test_order_detail_exposes_refund_transfer_proof_for_owner`.

### Jangan diubah

- Jangan mengirim `proof_path` ke aplikasi.
- Jangan menyimpan bukti untuk refund `failed`.
- Jangan menganggap unggah bukti sebagai perubahan status; status tetap dari
  konfirmasi refund di server.

---

## 5. Sisa pekerjaan

### Gap 8 — satu invoice beberapa hewan

Belum dikerjakan. Ini bukan sekadar tampilan: satu pembayaran Midtrans harus
bisa mengikat beberapa booking, dengan alokasi nominal, pembatalan sebagian,
dan refund per booking. Jangan membuat tombol "Bayar semua" yang hanya membuka
Snap berulang; itu bukan satu invoice dan menyulitkan rekonsiliasi.

### Gap 9 — chat dokter real-time

Belum dikerjakan. Alur yang ada adalah Permintaan Layanan (audit trail, harga,
persetujuan klinik). Chat real-time memerlukan keputusan produk tentang siapa
yang menjawab, jam layanan, penyimpanan pesan, dan retensi. Jangan menambahkan
chat palsu yang hanya menyimpan pesan di perangkat.

---

## Verifikasi

- Backend full suite: **699 passed, 4.333 assertions**.
- Android: `assembleDebug`, `testDebugUnitTest`, `lintDebug` —
  **BUILD SUCCESSFUL**.
- Migrasi dijalankan di DB utama dan `pet_heal_test`.
