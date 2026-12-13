# PetHeal Android — Testing Guide

> Apa yang diuji, bagaimana menjalankannya, dan bagaimana menambah tes baru.
> Terakhir diperbarui: 2026-12-13 (putaran 3 - tes ViewModel/repository + modul benchmark).
> Hasil terakhir dicatat di bagian 6.

---

## 1. Perintah

```bash
# Unit test (JVM, cepat, tanpa perangkat)
./gradlew testDebugUnitTest

# Laporan HTML
# app/build/reports/tests/testDebugUnitTest/index.html

# Test instrumentasi + Compose UI test (butuh perangkat/emulator)
./gradlew connectedDebugAndroidTest
# laporan: app/build/reports/androidTests/connected/index.html

# Lint (gerbang: 0 error)
./gradlew lintDebug

# Gerbang design system (ratchet)
bash tools/check_design_system.sh

# Semua gerbang sekaligus
./gradlew assembleDebug lintDebug testDebugUnitTest && bash tools/check_design_system.sh
```

Test yang memerlukan backend nyata (`BackendIntegrationTest`) memakai
`-Dbackend.url=...`; default `http://127.0.0.1:8000/api/`. Bila backend tidak
tersedia, satu tes di-skip (bukan gagal).

---

## 2. Struktur

| Lokasi | Jenis | Cakupan |
|---|---|---|
| `app/src/test/java/com/christopheraldoo/petheal/` | JVM | logika murni, kontrak, **ViewModel + repository** (29 kelas, 209 tes) |
| `app/src/androidTest/java/com/christopheraldoo/petheal/` | instrumentasi | Android asli + **Compose UI test** (9 kelas, 41 tes) |
| `benchmark/` | Macrobenchmark | build mendekati rilis (lihat §8) |

### Kelas tes ViewModel/repository (putaran 3)

| Kelas | Menjaga |
|---|---|
| `LoginViewModelTest` (6) | sesi sukses, akun tanpa nomor telepon, sandi salah, kunci perangkat (dan request tidak dikirim saat terkunci), Turnstile kosong, exception tak terduga tidak mematikan spinner selamanya |
| `BookingViewModelTest` (10) | kirim-ganda, validasi pra-kirim (hewan/layanan/jam/harga), timeout + retry, `slot_conflict` mengosongkan jam, error server mempertahankan form, draft pulih setelah proses mati, isi `BookingRequest` |
| `PaymentViewModelTest` (11) | token Snap dibuat/ditolak, preflight gagal tidak memblokir, kirim-ganda, settlement/pending/deny/expire/tak dikenal, pembatalan pengguna, `snapNeedsRenewal` (murni) |
| `PaymentRepositoryContractTest` (9) | pemetaan amplop respons, body kosong, pesan backend, 401/422, exception tidak bocor ke pengguna, pemetaan status otoritatif server |
| `CertificatePinsTest` (7) | konfigurasi pinning tidak menghasilkan pinner setengah jadi |

Pola yang dipakai:
- `Dispatchers.setMain(StandardTestDispatcher())` + `advanceUntilIdle()`/`runCurrent()`;
- repository di-`mockk` (relaxed) **kecuali** `PaymentRepository` yang memakai `spyk` di atas instance nyata supaya pemetaan status dijalankan kode produksi;
- StateFlow milik repository (`refreshVersion`, `ratingVersion`) wajib diganti `MutableStateFlow` — mock relaxed mengembalikan Flow tiruan yang tidak pernah selesai.


### Kelas UI test (Compose, di perangkat)

| Kelas | Menjaga |
|---|---|
| `MedicalRecordGateUiTest` (6) | konten rekam medis TIDAK dirender sebelum terbuka; tombol buka hanya ada bila sensor tersedia |
| `PaymentResultUiTest` (6) | `pending`/gagal/status tak dikenal tidak pernah tampil seperti sukses; aksi primer & error screen |
| `BottomNavAccessibilityTest` (3) | label di 100%, label disembunyikan di 130% tetapi `contentDescription` tetap ada, target ≥48dp |
| `BookingCardUiTest` (3) | identitas transaksi tampil; kartu tanpa klinik tidak meminjam klinik lain |
| `MedicationReminderDeviceTest` (5) | alarm benar-benar terdaftar di `dumpsys alarm`, catatan bertahan, `rescheduleAll` memulihkan, `cancel` menghapus |
| `PhotoVersionCacheInstrumentedTest` (4) | versi cache foto persisten & dibersihkan saat logout |
| `AccountDataJanitorTest`, `SecurityAndCacheInstrumentedTest` | pembersihan disk & token terenkripsi |

Prinsip UI test proyek ini:
- uji **composable stateless** (`MedicalRecordGateContent`, `BookingCard`,
  `PaymentResultScreen`, `PetHealFloatingBottomNav`) — tanpa Hilt, tanpa backend;
