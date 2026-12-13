# PetHeal Android — Security Guidelines

> Aturan keamanan yang **wajib** dipertahankan. Setiap perubahan yang
> menyentuh token, rekam medis, pembayaran, atau penyimpanan lokal harus
> dibaca bersama dokumen ini. Terakhir diperbarui: 2026-12-13.

---

## 1. Model ancaman singkat

| Aspek | Asumsi |
|---|---|
| Perangkat | Bisa hilang/dicuri, bisa di-root, bisa dipakai bergantian anggota keluarga |
| Jaringan | Publik/tidak tepercaya; backend di belakang HTTPS |
| Klien | Dapat dimodifikasi (APK di-decompile), jadi **tidak ada keputusan keamanan yang boleh bergantung pada klien** |
| Data sensitif | Rekam medis hewan, data pemilik, transaksi pembayaran, token sesi 30 hari |

---

## 2. Token & sesi

**Aturan**
1. Token hanya disimpan **terenkripsi** (`TokenCipher`, AES-GCM, kunci
   AndroidKeyStore non-exportable).
2. Salinan untuk cold start (`petheal_session_snapshot`) juga terenkripsi —
   **jangan pernah** menulis token mentah ke SharedPreferences.
3. Token tidak boleh muncul di log, URL, nama berkas, atau analitik.
4. Sesi berakhir → **seluruh** data akun dihapus (`AccountDataJanitor`):
   snapshot offline, cache HTTP API, cache gambar, berkas ekspor sementara, sesi.
5. Jalur logout manual dan jalur 401 **wajib** memakai pembersihan yang sama.

**Berkas kunci**: `data/local/TokenCipher.kt`, `PreferencesManager.kt`,
`AccountDataJanitor.kt`, `data/remote/NetworkInterceptor.kt`,
`ui/navigation/NavigationViewModel.kt`, `data/repository/AuthRepository.kt`.

**Uji regresi**: `AccountDataJanitorTest` (instrumentasi),
`BookingSubmitPolicyTest`, serta pemeriksaan manual `run-as` (lihat
`TESTING_GUIDE.md` §5).

---

## 3. Rekam medis

1. Semua jalur masuk rekam medis (daftar, detail, hasil lab, notifikasi, tautan
   dari booking, deep link) **wajib** melewati `MedicalRecordAccessGate`.
2. Bila saklar "Kunci rekam medis" aktif, satu autentikasi membuka seluruh sesi
   (`MedicalRecordAccessSession`); logout/401 menutupnya kembali.
3. Jangan menambah layar baru yang menampilkan isi rekam medis tanpa gerbang ini.

---

## 4. Pembayaran

1. **Status pembayaran** hanya dari backend (`payment/transaction-status`,
   `payment/sync-status`). URL WebView bukan sumber kebenaran.
2. **Nominal** selalu dihitung/diverifikasi server. Klien tidak boleh menambah
   endpoint yang menerima nominal tanpa validasi server.
3. **WebView pembayaran**:
   - `javaScriptEnabled` boleh, tetapi `allowFileAccess=false`,
     `allowContentAccess=false`, `allowFileAccessFromFileURLs=false`,
     `allowUniversalAccessFromFileURLs=false`, `mixedContentMode=NEVER_ALLOW`.
   - `onReceivedSslError` → `handler.cancel()` (tidak ada bypass sertifikat).
   - Skema berbahaya (`javascript:`, `file:`, `content:`, `intent:`) diblokir
     (`PaymentWebViewPolicy.isBlockedScheme`).
   - "Selesai" hanya dari `/finish` resmi Midtrans atau
     `transaction_status=settlement|capture` yang eksplisit.
4. **Host Snap** ditentukan build type: debug = sandbox, release = produksi.
   Jangan pernah menaruh host sandbox di `defaultConfig`.
5. `redirect_url` dari server divalidasi (`isTrustedNavigation`); token Snap
   dirangkai hanya dengan host resmi Midtrans.

**Uji regresi**: `PaymentWebViewPolicyTest` (8 tes).

---

## 5. Jaringan

1. `res/xml/network_security_config.xml`: `cleartextTrafficPermitted="false"` dan
   hanya CA sistem (tidak ada CA pengguna).
2. Jangan menambahkan `android:usesCleartextTraffic="true"` atau `TrustManager`
   kustom.
