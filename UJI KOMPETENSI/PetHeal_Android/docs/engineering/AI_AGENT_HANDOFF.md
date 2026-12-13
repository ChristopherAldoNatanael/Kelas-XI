# AI Agent Handoff — PetHeal Android

> **Baca ini dulu sebelum menyentuh kode.** Dokumen ini merangkum keadaan
> proyek setelah putaran 3 (2026-12-13), apa yang sudah/belum dikerjakan, dan
> jebakan yang harus dihindari. Diperbarui: 2026-12-13 (putaran 4).

---

## 1. Ringkasan 60 detik

- Aplikasi pasien/pemilik hewan, Kotlin + Compose + Hilt + Retrofit, terhubung
  ke backend Laravel multi-klinik.
- 203 berkas Kotlin utama (±69.900 baris), 45 destinasi navigasi, 139 endpoint,
  23 repository, 37 ViewModel.
- **Gerbang kualitas saat ini:** `assembleDebug` ✅, `assembleRelease` ✅,
  `testDebugUnitTest` **209 tes** / 0 gagal ✅, `connectedDebugAndroidTest`
  **41 tes** ✅, `lintDebug` 0 error / 99 warning ✅,
  `tools/check_design_system.sh` ✅ (512/1300/175/337).
- Modul `:benchmark` **terkompilasi**, angka runtime **belum ada**.
- **Kesenjangan terbesar:** belum ada tes yang menjalankan Activity + Hilt +
  backend palsu end-to-end; dua layar detail masih ~1.700–1.900 baris.

---

## 2. Apa yang berubah pada 2026-12-13 (ringkas)

Keamanan (semua sudah diverifikasi build+lint, sebagian lewat tes):
1. Token snapshot cold-start dienkripsi (SEC-01).
2. `AccountDataJanitor` + jalur 401 membersihkan semua data akun (SEC-02).
3. `MedicalRecordAccessGate` di semua jalur rekam medis (SEC-03).
4. Host Snap per build type + validasi redirect (SEC-04/FUN-10).
5. `.gitignore` melindungi keystore & password (SEC-05).
6. WebView pembayaran dihardening + klasifikasi URL ketat (SEC-06).
7. Notifikasi `VISIBILITY_PRIVATE` (SEC-07).

Fungsional: guard kirim-ganda booking & pembayaran, pengingat obat tahan reboot
+ routing benar, pemulihan form booking setelah proses mati, izin media dihapus,
`AppSettings` sadar versi.

UI: nav ikon-saja pada font scale besar (terverifikasi di perangkat), portrait
policy, CTA ganda dihapus, teks profil tidak terpotong, rail kategori diperbaiki,
kartu gradien dihapus.

Build: plugin Sentry Gradle dihapus (menblokir `assembleRelease`), `-dontwarn`
API 35, `androidx.exifinterface`.

Putaran 2 (2026-12-13):
8. **Compose UI test** didirikan: seam stateless `MedicalRecordGateContent`,
   tag stabil, 4 kelas UI (18 kasus) + 2 kelas instrumentasi baru, job CI
   emulator.
9. **`BookingsScreen.kt` 4.269 → 1.618 baris** (detail & pembuatan dipindah);
   perilaku tidak berubah, 31 fungsi diperiksa.
10. **Cache foto** diperbaiki dengan `PhotoVersionStore` (`?v=`), di-bump
    setelah unggah sukses dan dibersihkan saat logout.
11. **Mapping Sentry** diunggah CI via `sentry-cli` + `SENTRY_PROGUARD_UUID`.
12. **Pengingat obat diverifikasi di perangkat** (alarm `dumpsys`, persistensi,
    `rescheduleAll`, cancel).
13. **Desain**: 20 radius → token, 17 teks → 11sp, baseline ratchet turun.

Putaran 3 (2026-12-13):
14. **Tes ViewModel & repository**: 43 tes baru (login, booking, pembayaran,
    kontrak PaymentRepository, certificate pinning) → 209 unit test.
15. **`PetsScreen` 3.242 → 643** (+ detail 1.661, form 1.145);
    **`MedicalRecordsScreen` 2.899 → 1.107** (+ detail 1.898, dipisah per blok).
16. **Privasi ekspor**: `ExportLedger` + aksi "Hapus dokumen yang pernah
    diekspor" + pembersihan metadata saat logout.
17. **TLS wajib di rilis** + dukungan certificate pinning opsional
    (`CERTIFICATE_PINS`, `CERTIFICATE_PIN_HOST`).
