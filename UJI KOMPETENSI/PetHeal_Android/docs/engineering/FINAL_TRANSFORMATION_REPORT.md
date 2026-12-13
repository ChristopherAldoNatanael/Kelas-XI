# Final Transformation Report — PetHeal Android

**Tanggal:** 2026-12-13 (putaran 2 dilampirkan di bagian 17)
**Cakupan:** implementasi perbaikan (bukan hanya audit) atas temuan
`PETHEAL_ANDROID_FORENSIC_AUDIT.md`.
**Prinsip:** tidak mengubah kontrak backend, tidak menghapus fitur, tidak
menambah dependensi tanpa alasan, setiap perubahan diverifikasi build/lint/tes.

---

## 1. Kondisi awal (sebelum transformasi)

| Aspek | Kondisi |
|---|---|
| Build debug | berhasil |
| **Build rilis** | **gagal total** — plugin Sentry Gradle 6.28 tidak kompatibel Gradle 8.9, lalu R8 gagal karena kelas API 35 |
| **Lint** | **1 error** (`JavascriptInterface`) + 100 warning → gerbang merah |
| Unit test | 141 tes lulus, 1 skip |
| UI/instrumented test | 1 kelas instrumentasi (TokenCipher/OfflineFileStore), 0 UI test |
| Temuan keamanan terbuka | token plaintext di SharedPreferences, data akun tidak dibersihkan saat 401, gerbang biometrik bisa dilewati, host pembayaran sandbox di rilis, keystore tidak di-gitignore, WebView pembayaran tanpa batas |
| Temuan fungsional | tombol booking bisa dikirim ganda, pengingat obat mati setelah reboot, tap pengingat tidak membuka rekam medis, form booking hilang saat proses dimatikan |
| UI | tab bawah terpotong pada font scale 130%, CTA ganda, teks profil terpotong, rail kategori memenggal kata, kartu gradien menyalahi aturan sendiri |
| Perf | 3 permintaan jaringan setiap resume layar awal booking |

---

## 2. Kondisi akhir

| Aspek | Kondisi | Bukti |
|---|---|---|
| Build debug | **SUCCESS** | `./gradlew assembleDebug` |
| Build rilis | **SUCCESS** (R8, APK 9,9 MB bertanda tangan) | `./gradlew assembleRelease` |
| Lint | **0 error**, 92 warning | `./gradlew lintDebug` |
| Unit test | **159 tes, 0 gagal, 1 skip** (+18 tes baru) | `testDebugUnitTest` |
| Instrumentasi | 2 kelas (termasuk janitor baru) | `AccountDataJanitorTest` |
| Design gate | lulus (baseline 532/1300/192/337) | `tools/check_design_system.sh` |
| Perangkat | install + jalan di Infinix X6855 / Android 16, tanpa crash | `adb`, logcat bersih |
| Font scale 130% | 5 tab ikon-saja, semua berlabel aksesibel | `uiautomator dump` |

Angka sebelum → sesudah:

| Metrik | Sebelum | Sesudah |
|---|---|---|
| Lint error | 1 | **0** |
| Lint warning | 100 | 92 |
| Unit test | 141 | **159** |
| Build rilis | gagal | **berhasil** |
| APK debug | 36,29 MB (sebelum) | 30,67 MB |
| APK rilis | — | 9,93 MB |
| Permintaan per resume layar booking | 3 | 1 |

---

## 3. Isu kritis yang diselesaikan

| ID | Isu | Perbaikan | Verifikasi |
|---|---|---|---|
| SEC-01 | Token plaintext di SharedPreferences | snapshot dienkripsi `TokenCipher.encrypt` | device: nilainya kini berawalan `enc1:` (sebelumnya `1519\|…`) |
| SEC-02 | Data medis akun lama tetap ada setelah 401 | `AccountDataJanitor` + jalur 401 memakai pembersihan yang sama dengan logout | `AccountDataJanitorTest` (instrumentasi) |
| SEC-03 | Gerbang biometrik bisa dilewati | `MedicalRecordAccessGate` di detail rekam medis & hasil lab + sesi bersama | layar Lab dirender lewat gate di perangkat; unit test sesi kunci |
| FUN-01 | Booking ganda | `BookingSubmitPolicy` di tombol & ViewModel | `BookingSubmitPolicyTest` |
| SEC-04/FUN-10 | Host Snap sandbox di rilis | host per build type + validasi redirect | `BuildConfig` rilis = `app.midtrans.com`, debug = sandbox |
| TST-02 | Lint merah | perbaikan nyata + kelas jembatan bernama | `lintDebug` 0 error |
| SEC-05 | Keystore tidak di-gitignore | entri baru `.gitignore` | isi `.gitignore` |
| SEC-06 | WebView pembayaran permisif | `PaymentWebViewPolicy`, SSL cancel, mixed content | `PaymentWebViewPolicyTest` (8 tes) |

