# PetHeal Android — Project Architecture

> Dokumen ini menjelaskan **kondisi kode saat ini** (setelah transformasi
> 2026-12-13). Setiap klaim di sini dapat diverifikasi di berkas yang disebut.
> Terakhir diperbarui: 2026-12-13.

---

## 1. Ringkasan

| Aspek | Nilai |
|---|---|
| Package / applicationId | `com.christopheraldoo.petheal` |
| Sudut pandang produk | Aplikasi pasien/pemilik hewan untuk ekosistem PetHeal (multi-klinik) |
| Ukuran sumber | 203 berkas Kotlin di `app/src/main`, ±69.900 baris |
| Modul Gradle | 1 modul (`:app`) |
| minSdk / targetSdk / compileSdk | 24 / 34 / 34 |
| Kotlin / AGP / Gradle | 1.9.22 / 8.7.0 / 8.9 |
| UI | Jetpack Compose (BOM 2023.10.01), Material 3 |
| DI | Hilt 2.48 |
| Jaringan | Retrofit 2.9 + OkHttp 4.12 + Gson |
| Penyimpanan | DataStore Preferences + SharedPreferences (snapshot sinkron) + cache berkas JSON |
| Backend | Laravel (`../PetHeal_Backend`), REST JSON, Bearer Sanctum |

---

## 2. Lapisan dan aturan dependensi

```
┌──────────────────────────────────────────────────────────────┐
│ UI (ui/**)                                                    │
│  MainActivity → PetHealNavHost (45 destinasi)                 │
│    45 screen composable + komponen bersama (ui/components/**)  │
└───────────────▲──────────────────────────────────────────────┘
                │ StateFlow + collectAsStateLifecycleAware
┌───────────────┴──────────────────────────────────────────────┐
│ ViewModel (37)                                                │
│  ui/screens/**/...ViewModel, ui/navigation/*ViewModel         │
│  Hanya memanggil repository; tidak pernah menyentuh ApiService │
└───────────────▲──────────────────────────────────────────────┘
                │ suspend fun / Flow
┌───────────────┴──────────────────────────────────────────────┐
│ Repository (23) — data/repository/**                          │
│  ApiService + OfflineCache + PreferencesManager               │
│  Memetakan error HTTP → pesan Indonesia (masih di lapisan ini)│
└───────────────▲──────────────────────────────────────────────┘
                │
┌───────────────┴──────────────────────────────────────────────┐
│ Data sources                                                  │
│  remote: ApiService (139 endpoint), NetworkInterceptor,        │
│          RetryInterceptor, NetworkMonitor, CertificatePins     │
│  local : PreferencesManager, TokenCipher, OfflineCache,        │
│          AccountDataJanitor, SessionEvents, PhotoVersionStore, │
│          ExportLedger                                          │
└──────────────────────────────────────────────────────────────┘
```

Aturan yang dipatuhi di seluruh kode: **UI tidak memanggil Retrofit langsung**.
Pengecualian yang disengaja: layar `settings`/`payment` memakai ViewModel yang
mendelegasikan ke repository, bukan `ApiService`.

---

## 3. Titik masuk aplikasi

1. `PetHealApplication` (`@HiltAndroidApp`, `ImageLoaderFactory`)
   - `initSentry()` — hanya aktif bila `BuildConfig.SENTRY_DSN` tidak kosong.
   - `NotificationChannels.ensureCreated()` setelah 400 ms di `ApplicationScope`.
   - `AppVisibilityTracker.register()` — menentukan TTS antrian vs notifikasi.
   - `SessionCacheBootstrap.start()` — menyalin token + slug klinik ke cache memori
     `NetworkInterceptor` (menghindari `runBlocking` di thread jaringan).
   - `PhotoVersionStore.init(this)` — memuat versi foto per path dari
     SharedPreferences; dipakai `buildPhotoUrl` sebagai cache-buster.
2. `MainActivity` (`FragmentActivity`, `screenOrientation="portrait"`)
   - `enableEdgeToEdge()`, `PetHealTheme { PetHealNavHost() }`.
   - Menangani **semua** intent masuk: deep link `petheal://open/...` dan
     `navigate_to=notification_target` + `booking_id` / `medical_record_id` /
     `conversation_id` / `service_request_id` / `pet_id` / `doctor_id`.
   - Meminta izin `POST_NOTIFICATIONS` (API 33+) 1,5 detik setelah frame pertama.