18. **Modul `:benchmark`** (cold start, geser Login) + varian `benchmark`.
19. **`profileinstaller` 1.4.1** (1.3.x gagal di Android 15+).

Lihat `CHANGELOG.md` untuk tabel lengkap (berkas + alasan).

---

## 3. Aturan yang tidak boleh dilanggar

1. **Jangan** menulis token mentah ke SharedPreferences/berkas/log. Selalu
   `TokenCipher`.
2. **Jangan** menambah jalur baca rekam medis tanpa `MedicalRecordAccessGate`.
3. **Jangan** mempercayai nominal/status pembayaran dari klien atau URL; server
   yang menentukan.
4. **Jangan** mengubah `PaymentWebViewPolicy` menjadi pencocokan substring
   ("success"/"berhasil") — itu regresi keamanan yang sudah diperbaiki.
5. **Jangan** mengembalikan izin `READ_MEDIA_IMAGES`/`READ_EXTERNAL_STORAGE`
   (picker tidak butuh izin).
6. **Jangan** menaikkan baseline `tools/design_system_baseline.txt` kecuali
   jumlah pelanggaran benar-benar turun karena migrasi.
7. **Jangan** menambah suppression lint baru tanpa komentar alasan yang jelas.
8. **Jangan** menghapus pembersihan di `AccountDataJanitor` atau memanggil
   `offlineCache.clear()` sendiri di jalur logout baru.

---

## 4. Peta berkas penting

| Kebutuhan | Berkas |
|---|---|
| Navigasi & gating sesi | `ui/navigation/PetHealNavHost.kt`, `Screen.kt`, `NavigationViewModel.kt` |
| Header & cache jaringan | `data/remote/NetworkInterceptor.kt`, `di/AppModule.kt` |
| Token & preferensi | `data/local/PreferencesManager.kt`, `TokenCipher.kt` |
| Pembersihan akun | `data/local/AccountDataJanitor.kt`, `data/repository/AuthRepository.kt` |
| Rekam medis terkunci | `ui/security/MedicalRecordAccess.kt`, `MedicalRecordAccessGate.kt` |
| Pembayaran | `ui/screens/payment/PaymentScreen.kt`, `PaymentResultScreens.kt`, `PaymentWebViewPolicy.kt`, `ui/screens/petshop/PetShopPaymentWebView.kt` |
| Booking | `ui/screens/booking/BookingViewModel.kt`, `BookingsScreen.kt`, `BookingSubmitPolicy.kt` |
| Pengingat obat | `service/MedicationReminderScheduler.kt`, `MedicationReminderStore.kt`, `MedicationReminderReceiver.kt` |
| Desain | `ui/theme/*`, `ui/components/*`, `tools/check_design_system.sh` |
| Dokumentasi | `docs/engineering/*` |

---

## 5. Cara memverifikasi (jangan percaya tanpa menjalankan)

```bash
cd PetHeal_Android
./gradlew assembleDebug testDebugUnitTest --offline
./gradlew connectedDebugAndroidTest          # 41 tes, butuh perangkat
./gradlew :benchmark:assembleBenchmark       # cek modul benchmark (cepat)
./gradlew assembleRelease --offline          # R8, ±9,5 MB
./gradlew lintDebug --offline          # harus 0 error
./gradlew assembleRelease --offline    # harus SUCCESS (R8 ~4 menit)
bash tools/check_design_system.sh
```

Perangkat (opsional, sangat disarankan):
```bash
adb install -r app/build/outputs/apk/debug/app-debug.apk
adb shell am start -n com.christopheraldoo.petheal/.MainActivity
adb shell settings put system font_scale 1.3   # uji nav ikon-saja, lalu balikkan ke 1.0
```

Catatan lingkungan:
- Build incremental kadang gagal `MD5 hash ... kotlin-classes` → `./gradlew --stop`
  lalu hapus `app/build/tmp/kotlin-classes`.
- `--offline` gagal bila ada dependensi baru; jalankan sekali tanpa `--offline`.
- `local.properties`, `app/google-services.json`, `keystore.properties` tidak
  di-commit dan harus ada di mesin developer.

---

## 6. Status per dimensi (jujur, dengan bukti)

