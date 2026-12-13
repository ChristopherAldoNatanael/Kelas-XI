# Known Issues & Open Decisions — PetHeal Android

> Daftar jujur hal yang **belum** selesai, beserta dampak dan langkah
> berikutnya. Diperbarui: 2026-12-13 (putaran 3). Item yang sudah selesai
> dipindahkan ke bagian **Selesai** di bawah agar riwayatnya tidak hilang.

Prioritas: **P0** memblokir produksi, **P1** tinggi, **P2** menengah, **P3** poles.

---

## Terbuka

### 1. Alur tersambung Hilt/backend belum diuji end-to-end (P1)
- **Kondisi:** sejak putaran 3 ada 209 unit test (termasuk ViewModel login,
  booking, pembayaran, dan kontrak PaymentRepository) + 41 tes instrumentasi.
  Yang **belum** ada: tes yang menjalankan Activity sungguhan dengan sesi palsu
  sampai ke backend palsu (Hilt `@TestInstallIn`) — jalur
  NavHost → layar → ViewModel → repository → jaringan.
- **Dampak:** regresi pada perakitan navigasi/DI tidak tertangkap otomatis.
- **Langkah:** buat `NetworkModule` palsu + `FakeApiService` (pola Proxy di
  `PaymentRepositoryContractTest`), lalu `createAndroidComposeRule<MainActivity>()`.

### 2. Dua layar masih besar (P2)
- **Kondisi:** `PetDetailScreen.kt` 1.661 dan `MedicalRecordDetailScreen.kt`
  1.898 baris setelah pemecahan putaran 3 (dari 3.242 dan 2.899). Keduanya
  layar detail dengan banyak bagian mandiri.
- **Dampak:** perubahan pada satu bagian menuntut navigasi berkas panjang.
- **Langkah:** pecah per bagian (mis. `PetHealthTracking.kt`, `PetDialogs.kt`,
  `MedicalRecordPaymentSection.kt` + `MedicalRecordCareSection.kt`).

### 3. Utang design system (P2)
- **Kondisi:** 512 radius literal, 1.300 `fontSize` literal, 175 teks < 11sp,
  337 string hardcoded. Dibekukan oleh `tools/check_design_system.sh`.
- **Dampak:** tampilan masih bisa menyimpang antar layar; lokalisasi belum siap.
- **Langkah:** setiap kali menyentuh layar, ganti literal → token dan
  `stringResource`; turunkan baseline dengan `--update` setelah jumlah turun.

### 5. Evakuasi cache HTTP terlalu luas (P3)
- **Kondisi:** setiap tulisan sukses memanggil `httpCache.evictAll()` (50 MB).
- **Dampak:** daftar dimuat ulang dari jaringan setelah aksi tulis apa pun.
- **Langkah:** ganti dengan invalidasi per-prefix (butuh pembungkus cache
  sendiri) atau naikkan TTL untuk master data.

### 6. Berkas ekspor tetap ada setelah logout (P2, keputusan produk)
- **Kondisi:** PDF rekam medis & bukti pembayaran disimpan ke
  `Downloads/PetHeal` / `Pictures` lewat MediaStore. `AccountDataJanitor` tidak
  menghapus berkas milik pengguna di penyimpanan bersama.
- **Dampak:** anggota keluarga lain dapat membuka berkas tersebut lewat aplikasi
  Files setelah logout.
- **Langkah:** tambahkan aksi "Hapus dokumen yang pernah diekspor" di
  Privasi & Keamanan, atau catat URI ekspor agar dapat dihapus saat logout.
  Perlu keputusan produk (menghapus dokumen pengguna bisa dianggap merusak).

### 7. Tidak ada sertifikat pinning / rotasi token (P2)
- Lihat `SECURITY_GUIDELINES.md` §10. Di luar cakupan akademik, tetapi perlu
  dicatat untuk produksi.

### 8. Unggah mapping Sentry belum pernah dieksekusi (P2)
- **Kondisi:** plugin Gradle Sentry tetap dihapus (tidak kompatibel Gradle 8.9).
  Penggantinya: job CI `release` menjalankan `sentry-cli upload-proguard` dengan
  `--uuid` yang sama dengan `BuildConfig.SENTRY_PROGUARD_UUID`.