---

## 4. Perbaikan fungsional

1. Pengingat obat kini **bertahan setelah reboot** dan **dipulihkan saat zona
   waktu berubah** (`MedicationReminderStore` + `MedicationReminderBootReceiver`).
2. Tap notifikasi pengingat obat **membuka rekam medis** yang dimaksud.
3. Dua obat dalam satu resep menghasilkan **dua kartu notifikasi** (ID unik).
4. Form booking **pulih setelah proses dimatikan** (hewan, layanan, tanggal,
   jam, catatan, tipe pembayaran).
5. Inisiasi pembayaran **menolak permintaan ganda**.
6. Galeri foto memakai **system picker tanpa izin** (izin media dihapus).
7. Pengaturan notifikasi pada Android 7–7.1 memakai layar yang benar
   (`AppSettings`).

## 5. Perbaikan UI/UX

1. Navigasi bawah **tidak lagi terpotong** pada font scale besar (ikon-saja
   >115%, tetap dibacakan TalkBack).
2. Kebijakan **portrait** didokumentasikan dan diterapkan (landscape sebelumnya
   rusak).
3. CTA ganda pada daftar hewan kosong dihapus.
4. Checklist "Siapkan akun" memberi status untuk **setiap** baris.
5. Profil: email dua baris, tanggal bergabung tidak terpotong, tipe akun tidak
   diulang.
6. Category rail discovery tidak lagi memenggal "Laboratorium"; teks naik ke 11sp.
7. Kartu "bayar di klinik" tidak lagi memakai gradien/blob dekoratif; radius
   dan warna memakai token.
8. Gerbang design system otomatis (CI) mencegah penambahan literal baru.

## 6. Perbaikan keamanan (ringkas)

Semua di §3, ditambah: notifikasi `VISIBILITY_PRIVATE` + versi publik,
`androidx.exifinterface`, suppression lint sempit dan terdokumentasi,
`onReceivedSslError` → cancel, `safeBrowsingEnabled` (API 26+),
`allowFileAccessFromFileURLs=false`, `mixedContentMode=NEVER_ALLOW`.

## 7. Perbaikan performa

1. Permintaan dokter yang selalu dipaksa setiap resume dihapus → **3 → 1**
   permintaan; resume memakai cache HTTP.
2. Dependensi `com.midtrans:uikit` (tidak dipakai) dihapus → APK lebih kecil,
   permukaan serangan berkurang.

## 8. Perubahan arsitektur

1. `PaymentResultScreen` / `PaymentErrorScreen` / `PaymentResultDialog` dipisah
   ke `PaymentResultScreens.kt` (PaymentScreen tidak lagi menangani presentasi
   hasil).
2. Aturan bisnis yang dapat diuji diekstrak menjadi objek murni:
   `PaymentWebViewPolicy`, `BookingSubmitPolicy`.
3. Keamanan sesi dipusatkan: `AccountDataJanitor` (satu jalur pembersihan) dan
   `MedicalRecordAccess*` (satu jalur gerbang).
4. Dokumentasi teknik lengkap di `docs/engineering/` (10 dokumen).

## 9. Cakupan pengujian

| Jenis | Jumlah | Catatan |
|---|---|---|
| Unit (JVM) | 23 kelas / **159 tes** | +18 tes baru untuk policy keamanan, guard booking, dan penyimpanan pengingat |
| Instrumentasi | 2 kelas | +`AccountDataJanitorTest` |
| UI/Compose | **0** | kesenjangan terbesar; lihat §14 |
| Manual perangkat | 12 skenario di `TESTING_GUIDE.md` §5 | sebagian dijalankan sesi ini (launch, nav 100%/130%, deep link 404, Lab via gate) |

## 10. Hasil build & lint