3. Logging HTTP hanya di debug dan `Authorization` di-redact.
4. `RetryInterceptor` hanya mengulang GET.

---

## 6. Platform (manifest & komponen)

| Aturan | Status saat ini |
|---|---|
| `android:allowBackup="false"` + aturan ekstraksi | ya |
| Komponen diekspor minimal | hanya `MainActivity` (launcher + deep link) |
| Receiver/service lain | `exported="false"` |
| FileProvider | `exported="false"`, `grantUriPermissions="true"`, path terbatas di `res/xml/file_paths.xml` |
| Izin media/penyimpanan | **tidak ada** (memakai system photo picker + MediaStore) |
| PendingIntent | selalu `FLAG_IMMUTABLE` |
| Orientasi | portrait-only (keputusan produk, lihat `DESIGN_SYSTEM.md`) |
| `debuggable` | hanya build debug (default AGP) |

Notifikasi: `VISIBILITY_PRIVATE` + `setPublicVersion` generik untuk semua
notifikasi yang memuat nama hewan/obat/dokter.

---

## 7. Rahasia & penandatanganan

1. `keystore.properties`, `*.jks`, `*.keystore`, `keystore/` **wajib** ada di
   `.gitignore` (sudah ditambahkan).
2. `local.properties` dan `google-services.json` tidak di-commit.
3. Tidak ada API key/secret di kode Kotlin. Kredensial Midtrans hanya di backend.
4. DSN Sentry bersifat publik (tertanam di APK) — itu normal, tetapi jangan
   menambahkan PII ke event (sudah di-scrub `SentryScrubber`).

---

## 8. Deep link & intent

- Skema `petheal://open/<target>/<id>` hanya membawa id numerik; data tetap
  diambil dari server dengan token pengguna, dan rekam medis tetap melewati
  gerbang biometrik.
- Intent dari notifikasi divalidasi: `navigate_to` wajib ada; id negatif/0
  diabaikan; extra dibersihkan setelah diproses agar tidak memicu navigasi ulang.
- Jangan menambahkan intent-filter baru tanpa mempertimbangkan siapa yang bisa
  memicunya.

---

## 9. Checklist review keamanan untuk PR

- [ ] Tidak ada token/PII baru di log atau nama berkas.
- [ ] Penyimpanan baru untuk data akun ikut dibersihkan oleh `AccountDataJanitor`.
- [ ] Endpoint baru memakai server sebagai sumber otorisasi (tidak ada `user_id`
      dari klien).
- [ ] Layar rekam medis baru dibungkus `MedicalRecordAccessGate`.
- [ ] Tombol aksi sensitif dinonaktifkan selama permintaan berjalan.
- [ ] WebView baru memakai `PaymentWebViewPolicy` + SSL error cancel.
- [ ] Izin Android baru dijustifikasi (dan dihindari bila mungkin).
- [ ] `./gradlew lintDebug` tetap 0 error.

---

## 10. Batasan yang diketahui (jujur)

| Batas | Dampak | Mitigasi saat ini |
|---|---|---|
| Tidak ada sertifikat pinning | MITM dengan CA tepercaya perangkat tetap mungkin | TLS + CA sistem; backend HTTPS |
| Token tidak dirotasi (lifetime 30 hari) | jendela kompromi panjang | enkripsi at-rest + pembersihan sesi |
| `X-Device-Id` dibuat klien | lockout per perangkat bisa diakali dengan ID baru | rate limit server tetap berlaku per akun/IP |
| Berkas ekspor (PDF/PNG) di Downloads/Pictures tetap ada setelah logout | anggota keluarga lain dapat membukanya lewat aplikasi Files | pengguna yang memilih mengekspor; lihat `KNOWN_ISSUES.md` #6 |
| Tidak ada `FLAG_SECURE` pada layar rekam medis | screenshot oleh aplikasi lain mungkin | pertimbangkan bila kebijakan klinik menuntut |
| Root/emulator tidak dideteksi | analisis dinamis mudah | di luar cakupan proyek akademik |

Lihat juga `KNOWN_ISSUES.md` untuk isu yang masih terbuka.

---

## 11. Cache gambar dan isolasi akun