- pakai `testTag` dari objek tag (`MedicalRecordGateTags`, `PaymentTestTags`,
  `BookingTestTags`, `PetHealNavTestTags`), bukan koordinat;
- nama tes **tanpa spasi/backtick** — D8 menolak SimpleName berisi spasi pada
  dex < 040 (minSdk 24);
- untuk node di dalam parent yang di-merge (mis. tab), pakai
  `onAllNodesWithTag(..., useUnmergedTree = true)`.

`org.json:json` ditambahkan sebagai `testImplementation` karena `android.jar`
menyediakan stub yang melempar `"not mocked"`.

---

## 3. Daftar unit test (23 kelas, 159 tes)

| Kelas | Menguji |
|---|---|
| `PaymentWebViewPolicyTest` **(baru)** | host Midtrans tepercaya, skema berbahaya, `/finish`, `transaction_status` eksplisit, parsing parameter |
| `BookingSubmitPolicyTest` **(baru)** | tombol booking nonaktif saat `isLoading`, permintaan kedua diabaikan, sesi kunci rekam medis buka/tutup |
| `MedicationReminderStoreTest` **(baru)** | serialisasi pengingat obat, data rusak, batas jam, ID notifikasi unik per obat |
| `BookingSlotAvailabilityTest` | slot lewat/tersedia |
| `SlotDayStateTest` | state hari & cuti |
| `PasswordRulesTest` | kebijakan sandi |
| `PhoneNumberTest` | normalisasi nomor Indonesia |
| `ClinicContactTest` | pesan bantuan & kontak klinik |
| `ContractParsingTest` | parsing amplop respons backend |
| `OwnerPortalContractTest` | kontrak portal pemilik |
| `MedicalExtraReceiptTest`, `MedicalRecordPdfNameTest` | nama & isi bukti/PDF |
| `PaymentSettlementTest` | klasifikasi status settlement |
| `MidtransMethodMapperTest` | kode metode Midtrans ↔ label |
| `OfflineFileStoreTest` | tulis/baca/atomik cache |
| `QueueAnnouncementTest` | teks pengumuman antrian |
| `QueryFlagTest` | flag query (`open_now=1/0`) |
| `NavigationStabilityFixesTest` | bentuk route string |
| `DemoFixesRegressionTest` | regresi perbaikan demo |
| `EditPetPrefillTest` | prefill form edit hewan |
| `DeviceSecurityFormattingTest` | format perangkat/kejadian |
| `RefundAccountLogicTest` | validasi rekening refund |
| `BackendIntegrationTest` | kontrak nyata (butuh backend) |

## 4. Daftar test instrumentasi (2 kelas)

| Kelas | Menguji |
|---|---|
| `SecurityAndCacheInstrumentedTest` | `TokenCipher` round-trip dengan AndroidKeyStore, `OfflineFileStore` di `filesDir` |
| `AccountDataJanitorTest` **(baru)** | penghapusan cache HTTP, cache gambar, berkas sementara; idempoten |

---

## 5. Verifikasi manual yang direkomendasikan (per rilis)

Tidak ada UI test otomatis; jalur-jalur ini wajib dicek manual di perangkat.

| # | Skenario | Kriteria lulus |
|---|---|---|
| 1 | Login → Beranda | data pengguna tampil, tanpa crash |
| 2 | Font scale 1.3 → tab bawah | ikon saja, kelima tab terbaca TalkBack (desc ada) |
| 3 | Font scale 1.0 → tab bawah | label tampil utuh |
| 4 | Booking: pilih hewan/dokter/layanan/jam → tekan CTA dua kali cepat | hanya satu booking terkirim (tombol nonaktif saat proses) |
| 5 | Deep link `petheal://open/booking/999999` | error state, tanpa crash, ada tombol kembali |
| 6 | Rekam medis: aktifkan kunci di Privasi & Keamanan → buka daftar, detail (dari notifikasi/booking), hasil lab | semuanya meminta biometrik/PIN |
| 7 | Logout | seluruh data akun hilang; login akun lain tidak melihat data lama |
| 8 | Sesi berakhir (401) | data offline/cache gambar terhapus sebelum layar Login |
| 9 | Pengingat obat: pasang, reboot perangkat | pengingat berbunyi lagi sesuai jam; tap membuka rekam medis |
| 10 | Notifikasi di layar kunci | isi hanya "Buka aplikasi untuk melihat detail" |
| 11 | Pembayaran sandbox (debug) | halaman Snap sandbox, status dari backend |
| 12 | Rotasi perangkat | layar tetap portrait (kebijakan) |

Verifikasi penyimpanan token (butuh build debug terpasang):

```bash
adb shell run-as com.christopheraldoo.petheal cat shared_prefs/petheal_session_snapshot.xml \
  | grep -o 'auth_token_sync">[^<]*'   # harus berawalan enc1:
adb shell run-as com.christopheraldoo.petheal cat files/datastore/petheal_prefs.preferences_pb \
  | grep -c 'enc1:'                    # harus >= 1
```

