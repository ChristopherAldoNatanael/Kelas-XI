# PetHeal Android — Development Guide

> Cara memahami, menyiapkan, membangun, menjalankan, dan menguji proyek ini.
> Terakhir diperbarui: 2026-12-13.

---

## 1. Prasyarat

| Alat | Versi yang dipakai | Catatan |
|---|---|---|
| JDK | 17 (Temurin) | `sourceCompatibility = 17`, core library desugaring aktif |
| Android SDK | platform 34, build-tools 34 | `local.properties` → `sdk.dir` |
| Gradle | via wrapper 8.9 | jangan pakai Gradle sistem |
| Backend | Laravel (`../PetHeal_Backend`), PHP 8.x, MySQL | dibutuhkan untuk login/data nyata |
| Perangkat | Android 7.0+ (minSdk 24) | diuji pada Android 16 (SDK 36) |

---

## 2. Berkas konfigurasi yang TIDAK di-commit

| Berkas | Isi | Cara membuat |
|---|---|---|
| `local.properties` | `sdk.dir`, `BACKEND_BASE_URL`, `GOOGLE_CLIENT_ID`, `SENTRY_DSN` | salin dari `local.properties.example` |
| `app/google-services.json` | konfigurasi Firebase | unduh dari Firebase Console |
| `keystore.properties` | path + password keystore rilis | dibuat manual, **jangan** di-commit (kini ada di `.gitignore`) |
| `keystore/petheal-release.jks` | kunci tanda tangan rilis | milik pemilik proyek |

`BACKEND_BASE_URL` **wajib** berakhiran `/api/` (dinormalisasi defensif di
`AppModule`, tetapi tulis dengan benar). Untuk emulator: `http://10.0.2.2:8000/api/`
tetap diblokir pada build rilis karena `cleartextTrafficPermitted="false"`.

---

## 3. Build

```bash
# Debug (dipakai sehari-hari & uji perangkat)
./gradlew assembleDebug

# Rilis (minify + shrink + tanda tangan bila keystore.properties ada)
./gradlew assembleRelease

# Bersihkan bila ada anomali incremental (mis. error "MD5 hash ... does not exist")
./gradlew --stop && rm -rf app/build/tmp/kotlin-classes && ./gradlew assembleDebug
```

Keluaran:
- `app/build/outputs/apk/debug/app-debug.apk` (±31 MB)
- `app/build/outputs/apk/release/app-release.apk` (±9,9 MB, R8)

Build type yang membedakan perilaku:

| Properti | debug | release |
|---|---|---|
| `BuildConfig.ENABLE_HTTP_LOGGING` | `true` (Authorization di-redact) | `false` |
| `BuildConfig.MIDTRANS_SNAP_URL` | `https://app.sandbox.midtrans.com/snap/v2/` | `https://app.midtrans.com/snap/v2/` |
| minify / shrink | tidak | ya |

---

## 4. Menjalankan

```bash
# Backend
cd ../PetHeal_Backend && php artisan serve --port=8000

# Perangkat/emulator
adb install -r app/build/outputs/apk/debug/app-debug.apk
adb shell am start -n com.christopheraldoo.petheal/.MainActivity
```

Backend alternatif: ngrok (`NGROK_README.md`). Kedua sisi (`BACKEND_BASE_URL` dan
`.env APP_URL`) harus memakai URL yang sama.

---

## 5. Gerbang kualitas (wajib lulus sebelum merge)

```bash
./gradlew lintDebug                 # target: 0 errors (99 warnings saat ini)
./gradlew testDebugUnitTest         # target: 0 failures (209 tes)
./gradlew connectedDebugAndroidTest # target: 0 failures (41 tes, butuh perangkat)
./gradlew assembleDebug             # target: BUILD SUCCESSFUL
./gradlew assembleRelease           # target: BUILD SUCCESSFUL (R8, ±9,9 MB)
bash tools/check_design_system.sh   # ratchet: tidak boleh bertambah
```