- Cache gambar Coil bersifat global per URL. Karena itu **logout wajib**
  membersihkannya (`AccountDataJanitor`), dan `PhotoVersionStore` harus
  dikosongkan pada jalur yang sama.
- `PhotoVersionStore` hanya menyimpan token waktu per path — bukan data pribadi.
  Jangan menyimpan nama berkas lengkap berisi nama pengguna di situ.
- Saat menambah unggahan berkas baru: panggil `PhotoVersionStore.bump(<path>)`
  hanya setelah respons sukses, dan jangan pernah `imageLoader.diskCache.clear()`
  di tengah sesi (menghapus cache seluruh aplikasi, mahal dan tidak perlu).

## 12. Aturan yang tidak boleh dilanggar pada gerbang rekam medis

1. `MedicalRecordAccessGate` membungkus **setiap** destinasi yang menampilkan
   data rekam medis (daftar, detail, hasil lab) — termasuk jalur notifikasi dan
   deep link. Menambah layar rekam medis baru tanpa gate = regresi SEC-03.
2. Konten sensitif dirender **hanya** oleh `MedicalRecordGateContent` ketika
   `loading == false` dan `locked == false`. Jangan menambahkan jalan pintas
   (`if (debug)`, `if (screenshot)`) yang melewati gerbang.
3. Sesi terbuka harus diputus pada: logout, 401, ganti akun, dan saat aplikasi
   kembali dari background melewati batas waktu (lihat
   `MedicalRecordAccessSession`).

---

## 13. TLS, certificate pinning, dan rotasi token (putaran 3)

### Wajib TLS di rilis
`AppModule.provideOkHttpClient` memakai `ConnectionSpec.MODERN_TLS` untuk build
non-debug. Artinya build rilis **tidak bisa** bicara lewat HTTP polos, bahkan
bila `BACKEND_BASE_URL` di `local.properties` salah. Debug dibiarkan fleksibel
untuk backend lokal (mis. `10.0.2.2:8000`).

### Pinning (opsional, default nonaktif)
Diaktifkan lewat `local.properties`:

```
CERTIFICATE_PIN_HOST=api.domain-resmi.id
CERTIFICATE_PINS=sha256/<pin-sertifikat-aktif>=,sha256/<pin-CA-backup>=
```

Aturan operasional (jangan dilanggar):
1. Selalu dua pin: sertifikat daun **dan** CA penerbit (backup).
2. Ganti pin ≥60 hari sebelum sertifikat diperbarui; rilis versi berisi pin
   lama**+**baru, baru perbarui sertifikat.
3. Bila domain backend masih tunnel/berputar: **jangan** aktifkan. Salah pin
   berarti SEMUA pengguna tidak bisa menghubungi server dan hanya bisa
   diperbaiki lewat rilis baru.
4. Uji rilis di perangkat nyata sebelum distribusi.

`CertificatePins.parse/buildPinner` menolak konfigurasi tidak lengkap (host
kosong atau pin tanpa awalan `sha256/`) agar tidak terjadi pinner setengah jadi.

### Rotasi token: belum didukung backend
Backend (Sanctum) menerbitkan token saat login dan mencabutnya saat logout /
revoke-all; **tidak ada** endpoint rotate/refresh. Karena itu klien tidak
melakukan rotasi sendiri — token lama akan tetap sah di server dan sesi bisa
pecah. Kontrak yang diusulkan ada di `KNOWN_ISSUES.md` #15.

---

## 14. Dokumen ekspor (bukti bayar / salinan rekam medis)

- Berkas disimpan ke MediaStore publik (`Pictures/PetHeal`, `Downloads/PetHeal`)
  sehingga tetap milik pengguna dan **tidak** dihapus otomatis saat logout.
- Setiap penyimpanan dicatat di `ExportLedger` (URI + nama + jenis + waktu).
- `AccountDataJanitor` mengosongkan **metadata** ledger saat logout; akun
  berikutnya tidak melihat daftar dokumen akun sebelumnya.
- Pengguna dapat menghapus berkasnya lewat **Privasi & Keamanan → Hapus dokumen
  yang pernah diekspor** (konfirmasi dulu). Hanya URI yang tercatat yang
  dihapus, bukan isi folder.
- Nama berkas sengaja tidak memuat nama pemilik/hewan (hanya nomor invoice /
  order) agar folder bersama tidak membocorkan identitas.