- **Yang belum terverifikasi:** job CI itu belum dijalankan sekali pun (repo
  lokal tidak terhubung ke GitHub Actions, `SENTRY_AUTH_TOKEN` tidak tersedia).
  Yang sudah diverifikasi: `assembleRelease` lokal sukses, APK rilis memuat kode
  baru, dan UUID kosong tidak mengubah perilaku SDK.
- **Langkah:** jalankan workflow sekali, pastikan release+mapping muncul di
  Sentry, lalu hapus catatan ini.

### 9. `compileSdk` 34 vs SDK Sentry (P3)
- Sentry 8.67 menyebut kelas API 35. Sudah ditangani dengan `-dontwarn`
  terdokumentasi di `app/proguard-rules.pro`. Naikkan `compileSdk` ke 35 saat
  SDK platform tersedia, lalu hapus aturan tersebut.

### 10. Validasi deep link masih minimal (P3)
- Skema kustom `petheal://open/...` dapat dipicu aplikasi lain. Dampaknya
  navigasi (bukan akses data) karena semua data diambil ulang dengan token.
- **Langkah:** migrasi ke Android App Links (`https://` + `autoVerify`) bila ada
  domain publik.

### 11. Peta `targetSdk` 34 (P3)
- Play Store menuntut target terbaru secara berkala. Naikkan ke 35/36 setelah
  menguji perubahan perilaku (edge-to-edge, izin, notifikasi).

### 12. Home masih `Column + verticalScroll` (P3)
- Semua bagian Home dikomposisi sekaligus. Belum terbukti menjadi bottleneck
  (tidak ada pengukuran), tetapi `LazyColumn` lebih tepat bila konten bertambah.

---

### 13. Macrobenchmark belum menghasilkan angka (P2)
- **Kondisi:** modul `:benchmark` ada dan terkompilasi; runtime belum selesai
  (lihat `TESTING_GUIDE.md` §8).
- **Risiko:** regresi performa tidak terdeteksi otomatis.
- **Langkah:** jalankan di emulator CI (job terpisah) atau perangkat kosong.

### 14. Certificate pinning belum diaktifkan (P2, keputusan operasional)
- **Kondisi:** dukungan sudah ada (`CERTIFICATE_PINS`, `CERTIFICATE_PIN_HOST`,
  `CertificatePins`), default **kosong**. Backend masih di belakang tunnel
  HTTPS yang domainnya dapat berubah; pinning yang salah akan mengunci semua
  pengguna keluar.
- **Langkah:** setelah domain API stabil, isi dua pin (leaf + CA) dan ikuti
  prosedur rotasi di `SECURITY_GUIDELINES.md` §11.

### 15. Rotasi token tidak tersedia di backend (P2, butuh koordinasi backend)
- **Kondisi:** `ApiService` hanya punya `POST auth/logout`; backend memakai
  Sanctum (`createToken` saat login, hapus token saat logout/revoke-all). Tidak
  ada endpoint refresh/rotate.
- **Kenapa tidak dikerjakan:** rotasi token dari klien saja akan membuat sesi
  pecah (token lama masih sah di server sampai dicabut).
- **Kontrak yang diusulkan:** `POST /api/auth/token/rotate` → cabut token lama,
  terbitkan token baru; klien menyimpan hanya token baru dan mengulang satu
  request pada 401 pertama (bukan loop).

## Selesai di putaran 2 (jangan dikerjakan ulang)

