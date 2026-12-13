# Changelog — PetHeal Android

Format: tanggal (YYYY-MM-DD) • kategori • perubahan • alasan (ID audit)

---

## 2026-12-13 (putaran 4) — Umpan balik keranjang & perbaikan kunci biometrik

Verifikasi: `assembleDebug` ✅, `assembleDebugAndroidTest` ✅,
`testDebugUnitTest` **209 tes / 0 gagal** ✅, `lintDebug` **0 error / 100
warning** ✅, `tools/check_design_system.sh` **lulus** (512/1300/175/336).
**Uji perangkat belum dilakukan** (tidak ada perangkat/emulator di sesi ini).

### Pet Shop — umpan balik "Tambah ke Keranjang"

| Perubahan | Berkas | Alasan |
|---|---|---|
| `PetShopCartFeedback(id, message, isError, showCartAction)` + `publishFeedback()` | `ui/screens/petshop/PetShopProductViewModel.kt` | Dulu `notice`/`addedToCart` diisi tetapi langsung dibuang layar, jadi pengguna tidak tahu produk masuk keranjang (atau gagal masuk) |
| `SnackbarHostState` + Snackbar aksi **"Lihat Keranjang"** | `ui/screens/petshop/PetShopProductScreen.kt` | Umpan balik hanya setelah operasi sukses; pesan galat memakai jalur yang sama |
| Penjaga ketuk ganda 600 ms + `dismiss()` Snackbar lama | sama | Tap cepat tidak menumpuk notifikasi |
| Tag stabil `PetShopProductTags` | sama | Siap untuk uji UI tanpa koordinat |

### Kunci biometrik rekam medis — akar masalah nyata

| Perubahan | Berkas | Alasan |
|---|---|---|
| `availability()` + `availabilityMessage()` (peta `BiometricManager`) | `util/BiometricLock.kt` | Perangkat tanpa sensor / belum mendaftar / sensor sibuk dulu hanya menghasilkan `false` tanpa penjelasan |
| Prompt menolak berjalan bila Activity belum `RESUMED`, hanya satu prompt aktif, semua exception ditangkap, fallback autentikator biometrik | `util/BiometricLock.kt` | `FragmentManager` menolak transaksi dialog saat layar baru dibuka; OEM tertentu menolak kombinasi `BIOMETRIC_WEAK + DEVICE_CREDENTIAL` |
| Setiap `ERROR_*` dipetakan ke pesan (lockout, tidak ada sidik jari, sensor sibuk, timeout, penyimpanan penuh) | `util/BiometricLock.kt` | Dulu `onFailed` kosong sehingga tombol tampak "tidak berfungsi" |
| Prompt otomatis menunggu `ON_RESUME`, error tampil di layar + tombol "Coba lagi" | `ui/security/MedicalRecordAccessGate.kt` | Alasan utama dialog tidak pernah muncul saat layar dibuka dari notifikasi/deep link |
| Panduan + tombol "Buka pengaturan keamanan perangkat" saat tidak ada sidik jari/PIN | sama | Fallback aman: konten tetap tidak dirender, tidak ada bypass |
| Sesi terbuka memakai `MedicalRecordLockViewModel` bersama | `ui/screens/medicalrecord/MedicalRecordsScreen.kt` | Dua sumber status (flag `remember` vs sesi) membuat kunci tidak konsisten antar layar |
| `MedicalRecordAccessSession.lock()` di `clearAccountScopedData()` | `data/local/AccountDataJanitor.kt` | Logout/akun berganti tidak boleh mewarisi status "rekam medis terbuka" |
| 2 kasus UI baru (error tampil, panduan tanpa bypass) | `androidTest/.../MedicalRecordGateUiTest.kt` | Mengunci perilaku keamanan di level composable |

### Lain-lain

- Orientasi portrait diverifikasi ulang lewat `aapt2 dump xmltree`: satu-satunya
  activity aplikasi (`MainActivity`) memakai `screenOrientation="portrait"`;
  activity library (Google/Firebase/Play) sengaja tidak dikunci.

---