---

## 4. Navigasi

- Satu `NavHost` berbasis route string (`ui/navigation/Screen.kt`) dengan
  **45 destinasi**; deklarasi di `PetHealNavHost.kt`.
- 5 tab bawah (`PetHealBottomNav`): Beranda, Hewan, Booking, Rekam Medis, Profil.
  Perpindahan tab memakai `navigateToTab()` (singleTop + popUpTo(Home) +
  saveState/restoreState) sehingga tidak menumpuk entri tab.
- Anti ketuk-ganda: `NavGate` (400 ms) membungkus `goTo()`/`goBack()`.
- Animasi terpusat di `PetHealTransitions.kt` (fade untuk tab, dorong untuk
  detail, naik dari bawah untuk transaksi).
- Sesi berakhir (401): `SessionEvents` → `NavigationViewModel.clearExpiredSession()`
  → bersihkan data akun → `navigate(Login) { popUpTo(0) }`.

### Daftar route penting

| Route | Layar | Catatan |
|---|---|---|
| `home` | HomeScreen | dashboard, kartu persiapan akun, quick actions |
| `clinics/discover`, `clinics/{slug}`, `compare?...` | discovery | multi-klinik, filter, perbandingan harga |
| `bookings`, `bookings/start?`, `bookings/create/{doctorId}/{petId}`, `bookings/{id}` | booking | daftar (`BookingsScreen.kt`), detail (`BookingDetailScreen.kt`), pembuatan (`CreateBookingScreen.kt`) |
| `pets`, `pets/{id}`, `pets/add` | hewan | daftar (`PetsScreen.kt`), detail (`PetDetailScreen.kt`), form (`PetFormScreens.kt`) |
| `medical-records`, `medical-records/{id}` | rekam medis | daftar (`MedicalRecordsScreen.kt`), detail (`MedicalRecordDetailScreen.kt`) — keduanya di belakang gate |
| `payment/{bookingId}/{isDp}/{totalAmount}/{isRemaining}?methods`, `payment-medical/...`, `payment-result/...` | pembayaran | WebView Snap + layar hasil (`PaymentResultScreens.kt`) |
| `medical-records`, `medical-records/{id}`, `lab-results` | rekam medis | dilindungi `MedicalRecordAccessGate` |
| `pet-shop`, `pet-shop/product/{id}`, `pet-shop/checkout`, `pet-shop/orders`, `pet-shop/orders/{id}`, `pet-shop/orders/{id}/receipt` | pet shop | keranjang di `PetShopRepository` (singleton) |
| `chats`, `chats/{id}?` | chat dokter | long-poll + berhenti saat layar tidak terlihat |
| `service-requests?...` | pengajuan layanan | bukan booking; booking dibuat setelah tawaran diterima |
| `profile`, `profile/edit`, `privacy-security`, `devices-security`, `help-support`, `about`, `notifications` | akun & pengaturan | — |

---

## 5. Alur data

```
Klik pengguna
  → Composable memanggil fungsi ViewModel
  → ViewModel: viewModelScope.launch { repository.xxx() }
  → Repository: apiService.xxx()  (Bearer + X-Clinic-Slug dari NetworkInterceptor)
     ├─ sukses → model → Result.Success
     ├─ gagal jaringan → OfflineCache (bila layar mendukung) → Result.Success(fromCache)
     └─ gagal HTTP → Result.Error(pesan Indonesia, code)
  → ViewModel memperbarui StateFlow
  → Composable recompose lewat collectAsStateLifecycleAware (berhenti saat STOPPED)
```

`Result<T>` didefinisikan **satu kali** di `data/repository/AuthRepository.kt`
(`Success` / `Error` / `Loading`) dan dipakai seluruh repository.

---

## 6. Siklus autentikasi