---

## 6. Hasil terakhir (2026-12-13)

| Gerbang | Perintah | Hasil |
|---|---|---|
| Build debug | `./gradlew assembleDebug` | **BUILD SUCCESSFUL** (APK ±31 MB) |
| Build rilis | `./gradlew assembleRelease` | **BUILD SUCCESSFUL** (APK ±9,9 MB, R8) |
| Unit test | `./gradlew testDebugUnitTest` | **209 tes, 0 gagal, 1 skip** (29 kelas) |
| Instrumentasi + UI test | `./gradlew connectedDebugAndroidTest` | **41 tes, 0 gagal** di Infinix X6855 / Android 16 |
| Lint | `./gradlew lintDebug` | **0 error, 99 warning** |
| Design system | `bash tools/check_design_system.sh` | lulus (baseline 512/1300/175/337, tanpa kenaikan) |
| Perangkat | Infinix X6855, Android 16 | instal & jalan, 0 FATAL/ANR di logcat |
| Font scale 1.3 | `uiautomator dump` | 144 node, **0 teks terpotong ("…")**, 5 tab ikon-saja |
| Performa (ukur) | `dumpsys gfxinfo` setelah 6 swipe pada Home (sesi login) | 848 frame, **0,24% janky**, p95 12 ms, 0 missed vsync |
| Cold start | `am start -W` | **796 ms** (TotalTime, n=1) |

Catatan jujur soal angka performa:
- Diukur pada Infinix X6855 (Android 16), bukan patokan semua perangkat.
- Cold start hanya **satu** sampel valid; pengukuran ulang setelah
  `am force-stop` gagal karena manajemen pembekuan aplikasi OEM (launch
  menghasilkan `TotalTime: 0` dan proses tidak hidup). Peluncuran lewat
  `monkey` berhasil, jadi ini perilaku perangkat, bukan aplikasi.
- Setelah sesi uji, aplikasi berada di layar Login (sesi pengguna tidak
  tersedia untuk pengukuran ulang pada layar berisi daftar bergulir).
- Tidak ada Macrobenchmark resmi (lihat `KNOWN_ISSUES.md`).

---

## 7. Menambah tes baru

1. Logika yang ingin diuji harus bisa dipisah dari Android (contoh:
   `PaymentWebViewPolicy`, `BookingSubmitPolicy`, `MedicationReminderStore.decode`).
2. Buat kelas `XxxTest` di `app/src/test/java/com/christopheraldoo/petheal/`.
3. Satu perilaku per tes; nama tes **camelCase** tanpa spasi (D8 menolak spasi
   pada dex < 040), isi nama menjelaskan hasil yang diharapkan.
4. Untuk Android asli (Keystore, SharedPreferences, filesDir) taruh di
   `androidTest/` dan jangan menyentuh sesi pengguna yang sedang login
   (contoh: `AccountDataJanitor.clearDiskCaches`, bukan
   `clearAccountScopedData`).
5. Tambahkan baris di tabel bagian 3 agar dokumentasi tidak tertinggal.

---

## 8. Kesenjangan yang diketahui

- **Tidak ada Compose UI test** dan tidak ada `testTag`. Ini kesenjangan
  terbesar (lihat `KNOWN_ISSUES.md` #1). Prioritas berikutnya: tes UI untuk
  alur booking, pembayaran, dan gerbang rekam medis.
- Tidak ada pengukuran performa otomatis (Macrobenchmark/baseline profile).
- `BackendIntegrationTest` bergantung pada backend lokal (1 tes di-skip bila
  backend tidak siap).

---

## 8. Macrobenchmark (modul `:benchmark`)

```bash
./gradlew :benchmark:connectedBenchmarkAndroidTest
```

Isi: cold start (CompilationMode.Partial), cold start tanpa kompilasi AOT,
geser layar Login (FrameTimingMetric). Memakai varian `benchmark` aplikasi
(R8 aktif, ditandatangani kunci debug) sehingga angkanya mendekati rilis.

**Status jujur: modul terkompilasi dan lolos `assembleBenchmark`, tetapi angka
belum terkumpul di sesi ini.** Iterasi pertama gagal karena
`profileinstaller` 1.3.1 menolak dipasang di SDK 36 (sudah dinaikkan ke 1.4.1),
lalu run dibatalkan karena durasi: satu iterasi partial compilation di perangkat
uji memakan ~15 menit sehingga 3 benchmark x 3 iterasi tidak selesai dalam
batas waktu sesi. Jalankan ulang di perangkat yang lebih longgar/emulator CI.

Yang tidak diukur dan alasannya: beranda, daftar booking, daftar hewan, rekam
medis — semuanya butuh akun + backend nyata; mengukurnya dengan data palsu akan
menghasilkan angka yang tidak mewakili produksi.