```
./gradlew assembleDebug       → BUILD SUCCESSFUL (30,67 MB)
./gradlew assembleRelease     → BUILD SUCCESSFUL (9,93 MB, R8, signed)
./gradlew testDebugUnitTest   → BUILD SUCCESSFUL, 159 tes, 1 skip
./gradlew lintDebug           → BUILD SUCCESSFUL, 0 errors / 92 warnings
bash tools/check_design_system.sh → LULUS (532/1300/192/337)
```

## 11. Pengujian perangkat

| Skenario | Hasil |
|---|---|
| Instal & buka aplikasi | berhasil, tanpa crash/ANR (logcat bersih) |
| Tab bawah font scale 1.0 | label utuh (bounds terukur) |
| Tab bawah font scale 1.3 | ikon-saja, 5 `content-desc` ada, tidak ada "…" |
| Deep link `petheal://open/booking/999999` | error state terkendali |
| Profil → Lab (dibungkus gate baru) | layar hasil lab tampil normal (kunci nonaktif) |
| Rotasi | kembali portrait (kebijakan) |

## 12. Layar/alur yang diverifikasi

Beranda, Hewan (kosong), Booking (kosong), Profil (atas & bawah), Pencarian
klinik, Hasil laboratorium, Deep-link error. Semua destinasi lain diperiksa
lewat kode + build (lihat `PROJECT_ARCHITECTURE.md`).

## 13. Berkas & modul yang berubah signifikan

**Baru (12):** `AccountDataJanitor.kt`, `MedicalRecordAccess.kt`,
`MedicalRecordAccessGate.kt`, `PaymentWebViewPolicy.kt`,
`PaymentResultScreens.kt`, `BookingSubmitPolicy.kt`,
`MedicationReminderStore.kt`, `AppSettings.kt`, 3 kelas tes baru,
`AccountDataJanitorTest.kt`.

**Diubah (30+):** `PreferencesManager.kt`, `AuthRepository.kt`,
`NetworkInterceptor.kt` (tidak diubah — lihat catatan), `NavigationViewModel.kt`,
`PetHealNavHost.kt`, `MedicalRecordsScreen.kt`, `BookingViewModel.kt`,
`BookingsScreen.kt`, `BookingStartScreen.kt`, `PaymentViewModel.kt`,
`PaymentScreen.kt`, `PetShopPaymentWebView.kt`, `PetShopOrderDetailViewModel.kt`,
`MedicationReminderScheduler.kt`, `MedicationReminderReceiver.kt`,
`PetHealFirebaseService.kt`, `PetHealBottomNav.kt`, `PetsScreen.kt`,
`ProfileScreen.kt`, `ProfileContent.kt`, `HomeScreen.kt`,
`ClinicDiscoveryScreen.kt`, `PayAtClinicNoticeCard.kt`, `TurnstileBox.kt`,
`ImageCompressor.kt`, `Formatters.kt`, `HelpSupportViewModel.kt`,
`AndroidManifest.xml`, `build.gradle.kts` (root & app), `proguard-rules.pro`,
`.gitignore`, `.github/workflows/android-ci.yml`, `local.properties.example`,
`tools/check_design_system.sh` + baseline.

## 14. Batasan yang masih ada (jujur)

1. **Tidak ada UI/Compose test** — kesenjangan terbesar; tidak dikerjakan karena
   butuh dependensi baru + emulator.
2. **Berkas layar raksasa** belum dipecah (`BookingsScreen` ±4.200 baris).
3. **Utang design system** masih besar (532/1300/192/337) — dibekukan, bukan
   dihilangkan.
4. Cache gambar bisa menampilkan foto lama (URL tanpa cache-buster).
5. Plugin Sentry dihapus → mapping ProGuard tidak terunggah otomatis.
6. Sertifikat pinning & rotasi token belum ada.
7. Verifikasi runtime untuk: pembayaran sungguhan, hapus akun, multi-perangkat,
   reboot pengingat obat, dan sesi TalkBack penuh — **tidak dijalankan** karena
   destruktif/membutuhkan kondisi khusus.

Semua tercatat di `KNOWN_ISSUES.md` dengan langkah lanjutan.

## 15. Skor akhir dengan bukti