| Dimensi | Status | Bukti / kekurangan |
|---|---|---|
| Fungsi | 9/10 | 45 layar; guard kirim-ganda; pengingat obat terverifikasi perangkat; UI test terbatas pada komponen |
| Keamanan | 8.5/10 | temuan High diperbaiki + TLS wajib di rilis + ekspor bisa dihapus pengguna; pinning/token rotation belum aktif |
| Integrasi backend | 9/10 | kontrak diverifikasi; tidak ada perubahan schema |
| UI/UX | 8.5/10 | nav 130% (0 teks terpotong), duplikasi/teks terpotong diperbaiki; utang token masih besar |
| Performa | 8/10 | p95 12 ms, 0,24% jank, cold start 796 ms (diukur); tanpa Macrobenchmark |
| Arsitektur | 8.5/10 | booking/hewan/rekam medis dipecah; dua layar detail masih ~1.800 baris |
| Testing | 8.5/10 | 209 unit + 41 instrumentasi/UI (VM & repository kini teruji); alur Hilt+backend belum, benchmark belum berangka |
| Dokumentasi | 9.5/10 | 10 dokumen di `docs/engineering/` |
| Aksesibilitas | 8/10 | 130% tanpa pemotongan, target nav ≥48dp (tes), notifikasi privat; TalkBack penuh belum |

## 7. Langkah berikutnya (urutan yang disarankan)

1. **Tes Activity+Hilt end-to-end** dengan `@TestInstallIn` + `FakeApiService`
   (pola Proxy sudah ada di `PaymentRepositoryContractTest`).
2. **Angka Macrobenchmark**: jalankan `:benchmark:connectedBenchmarkAndroidTest`
   sekali di emulator CI dan simpan hasilnya ke `TESTING_GUIDE.md` §6.
3. **Migrasi string** bertahap ke `strings.xml` sambil menyentuh layar;
   turunkan baseline design system.
4. **Jalankan job CI `release`** sekali untuk membuktikan unggah mapping Sentry.
5. **Unggah mapping Sentry via CI** atau naikkan plugin ke versi Gradle 8.9.
6. **Naikkan compileSdk/targetSdk** saat SDK platform 35/36 tersedia, lalu hapus
   `-dontwarn` API 35.

---

## 8. Jebakan spesifik proyek

| Jebakan | Penjelasan |
|---|---|
| Route ber-argumen vs statis | `pets/add` harus didaftarkan **sebelum** `pets/{petId}`; `bookings/start` & `bookings/create/...` sebelum `bookings/{bookingId}` |
| `popUpTo` butuh pola route | memakai route terisi tidak akan mem-pop apa pun |
| Tab harus lewat `navigateToTab` | `nav.navigate(Screen.X)` untuk tab menumpuk entri |
| `collectAsStateLifecycleAware` | helper sendiri; `collectAsStateWithLifecycle` tidak tersedia di dependensi proyek |
| Objek anonim + `@JavascriptInterface` | lint gagal; pakai kelas bernama + anotasi |
| `remember { }` + lint JavascriptInterface | suppression sudah ada di `TurnstileBox.kt` dengan alasan; jangan menyalin suppression ke tempat lain |
| `android.jar` di unit test | `org.json` sudah disediakan lewat `testImplementation`; kelas Android lain tetap stub |
| Notifikasi pengingat obat | kontrak intent `navigate_to=notification_target` + `medical_record_id`; jangan ubah sepihak di receiver |
| Cache Coil vs OkHttp | `ImageLoader` memakai client turunan dengan cache sendiri; jangan berasumsi berbagi cache dengan Retrofit |
| Compose 1.5 / BOM 2023.10 | jangan pakai API Compose 1.6+ (mis. `FlowRow` ada, tetapi `LookaheadScope` tidak) |

---

## 9. Jika kamu (agen berikutnya) hanya punya waktu 1 jam

1. Jalankan 5 perintah verifikasi di §5. Bila ada yang merah, perbaiki itu dulu.
2. Baca `KNOWN_ISSUES.md` #1 dan #2; pilih satu, kerjakan sampai hijau.
3. Perbarui `CHANGELOG.md` + baseline design system bila angkanya turun.
4. Jangan menyentuh pembayaran/rekam medis tanpa membaca
   `SECURITY_GUIDELINES.md`.

---

## 10. Seam & konfigurasi baru yang tidak boleh dilemahkan