| Tahap | Mekanisme | Berkas |
|---|---|---|
| Login email | `POST auth/login` (+ captcha bila diminta) → token | `AuthRepository.login` |
| Login Google | Firebase ID token → `POST auth/firebase-login` | `LoginScreen` |
| Registrasi | `POST auth/register/request-otp` → `verify-otp` (akun dibuat di sini) | `RegisterScreen`, `OtpVerificationScreen` |
| Penyimpanan token | DataStore `auth_token` = `enc1:` (AES-GCM, kunci non-exportable) **dan** salinan SharedPreferences terenkripsi untuk cold start | `TokenCipher`, `PreferencesManager` |
| Header permintaan | `Authorization: Bearer`, `X-Clinic-Slug`, `X-Device-Id`, `X-Device-Name`, `X-Platform`, `X-App-Version` | `NetworkInterceptor` |
| Sesi berakhir | 401 → token memori dihapus → `SessionEvents` → `NavigationViewModel.clearExpiredSession()` → `AccountDataJanitor` + cache medis + Firebase signOut → Login | `NetworkInterceptor`, `AccountDataJanitor` |
| Logout manual | `POST auth/logout` → hapus device token → pembersihan yang sama → Login | `AuthRepository.logout` |

Tenant (klinik): backend mengikat akun ke klinik pada login. Klien menyimpan
`clinic_slug` untuk header; booking tetap mengirim `clinic_slug` milik dokter
yang dipilih sehingga booking lintas klinik tidak “nyasar”.

---

## 7. Penyimpanan lokal

| Media | Isi | Umur |
|---|---|---|
| DataStore `petheal_prefs` | token terenkripsi, identitas user, klinik aktif, lokasi, preferensi (TTS, kunci rekam medis), FCM token, rating prompted | sampai logout |
| SharedPreferences `petheal_session_snapshot` | token **terenkripsi** + slug klinik untuk cold start | sampai logout |
| SharedPreferences `petheal_device_identity` | UUID perangkat (untuk lockout server) | permanen (bukan data pribadi) |
| SharedPreferences `petheal_medication_reminders` | jadwal pengingat obat lokal | sampai resep dibatalkan |
| `files/offline-cache/*.json` | snapshot `pets`, `bookings_upcoming`, `medical_records` | dihapus saat logout/401 |
| `cache/http_responses` | cache HTTP OkHttp (50 MB) | dievakuasi saat write & logout |
| `cache/coil_image_cache` | gambar terdekode (100 MB) | dihapus saat logout |
| `cache/bookings`, `cache/receipts`, `compressed_*.jpg` | berkas ekspor sementara | dihapus saat logout |

**Aturan keamanan:** setiap data milik akun WAJIB dihapus oleh
`AccountDataJanitor` ketika sesi berakhir (logout maupun 401). Cache offline
tidak di-scope per user, sehingga pembersihan adalah satu-satunya isolasi.

---

## 8. Batas keamanan (security boundaries)

1. **Token** — hanya di DataStore/snapshot terenkripsi; tidak pernah di log,
   tidak pernah di URL, tidak pernah di SharedPreferences mentah.
2. **Rekam medis** — daftar, detail, dan hasil lab berada di balik
   `MedicalRecordAccessGate` (biometrik/PIN perangkat) bila saklar aktif.
3. **Pembayaran** — nominal & status ditentukan backend. Klien hanya meminta
   token Snap dan membaca status dari server. URL Snap dibatasi
   `PaymentWebViewPolicy`.
4. **Tenant** — `X-Clinic-Slug` + `clinic_slug` body; backend memvalidasi
   pasangan dokter/layanan/klinik dan menolak 422 bila tidak cocok.
5. **Platform** — `allowBackup=false`, `networkSecurityConfig` menolak cleartext
   dan hanya percaya CA sistem, tidak ada izin media, FileProvider non-exported.

Rincian dan batasan: `SECURITY_GUIDELINES.md`.

---

## 9. Arsitektur pembayaran

```
PaymentScreen (booking / DP / sisa / biaya tambahan rekam medis)
  → PaymentViewModel.initiatePayment()  [guard isLoading]
      → PaymentRepository.createSnapToken(SnapTokenRequest)
           → POST payment/snap-token (backend menghitung ulang nominal)
      → UI: WebView Snap (PaymentWebView, JS enabled, host-aware)
           ├─ /finish atau transaction_status=settlement|capture → onPaymentResult
           └─ deeplink dompet (gojek://…, dana://…) gagal → cek status
  → PaymentViewModel.resolveFinalStatus(orderId)   ← SUMBER KEBENARAN
      → PaymentRepository.getTransactionStatus / syncPaymentStatus
  → PaymentResultScreen / PaymentResultDialog
```