## 2026-12-13 (putaran 3) — Pengujian ViewModel, pemecahan layar, privasi ekspor

Verifikasi awal diulang sebelum menyentuh kode: `assembleDebug`, `lintDebug`,
`testDebugUnitTest` hijau (166 tes), 41 tes instrumentasi hijau,
`PetsScreen.kt` 3.242 baris, `MedicalRecordsScreen.kt` 2.899 baris, baseline
desain 512/1300/175/337.

Angka akhir putaran ini: **209 unit test**, **41 tes instrumentasi**, lint
**0 error / 99 warning**, baseline desain tetap **512/1300/175/337**.

### Pengujian ViewModel & repository (celah terbesar yang tersisa)

| Perubahan | Berkas | Alasan |
|---|---|---|
| `LoginViewModelTest` (6 kasus) | `test/.../ui/screens/auth/LoginViewModelTest.kt` (baru) | Sesi: sukses, tanpa nomor telepon, sandi salah, kunci perangkat, Turnstile kosong, exception tak terduga |
| `BookingViewModelTest` (10 kasus) | `test/.../ui/screens/booking/BookingViewModelTest.kt` (baru) | Kirim-ganda, validasi pra-kirim, timeout + retry, slot bentrok, error server, pemulihan draft, isi request |
| `PaymentViewModelTest` (11 kasus) | `test/.../ui/screens/payment/PaymentViewModelTest.kt` (baru) | Token Snap, preflight gagal, kirim-ganda, settlement/pending/deny/expire, status tak dikenal, pembaruan token, `spyk` memakai kode pemetaan produksi |
| `PaymentRepositoryContractTest` (9 kasus) | `test/.../data/repository/PaymentRepositoryContractTest.kt` (baru) | Pemetaan amplop `success/data`, body kosong, pesan backend, 401/422, exception, status otoritatif server |
| `CertificatePinsTest` (7 kasus) | `test/.../CertificatePinsTest.kt` (baru) | Konfigurasi pinning tidak boleh membuat pinner setengah jadi |
| `kotlinx-coroutines-test` + `MockK` (test-only) | `app/build.gradle.kts` | Dispatcher deterministik; repository adalah kelas final |
| `testOptions.unitTests.isReturnDefaultValues = true` | `app/build.gradle.kts` | `android.util.Log` adalah stub `not mocked`; tanpanya tes VM gagal karena log, bukan karena logika |

Bug produksi yang ditemukan dan diperbaiki oleh tes:

| Perubahan | Berkas | Alasan |
|---|---|---|
| Login: exception tak terduga kini jadi pesan + spinner berhenti | `ui/screens/auth/LoginViewModel.kt` | Sebelumnya `viewModelScope` melempar dan tombol Masuk berputar selamanya |
| `shouldRenewSnap()` diekstrak ke fungsi murni `snapNeedsRenewal(state, now)` | `ui/screens/payment/PaymentViewModel.kt` | Batas 25 menit tidak dapat diuji tanpa memalsukan jam perangkat |

### Maintainability

| Perubahan | Berkas | Alasan |
|---|---|---|
| `PetsScreen.kt` **3.242 → 643 baris**; detail → `PetDetailScreen.kt` (1.661); form → `PetFormScreens.kt` (1.145) | `ui/screens/pet/` | God screen; 32 fungsi diperiksa utuh, brace seimbang |
| `MedicalRecordsScreen.kt` **2.899 → 1.107**; detail + 23 blok khusus → `MedicalRecordDetailScreen.kt` (1.898) | `ui/screens/medicalrecord/` | Dipisah per blok (bukan potong baris) memakai skrip analisis di `tools/`, 43 simbol diverifikasi |
| 10 blok bersama (`HeroIconButton`, `PaymentStatusChip`, `parseLocalDate`, …) dijadikan `internal` | `MedicalRecordsScreen.kt` | Dipakai dua berkas dalam paket yang sama |
| Gerbang `MedicalRecordAccessGate` tidak diubah | `ui/navigation/PetHealNavHost.kt` | Refactor tidak boleh melemahkan SEC-03 |

### Keamanan