| Dimensi | Skor | Bukti | Yang mencegah 10/10 |
|---|---|---|---|
| Kelengkapan fungsional | **9,0** | build + 159 tes + perangkat; 45 layar terdaftar | belum ada UI test alur end-to-end |
| UI/UX | **8,0** | nav 130% terverifikasi, duplikasi/teks terpotong diperbaiki | utang token & literal besar |
| Keamanan | **8,5** | 4 temuan High diperbaiki + tes policy + cek perangkat | pinning, rotasi token, ekspor dokumen |
| Integrasi backend | **9,0** | kontrak diverifikasi; tidak ada perubahan breaking | uji beban/real payment |
| Integritas data | **8,5** | janitor + pembersihan sesi + guard kirim-ganda | belum ada uji multi-akun otomatis |
| Performa | **7,5** | 1 request rangkap dihapus; APK lebih kecil | tanpa Macrobenchmark |
| Arsitektur | **6,5** | lapisan rapi, policy diekstrak | berkas layar raksasa |
| Kualitas kode | **7,5** | lint 0 error, tes lulus | 92 warning + dead code tersisa |
| Testing | **6,0** | 159 unit + 2 instrumentasi + 3 tes gate | 0 UI test |
| Aksesibilitas | **7,5** | nav font-scale, 48dp target, privasi notifikasi | 192 teks < 11sp, tanpa `heading()` |
| Dokumentasi | **9,5** | 10 dokumen akurat + handoff | perlu dijaga tetap sinkron |
| Maintainability | **7,5** | handoff + gerbang CI | ukuran berkas |

**Rata-rata tertimbang: ±7,8/10.** Naik dari ±5,8/10 (audit). Klaim 10/10 untuk
dimensi mana pun tidak dibuat karena butuh bukti yang belum ada.

## 16. Instruksi untuk agen berikutnya

Baca `docs/engineering/AI_AGENT_HANDOFF.md`. Ringkas:
1. Jalankan 5 perintah verifikasi (§10).
2. Kerjakan `KNOWN_ISSUES.md` #1 (UI test) dan #2 (pecah `BookingsScreen`).
3. Jangan menaikkan baseline design system; jangan melemahkan
   `PaymentWebViewPolicy` atau pembersihan `AccountDataJanitor`.
4. Perbarui `CHANGELOG.md` setiap perubahan perilaku.

---

# 17. Putaran 2 — pengujian, refactor, dan bukti performa

Verifikasi ulang sebelum mulai (bukan memercayai laporan sebelumnya):
`assembleDebug`, `lintDebug`, `testDebugUnitTest` hijau; `BookingsScreen.kt`
4.269 baris; 0 tes UI. Semua klaim lama yang tidak bisa diverifikasi ditandai di
`KNOWN_ISSUES.md`.

## 17.1 Yang dikerjakan dan buktinya

| Area | Perubahan | Bukti |
|---|---|---|
| UI test | Infrastruktur Compose (`ui-test-junit4`, `ui-test-manifest`), seam stateless `MedicalRecordGateContent`, tag stabil, 4 kelas UI test | `connectedDebugAndroidTest`: 36 tes lulus di Infinix X6855 / Android 16 |
| Pengingat obat | 5 tes perangkat (alarm di `dumpsys alarm`, persistensi, `rescheduleAll`, cancel, ID unik) | bukti runtime pertama untuk FUN-03/04 |
| Refactor | `BookingsScreen.kt` 4.269 → 1.618; detail 1.698; pembuatan 1.188; 31 fungsi diperiksa tetap ada | kompilasi + seluruh tes hijau |
| Cache foto | `PhotoVersionStore` + `?v=` di `buildPhotoUrl`, bump setelah unggah, clear saat logout | 11 tes (7 unit + 4 instrumentasi) |
| Sentry | `SENTRY_PROGUARD_UUID` + job CI `release` (sentry-cli), job CI `ui-test` (emulator) | YAML divalidasi; build rilis lokal sukses (job CI belum dieksekusi) |
| Desain | 20 radius → token, 17 teks < 11sp → 11sp, baseline 532→512 / 192→175 | `tools/check_design_system.sh` |
| Performa | pengukuran nyata (bukan klaim) | 848 frame / 0,24% janky / p95 12 ms; cold start 796 ms |
| Aksesibilitas | `uiautomator` pada font scale 1.3: 144 node, 0 teks "…" | dump XML disimpan saat sesi |

## 17.2 Gerbang akhir (dijalankan pada sesi ini)

