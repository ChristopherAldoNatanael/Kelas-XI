# OFFLINE CACHE (Android) — PetHeal

> Menjawab satu masalah lapangan: klinik sering berada di area sinyal lemah.
> Sebelumnya, daftar hewan/booking/rekam medis menjadi layar kosong saat
> koneksi gagal. Sekarang data terakhir tetap tampil dengan penanda jelas.

---

## 1. Perilaku yang dilihat pengguna

| Keadaan | Yang terjadi |
|---|---|
| Online | Data dimuat dari server, lalu snapshot disimpan |
| Offline / gagal | Snapshot terakhir ditampilkan + banner kuning: "Menampilkan data tersimpan per <tanggal>" |
| Belum pernah online | Tetap muncul pesan error seperti biasa |
| Logout | Seluruh snapshot dihapus (tidak bocor ke akun berikutnya) |
| Data berubah bentuk | Snapshot lama dibuang otomatis, bukan crash |

Banner hanya muncul bila data **memang dari cache**, jadi data baru tidak pernah
disamarkan sebagai data lama.

---

## 2. Yang di-cache

| Key | Isi | Layar |
|---|---|---|
| `pets` | Daftar hewan | Tab **Hewan** |
| `bookings_upcoming` | Booking terdekat | Repository (siap dipakai layar) |
| `medical_records` | Seluruh riwayat medis | Repository |
| `medical_records_pet_<id>` | Riwayat medis satu hewan | Tab **Rekam Medis** |

---

## 3. Berkas yang terlibat

| Berkas | Peran |
|---|---|
| `data/local/OfflineCache.kt` | `OfflineFileStore` (tulis/baca atomik) + `OfflineCache` (Gson) |
| `data/repository/PetRepository.kt` | Simpan saat sukses, fallback saat gagal |
| `data/repository/BookingRepository.kt` | Idem untuk booking terdekat |
| `data/repository/MedicalRecordRepository.kt` | Idem untuk rekam medis (semua & per hewan) |
| `data/repository/AuthRepository.kt` | `Result.Success(fromCache, cachedAt)` + hapus cache saat logout |
| `ui/components/OfflineCacheBanner.kt` | Banner + format waktu Indonesia |
| `ui/screens/pet/PetsScreen.kt` | Menampilkan banner |
| `ui/screens/medicalrecord/MedicalRecordsScreen.kt` | Menampilkan banner |
| `test/.../OfflineFileStoreTest.kt` | 5 unit test (JVM) |
| `androidTest/.../SecurityAndCacheInstrumentedTest.kt` | Uji tulis/baca di `filesDir` perangkat |

---

## 4. Kenapa bukan Room

Room dipilih bila butuh query relasional offline (filter, pencarian, join).
Kebutuhan PetHeal hanya **snapshot per layar**:

- satu berkas JSON per key, ditulis atomik (`.tmp` → `rename`),
- bentuk data berubah → entri lama dibuang, tanpa migrasi skema,
- ukuran kecil, tidak perlu index.

Bila nanti kebutuhan berubah (mis. pencarian offline riwayat medis), Room bisa
ditambahkan tanpa mengubah kontrak `OfflineCache` (cukup ganti implementasi
`OfflineFileStore`).

---

## 5. Aturan saat menambah layar offline baru

1. Pilih key unik di `OfflineCache.Companion` (jangan menaruh string di layar).
2. Di repository: simpan `offlineCache.save(KEY, data)` **hanya setelah** respons
   sukses.
3. Di cabang gagal/exception: `cachedX() ?: Result.Error(...)` — jangan pernah
   menelan error bila cache kosong.
4. Teruskan `fromCache` & `cachedAt` ke state UI, lalu tampilkan
   `OfflineCacheBanner`.
5. Tambah test unit untuk logika cache baru (bukan untuk layarnya).

---

## 6. Batasan yang disengaja

- **Tidak ada tulis offline** (booking/pembayaran saat offline). Menyimpan
  transaksi uang secara lokal berisiko ganda/mangkir; sengaja ditolak.
- Snapshot tidak dienkripsi. Isinya data yang tampil di layar (nama hewan,
  ringkasan kunjungan), tersimpan di sandbox aplikasi. Token sesi tetap
  dienkripsi terpisah (`TokenCipher`, Android Keystore).
- Cache tidak dibatasi ukuran, tetapi isinya hanya beberapa KB per akun dan
  dihapus saat logout.

---

## 7. Verifikasi

```powershell
cd "C:\Kelas XI RPL\UJI KOMPETENSI\PetHeal_Android"
.\gradlew testDebugUnitTest --tests "com.christopheraldoo.petheal.OfflineFileStoreTest"
.\gradlew connectedDebugAndroidTest     # butuh emulator/perangkat
```

Uji manual: buka daftar hewan (masih online) → aktifkan mode pesawat → tarik
untuk memuat ulang → banner kuning harus muncul dengan data yang sama.