| Perubahan | Berkas | Alasan |
|---|---|---|
| `ExportLedger` mencatat setiap dokumen yang diekspor (URI + nama + jenis) | `data/local/ExportLedger.kt` (baru) | Sebelumnya tidak ada cara menghapus dokumen ekspor |
| Aksi "Hapus dokumen yang pernah diekspor" di Privasi (dengan konfirmasi) | `ui/screens/settings/PrivacySecurityScreen.kt` | Perangkat bersama; berkas milik pengguna dihapus atas permintaan, bukan otomatis |
| Ledger dikosongkan saat logout (metadata saja; berkas tidak disentuh) | `data/local/AccountDataJanitor.kt` | Akun berikutnya tidak melihat daftar dokumen akun sebelumnya |
| Pencatatan di kedua titik MediaStore | `ui/components/PaymentReceiptImage.kt`, `ui/screens/petshop/PetShopReceiptExporter.kt` | Hanya berkas buatan aplikasi yang masuk daftar |
| Certificate pinning **opsional** (`CERTIFICATE_PINS`, `CERTIFICATE_PIN_HOST`) + `CertificatePins` | `app/build.gradle.kts`, `data/remote/CertificatePins.kt` (baru), `di/AppModule.kt` | Domain backend masih tunnel yang dapat berubah → pinning default nonaktif, tapi siap diaktifkan dengan prosedur rotasi terdokumentasi |
| Rilis hanya boleh TLS (`ConnectionSpec.MODERN_TLS`) | `di/AppModule.kt` | Salah isi `local.properties` tidak boleh mengirim token lewat HTTP polos |
| `profileinstaller` 1.4.1 | `app/build.gradle.kts` | Versi 1.3.x menolak memasang baseline profile di Android 15+ |

### Benchmark

| Perubahan | Berkas | Alasan |
|---|---|---|
| Modul `:benchmark` (Macrobenchmark) + varian `benchmark` di app | `benchmark/**` (baru), `settings.gradle.kts`, `app/build.gradle.kts` | Mengukur build mendekati rilis, bukan debug |
| 3 benchmark: cold start (partial), cold start (uncompiled), geser layar Login | `benchmark/.../PetHealBenchmark.kt` | Layar Login satu-satunya yang dapat dicapai tanpa kredensial |
| **Status: modul terkompilasi, runtime BELUM terverifikasi** | — | Iterasi pertama gagal karena profileinstaller 1.3.1 (SDK 36); setelah dependensi dinaikkan, run dibatalkan karena durasi (satu iterasi ~15 menit di perangkat uji). Lihat TESTING_GUIDE §6 |

### Desain & lokalisasi

| Perubahan | Berkas | Alasan |
|---|---|---|
| 6 string baru dipindah ke `strings.xml`, dialog memakai `common_cancel`/`refund_delete` | `res/values/strings.xml`, `PrivacySecurityScreen.kt` | Fitur baru tidak boleh menambah utang string |
| Teks bantuan memakai `MaterialTheme.typography.bodySmall` | `PrivacySecurityScreen.kt` | Menghindari literal `fontSize` baru |
| UI test memakai `createAndroidComposeRule<ComponentActivity>()` | 4 kelas UI test | `createComposeRule()` sesekali gagal "No compose hierarchies found" di perangkat lambat |

---

## 2026-12-13 (lanjutan) — UI test Compose, pemecahan BookingsScreen, cache foto, observability rilis

Baseline: 7,8/10 pasca-transformasi pertama. Verifikasi awal diulang sebelum menyentuh kode (`assembleDebug`, `lintDebug`, `testDebugUnitTest` hijau, `BookingsScreen.kt` 4.269 baris, 0 UI test).

### Pengujian

- Infrastruktur Compose UI test (BOM + `ui-test-junit4`, `ui-test-manifest`).
- 4 kelas UI test: `MedicalRecordGateUiTest` (6), `PaymentResultUiTest` (6), `BottomNavAccessibilityTest` (3), `BookingCardUiTest` (3).
- 2 kelas instrumentasi: `MedicationReminderDeviceTest` (5, termasuk verifikasi `dumpsys alarm`), `PhotoVersionCacheInstrumentedTest` (4).
- Seam stateless `MedicalRecordGateContent` + `MedicalRecordGateUiState`; tag stabil (`MedicalRecordGateTags`, `PaymentTestTags`, `BookingTestTags`, `PetHealNavTestTags`).
- 7 unit test `PhotoVersionStoreTest`.