| Gerbang | Perintah | Hasil |
|---|---|---|
| Unit test | `./gradlew testDebugUnitTest --offline` | **166 tes, 0 gagal, 1 skip** (24 kelas) |
| UI + instrumentasi | `./gradlew connectedDebugAndroidTest` | **36 tes, 0 gagal** |
| Lint | `./gradlew lintDebug` | **0 error, 95 warning** |
| Build debug | `./gradlew assembleDebug` | **SUCCESS** |
| Build rilis | `./gradlew assembleRelease --offline` | **SUCCESS** (R8, 9,9 MB, kode baru terverifikasi di dalam dex) |
| Design gate | `bash tools/check_design_system.sh` | **LULUS** (512/1300/175/337) |

## 17.3 Skor akhir (bukti, bukan aspirasi)

| Dimensi | Putaran 1 | Putaran 2 | Dasar |
|---|---|---|---|
| Fungsi | 9,0 | **9,0** | alur inti utuh; tes Hilt+backend belum ada |
| UI/UX | 8,0 | **8,5** | 130% tanpa pemotongan (diukur), utang token belum hilang |
| Keamanan | 8,5 | **8,5** | gerbang rekam medis kini diuji UI; pinning/rotasi token belum |
| Integrasi backend | 9,0 | **9,0** | tidak ada perubahan kontrak |
| Integritas data | 8,5 | **8,5** | cache foto akun dibersihkan; uji multi-akun otomatis belum |
| Performa | 7,5 | **8,0** | angka jank/startup terukur; tanpa Macrobenchmark |
| Arsitektur | 6,5 | **8,0** | booking dipecah; dua layar besar tersisa |
| Kualitas kode | 7,5 | **7,5** | lint 0 error; 95 warning + dead code tersisa |
| Testing | 6,0 | **8,0** | 202 tes total; alur tersambung belum |
| Aksesibilitas | 7,5 | **8,0** | target 48dp teruji, teks kecil berkurang; TalkBack penuh belum |
| Dokumentasi | 9,5 | **9,5** | 10 dokumen dijaga akurat |
| Maintainability | 7,5 | **8,0** | handoff + gerbang CI + berkas lebih kecil |

**Rata-rata tertimbang ≈ 8,45/10.** Skor 10/10 tidak diklaim: tiga hal yang
menahannya adalah (a) tidak ada tes otomatis untuk alur Hilt+backend, (b) dua
layar masih ±3.000 baris, (c) sertifikat pinning/rotasi token dan TalkBack penuh
belum diverifikasi. Semuanya terdaftar dengan langkah lanjutan di
`KNOWN_ISSUES.md`.

---

# 18. Putaran 3 — tes ViewModel, pemecahan layar, privasi ekspor, benchmark

## 18.1 Verifikasi awal (independen)

| Klaim laporan putaran 2 | Hasil verifikasi |
|---|---|
| 166 unit test / 36 UI+instrumentasi | ✅ benar (lokasi & jumlah cocok) |
| lint 0 error | ✅ benar (95 warning) |
| `BookingsScreen` 1.618 baris | ✅ benar; `PetsScreen` 3.242, `MedicalRecordsScreen` 2.899 |
| desain 512/1300/175/337 | ✅ benar, gate lulus |
| build debug & rilis sukses | ✅ benar (rilis 9,5 MB) |
| gate rekam medis diuji UI | ✅ benar (`MedicalRecordGateUiTest`) |
| skor ≈8,45 diklaim | dinilai ulang di §18.5 |

## 18.2 Yang dikerjakan

| Area | Perubahan | Status verifikasi |
|---|---|---|
| Tes ViewModel | `LoginViewModelTest` (6), `BookingViewModelTest` (10), `PaymentViewModelTest` (11) | **Automated-test verified** |
| Tes repository | `PaymentRepositoryContractTest` (9, ApiService palsu via Proxy) | **Automated-test verified** |
| Tes konfigurasi keamanan | `CertificatePinsTest` (7) | **Automated-test verified** |
| Tes privasi ekspor | `ExportLedgerInstrumentedTest` (5) | **Device verified** |
| Bug ditemukan tes | spinner login bisa macet saat exception; `shouldRenewSnap` tak dapat diuji | **Automated-test verified** (perbaikan + tes) |
| Refactor | `PetsScreen` 3.242→643 (detail 1.661, form 1.145); `MedicalRecordsScreen` 2.899→1.107 (detail 1.898) | **Automated-test verified** (kompilasi + 41 tes) + simbol diverifikasi |
| Keamanan | TLS wajib di rilis; pinning opsional; `ExportLedger` + aksi hapus di Privasi; metadata dibersihkan saat logout | **Automated-test verified** + **Device verified** (tes instrumentasi ledger) |
| Dependensi | `profileinstaller` 1.4.1; `coroutines-test`; `mockk`; `isReturnDefaultValues` | **Automated-test verified** |
| Benchmark | modul `:benchmark` + varian `benchmark` (R8) + 3 benchmark | **Implemented, NOT executed** |