### Job CI (`.github/workflows/android-ci.yml`)

| Job | Isi | Kapan |
|---|---|---|
| `build` | assembleDebug, unit test, lint, gerbang design system, artifact | setiap push/PR |
| `ui-test` | emulator API 34 → `connectedDebugAndroidTest` | setelah `build` |
| `release` | `assembleRelease` + unggah mapping ProGuard ke Sentry | setelah `build` |

Variabel untuk job `release` (atur di Settings → Secrets/Variables, **jangan**
di repo):
`SENTRY_AUTH_TOKEN` (secret), `SENTRY_ORG`, `SENTRY_PROJECT` (variables).
Tanpa token, unggah mapping di-skip dan build tetap hijau.

`SENTRY_PROGUARD_UUID` dibuat job itu, ditanam ke `BuildConfig`, lalu dipakai
`sentry-cli upload-proguard --uuid` agar stack trace rilis bisa
di-deobfuscate. Build lokal mengosongkan nilai ini (aman).
Bila `lintDebug` gagal, jangan menambah baseline: perbaiki penyebabnya. Satu-satunya
suppression yang ada saat ini ada di `ui/components/TurnstileBox.kt` dan
dijelaskan di komentar berkas tersebut.

---

## 6. Menambah layar baru (checklist)

1. Tambah route di `ui/navigation/Screen.kt`.
2. Daftarkan `composable(...)` di `PetHealNavHost.kt` (perhatikan urutan route
   ber-argumen vs statis; mis. `pets/add` sebelum `pets/{petId}`).
3. Buat `XxxScreen.kt` + `XxxViewModel.kt` di paket fitur yang sesuai.
4. ViewModel hanya memanggil repository; jangan `ApiService` langsung.
5. Pakai token desain: `Brand.*`, `PetHealRadius`, `PetHealSpacing`,
   `MaterialTheme.typography`; jangan angka lepas.
6. Sediakan state `loading / empty / error / offline` (gunakan `ErrorState`,
   `EmptyState`, `OfflineCacheBanner`).
7. Tambah string ke `res/values/strings.xml` (jangan hardcode di `Text("...")`).
8. Bila menyentuh data akun, pastikan pembersihan di `AccountDataJanitor`.
9. Tambah unit test untuk logika yang bisa dipisah dari Android.
10. Jalankan 4 gerbang kualitas di bagian 5.

---

## 7. Konvensi kode

- **Bahasa komentar**: Indonesia, menjelaskan *mengapa* (bukan mengulang kode).
- **Nama**: `XxxScreen`, `XxxViewModel`, `XxxRepository`, `XxxUiState`.
- **State**: satu `data class XxxUiState` per layar, diekspos sebagai `StateFlow`.
- **Error**: `Result.Error(message, code)`; pesan berbahasa Indonesia.
- **Korutin**: `viewModelScope` untuk pekerjaan layar; `@ApplicationScope` untuk
  pekerjaan lintas layar; I/O berat wajib `withContext(Dispatchers.IO)`.
- **Jangan** memakai `GlobalScope`, `runBlocking` di thread utama, atau
  `Thread.sleep` di UI.
- **Komentar audit**: bila mengubah perilaku karena audit, sebut ID temuan
  (mis. `audit SEC-02`) agar jejaknya terlacak.

---

## 8. Alur kerja perbaikan yang disarankan

1. Reproduksi/lihat bukti (log, layar, tes yang gagal).
2. Perbaiki di lapisan paling bawah yang tepat (repository/policy, bukan UI).
3. Tambah/ubah tes yang akan gagal tanpa perbaikan itu.
4. Jalankan gerbang kualitas.
5. Catat di `CHANGELOG.md` dan, bila menyentuh keamanan, di
   `SECURITY_GUIDELINES.md`.

---

## 9. Masalah umum