### Maintainability

- `BookingsScreen.kt` 4.269 → 1.618 baris; detail → `BookingDetailScreen.kt` (1.698); pembuatan → `CreateBookingScreen.kt` (1.188). 31 fungsi diperiksa utuh.
- Helper lintas berkas (`canCheckInNow`, `isToday`, `QueueStrip`, `QueueTone`, `TAG`) menjadi `internal`.

### Cache gambar

- `PhotoVersionStore` (versi per path, persisten, maks 200 entri) + `?v=` pada `buildPhotoUrl`.
- Versi dinaikkan setelah unggah sukses (foto hewan, foto profil, lampiran permintaan layanan); dibersihkan saat logout.

### Observability

- `SENTRY_PROGUARD_UUID` → `options.proguardUuid`; job CI `release` mengunggah mapping dengan `sentry-cli`; job CI `ui-test` menjalankan emulator API 34. **Belum pernah dieksekusi di GitHub Actions.**

### Desain

- 20 radius literal → token `PetHealRadius`; 17 teks < 11sp dinaikkan; baseline 532→512, 192→175.

---

## 2026-12-13 — Transformasi keamanan, stabilitas, dan disiplin desain (putaran 1)

Baseline: audit forensik `PETHEAL_ANDROID_FORENSIC_AUDIT.md`. Rincian lengkap
perubahan ada di `FINAL_TRANSFORMATION_REPORT.md` §3–§8; ringkasannya:

### Keamanan

- Token snapshot cold-start **dienkripsi** (`TokenCipher`) — SEC-01.
- `AccountDataJanitor`: satu jalur pembersihan data akun (cache HTTP, cache gambar, ekspor sementara, snapshot offline, sesi) dipakai logout **dan** 401 — SEC-02.
- `MedicalRecordAccessGate` + `MedicalRecordAccessSession` di semua jalur rekam medis — SEC-03.
- Host Snap per build type (debug sandbox, release produksi), validasi redirect, SDK `com.midtrans:uikit` dihapus — SEC-04/FUN-10.
- `keystore.properties`, `*.jks`, `keystore/` masuk `.gitignore` — SEC-05.
- WebView pembayaran: skema berbahaya diblokir, `onReceivedSslError` cancel, `mixedContentMode=NEVER_ALLOW`, `safeBrowsing` (API 26+), deteksi selesai hanya dari `/finish` atau `transaction_status=settlement|capture` — SEC-06.
- Notifikasi `VISIBILITY_PRIVATE` + versi publik generik — SEC-07.
- Izin media dihapus (system picker); `androidx.exifinterface`; suppression lint sempit & terdokumentasi.

### Fungsional & stabilitas

- Guard kirim-ganda booking (`BookingSubmitPolicy`); pemulihan form booking lewat `SavedStateHandle` (FUN-11).
- Pengingat obat persisten + `MedicationReminderBootReceiver` (reboot, paket diperbarui, zona waktu) (FUN-03/04).
- Tap notifikasi membuka rekam medis yang dimaksud (FUN-02).
- `AppSettings` sadar versi (API 24/25); `String.format` dengan `Locale` benar.

### Build & gerbang

- Plugin Gradle Sentry dihapus (tidak kompatibel Gradle 8.9) → `assembleRelease` kembali hijau; `-dontwarn` API 35.
- Lint 1 error → 0 error; gerbang ratchet `tools/check_design_system.sh` + job CI.

> Catatan: entri putaran 1–2 di atas disusun ulang saat putaran 3 (berkas ini
> sempat ditulis ulang). Angka dan daftar perubahannya konsisten dengan
> `FINAL_TRANSFORMATION_REPORT.md` §3–§17 dan `KNOWN_ISSUES.md`.