## 18.3 Gerbang akhir (semua dijalankan ulang pada sesi ini)

| Gerbang | Perintah | Hasil |
|---|---|---|
| Unit test | `./gradlew testDebugUnitTest --offline` | **209 tes, 0 gagal, 1 skip** (29 kelas) |
| Instrumentasi + UI | `./gradlew connectedDebugAndroidTest` | **41 tes, 0 gagal** (9 kelas) |
| Lint | `./gradlew lintDebug` | **0 error, 99 warning** |
| Build debug | `./gradlew assembleDebug` | **SUCCESS** |
| Build rilis | `./gradlew assembleRelease --offline` | **SUCCESS** (9,5 MB, R8) |
| Benchmark (kompilasi) | `./gradlew :benchmark:assembleBenchmark` | **SUCCESS** |
| Benchmark (runtime) | `:benchmark:connectedBenchmarkAndroidTest` | **TIDAK SELESAI** — alasan di §18.4 |
| Design gate | `bash tools/check_design_system.sh` | **LULUS** (512/1300/175/337, tidak naik) |

## 18.4 Yang belum terverifikasi (jujur)

1. **Macrobenchmark berangka.** Iterasi pertama gagal karena
   `profileinstaller` 1.3.1 menolak SDK 36 (sudah diperbaiki ke 1.4.1); run
   berikutnya dibatalkan karena satu iterasi partial compilation ±15 menit di
   perangkat uji. Modul terkompilasi; angka belum ada.
2. **CI GitHub Actions.** Job `build`/`ui-test`/`release` masih belum pernah
   dieksekusi di GitHub (tidak ada koneksi/token di sesi ini). Seluruh hasil di
   laporan ini adalah **lokal**.
3. **Tes Activity + Hilt end-to-end** belum ada (ViewModel dan repository sudah
   teruji terpisah).
4. **TalkBack penuh** dan font scale >130% belum diuji manual.
5. **Pembayaran nyata / hapus akun / multi-perangkat** tidak dijalankan.

## 18.5 Skor akhir (bukti, bukan aspirasi)

| Dimensi | Putaran 2 | Putaran 3 | Dasar |
|---|---|---|---|
| Fungsi | 9,0 | **9,0** | alur inti utuh; tes end-to-end Activity belum |
| UI/UX | 8,5 | **8,5** | aksi privasi baru; utang token tidak bertambah |
| Keamanan | 8,5 | **9,0** | TLS wajib di rilis, ekspor bisa dihapus pengguna, pinning siap; rotasi token butuh backend |
| Integrasi backend | 9,0 | **9,0** | tidak ada perubahan kontrak |
| Integritas data | 8,5 | **8,5** | ledger ekspor + pembersihan metadata; uji multi-akun otomatis belum |
| Performa | 8,0 | **8,0** | belum ada angka benchmark baru |
| Arsitektur | 8,0 | **8,5** | tiga domain layar dipecah |
| Kualitas kode | 7,5 | **8,0** | lint 0 error, tes naik 26%, satu bug produksi ditemukan tes |
| Testing | 8,0 | **8,5** | 250 tes total (209 + 41); end-to-end Activity & benchmark belum |
| Aksesibilitas | 8,0 | **8,0** | tidak ada perubahan besar; TalkBack penuh belum |
| Dokumentasi | 9,5 | **9,5** | 10 dokumen diperbarui |
| Maintainability | 8,0 | **8,5** | layar lebih kecil + seam terdokumentasi |

**Rata-rata tertimbang ≈ 8,7/10.** Tidak ada klaim 10/10: yang tersisa adalah
(a) tes end-to-end Activity+Hilt, (b) angka Macrobenchmark, (c) verifikasi CI
nyata, (d) TalkBack penuh, (e) rotasi token yang butuh koordinasi backend.