| Item lama | Hasil | Bukti |
|---|---|---|
| #1 "tidak ada Compose UI test" | 4 kelas UI test (18 kasus) + seam stateless + tag stabil | `connectedDebugAndroidTest`: 36 tes lulus di Infinix X6855 / Android 16 |
| #2 "BookingsScreen 4.269 baris" | dipecah jadi 3 berkas (1.618/1.698/1.188), 31 fungsi utuh | kompilasi + seluruh tes; daftar fungsi diperiksa |
| #4 "gambar bisa tertinggal" | `PhotoVersionStore` + `?v=` pada `buildPhotoUrl` | `PhotoVersionStoreTest` (7), `PhotoVersionCacheInstrumentedTest` (4) |
| #8 "mapping Sentry tidak terunggah" | job CI + `SENTRY_PROGUARD_UUID` | build rilis lokal sukses; job CI belum dieksekusi |
| Pengingat obat "belum diverifikasi runtime" | 5 tes perangkat: alarm terdaftar di `dumpsys alarm`, catatan bertahan, `rescheduleAll` memulihkan, cancel menghapus | `MedicationReminderDeviceTest` |
| Radius/teks desain | 20 radius → token, 17 teks 10sp → 11sp, baseline turun | `tools/check_design_system.sh` (512/1300/175/337) |


## Selesai di putaran 3 (jangan dikerjakan ulang)

| Item lama | Hasil | Bukti |
|---|---|---|
| "tes ViewModel/repository tidak ada" | 43 tes baru (login 6, booking 10, payment 11, kontrak payment 9, pinning 7) | `testDebugUnitTest`: 209 tes, 0 gagal |
| "PetsScreen 3.242 baris" | 643 / 1.661 / 1.145; 32 fungsi diverifikasi | kompilasi + seluruh tes |
| "MedicalRecordsScreen 2.899 baris" | 1.107 / 1.898; 43 simbol diverifikasi | kompilasi + 41 tes instrumentasi |
| "dokumen ekspor tidak bisa dihapus" | `ExportLedger` + aksi Privasi + log `dibersihkan` saat logout | `ExportLedgerInstrumentedTest` (5) |
| "tidak ada perlindungan salah konfigurasi HTTP" | rilis hanya TLS (`ConnectionSpec.MODERN_TLS`) | `AppModule`; build rilis hijau |
| "profileinstaller usang" | 1.4.1 | `assembleBenchmark` hijau |
| "spinner login bisa macet" (temuan tes) | `try/catch` di `LoginViewModel` | `LoginViewModelTest.loadingIsClearedWhenRepositoryThrows` |

## Keputusan yang diambil (dan alasannya)

| Keputusan | Alasan |
|---|---|
| **Portrait-only** (`screenOrientation="portrait"`) | Tata letak landscape tidak teruji dan tampak rusak (header 45% tinggi layar, nav menutupi kartu). Memblokir rotasi lebih baik daripada menampilkan UI rusak. Bisa dibuka kembali bila ada desain adaptif. |
| **Menghapus SDK Midtrans UIkit** | Tidak pernah diimpor; pembayaran memakai WebView + redirect backend. Menghapusnya mengecilkan APK & permukaan serangan. |
| **Menghapus izin media** | `ActivityResultContracts.GetContent()` (system picker) tidak memerlukan izin. |
| **`testImplementation("org.json:json")`** | `android.jar` menyediakan stub `org.json` yang melempar "not mocked" di unit test. |
| **Suppression lint `JavascriptInterface`** | Lint tidak dapat menyelesaikan tipe generik `remember<T>`; kelas jembatan sudah beranotasi penuh. Suppression dibatasi satu composable dan didokumentasikan. |
| **Snapshot sesi tetap di SharedPreferences (terenkripsi)** | Menghapusnya akan memperlambat permintaan pertama (butuh baca DataStore). Enkripsi + pembersihan saat logout memberi keamanan setara dengan biaya performa minimal. |
| **Tidak mengubah backend** | Semua perbaikan dapat diselesaikan di klien; kontrak server sudah otoritatif (nominal, tenant, kepemilikan). |

---

## Risiko yang tidak dapat diverifikasi di sesi ini

| Risiko | Alasan |
|---|---|
| Alur pembayaran nyata (settlement, refund) | butuh transaksi Midtrans sungguhan |
| Hapus akun end-to-end | destruktif; tidak dijalankan pada akun pengguna |
| Multi-perangkat & pencabutan sesi | butuh dua perangkat dengan akun sama |
| Pengingat obat setelah reboot di perangkat nyata | butuh reboot perangkat uji (tidak dilakukan agar tidak mengganggu pengguna) |
| TalkBack penuh | dinilai lewat kode + pengukuran layout, bukan sesi screen reader |