Pet shop memakai alur serupa dengan WebView sendiri (`PetShopPaymentWebView`)
dan `PetShopOrderDetailViewModel.createPayment`.

---

## 10. Proses latar belakang

| Komponen | Trigger | Catatan |
|---|---|---|
| `PetHealFirebaseService` | FCM | tampilkan notifikasi (VISIBILITY_PRIVATE), TTS antrian bila aplikasi terlihat, simpan riwayat |
| `MedicationReminderScheduler` | resep difinalkan | `setInexactRepeating` harian + catat ke `MedicationReminderStore` |
| `MedicationReminderReceiver` | alarm | notifikasi per obat; tap membuka rekam medis terkait |
| `MedicationReminderBootReceiver` | BOOT_COMPLETED, MY_PACKAGE_REPLACED, TIME_SET, TIMEZONE_CHANGED | memulihkan seluruh alarm dari catatan lokal |
| `QueueAnnouncementPlayer` / `Ledger` | FCM antrian | idempoten per `queue_event_id` |
| `AppVisibilityTracker` | lifecycle proses | menentukan TTS vs notifikasi |

Tidak ada WorkManager/JobScheduler dan tidak ada polling di background.

---

## 11. Arsitektur pengujian

| Jenis | Lokasi | Cakupan |
|---|---|---|
| Unit (JVM) | `app/src/test/java/...` (23 kelas, 159 tes) | logika murni: slot, format, aturan password, `PaymentWebViewPolicy`, `BookingSubmitPolicy`, pengingat obat, kontrak backend |
| Instrumentasi | `app/src/androidTest/java/...` (2 kelas) | `TokenCipher`, `OfflineFileStore`, `AccountDataJanitor` |
| UI/Compose | **belum ada** | lihat `KNOWN_ISSUES.md` (isu #1) |

Perintah, kriteria lulus, dan skenario: `TESTING_GUIDE.md`.

---

## 12. Dependensi penting (dan alasan)

| Dependensi | Alasan |
|---|---|
| Hilt 2.48 | DI seluruh aplikasi; ViewModel + repository singleton |
| Retrofit/OkHttp/Gson | kontrak Laravel berbasis JSON |
| OkHttp cache + `RetryInterceptor` | perilaku offline & retry GET (tidak pernah POST) |
| Coil 2.5 | gambar dari `/storage`, berbagi connection pool dengan Retrofit |
| DataStore Preferences | sumber kebenaran preferensi & token terenkripsi |
| Firebase Auth + Messaging | login Google + push |
| androidx.biometric | kunci rekam medis (biometrik atau kredensial perangkat) |
| androidx.exifinterface | orientasi foto (`android.media.ExifInterface` punya bug keamanan) |
| Sentry 8.67 (runtime saja) | crash/ANR; plugin Gradle-nya dihapus (lihat `KNOWN_ISSUES.md`) |
| Midtrans SDK | **dihapus** — pembayaran memakai WebView + redirect URL backend |

---

## 13. Peta folder

```
app/src/main/java/com/christopheraldoo/petheal/
├── MainActivity.kt, PetHealApplication.kt
├── data/
│   ├── local/      PreferencesManager, TokenCipher, OfflineCache,
│   │               AccountDataJanitor, SessionEvents
│   ├── model/      Models, PetShopModels, ChatModels, DiscoveryModels,
│   │               MidtransModels, RefundAccountModels, DeviceSecurityModels
│   ├── remote/     ApiService, NetworkInterceptor, RetryInterceptor,
│   │               NetworkMonitor, SessionCacheBootstrap, NetworkErrorMessages
│   └── repository/ 23 repository (Auth, Booking, Pet, PetShop, MedicalRecord, …)
├── di/             AppModule (OkHttp, Retrofit, Coil, scope)
├── monitoring/     SentryScrubber
├── service/        FCM, notification channels, medication reminders, TTS antrian
├── ui/
│   ├── components/ 30+ komponen bersama (ErrorState, EmptyState, PaymentReceipt*, …)
│   ├── location/   izin & helper lokasi
│   ├── navigation/ Screen, NavHost, NavGate, transisi, ViewModel navigasi
│   ├── screens/    11 paket fitur (auth, home, pet, discovery, doctor, booking,
│   │               payment, medicalrecord, lab, chat, caregiver, servicerequest,
│   │               petshop, profile, notification, settings)
│   ├── security/   MedicalRecordAccessSession + gate
│   ├── theme/      Color, Brand, DesignTokens, Type, Shape, ClinicTheme, Theme
│   └── util/       collectAsStateLifecycleAware
└── util/           formatter, kompresi gambar, PDF, TTS teks, kontak klinik, dsb.

tools/            check_design_system.sh + baseline
docs/engineering/ dokumen ini dan kawan-kawannya
```

---

## 8. Seam yang dapat diuji (jangan dihapus)

Beberapa perilaku penting dipisahkan dari Hilt/Android agar dapat diuji tanpa
backend. Memindahkannya kembali ke dalam composable besar akan menghapus
kemampuan itu:

| Seam | Berkas | Dipakai oleh |
|---|---|---|
| `MedicalRecordGateContent` + `MedicalRecordGateUiState` | `ui/security/MedicalRecordAccessGate.kt` | `MedicalRecordGateUiTest` (tanpa Hilt/biometrik) |
| `PaymentWebViewPolicy` | `ui/screens/payment/PaymentWebViewPolicy.kt` | `PaymentWebViewPolicyTest`, `PaymentScreen`, `PetShopPaymentWebView` |
| `BookingSubmitPolicy` | `ui/screens/booking/BookingSubmitPolicy.kt` | `BookingSubmitPolicyTest`, `BookingViewModel`, `BookingsScreen` |
| `PhotoVersionStore.appendVersion/normalize` | `data/local/PhotoVersionStore.kt` | `PhotoVersionStoreTest` (murni) |
| `MedicationReminderStore.encode/decode` | `service/MedicationReminderStore.kt` | `MedicationReminderStoreTest` |
| Objek tag: `MedicalRecordGateTags`, `PaymentTestTags`, `BookingTestTags`, `PetHealNavTestTags` | layar & komponen terkait | seluruh UI test |

`BookingCard`, `canCheckInNow`, `isToday`, `QueueStrip`, `QueueTone`, `TAG` di
`BookingsScreen.kt` sengaja `internal` karena dipakai juga oleh
`BookingDetailScreen.kt`/`CreateBookingScreen.kt` (paket yang sama).

---

## 9. Cache gambar & identitas URL

`buildPhotoUrl(photo)` menghasilkan URL absolut lalu menambahkan `?v=<versi>`
bila `PhotoVersionStore` punya versi untuk path itu. Versi dinaikkan **hanya**
setelah unggah sukses (`PetRepository`, `AuthRepository`,
`ServiceRequestRepository`) dan dihapus saat logout (`AccountDataJanitor`).

Konsekuensi yang perlu diingat:
- Jangan meng-cache URL foto di state permanen (mis. di DataStore); simpan
  `photo` mentah lalu panggil `buildPhotoUrl` saat render.
- Jangan menambahkan `?v=` manual di layar; cukup `bump()` di repository.
- Query tambahan ini tidak mengubah kontrak backend (server static/ngrok
  mengabaikan query pada berkas).

---

## 10. Berkas layar per domain (setelah putaran 3)

| Domain | Berkas | Baris |
|---|---|---|
| Booking | `BookingsScreen.kt` / `BookingDetailScreen.kt` / `CreateBookingScreen.kt` | 1.618 / 1.698 / 1.188 |
| Hewan | `PetsScreen.kt` / `PetDetailScreen.kt` / `PetFormScreens.kt` | 643 / 1.661 / 1.145 |
| Rekam medis | `MedicalRecordsScreen.kt` / `MedicalRecordDetailScreen.kt` | 1.107 / 1.898 |

Aturan saat memecah layar lagi:
1. Potong pada batas composable, bukan nomor baris sembarang.
2. Helper yang dipakai lintas berkas dalam paket yang sama → `internal` +
   komentar alasan (jangan duplikasi).
3. Verifikasi setelah setiap potongan: `compileDebugKotlin`, daftar simbol
   sebelum/sesudah, dan hitung brace.
4. Jangan memindahkan root layar yang dibungkus `MedicalRecordAccessGate` tanpa
   memindahkan gate-nya juga.