| Seam | Berkas | Aturan |
|---|---|---|
| `snapNeedsRenewal(state, now)` | `ui/screens/payment/PaymentViewModel.kt` | fungsi murni; batas 25 menit diuji tanpa memalsukan jam |
| `CertificatePins.parse/buildPinner` | `data/remote/CertificatePins.kt` | jangan aktifkan pinning tanpa host stabil + 2 pin |
| `ExportLedger` | `data/local/ExportLedger.kt` | hanya menghapus URI yang dicatat; `clear()` saat logout hanya metadata |
| `ConnectionSpec.MODERN_TLS` di rilis | `di/AppModule.kt` | jangan hapus; mencegah token lewat HTTP |
| `testOptions.unitTests.isReturnDefaultValues` | `app/build.gradle.kts` | tanpa ini tes VM gagal karena `android.util.Log` |

Perintah yang **jangan** dijalankan tanpa waktu luang: `:benchmark:connectedBenchmarkAndroidTest`
(bisa >30 menit). Untuk sekadar memastikan modul tidak rusak, cukup
`:benchmark:assembleBenchmark`.

---

## 11. Putaran 4 — laporan keranjang & kunci biometrik (baca sebelum menyentuh kedua area)

### 11.1 Pet Shop: umpan balik keranjang

- **Akar masalah**: `PetShopProductViewModel` sudah mengisi `notice` +
  `addedToCart`, tetapi `PetShopProductScreen` membuang `notice` di
  `LaunchedEffect` dan tidak pernah membaca `addedToCart` → tidak ada umpan
  balik sama sekali (sukses maupun gagal).
- **Sekarang**: `PetShopProductUiState.cartFeedback: PetShopCartFeedback?`
  (id naik setiap hasil). Layar menampilkan Snackbar dengan aksi
  **"Lihat Keranjang"**; galat memakai jalur yang sama (`isError`), penjaga
  ketuk ganda 600 ms, dan Snackbar lama di-`dismiss()` sebelum yang baru.
- Jangan menampilkan pesan sebelum `repository.addToCart()` mengembalikan
  hasil: repository mengembalikan `String?` (pesan galat), bukan status
  optimistis.

### 11.2 Kunci biometrik rekam medis

Empat penyebab yang diperbaiki (semuanya nyata di kode lama):

1. `BiometricPrompt.authenticate()` tidak dibungkus `try/catch` →
   `IllegalArgumentException`/`IllegalStateException` mematikan alur tanpa pesan.
2. Prompt diminta dari `LaunchedEffect` saat composable pertama tersusun;
   bila Activity belum `RESUMED`, transaksi dialog ditolak dan dialog tidak
   pernah muncul. Sekarang `BiometricLock.prompt()` menolak berjalan sebelum
   `RESUMED` dan gerbang menunggu event `ON_RESUME`.
3. `onFailed` kosong (gerbang) → pengguna tidak tahu kenapa tidak terbuka.
   Sekarang setiap `ERROR_*` punya pesan; `onAttemptFailed` memberi
   "Sidik jari tidak dikenali" tanpa menutup prompt.
4. Dua sumber status: `MedicalRecordsScreen` memakai `remember` sendiri
   sedangkan detail/lab memakai `MedicalRecordAccessSession`. Sekarang layar
   daftar memakai `MedicalRecordLockViewModel` + sesi bersama, dan
   `AccountDataJanitor.clearAccountScopedData()` memanggil
   `MedicalRecordAccessSession.lock()` (logout **dan** 401, bukan hanya 401).

Seam yang tidak boleh dihapus/diubah namanya:
`MedicalRecordGateContent`, `MedicalRecordGateUiState`,
`MedicalRecordGateTags` (termasuk `Error` dan `SettingsButton`),
`MedicalRecordAccessSession`, `BiometricLock.availabilityMessage`.

Aturan: jangan pernah memanggil `viewModel.onUnlocked()` dari klik tombol.
Hanya `BiometricLock.prompt(...).onSuccess` yang boleh membuka kunci.

### 11.3 Orientasi

`MainActivity` adalah satu-satunya activity aplikasi dan memakai
`android:screenOrientation="portrait"` (terverifikasi dengan
`aapt2 dump xmltree` pada APK debug: `screenOrientation=1`). Activity dari
library (Google Sign-In, Firebase Auth, Compose preview, Play Core) tidak
dikunci — bukan antarmuka PetHeal.

### 11.4 Angka verifikasi putaran 4

`assembleDebug` ✅ · `assembleDebugAndroidTest` ✅ ·
`testDebugUnitTest` 209/0 ✅ · `lintDebug` 0 error/100 warning ✅ ·
`check_design_system.sh` lulus (512/1300/175/336) ✅ ·
**uji perangkat (fingerprint, rotasi, Snackbar) BELUM dijalankan**.