| Gejala | Penyebab | Solusi |
|---|---|---|
| `Failed to create MD5 hash ... kotlin-classes` | build sebelumnya terhenti di tengah | `./gradlew --stop`, hapus `app/build/tmp/kotlin-classes` |
| `No cached version available for offline mode` | menambah dependensi lalu build `--offline` | jalankan sekali tanpa `--offline` |
| Aplikasi menampilkan data lama setelah login akun lain | cache tidak dibersihkan | tidak boleh terjadi; lihat `AccountDataJanitor` dan laporkan bila muncul |
| Gambar profil tidak berubah setelah diganti | versi cache tidak naik atau unggah gagal | pastikan repository memanggil `PhotoVersionStore.bump()` setelah sukses (lihat `PROJECT_ARCHITECTURE.md` §9) |
| `Space characters in SimpleName ... not allowed prior to DEX version 040` | nama tes Kotlin memakai backtick berisi spasi | ganti ke camelCase (D8 menolak spasi pada minSdk 24) |
| UI test gagal "expected 5 but was 0" pada node di dalam tab | node di-merge oleh `clickable`/`semantics` | `onAllNodesWithTag(..., useUnmergedTree = true)` |
| Pembayaran membuka halaman sandbox di rilis | build memakai debug/URL token | pastikan `assembleRelease` untuk uji produksi |
| `lintDebug` gagal karena `JavascriptInterface` | ada `addJavascriptInterface` dengan objek anonim | pakai kelas bernama + anotasi (lihat `TurnstileBox.kt`) |

---

## 10. Struktur dokumentasi

| Dokumen | Isi |
|---|---|
| `PROJECT_ARCHITECTURE.md` | arsitektur, alur data, navigasi, penyimpanan |
| `DEVELOPMENT_GUIDE.md` | dokumen ini |
| `DESIGN_SYSTEM.md` | token, tipografi, komponen, aturan UI |
| `API_CONTRACTS.md` | endpoint, header, error, kontrak yang tidak boleh berubah |
| `SECURITY_GUIDELINES.md` | aturan keamanan & batasan |
| `TESTING_GUIDE.md` | cara dan apa yang diuji |
| `CHANGELOG.md` | riwayat perubahan |
| `KNOWN_ISSUES.md` | isu tersisa & keputusan tertunda |
| `AI_AGENT_HANDOFF.md` | ringkasan untuk agen/developer berikutnya |
| `FINAL_TRANSFORMATION_REPORT.md` | laporan transformasi 2026-12-13 |

### Benchmark (modul `:benchmark`)

```bash
./gradlew :benchmark:assembleBenchmark             # cek kompilasi (cepat)
./gradlew :benchmark:connectedBenchmarkAndroidTest # butuh perangkat, LAMA
```

- Memakai varian `benchmark` di `:app` (R8 aktif, tanda tangan debug).
- Satu iterasi partial compilation di perangkat kelas menengah bisa 10–15
  menit; jalankan di malam hari atau emulator CI, bukan di sela pekerjaan.
- Bila task gagal dengan "Unable to delete directory ... androidTest-results"
  (kunci berkas Windows): `./gradlew --stop`, tutup proses `java.exe` yang
  tersisa, hapus `benchmark/build`, lalu jalankan ulang.

### Dependensi uji

| Dependensi | Untuk |
|---|---|
| `kotlinx-coroutines-test` | `Dispatchers.setMain`, `runTest`, `advanceUntilIdle` |
| `io.mockk:mockk` | repository adalah kelas final; MockK meniru tanpa mengubah produksi |
| `org.json:json` | serialisasi pengingat obat (stub `android.jar` melempar "not mocked") |

`testOptions.unitTests.isReturnDefaultValues = true` wajib: kode produksi
memanggil `android.util.Log`, dan tanpa flag ini setiap tes ViewModel gagal
karena "not mocked" — bukan karena logika.
