# PROGRESS.md â€” Catatan Pengerjaan (update tiap selesai fase)

## 2026-11-12 â€” Perbaikan import obat: header tidak lagi diasumsikan di baris 1

- **Gejala**: admin mengunggah CSV/Excel dari template resmi, aplikasi menjawab "Tidak ada baris obat yang terbaca. Periksa apakah berkas memakai header template." (`medicine_import_empty`) padahal isi file benar.
- **Akar masalah (dibuktikan probe, bukan dugaan)**: `MedicinesImport` memakai `WithHeadingRow`, yang hanya membaca **baris 1** dan mencocokkan nama kolom **persis** setelah di-slug. Tiga varian nyata berakhir `total: 0`: (a) judul di baris 1 lalu header di baris 2, (b) header bahasa Indonesia (`Nama Obat`, `Satuan`, `Harga`), (c) baris kosong di atas header. Template resmi sendiri (CSV kutip + CRLF, delimiter `;`, dan CSV+BOM) terbukti sukses 3/3, jadi format template bukan penyebab.
- **Akar masalah kedua**: untuk CSV dengan judul berspasi di baris 1, PhpSpreadsheet menebak delimiter **spasi**; seluruh header terbaca sebagai satu sel. Probe row-dump membuktikannya (`["Daftar","Obat","Klinik","PetHeal"]`).
- **Akar masalah ketiga (kolom kedaluwarsa kosong)**: berkas `template-obat-klinik-hewan.xlsx` memakai header **`Tgl Kadaluarsa`** (ejaan "kadaluarsa"), sementara alias importer hanya `kedaluwarsa`/`kadaluwarsa`. Kolom G tidak pernah dipetakan ke `expiry_date`, jadi 38 obat masuk dengan `expiry_date = NULL` walau selnya berisi `2027-06-30`. Perbaikan: `normalizeHeader()` menyamakan ejaan `kadaluarsa` â†’ `kedaluwarsa` sebelum pencocokan alias. {@see app/Imports/MedicinesImport.php}
- **Perbaikan**:
  - `app/Imports/MedicinesImport.php`: lepas `WithHeadingRow`; pindai maksimal 20 baris untuk menemukan baris header, normalisasi BOM/NBSP/kapital/tanda baca â†’ `snake_case`, cocokkan ke alias Inggris + Indonesia (persis dulu, lalu awalan dengan alias terpanjang). Kolom kanonik dipetakan ke indeks sel; header harus punya `name`/`nama obat` + minimal satu kolom lain (supaya sel judul tunggal tidak dianggap header). Baris kosong dilewati berdasarkan sel yang dipetakan saja. Status `aktif/nonaktif/tidak aktif` dinormalkan ke `active/inactive`. Flag baru: `headerFound`, `headerRowNumber`, `scannedRows`.
  - `app/Imports/MedicinesImport.php`: implement `WithCustomCsvSettings` + `guessCsvDelimiter()` yang menghitung pemisah (`,` `;` tab `|`) dari baris header, bukan baris pertama.
  - `app/Http/Controllers/Admin/MedicineController.php`: deteksi delimiter untuk CSV/TXT sebelum `Excel::import()`; pesan error dipisah â€” `medicine_import_header_missing` (header tak dikenali, disertai `Log::warning` + jumlah baris dipindai) vs `medicine_import_empty` (header benar, belum ada baris data). `AuditLog` hanya ditulis bila header dikenali.
  - `resources/lang/{id,en}/admin.php`: key `medicine_import_header_missing` + teks `medicine_import_empty` yang lebih akurat.
- **Test baru** (`tests/Feature/MedicineImportTest.php`, 11 test): judul di atas header, header Indonesia, header Indonesia tanpa spasi (`NamaObat`, `HargaJual`), baris kosong di atas header, CSV `;`, CSV+BOM, header `Harga (Rp)`/`Stok Awal`, XLSX dengan judul, TXT tab-separated, header tak dikenal â†’ pesan spesifik, file hanya-header â†’ pesan "kosong".
- **Verifikasi**: `php artisan test` **335 passed / 1752 assertions** (255s); `--filter=MedicineImportTest` **21 passed / 89 assertions**; `php -l` 5 file bersih; `php artisan config:clear` sukses; `route:list --path=admin/medicines` 15 route sesuai; smoke HTTP via ngrok dengan login super admin â†’ switch klinik 1 â†’ unggah CSV berjudul "Daftar Obat Klinik PetHeal" + header + 1 baris tanpa satuan â†’ halaman hasil menampilkan **Baris terbaca 1 / Gagal 1**, bukan pesan header; tidak ada obat yang tertulis (klinik 1 tetap 0 obat).
- **Sisa**: uji browser visual (Playwright/Chrome DevTools), Lighthouse, axe-core tidak dijalankan di sesi ini. Pint `--test` tetap gagal karena repo belum diformat Pint (pre-existing, file yang tidak disentuh juga gagal). Batch ini belum di-commit/push.

## 2026-11-12 â€” Audit pasca-implementasi: 7 bug P0 (rekam medis, stok, refund, antrian, check-in)

- **Tujuan**: menutup tujuh bug yang muncul setelah empat fitur besar (SOAP/lampiran, stok obat, antrian, refund) terpasang. Semuanya di jalur harian, dan semuanya lolos dari test lama karena test lama menguji service, bukan alur form/HTTP penuh.
- **P0 #1 (500 saat rekam medis baru + resep)**: `prescription_items.medical_record_id` NOT NULL, tetapi `syncForRecord()` dipanggil sebelum `$record->save()`. Perbaikan: `$record->save()` di dalam transaksi sebelum sync, di `Admin/MedicalRecordController.php` dan `Doctor/DoctorMedicalRecordController.php`.
- **P0 #2 (stok membengkak saat koreksi resep berulang)**: `MedicineStockService::restoreForMedicalRecord()` menjumlahkan semua baris `out`; sekarang net `out + return`, lewati bila `net >= 0`.
- **P0 #3 (refund penuh â†’ pendapatan minus)**: `PaymentController::paymentStats()` + `DashboardController` memakai satu formula `SUM(paid_amount) âˆ’ refund`; pembatalan tidak lagi dikecualikan lebih dulu.
- **P0 #4 (`/admin/queue` 500 untuk super admin tanpa klinik)**: picker `admin/queue/select_clinic.blade.php` memakai route `admin.clinic-context.switch` yang tidak ada â†’ diganti form POST `admin.switch-clinic` + `return_to=queue`; `AdminAuthController::switchClinic()` mengarahkan kembali ke papan antrian.
- **P0 #5 (label/posisi antrian hilang setelah refresh)**: `Api/BookingController` mendapat `attachQueueMeta()` dan menerapkannya di `index`, `upcoming`, `show`, `checkIn`; nilai juga dimasukkan ke dalam `data`.
- **P0 #6 (check-in Android tanpa feedback)**: `BookingsUiState` mendapat `checkInLoadingId/checkInMessage/checkInError`; snackbar sukses/gagal, tombol "Memproses check-inâ€¦" nonaktif, guard double-submit, kartu langsung di-patch. `checkInMessage` dihapus dari `BookingDetailUiState` (tidak pernah dibaca layar daftar).
- **P0 #7 (lampiran dokter tidak terkirim)**: `doctor/medical-records/form.blade.php` diberi `enctype="multipart/form-data"` + partial `admin.medical-records.partials.attachments-fields`.
- **P1**: hapus obat membedakan `medicine_in_use` vs `medicine_has_history`; `QueueController::resolveDate()` memvalidasi `date` (`Y-m-d`, kalau tidak â†’ hari ini); `AuditLog::log()` menerima `$userId` eksplisit sehingga check-in pasien tercatat `queue.check_in.patient`; `QueueService::checkIn()` retry maksimal 3Ã— saat unique index nomor antrian menolak INSERT; "Hari ini di klinik" memakai `isTodayBooking()`; `QueueStrip` tidak lagi menduplikasi nomor.
- **Akar masalah test flaky**: `currentClinic()` memakai cache `static` yang bertahan melewati request (`app/helpers.php:5`) â†’ setelah `RefreshDatabase` me-reset auto-increment, id klinik lama bisa menunjuk baris yang salah. Diganti cache per request via request attribute.
- **Test baru/berubah**: `MedicineStockTest` (+2: koreksi berulang, create+resep lewat HTTP), `PatientGlobalScopeTest` (assert `queue_label`/`queue_position` pada `GET /api/bookings`), `ClinicQueueTest` (+1: picker super admin tidak 500), `RefundTest` (+1: refund penuh = 0), `DataIntegrityGuardsTest` (semantik refund baru).
- **File**: `app/helpers.php`, `app/Models/AuditLog.php`, `app/Services/{MedicineStock,Queue}Service.php`, `app/Http/Controllers/Admin/{MedicalRecord,Payment,Dashboard,AdminAuth,Medicine,Queue}Controller.php`, `app/Http/Controllers/Doctor/DoctorMedicalRecordController.php`, `app/Http/Controllers/Api/BookingController.php`, `resources/views/admin/queue/select_clinic.blade.php`, `resources/views/doctor/medical-records/form.blade.php`, `resources/lang/{id,en}/admin.php`, 5 file test, plus Android `BookingViewModel.kt` + `BookingsScreen.kt`.
- **Verifikasi**: `php artisan test` **324 passed / 1711 assertions** (315s, dijalankan ulang tanpa runner lain); `php -l` 13 file PHP bersih; `route:list` untuk `admin.switch-clinic` + `admin.queue.*` sesuai; `assembleDebug` **BUILD SUCCESSFUL** (6m18s).
- **Sisa / belum dikerjakan**: uji browser (Playwright/Chrome DevTools), Lighthouse, axe-core, dan uji perangkat â€” tool tidak tersedia di sesi ini, jadi **tidak** diklaim lulus. Lampiran rekam medis masih di disk `public` (URL bisa dibuka tanpa login) â€” produksi harus disk privat + signed URL. Batch (99 file) belum di-commit/push.

## 2026-11-09 â€” Pendaftaran klinik mandiri (online) + approval super admin

- **Tujuan**: pemilik klinik baru bisa daftar sendiri dari `/admin/register` tanpa menghubungi super admin. Tidak ada klinik/akun yang dibuat sebelum disetujui.
- **Satu alur, dua mode**: halaman `/admin/register` punya tab **Gabung klinik** (alur lama, pilih klinik existing) dan **Daftarkan klinik baru**. Wizard sama: Step 1 data klinik â†’ Step 2 data pemilik â†’ kirim kode 6 digit â†’ verifikasi â†’ status di halaman yang sama. Tidak ada halaman register/status kedua.
- **Data klinik** (`requested_clinic_name/slug/address/phone/email/primary_color/description`) disimpan sebagai snapshot di `clinic_join_requests` karena klinik belum ada. `clinic_id` kini nullable (`nullOnDelete`); `type` = `join` (default) / `new_clinic`.
- **Slug**: dibuat otomatis dari nama di browser, bisa diedit sebelum submit, divalidasi regex `lowercase-hyphen` dan unik terhadap `clinics` + request `new_clinic` pending. Dikunci setelah approved (hanya super admin bisa ubah lewat CRUD klinik).
- **Guardrail**: email tidak boleh sudah jadi user / punya request pending; nama+telepon klinik duplikat ditolak; saat approve slug & email dicek ulang di dalam row lock â€” gagal dengan pesan validasi jelas, bukan 500. Approve/reject ganda tidak mungkin (status pending + lock).
- **Approve `new_clinic`** dalam satu transaksi: buat Clinic (`is_active=true`), buat User `clinic_admin` (`email_verified_at=now()`), update request â†’ approved, tulis `AuditLog` `clinic.registration.approved`, lalu (setelah commit) kirim `ClinicRegistrationApprovedMail`. **Reject** menyimpan `review_note` opsional, tidak membuat data, dan mengirim `ClinicRegistrationRejectedMail`. Email hanya untuk `new_clinic` â€” alur join lama tidak berubah.
- **Super admin**: `/admin/join-requests` tidak lagi di-scope `currentClinicId()` (request klinik baru punya `clinic_id=null` dan hilang bila super admin sedang di konteks klinik). Ada filter Semua / Gabung klinik / Klinik baru + badge pending, kolom tipe, detail snapshot klinik, dan form tolak dengan alasan.
- **File**: migration `2026_11_09_000001_add_self_registration_to_clinic_join_requests_table.php`; `app/Models/ClinicJoinRequest.php`; `app/Http/Controllers/Admin/AdminAuthController.php`; `app/Mail/ClinicRegistrationApprovedMail.php` + `ClinicRegistrationRejectedMail.php`; view `admin/auth/join-request.blade.php`, `admin/join-requests.blade.php`, `emails/clinic-registration-{approved,rejected}(-text).blade.php`; lang `clinics.php` (id/en); test `tests/Feature/ClinicSelfRegistrationTest.php`.
- **Verifikasi**: `php artisan test` **229 passed / 1389 assertions** (14 test baru), `php artisan view:cache` sukses, `npm run build` sukses (`app-CVaOraGG.css`), migration dijalankan di `pet_heal` + `pet_heal_test`.
- **Sisa**: uji visual browser 1440px/375px belum dijalankan di sesi ini (butuh browser driver); Semgrep/Snyk tidak tersedia di environment. Klinik yang disetujui langsung muncul di `GET /api/public/clinics` (diuji di feature test).

## 2026-10-25 â€” Bukti pembayaran biaya tambahan rekam medis (Android, tanpa perubahan backend)

- **Gap lama:** pembayaran biaya tambahan selalu diarahkan ke layar hasil TANPA
  `bookingId`/`recordId` â†’ `booking == null` â†’ tidak pernah muncul bukti
  pembayaran (beda dengan booking yang otomatis membuka sheet bukti).
- **Alur baru:** `Screen.PaymentResult` menerima query opsional
  `recordId` + `method`. Tiga callback `MedicalExtraPayment` di NavHost sukses
  kini membawa `bookingId`, `recordId`, dan `payment_type` Midtrans
  (signature `onPaymentSuccess` naik jadi `(orderId, paymentType?)` â€” alur
  booking mengabaikan argumen kedua). `PaymentNavViewModel.loadMedicalRecord`
  fetch `forceRefresh=true` supaya status & nominal TERBARU (cache lama tidak
  mungkin mencetak bukti "belum bayar").
- **Data bukti 100% dari backend** (`Api/MedicalRecordController::serializeRecord`):
  `treatment_cost`, `medicine_cost`, `extra_payment_*`. Builder baru
  `MedicalRecord.toExtraPaymentReceipt` (`util/PaymentReceipt.kt`):
  invoice `INV-RM-xxxxx`, status PAID/PARTIAL/PENDING dari nominal nyata,
  tanggal terbit dari `extra_payment_date`, fallback waktu kini. Rincian
  "Biaya tindakan"/"Biaya obat" HANYA dicetak bila nilainya > 0 â€” tanpa baris
  karangan. Metode: token `payment_type` (disanitasi `[A-Za-z0-9_-]{1,24}`);
  tak diketahui â†’ "-" (tidak pernah menebak). **Diagnosis/tindakan/obat
  tekstual tidak pernah masuk bukti** (dokumen keuangan, asserted by test).
- **UI/UX sama persis dengan booking:** `PaymentReceipt` diberi field
  opsional `totalLabel` + `itemLines` (default kosong â†’ bukti booking lama tak
  berubah). `PaymentReceiptSheet` & `PaymentReceiptPreviewCard` kini punya
  varian berbasis-receipt (varian booking mendelegasi ke sini), dan renderer
  PNG/PDF (`PaymentReceiptImage.kt`) menggambar `itemLines` sebagai baris
  amount tambahan â€” kapasitas terukur: maks 5 baris (baseline 1076 < garis
  footer 1148) pada kanvas 1080Ã—1760; dpAmount (booking) tak pernah muncul
  bersama itemLines (tambahan), jadi tak ada kombinasi yang melebihi slot.
  Kartu pratinjau, auto-open sheet, simpan PNG/PDF, bagikan, dan salin teks
  otomatis berlaku untuk bukti biaya tambahan.
- **Degradasi jujur:** status success tapi data record belum terbayar/
  gagal dimuat â†’ layar hasil tampil normal tanpa kartu bukti (tanpa angka
  fiktif). Pending/gagal tidak pernah mencetak bukti.
- **Entry point kedua â€” halaman Detail Rekam Medis** (permintaan lanjutan):
  bagian "Rincian Biaya" kini menampilkan tombol **"Lihat bukti pembayaran"**
  (OutlinedButton hijau, ikon struk) bila ada pembayaran tambahan nyata
  (`extra_payment_paid_amount > 0` ATAU status `paid`) â€” bukti bisa dibuka
  kapan pun, tanpa harus sedang di layar hasil. Sheet dibuka in-place
  (tanpa navigasi): sama persis dengan bukti booking termasuk PNG/PDF/
  bagikan/salin dan rincian tindakan/obat. Kop klinik (nama/alamat/warna)
  dialirkan dari `PreferencesManager` ke `MedicalRecordDetailUiState`
  (pola idensial PaymentNavViewModel). Metode pada bukti detail = "Midtrans"
  (fallback order id) karena `payment_type` hanya tersedia live di layar
  hasil â€” tidak pernah menebak lebih spesifik.
- **Test:** `MedicalExtraReceiptTest` (8 test): PAID penuh + itemization +
  invoice number + tanggal nyata, larangan kebocoran klinis di teks bukti,
  PARTIAL + sisa, fallback paid=status paid, nol biaya â†’ tanpa baris rincian,
  tanggal hilang â†’ fallback tanpa crash, perakitan query route recordId/method,
  sanitasi method.

## 2026-10-25 â€” Testing perangkat fisik: navigasi tab, error ramah, dialog privasi

- **Satu mekanisme tab (`navigateToTab`).** Akar gejala "tombol membuka halaman
  tidak sesuai" (repro: Pet Detail â†’ Lihat Semua Rekam Medis): beberapa entry
  point men-*navigate* route tab secara LANGSUNG (tanpa `popUpTo(Home)
  saveState` + `launchSingleTop` + `restoreState`), sehingga entri tab kedua
  menumpuk di atas sub-halaman lama dan back stack bercabang (entri Home ganda;
  tap tab berikutnya mendarat tidak menentu). Helper tunggal di
  `ui/components/PetHealBottomNav.kt` kini dipakai NavHost (tombol rekam medis
  di PetDetail, onOpenBookings/onOpenPets di Notifications, kedua tombol di
  PaymentResult yang dulu mendorong Home/Bookings baru tanpa mekanisme tab)
  dan MainActivity (deep link/notifikasi target setingkat tab). Target detail
  (entity deep link) sengaja tetap mendorong layar detail â€” perilaku benar.
- **Error jaringan ramah pengguna, terpusat.** `data/remote/
  NetworkErrorMessages.kt` memetakan: `UnknownHostException` â†’ "Periksa
  koneksi internet Andaâ€¦", `SocketTimeoutException`/`InterruptedIOException`
  â†’ timeout, `ConnectException`/`SSLException` â†’ "layanan belum terjangkau",
  sisanya â†’ pesan umum jujur. Dipasang di Â±50 titik `catch` pada 10
  repository (`"Network error: ${e.message}"` â†’ `userFriendlyExceptionMessage(e)`),
  termasuk variant `e.message ?: "Network error"` di AuthRepository dan upgrade
  helper `networkError()` di file yang sama. Istilah "ngrok"/HTTP code di
  ClinicRepository dipindah ke `Log.e` (diagnostik), UI hanya pesan standar.
  Verifikasi grep: nol sisa string teknis di `main/`; tidak ada logika UI yang
  mencocokkan teks error (aman diganti). 401 tetap via SessionEvents (sudah
  ditangani fase sebelumnya). Retry "Coba Lagi" memakai mekanisme reload
  forceRefresh yang sudah ada.
- **Dialog "Informasi & Pengaturan Izin Data" dirapikan.** Dua paragraf padat
  tanpa hierarki (penyebab teks bertabrakan dengan tombol di layar kecil) â†’ struktur
  hierarki: kalimat pengantar, tiga baris izin (ikon + judul + deskripsi via
  `PermissionInfoRow`), catatan jujur bahwa pencabutan izin terjadi di sistem
  Android bukan via dialog; konten dibungkus `Column` berscroll.
- **Tombol "Tutup" ganda di Keamanan Akun Google.** Dialog informatif memasang
  label "Tutup" di confirmButton SEKALIGUS dismissButton. Kini untuk akun
  Google hanya satu tombol (dismissButton = null); Back & ketuk-luar tetap
  menutup via onDismissRequest. Mode email tidak berubah (Kirim Kode Reset +
  Tutup).
- **Test.** `NavigationStabilityFixesTest` (9 test): klasifikasi DNS/timeout/
  connect/SSL/umum, jaminan hostname ngrok & teks exception tidak pernah
  keluar dari pemetaan, pemetaan tab-route 1:1 dan literal (tanpa `{arg}`),
  pola detail tidak menelan route tab. Suite unit Android penuh **66 test /
  0 failure** (BackendIntegrationTest lolos terhadap serve lokal yang sedang
  jalan) dan `assembleDebug` BUILD SUCCESSFUL.

## 2026-10-25 â€” Audit pra-ujian Android: 8 bug fungsional + 4 klaim misleading (Android + 1 kontrak API aditif)

- **Navigasi pasca-bayar.** `popUpTo` pada `PaymentScreen`/`MedicalExtraPayment`
  memakai ROUTE TERISI (`createRoute(...)`) sehingga tidak match destination dan
  layar bayar tidak ter-pop â€” Back dari hasil pembayaran bisa kembali ke layar
  bayar. Kini memakai POLA route (`Screen.Payment.route` dst.) di 6 tempat
  (`ui/navigation/PetHealNavHost.kt`).
- **Encoding pesan hasil bayar.** `URLEncoder` (form-encoding) mengubah spasi
  menjadi `+` yang tidak didekode Navigation â†’ user melihat
  `Pembayaran+berhasil!`. `Screen.PaymentResult.createRoute` kini mengganti
  `+` â†’ `%20` pasca-encode (tak ambigu; `+` literal sudah `%2B`, tanpa
  double-encoding) (`ui/navigation/Screen.kt`).
- **Harga dummy dihapus.** Default `totalAmount/dpAmount` 150.000/75.000 di
  `CreateBookingUiState` adalah angka tebakan yang tampil saat loading/layanan
  gagal â€” melanggar aturan "tidak ada data palsu". Kini 0 = belum tervalidasi;
  ringkasan tampil `â€”`, CTA & `createBooking` menolak nominal 0; `selectService`
  menghapus harga warisan bila layanan tanpa harga; kegagalan muat layanan &
  metode bayar kini punya error + tombol Coba Lagi (sebelumnya selamanya
  "Loading services...").
- **Input berat 5,8.** Placeholder meminta "Contoh: 5,8" tetapi parser
  `toDoubleOrNull()` hanya menerima `5.8` â†’ tombol Simpan mati. Parser terpusat
  baru `util/DecimalInput.kt::parseDecimalInput` (koma & titik; menolak
  campur-separator/nilai mustahil; tanpa pembulatan) dipakai dialog berat +
  form tambah/edit hewan; input tak valid kini memberi pesan inline, tidak
  dikirim diam-diam sebagai null (berat lama tidak bisa terhapus tak sengaja).
- **Filter rekam medis menjebak.** Kategori tanpa hasil dulu mengganti SELURUH
  layar dengan "Belum ada rekam medis" (chip filter ikut hilang). Kini hero +
  chip filter tetap tampil dengan empty state kontekstual + tombol "Lihat Semua
  Rekam Medis"; "Belum ada rekam medis" hanya untuk arsip yang memang kosong
  (`MedicalRecordsScreen.kt`).
- **Hapus Foto hewan jadi nyata.** Tombol hanya menghapus foto lokal; foto lama
  tetap muncul setelah simpan. Ditambah field API ADITIF `remove_photo`
  (boolean, hanya terkirim bila tidak ada file pengganti; prioritas upload >
  remove; klien lama tidak berubah) di `Api/PetController@update` +
  `PetRequest.removePhoto`. Tandai hapus â†’ preview kosong â†’ file & kolom
  dihapus server saat Simpan; batal edit tidak mengubah apa pun. Test baru
  `PetPhotoRemovalTest` 4 test/15 assertion.
- **Error jaringan â‰  akun kosong.** Banner error Booking & tab Tagihan kini
  punya tombol Coba Lagi (`loadBookings(forceRefresh = true)` via
  `ErrorBanner(message, onRetry)`) dan empty state "Belum Ada Booking/Tagihan"
  tidak lagi tampil saat muat gagal tanpa data.
- **Desugaring java.time.** `java.time` dipakai 13+ file dengan minSdk 24 dan
  tanpa `coreLibraryDesugaring` â†’ crash Android 7.x. `app/build.gradle.kts`:
  `isCoreLibraryDesugaringEnabled = true` + `desugar_jdk_libs:2.0.4` (AGP 8.7
  âœ“). minSdk/target/jvmTarget tidak diubah. CATATAN BUILD: `com.midtrans:uikit`
  diam-diam membawa `desugar_jdk_libs:1.1.5` sebagai dependency biasa â€” begitu
  desugaring aktif, `mergeExtDexDebug` gagal (D8 melarang dex `j$.` bercampur
  ext class lain). Solusi: `exclude` dua modul `com.android.tools:desugar_*`
  dari Midtrans; Midtrans tidak memakai `java.time` runtime, pembayaran tetap
  jalan (SDK pakai `java.util.Date`).
- **4 klaim misleading dihapus/diperbaiki:** badge "Sehat" hanya muncul bila ada
  rekam medis nyata (tanpa data â†’ "Status belum tersedia", abu-abu netral);
  pill "Secure Account"/"Support Ready" di Profil dihapus (statis tanpa sumber);
  "Kelola Izin Data" â†’ "Informasi & Pengaturan Izin Data" + aksi NYATA membuka
  halaman aplikasi di Settings sistem; kartu "Kunjungan" tidak lagi memakai
  `pet.updatedAt` sebagai tanggal kunjungan (edit profil â‰  aktivitas klinis).
- **Verifikasi:** `testDebugUnitTest` + `assembleDebug` (lihat hasil aktual di
  laporan sesi); `php artisan test` **215 passed / 1299 assertions**.
- **Sisa (sengaja):** lokalisasi string Inggris non-CTA, normalisasi ~29 hex
  hardcoded ke token, konsistensi header/radius (butuh uji visual perangkat;
  risiko > manfaat menjelang ujian). `adb` tetap tidak tersedia â†’ uji manual di
  HP perlu dilakukan user: alur bayar+Back, simpan berat "5,8", hapus foto,
  filter rekam medis.

## 2026-10-25 â€” Audit pra-ujian: 7 bug payload/permission ditutup (backend saja)

Audit menyeluruh (web admin, portal dokter, API, Android) menemukan **tidak ada**
route/controller/view/endpoint yang hilang dan tidak ada data dummy di dashboard
admin â€” semua angka dari query nyata. Yang diperbaiki hanya bug nyata, tanpa
fitur baru dan tanpa perubahan skema database.

- **Payload booking tidak pernah memuat layanan.** `Api/BookingController` hanya
  eager-load `pet`+`doctor` (`index`, `upcoming`, `show`, `store`, `cancel`,
  `reschedule`), sehingga `booking.service` selalu `null` dan Invoice Center
  (`InvoiceCenter.kt:347`) serta bukti bayar (`PaymentReceipt.kt:106`) jatuh ke
  teks generik "Layanan klinik"/"-". Kini `service` selalu ikut dimuat.
- **Gate pembayaran bocor di Home.** `MedicalRecord::can_view_full_record`
  menyembunyikan diagnosis/treatment/obat/catatan saat biaya tambahan belum
  lunas, tetapi `Api/DashboardController` mengembalikan model rekam medis
  **mentah** sehingga `HomeScreen.kt:979` tetap menampilkan `diagnosis`. Method
  baru `MedicalRecord::maskClinicalFields()` menutup celah ini dan dipakai di
  dashboard, `GET /bookings/{id}`, `GET /pets` dan `GET /pets/{id}`
  (`MedicalRecordController::serializeRecord` tidak diubah, tetap sumber aturan).
- **Clinic admin bisa mengubah akun staf/dokter lain.** `Admin/UserController`
  `edit`/`update` tanpa guard role. Kini hanya baris `role=user` yang bisa
  diubah; staf & akun portal dokter hanya oleh super admin atau pemilik akun
  (`canManageAccount()`), dan tombol Edit di daftar user disembunyikan untuk
  baris tersebut (`admin/users/index.blade.php`).
- **Cache dashboard basi setelah tulis rekam medis.** `dashboard_stats_v3_c*`
  dan `payment_stats_c*` hanya dibersihkan saat konfirmasi pembayaran. Kini
  `Admin/MedicalRecordController` (store/update/destroy) dan
  `Doctor/DoctorMedicalRecordController` (store/update) ikut membersihkannya.
- **Label salah:** kartu Pembayaran Terbaru memakai key `view_all_bookings`.
  Diganti `dashboard.view_all_payments` (ID/EN).
- **`next_visit_date` bisa diisi tanggal lampau saat edit** (rule hanya `date`).
  Kini `after:today` berlaku **hanya jika tanggalnya diubah**
  (`Rule::when`), sehingga rekam medis lama yang jadwal kontrolnya sudah lewat
  tetap bisa diperbaiki bagian lain tanpa dipaksa mengganti tanggal.
- **Minimal password tidak konsisten:** create/edit user 6 karakter vs 8 di
  self-service. Diseragamkan jadi 8 (`admin.php` key `password_min_8`,
  hint `new_password_hint` ikut diperbarui).
- **Verifikasi:** `php -l` bersih untuk 11 file; test regresi baru
  `tests/Feature/PayloadGateAndPermissionFixesTest.php` **9 test / 48 assertion**;
  full suite `php artisan test` **211 passed / 1284 assertions**.
- **Sisa (sengaja tidak dikerjakan):** polish kosmetik Android (teks legal
  placeholder di About, dialog statis "Kelola Izin Data", sisa string Inggris,
  beberapa hex di layar, dead code `loadWeightHistory`/`markAllRead`/`getService`),
  ketidakcocokan `docs/PLAN.md` Fase 5â€“7 yang masih `[ ]` padahal fiturnya sudah
  jalan, serta item Backlog roadmap (chat, membership, dark mode, pull-to-refresh).

## 2026-10-25 â€” Hapus akun benar-benar permanen (backend + Android)
- **Masalah:** setelah hapus akun lalu daftar ulang, hewan/riwayat booking akun lama masih terlihat. Backend sebenarnya sudah menghapus baris user + hewan (diverifikasi: 0 orphan pet/booking), tetapi dua celah membuat hasilnya tidak konsisten: (a) `deleteAccount` tidak memakai transaksi dan tidak menghapus file foto/audit, (b) cache HTTP OkHttp di Android tidak dibersihkan dan interceptor offline menyajikan respons API lama lintas akun (`only-if-cached, max-stale=604800`), serta Firebase hanya `signOut()`.
- **Backend (`AuthController@deleteAccount`):** seluruh penghapusan dibungkus `DB::transaction`; eksplisit menghapus payment_events, doctor_reviews, medical_records, bookings, vaccinations, weight_records, pets, notifications, device_tokens, dan tokens; baris user dihapus terakhir dan diverifikasi tidak tersisa (kalau masih ada â†’ rollback + error, tidak pernah balas sukses). Foto profil + foto hewan di disk `public` ikut dihapus setelah commit. Cache dashboard user dibersihkan. Audit `account.self_delete` ditulis dengan `user_id = NULL` (baris user sudah hilang). Respons menambahkan `data.deleted` (jumlah per tabel) + `photos_deleted`; `success`/HTTP 200 tetap sama.
- **Android (`AuthRepository`, `AppModule`, `ProfileScreen`):** setelah server 200, identitas Firebase/Google dicoba dihapus (`currentUser.delete()`), bukan hanya `signOut()`; kalau Firebase menolak karena sesi lama, fallback `signOut()` dan akun backend tetap sudah terhapus. Cache HTTP (10 MB) di-evict saat logout, hapus akun, dan reregister akun Google. Interceptor offline kini hanya menyajikan `/storage/...` dari cache â€” respons API terautentikasi tidak lagi bisa tampil lintas akun. Setelah hapus, muncul Toast "Akun dan seluruh datanya berhasil dihapus permanen." sebelum kembali ke Login.
- **Verifikasi:** `php -l` bersih; `php artisan test --filter=AccountOtpFlowTest` **6 passed / 46 assertions** (test diperluas: weight_records, vaccinations, notifications, personal_access_tokens, audit log); uji HTTP nyata user sementara + pet + vaksin + berat + notifikasi + token â†’ DELETE 200, semua baris hilang, audit tercatat; `route:list --path=api/auth/account` 3 rute; `/api/health` lokal + ngrok 200; Android `.\gradlew.bat assembleDebug` **BUILD SUCCESSFUL**.
- **Sisa:** uji manual di perangkat (hapus akun berisi data â†’ daftar ulang dengan email sama â†’ daftar hewan/booking harus kosong). Jika Firebase menolak `delete()` karena recent-login, identitas Google tetap ada (backend sudah terhapus); ini hanya memengaruhi UX login berikutnya, bukan data.

## 2026-10-24 â€” Portal dokter (web) + OTP hapus akun & ganti email (backend + Android)
- **Fitur:** dokter punya akun login sendiri di `/doctor`; pemilik hewan wajib memverifikasi email sebelum menghapus akun atau mengganti email. Detail: `docs/phases/DOCTOR_PORTAL_AND_ACCOUNT_OTP.md`.
- **Hapus akun:** `DELETE /api/auth/account` tetap ada, tetapi akun yang punya hewan/booking ditolak `428 delete_verification_required` sampai kode email diverifikasi (cache 15 menit). Akun kosong tetap bisa dihapus langsung agar alur perbaikan akun Google tanpa klinik tidak macet. Endpoint baru: `POST /api/auth/account/delete/request-otp`, `POST /api/auth/account/delete/verify-otp` (`routes/api.php:85-91`, throttle 3/menit + 10/hari dan 10/menit per user).
- **Ganti email:** kode dikirim ke **alamat baru**; setelah verifikasi `users.email` + `email_verified_at` diperbarui. Endpoint `POST /api/auth/email/change/request-otp` dan `/verify-otp`; alamat sama â†’ `422 same_email`, alamat terpakai â†’ `409 email_taken`. `ApiAuthenticate:54` melewati cek tenant untuk aksi akun sendiri (Bearer tetap wajib).
- **Portal dokter:** migration `2026_10_24_000001_add_user_id_to_doctors_table` (`user_id` nullable unik, `nullOnDelete`) memisahkan data praktik (`doctors`) dari kredensial (`users`). Admin mengundang lewat email bertautan token â†’ dokter membuka `/doctor/activate/{token}` dan menentukan sandi sendiri (tanpa OTP). `DoctorAuth` melindungi `/doctor/*`; `AdminAuth:26-33` mengarahkan dokter ke `/doctor` (bukan logout). Cakupan: dashboard, booking sendiri, rekam medis booking sendiri, cuti/jam khusus, profil. Tidak ada akses pengaturan klinik, pembayaran, audit log, atau CRUD dokter.
- **Admin:** panel "Akun Portal Dokter" di `admin/doctors/show` (status, tautan login, kirim undangan, cabut akses, URL aktivasi) dan badge status di daftar dokter. Cabut akses menghapus baris `users` saja; profil dokter, jadwal, dan rekam medis tetap utuh.
- **Android:** dialog hapus akun kini 3 langkah (konsekuensi â†’ ketik `HAPUS` â†’ kode email dengan `OtpInput`, kirim ulang, pesan Spam/Promosi) dan `EditProfileScreen` punya dialog ganti email 2 langkah. State OTP baru `OtpFlowState` di `ProfileViewModel.kt:185-355`; DTO/endpoint di `Models.kt`, `ApiService.kt`, `AuthRepository.kt`. Tidak ada warna mentah baru.
- **Verifikasi:** `php -l` bersih, `config:clear` + `view:cache` sukses, `route:list --path=doctor` 40 rute, `route:list --path=api/auth` 19 rute. Smoke HTTP lokal: admin 200, undangan membuat `otp_codes`, aktivasi membuat user `role=doctor` + link `doctors.user_id`, semua `/doctor/*` 200, dokter keluar dari `/admin`, admin keluar dari `/doctor`, booking/rekam medis dokter lain 404. API: hapus tanpa verifikasi 428, kode salah 400, kode benar + DELETE 200 (user + hewan terhapus); ganti email 200/422/409 dan verifikasi memperbarui email. `/`, `/admin/login`, `/doctor/login`, `/api/health` ngrok = 200. `php artisan test`: **179 passed / 1032 assertions** (test baru `AccountOtpFlowTest` 6 test/40 assertion; `Phase6SecurityMatrixTest` diperbarui: dokter dengan profil diarahkan ke `/doctor`, dokter tanpa profil keluar ke `/doctor/login`). Android `.\gradlew.bat assembleDebug` **BUILD SUCCESSFUL**.
- **Catatan lingkungan:** `pet_heal_test` perlu `DB_DATABASE=pet_heal_test php artisan migrate --force` agar kolom `doctors.user_id` tersedia saat test.
- **Sisa:** uji manual di perangkat/emulator (`adb` tidak tersedia); belum ada halaman riwayat login dokter.

## 2026-10-22 â€” Fix: placeholder foto dokter berantakan (ikon nangkring di pojok)
- **Masalah:** slot foto di `admin/doctors/create` & `admin/doctors/edit` terlihat berantakan â€” ikon "person" kecil nangkring di pojok kiri atas lingkaran, bukan di tengah, dan di form edit ikon placeholder tetap menumpuk di atas foto yang baru diunggah.
- **Akar masalah (bukan sekadar styling):** CSS Material Symbols dimuat lewat `<link>` **tanpa `@layer`** dan **sesudah** `app.css` (`resources/views/layouts/admin.blade.php:35`). Deklarasi unlayered-nya â€” `display: inline-block`, `font-size: 24px`, `line-height: 1` â€” mengalahkan *seluruh* utility Tailwind (utility berada di `@layer utilities`). Akibatnya `flex h-full w-full items-center justify-center` pada elemen ikon tidak berlaku (ikon jadi inline-block, glif duduk di kiri-atas), `text-3xl` tidak berlaku (tetap 24px), dan `hidden` tidak berlaku (utilitas `hidden` kalah â†’ ikon tak bisa disembunyikan).
- **Perbaikan:** elemen `#photo-placeholder` dipisah dari elemen ikon â€” ikon kini anak dari wrapper `.admin-photo-slot__placeholder`, sehingga utilitas `hidden` milik JavaScript bekerja lagi. Wrapper memakai `display:flex` **di dalam `@layer components`** (layer utilities tetap menang). Aturan slot foto (`.admin-photo-slot`, `.admin-photo-slot--dashed`, dan ukuran ikon) ditulis **di luar `@layer`** dengan selector lebih spesifik, satu-satunya cara mengalahkan CSS Material Symbols yang unlayered.
- **Tampilan:** slot 96Ã—96 (96 = `h-24 w-24`), border 2px (create: dashed slate-300, edit: solid slate-200), bg slate-50, dark slate-800/slate-700, ikon 36px slate-400 (dark slate-500) dengan `line-height: 1`.
- **Berkas:** `resources/css/app.css` (primitif `.admin-photo-slot*`), `resources/views/admin/doctors/{create,edit}.blade.php`, `tests/Feature/DoctorPhotoSlotTest.php` (baru).
- **Verifikasi:** `php artisan test` **164 passed / 894 assertions** (test baru `DoctorPhotoSlotTest` 4 test/20 assertion: wrapper terpisah dari ikon, ikon tetap ada di form edit tanpa foto, foto tersimpan menggantikan placeholder, aturan CSS hasil build berada di luar `@layer`). `npm run build` sukses (CSS 109.14 kB / gzip 16.44 kB). Pengukuran layout headless Chrome (build CSS + CSS Material Symbols asli, markup lama vs baru): **lama** â†’ ikon 24px `display:inline-block`, glif di pojok (jarak atas-kiri 2px = hanya border); **baru** â†’ ikon 36Ã—36, jarak **30px di keempat sisi** (center sempurna), `hidden` â†’ `display:none` âœ“, setelah pilih foto â†’ preview `block` + placeholder `none` âœ“.
- **Sisa/temuan:** masalah cascade yang sama memengaruhi **seluruh** ikon Material Symbols di admin console â€” utility ukuran seperti `text-[18px]`, `text-xl`, `text-5xl` semuanya kalah dari `font-size: 24px`, jadi semua ikon praktis berukuran 24px. Perbaikan menyeluruh butuh CSS Material Symbols dimuat **di dalam** `@layer base` (mis. `@import â€¦ layer(base)`) â€” berisiko besar (jika import gagal, seluruh ikon berubah jadi teks), jadi belum dikerjakan; ikon `text-5xl` di `admin/doctors/show.blade.php:56` masih tampil 24px.

## 2026-10-22 â€” Polish: pemilih hari kerja di form dokter (create/edit)
- **Masalah:** field "Hari tersedia" di `admin/doctors/create` dan `admin/doctors/edit` masih `<select multiple>` bawaan browser â€” tampilannya berupa daftar teks polos ("Senin Selasa Rabu â€¦"), tiap pilihan harus di-klik dengan Ctrl/Cmd, dan di ponsel sekali ketuk hanya memilih satu hari.
- **Perbaikan:** komponen baru `resources/views/components/admin/day-picker.blade.php` (dipakai kedua halaman). Tiap hari jadi kartu toggle yang diklik (kode hari + nama penuh + centang emerald saat aktif), ditambah preset cepat `Semua hari` / `Hari kerja` / `Akhir pekan` / `Kosongkan`, ringkasan hidup "3 dari 7 hari dipilih Â· Terpilih: Senin Â· Rabu Â· Jumat", dan penjaga sisi klien yang menolak submit bila belum ada hari dipilih. Checkbox asli disembunyikan (`sr-only`) tapi tetap fokus keyboard + focus ring; target sentuh Â±50px.
- **Kontrak tidak berubah:** tetap mengirim `available_days[]`, validasi `required|array` + `in:monday,â€¦` tetap sama, kolom DB tetap sama. Yang berubah hanya render + pesan error (`available_days.required` kini memakai `admin.day_picker_required` di ID/EN, bukan "The available days field is required").
- **Berkas:** `resources/views/components/admin/day-picker.blade.php` (baru), `resources/views/admin/doctors/{create,edit}.blade.php`, `resources/css/app.css` (primitif `.admin-daypicker*`), `resources/lang/{id,en}/admin.php` (8 key baru per bahasa), `app/Http/Controllers/Admin/DoctorController.php` (pesan validasi), `tests/Feature/DoctorDayPickerTest.php` (baru).
- **Verifikasi:** `php artisan test` **160 passed / 871 assertions** (test baru `DoctorDayPickerTest` 7 test/42 assertion: 7 kartu ter-render, preset ada, `<select multiple>` lama hilang, preselect hari lama saat edit, simpan/update hari terpilih, error kosong terbaca, hari ngawur tetap ditolak). `npm run build` sukses dan hash CSS stabil (CSS 108.33 kB / gzip 16.27 kB, JS 258.46 kB / gzip 89.86 kB); semua kelas `.admin-daypicker*` hadir di CSS hasil build. Smoke HTTP nyata: `/admin/doctors/create` dan `/admin/doctors/{id}/edit` 200 (locale ID & EN), 7 tile + 7 checkbox, hari milik dokter lama tercentang, POST tanpa hari â†’ redirect balik + pesan "Pilih minimal satu hari praktik." tampil.
- **Sisa:** belum ada uji visual di browser (tool headless tidak dipakai pada sesi ini â€” pemeriksaan dilakukan lewat DOM/HTTP); ikon Material Symbols `select_all`/`work`/`weekend`/`backspace` sudah dicek ada di metadata font Google.

## 2026-10-22 â€” UI/UX Fase 5 (Admin Console Overhaul)
- **Fase 5 selesai.** Detail: `docs/phases/PHASE_5_ADMIN_CONSOLE.md`. Tidak ada perubahan kontrak API, skema database, controller admin, maupun aplikasi Android â€” hanya tampilan dan copy.
- **Komponen bersama:** `resources/views/components/admin/` baru berisi `page-header`, `panel`, `stat-card`, `badge`, dan `empty-state`; 40 view `resources/views/admin/**` sekarang memakai komponen yang sama. Primitif form/tabel (`admin-label`, `admin-input`, `admin-btn-*`, `admin-table-head`, `admin-table-row`) dipusatkan di `resources/css/app.css`.
- **Bilingual:** file baru `resources/lang/id/admin.php` + `resources/lang/en/admin.php` (538 key per bahasa, himpunan key identik, tanpa duplikat), plus key baru di `auth.php`, `common.php`, `dashboard.php`. Copy Indonesia yang tertinggal di dalam Blade dipindah ke file bahasa. Cek statis: 712 kunci berbeda dipakai view, **0 kunci hilang** di ID maupun EN.
- **Pagination admin:** view `resources/views/vendor/pagination/petheal.blade.php` + `Paginator::defaultView('pagination::petheal')` (`app/Providers/AppServiceProvider.php:42`). Bug 500 saat data melewati satu halaman diperbaiki: view lama memanggil `$paginator->elements()` (method `protected`) â†’ kini memakai variabel `$elements` yang memang dikirim Laravel.
- **Build CSS deterministik:** `@source '../../storage/framework/views/*.php'` dihapus dari `resources/css/app.css` â€” cache blade yang terkompilasi membuat isi build berbeda antar mesin untuk source yang sama. `npm run build` sekarang menghasilkan hash file yang sama setelah `view:clear` (CSS 97.00 kB / gzip 15.38 kB, JS 258.46 kB / gzip 89.86 kB).
- **Bug lain yang ketemu saat verifikasi:** key `admin.filter` tidak ada (teks literal tampil di halaman pembayaran & rekam medis) dan `common.dp_pending` tidak ada (status `dp_pending` disimpan `Api/BookingController::store`) â€” keduanya sudah ditambah di ID + EN; `dp_pending` juga jadi opsi filter status di daftar pembayaran.
- **Verifikasi:** `php artisan test` **153 passed / 832 assertions** (test baru `AdminConsoleSmokeTest` 3 test/84 assertion: seluruh halaman admin 200 pada locale ID **dan** EN, daftar 25 baris untuk memaksa paginator merender link halaman, dan label `dp_pending` yang tadinya tampil mentah). Smoke HTTP nyata (login `admin@petheal.com`, klinik 1): 19 rute Ã— 2 locale = 38 respons 200, tanpa `Undefined variable`/`SQLSTATE`/`Whoops` dan tanpa kunci terjemah mentah; `page=2` muncul di `/admin/bookings` dan `/admin/payments`. `/api/health` dan `/admin/login` 200 lewat ngrok.
- **Sisa:** belum ada uji visual di emulator/perangkat (`adb` tidak tersedia); statistik `pending_count`/`dp_paid_count`/`failed_count` di `PaymentController::index` masih dihitung tapi belum ditampilkan di kartu ringkasan.

## 2026-10-21 â€” UI/UX Fase 4 (Operational Trust & Proof)
- **Fase 4 baru selesai.** Fase 4 lama (*Scale & Monetization*) dipindah ke Backlog; detail: `docs/phases/PHASE_4_OPERATIONAL_TRUST.md`. Tidak ada membership/harga/subscription/chat.
- **Cuti & jam khusus dokter** kini nyata di semua permukaan: tabel `doctor_schedule_exceptions` (UNIQUE doctor_id+date, INDEX clinic_id+date) + `DoctorScheduleService` sebagai satu sumber jadwal efektif. `GET /api/doctors/{id}/slots` mengembalikan `meta{date,is_working_day,is_closed,has_exception,start_time,end_time,reason}` (aditif), dan `GET /api/doctors/{id}` memuat `schedule_exceptions` â‰¤30 tanggal untuk date rail Android.
- **Validasi server:** `POST /api/bookings` dan `/reschedule` menolak cuti, jam di luar jam efektif, dan jam bukan kelipatan 30 menit dengan `422 {code:"slot_unavailable", message}`; bentrok tetap `409 {code:"slot_conflict"}`. Sebelumnya request manual bisa memesan jam berapa pun.
- **Admin:** halaman `admin/doctors/{id}/schedule` (route `admin.doctors.schedule`, POST/DELETE `doctors.schedule-exceptions.*`) untuk cuti sehari penuh / jam khusus + alasan, clinic-scoped, masuk audit log, dan memperingatkan booking aktif di luar jadwal **tanpa** membatalkannya. Papan jadwal menampilkan badge `Cuti`/`Jam khusus`/`Tidak praktik`, jam efektif tanggal itu, chip `Di luar jadwal`, serta tautan `tune` ke halaman jadwal.
- **Android:** `SlotDayStatus` (cuti â†’ tidak praktik â†’ belum ada slot â†’ jam lewat â†’ penuh â†’ tersedia) dipakai `BookingSlotPicker`; kartu cuti menampilkan alasan, banner jam khusus menampilkan rentangnya, date rail menandai cuti, dan tanggal awal booking melewati cuti. `slot_unavailable` membuang jam terpilih + memuat ulang slot tanpa menghapus pilihan hewan/layanan/dokter. `BookingRepository` membaca `code`/`message` dari errorBody agar pesan server tampil.
- **PDF bukti pembayaran:** renderer `drawReceipt()` dipakai bersama PNG 1080Ã—1760 dan PDF A4 portrait 595Ã—842 (vector, skala seragam). Sheet kini punya `Bagikan gambar`, `Bagikan PDF`, `Simpan PNG`, `Simpan PDF` (+ salin teks di header). PDF disimpan ke `Downloads/PetHeal` via MediaStore (Android 10+) atau pemilih lokasi (Android 9âˆ’) dan dibagikan lewat FileProvider.
- **Status reminder:** kolom `bookings.last_reminder_at` (nullable). Hanya diisi saat FCM benar-benar terkirim; detail booking menampilkan `Belum diingatkan` / `Terakhir diingatkan â€¦`; `reminders:send` melewati booking yang sudah diingatkan pada hari yang sama.
- **Verifikasi:** `php artisan test` **140 passed / 687 assertions** (test baru `Phase4OperationalTrustTest` 19 test/74 assertion) setelah `DB_DATABASE=pet_heal_test php artisan migrate --force`; `php -l`, `view:cache`, `route:list` sukses. Smoke HTTP nyata: simpan cuti + jam khusus dari admin, slots mengembalikan `meta` yang benar, dan booking tanggal cuti / di luar jam khusus ditolak `422 slot_unavailable` tanpa menambah baris booking (34 â†’ 34); seluruh data uji dibersihkan. Android: `testDebugUnitTest` **50 test, 0 failure/0 skip** (termasuk `SlotDayStateTest` 13 test + 4 test kontrak baru) dan `assembleDebug` **BUILD SUCCESSFUL**.
- **Sisa:** uji visual emulator/perangkat dan PDF belum dijalankan (`adb` tidak tersedia). Backend belum menolak jam hari ini yang sudah lewat bila masih di dalam jam praktik (picker Android sudah); perlu keputusan timezone server UTC vs WIB. Booking lama tidak dibatalkan otomatis saat cuti (by design).

## 2026-10-20 â€” UI/UX Fase 3 (Operational Depth)
- **Fase 3 selesai.** Detail: `docs/phases/PHASE_3_OPERATIONAL_DEPTH.md`.
- **Booking slot picker Android** memakai ketersediaan nyata: rail 14 hari, hari kerja dokter, slot per sesi, skeleton/retry/empty/closed/full state, guard respons basi, dan `409 â†’ slot_conflict` (`BookingRepository.kt:90`, `:137`; `BookingViewModel.kt:481`, `:568`). Create flow tidak menghapus pilihan hewan/layanan/dokter saat slot bentrok. Reschedule kini memakai slot live; dialog tetap terbuka saat API menolak dan memuat ulang slot saat `409`.
- **Invoice center Android** menjadi tab `Tagihan` di `BookingsScreen.kt:99` dengan ringkasan total/DP/lunas, filter, kartu invoice, routing DP vs sisa, serta bukti pembayaran resmi (`InvoiceCenter.kt:85`). Tab memakai `state.allBookings` agar tidak terpengaruh filter tanggal.
- **Bukti pembayaran Android** tersedia untuk lunas dan DP/parsial: `PaymentReceiptSheet.kt:76` (sheet), `PaymentReceiptImage.kt:51` (PNG 1080Ã—1760), dan `util/PaymentReceipt.kt:13` (satu sumber data/teks). Aksi: simpan ke Galeri/PetHeal (Android 10+) atau pemilih lokasi (Android 9âˆ’), bagikan gambar+teks, salin teks. Setelah sukses, `PaymentResultScreen` memuat booking terbaru dan otomatis membuka bukti sekali; angka tetap dari backend, bukan mock.
- **Invoice/receipt admin**: nomor `INV-{id 5 digit}`, tombol unduh PDF di daftar dan detail, serta PDF baru `admin/payments/receipt_pdf.blade.php` dari data payment yang sama (`PaymentController.php:137`, `routes/web.php:129`). Tidak ada kolom/nomor invoice baru di database.
- **Admin schedule board** (`admin/schedule`, `BookingController.php:57`) menampilkan kunjungan per dokter/jam dengan filter tanggal/dokter, ringkasan status, aksi konfirmasi/selesai/batal, dan modal alasan. Board wajib clinic-scoped; super admin tanpa klinik memilih klinik dulu (`select_clinic.blade.php`, `AdminAuthController.php:238`). Item sidebar `Jadwal Klinik` ditambahkan.
- **Global command palette** (`Ctrl/Cmd+K`, `layouts/admin.blade.php:245`) mencari booking/hewan/pemilik lewat `admin/search` (`DashboardController.php:408`) dengan debounce, abort request, navigasi keyboard, dan hasil DOM-safe. Endpoint fail-closed saat super admin belum memilih klinik; uji `MeowCare`/`happypaws` dari klinik 1 = 0 hasil, `chr` = 5 booking/4 hewan/3 pemilik.
- **Verifikasi:** `php -l` + `view:cache` sukses; `route:list` memuat schedule/search/receipt; `npm run build` sukses (CSS 116.04 kB, JS 258.46 kB); `/`, `/admin/schedule`, `/admin/payments`, receipt PDF = 200; test baru `Phase3OperationalDepthTest` 4 test/20 assertion + regresi `Phase4WebAdminTest`/`Phase5SuperAdminTest` 26 test/170 assertion lolos; full suite `php artisan test` 121 passed/613 assertion (exit 0); `.\gradlew.bat assembleDebug` `BUILD SUCCESSFUL` setelah bukti pembayaran PNG (warning Kotlin tersisa hanya parameter lama yang belum dipakai).
- **Sisa:** PDF customer belum ada di Android (bukti berupa PNG 1080Ã—1760 + share/copy); palette dibatasi 5 hasil/kategori; schedule board belum realtime/drag-drop. Fase 4 belum dimulai dan menunggu keputusan produk + migration.

## 2026-10-20 â€” UI/UX Fase 1 (Trust & Polish) + Fase 2 (Health Visibility)
- **Fase 1 selesai.** Admin shell kini responsif (drawer mobile + backdrop + skip link), memakai build Vite/Tailwind v4, dan Chart.js dibundel â€” CDN Tailwind/Chart.js dihapus dari `resources/views/layouts/admin.blade.php:31`. Detail: `docs/phases/PHASE_1_TRUST_POLISH.md`.
- **Dashboard tidak lagi memakai angka palsu.** `+12.4%`, `+5.1%`, progress `75%`, `0.42ms`, dan storage `65.2%` dihapus. MTD dibandingkan dengan periode yang sama bulan lalu, revenue harian dengan kemarin, dan card ketiga memakai collection rate nyata (`DashboardController.php:76-125`). Kartu Infrastructure diganti Action Center dengan data booking/payment asli.
- **Tabel booking diperbaiki:** header 9 kolom kembali sejajar, service + harga digabung, foto memakai `photo_url` (`admin/bookings/index.blade.php:52-89`).
- **Error page branded** 404/419/500/503 ditambahkan di `resources/views/errors/` (tanpa dependensi Vite/DB).
- **Android notifikasi:** channel per kategori (booking/reminder/payment/general), ID stabil, dan deep link `petheal://open/...` via `singleTop` (`PetHealFirebaseService.kt:172`, `MainActivity.kt:117`). String channel ditambahkan ke `res/values/strings.xml`.
- **Fase 2 selesai untuk scope health:** grafik tren berat badan berbasis Compose Canvas (`ui/components/WeightTrendChart.kt:37`) dan badge status vaksinasi (`PetsScreen.kt:1200`). Tidak ada endpoint/skema baru. Detail: `docs/phases/PHASE_2_CORE_LOOP.md`.
- **Verifikasi:** `npm run build` sukses (CSS 96.83 kB / gzip 15.36 kB; JS 258.46 kB / gzip 89.86 kB), 13 route admin GET `200`, error 404 custom tampil, `.\gradlew.bat assembleDebug` `BUILD SUCCESSFUL`.
- **Penting untuk agent berikutnya:** baca `docs/UIUX_ROADMAP.md`. Fase 3 sudah selesai; Fase 4 belum dimulai dan jangan membuat mock membership/chat/SaaS. Jangan menambah fitur di luar urutan fase.

## 2026-10-19 â€” Registrasi email via kode OTP (Gmail SMTP) + satu mekanisme OTP
- Latar: pendaftaran email lama (`POST /api/auth/register-direct`) langsung membuat akun dengan email yang belum terbukti milik pendaftar. Pengiriman email juga sudah mati sejak lama (`.env` masih `sandbox.smtp.mailtrap.io` + kredensial placeholder) sementara `AuthController::forgotPassword()` menelan exception mail (`catch (\Exception $e) { }`), jadi user melihat "kode terkirim" tanpa email apa pun.
- Pengirim: **Gmail SMTP akun khusus** (`smtp.gmail.com:587`, App Password). Tanpa domain sendiri, ini satu-satunya jalur gratis yang mendarat di Inbox (Gmailâ†’Gmail) tanpa perlu SPF/DKIM. Kunci Resend disimpan non-aktif di `.env` (`RESEND_API_KEY`) untuk dipakai setelah domain terverifikasi. `MAIL_FROM_ADDRESS` WAJIB sama dengan `MAIL_USERNAME` â€” Gmail menulis ulang From lain dan itu penyebab utama masuk Spam.
- Tabel baru `otp_codes` (migration `2026_10_19_000001`): unik `email+purpose`, `code_hash`, `payload` (data pendaftaran sementara), `attempts`, `expires_at`, `consumed_at`. Satu kode aktif per email+tujuan (kode baru menimpa), kode disimpan sebagai hash, bukan plaintext.
- `app/Services/OtpService.php` = satu-satunya tempat kode dibuat & diverifikasi (dipakai pendaftaran DAN reset sandi): 6 digit `random_int`, TTL 10 menit (register) / 15 menit (reset), maks 5 percobaan salah, satu kali pakai. Gagal kirim â†’ `Log::warning` (tidak lagi ditelan diam-diam, dan respons sukses tetap jalan).
- Email: `app/Mail/OtpMail.php` + `resources/views/emails/otp.blade.php` + `emails/otp-text.blade.php`. Tanpa gambar remote dan tanpa tautan, kode sebagai teks, ada versi plain-text, subjek tanpa kapital-berteriak/emoji â†’ menekan skor Spam. `PasswordResetMail` + `password-reset.blade.php` dihapus (digantikan `OtpMail`).
- Endpoint baru (`routes/api.php`, `throttle:otp-send` = 3/menit + 20/hari per email+IP untuk kirim/resend, `throttle:otp-verify` = 10/menit untuk verifikasi): `POST /api/auth/register/request-otp` (409 `email_taken` bila email sudah dipakai; **akun belum dibuat**), `POST /api/auth/register/verify-otp` (**akun dibuat di sini**: kode dicek â†’ `User::create` dari hash di payload â†’ `email_verified_at` â†’ token; bentuk respons sama dengan register lama), `POST /api/auth/register/resend-otp` (memakai payload tersimpan; 400 `otp_session_expired` bila sesi hilang).
- `POST /api/auth/register-direct` â†’ **410** `{code:'use_otp_flow'}` (keputusan user: satu jalur daftar). Endpoint tetap terdaftar supaya klien lama menerima pesan jelas, bukan 404. Login/registrasi Google tidak berubah (tanpa OTP).
- Reset sandi: `forgot-password` / `verify-reset-code` / `reset-password` kini memakai `OtpService` â€” endpoint, status, dan pesan tidak berubah (termasuk 200 anti-enumeration di `forgot-password`). Tabel `password_reset_tokens` tidak lagi dipakai; migration lama dibiarkan (kompatibilitas).
- Migration tambahan `2026_10_19_000002_add_email_verified_at_to_users_table`: kolom `email_verified_at` ternyata pernah dihapus di `2024_01_15_000001_update_users_table_for_firebase` padahal sekarang dibutuhkan â†’ ditambahkan balik (nullable + guard `Schema::hasColumn`). `User::$fillable` dan cast `datetime` ikut diisi.
- Verifikasi backend: `php -l` semua berkas tersentuh lolos; `php artisan migrate --force` (2 migration DONE); `route:list --path=auth` menampilkan 3 route OTP + `register-direct`; uji curl lokal: `register-direct` â†’ 410, `request-otp` â†’ 200 (baris `otp_codes` dibuat; kegagalan SMTP tercatat `local.WARNING: OTP email gagal dikirim` karena App Password belum diisi), `verify-otp` dengan kode benar â†’ 200 `{token,user}` dan user terisi `email_verified_at`, `request-otp` ulang untuk email yang sama â†’ 409, lalu rangkaian reset: `forgot-password` â†’ `verify-reset-code` â†’ `reset-password` â†’ login dengan sandi baru 200. User + baris OTP hasil uji dibersihkan (0 sisa).
- Tampilan email OTP dirapikan (lanjutan hari yang sama, permintaan user "jangan terlihat seperti hasil AI"). `resources/views/emails/otp.blade.php` ditulis ulang: layout tabel 520px (aman di Outlook), aksen hijau brand (`#18C964` garis atas, `#087A3A` kode) dipakai hemat, kode OTP monospace 34px di kotak `#F2FBF5`, ada teks pratinjau inbox, catatan keamanan dengan garis kiri, footer "email otomatis, balasan tidak dipantau" + tahun Dinamis. Aturan anti-Spam TIDAK berubah: tanpa gambar remote, tanpa `<a>`, tanpa emoji, versi `otp-text` tetap ada. Ditambah `<meta name="color-scheme" content="light only">` supaya dark mode Gmail/Outlook tidak membalik warna sendiri. Kalimat `intro` di `app/Mail/OtpMail.php:42` dirapikan. Verifikasi: `view:clear` + render view ke file preview (lokal) dan kirim 2 email contoh (reset & pendaftaran) ke `MAIL_FROM_ADDRESS` â†’ keduanya `TERKIRIM`.
- Sisa untuk user: ~~isi `MAIL_USERNAME` + `MAIL_PASSWORD`~~ **selesai** â€” App Password sudah diisi di `PetHeal_Backend/.env` dan email OTP terbukti sampai ke Inbox Gmail. Yang tersisa: build Android (`.\gradlew.bat assembleDebug`) lalu uji 3 skenario (daftar email â†’ OTP, login Google tanpa OTP, lupa sandi â†’ OTP â†’ sandi baru).
- Sisi Android (folder `PetHeal_Android`): layar baru `OtpVerificationScreen` + `OtpVerificationViewModel` + komponen `ui/components/OtpInput.kt` (6 kotak, auto-advance, dukung tempel, hitung mundur kirim ulang 60 dtk), route `verify-otp/{email}`. Form daftar kini memanggil `request-otp` lalu pindah ke layar OTP; `AuthRepository.verifyRegisterOtp()` menyimpan sesi lewat helper `completeSession()` yang sama dengan login (dulu blok simpan sesi terduplikasi 4Ã—). Jalur mati `auth/register-direct`, `EmailRegisterRequest`, dan `registerWithEmailPassword()` dihapus dari klien. Dialog reset sandi di `LoginScreen` memakai `OtpInput` + tombol kirim ulang berhitung mundur.

## 2026-10-18 â€” Fix 401 "Invalid Firebase token" saat login Google
- Akar masalah (bukti `storage/logs/laravel.log` baris 11603-11618): php-jwt default `leeway = 0`, sehingga token Google dengan `iat` beberapa detik "di masa depan" (jam HP > jam server) dibuang `BeforeValidException` â†’ `FirebaseService::verifyIdToken()` gagal â†’ 401 "Invalid Firebase token" di `POST /api/auth/firebase-login`. Jalur kreait selalu mati (`Kreait\Firebase\Factory` tidak terpasang) dan melempar warning "Class not found" di tiap request.
- `app/Services/FirebaseService.php` ditulis ulang: set `JWT::$leeway` = 60 dtk (config `services.firebase.token_leeway`, env `FIREBASE_TOKEN_LEEWAY`, ubah bila perlu); guard `class_exists` untuk kreait; base64url decode header + tolak `alg != RS256`; resolve key per `kid` dengan refresh cache sekali saat kid belum ada (rotasi sertifikat Google); cek `exp` konsisten dengan leeway; Google keys tidak terjangkau â†’ 503 (bukan 401 menyesatkan).
- Baru `app/Exceptions/FirebaseTokenException.php`: kode stabil `firebase_token_malformed|expired|not_yet_valid|claims_mismatch|invalid_signature|firebase_keys_unavailable` + status 401/503 + pesan Bahasa Indonesia.
- `app/Http/Controllers/Api/AuthController.php:217` (`firebaseLogin`) & `:305` (`register`): try/catch â†’ envelope `{success:false,message,code}`; `id_token` divalidasi `required|string|max:8192`; token valid tapi tanpa email â†’ 422 `firebase_email_missing` (sebelumnya bisa 500 karena `users.email` NOT NULL). Field `message` lama dipertahankan â†’ kontrak client lama tidak pecah; `code` bersifat aditif.
- Test baru `tests/Feature/FirebaseLoginTest.php` (9 test): 422 tanpa token, malformed, **`iat` +30 dtk = 200 (regresi utama; dengan `FIREBASE_TOKEN_LEEWAY=0` terbukti gagal 401)**, expired, aud proyek lain, kid tak dikenal, Google keys 500 â†’ 503, kode register, envelope sukses + binding `firebase_uid`. Seluruh suite Feature (116 test) tetap lolos.
- Verifikasi live: `POST /api/auth/firebase-login` lokal & ngrok balas 401 `{"code":"firebase_token_malformed"}` (422 tanpa field tetap canonical), `/api/health` sukses, `route:list --path=api/auth` 12 route.
- Sisi Android (folder `PetHeal_Android`, rilis bersama): `Result.Error` kini membawa `code`; `AuthRepository.errorDetailsFrom()` membaca `code` dari errorBody sekali (fallback `http_<status>`), pesan ramah untuk 429 & error jaringan, dan login/register Google otomatis retry SEKALI dengan ID token force-refresh (`withFreshTokenRetry`) saat server menolak token â€” menutup kasus token basi/skew jam di kemudian hari.

## 2026-10-04 â€” Profil Klinik untuk admin klinik (bukan hanya superadmin)
- Alasan: form klinik (nama, alamat, telepon, email, logo, warna, deskripsi) sebelumnya hanya di CRUD superadmin; admin klinik hanya bisa lihat di Settings.
- Route baru (grup `admin.auth`, di luar middleware `super_admin`): `GET /admin/clinic-profile` (`admin.clinic-profile`) + `PUT /admin/clinic-profile` (`admin.clinic-profile.update`) â†’ `ClinicController@profile/updateProfile`.
- Batasan (sesuai keputusan user): slug & status Aktif TIDAK bisa diubah admin klinik â€” tidak ada di validasi maupun mass-assignment (`only(name,address,phone,email,primary_color,description)` + logo). Slug dipakai Android sebagai identitas tenant (`X-Clinic-Slug`); nonaktif mengunci seluruh klinik. Keduanya tetap superadmin via CRUD lama.
- Tenant isolation: non-superadmin selalu resolve dari user login (`requireTenantClinicId`), tanpa parameter ID â€” tidak bisa menyentuh klinik lain. Superadmin tanpa klinik terpilih di-redirect ke `admin.clinics.index` + warning.
- View baru `admin/clinics/profile.blade.php` (basis `edit.blade.php`): slug jadi field disabled + catatan terkunci, status jadi badge statis, live preview sidebar/kartu dipertahankan (JS tanpa slug listener), link "pengaturan lengkap" hanya untuk superadmin.
- Sidebar: link `Profil Klinik` (ikon `store`, `menu.clinic_profile` id/en) muncul bila ada konteks klinik; halaman Settings kini menampilkan link edit untuk semua role (superadmin â†’ `clinics.edit`, lainnya â†’ `clinic-profile`).
- Lang baru: `menu.clinic_profile`, `clinics.profile_title/slug_locked/need_full_settings/select_clinic_first` (id + en).
- Verifikasi: `route:list` 2 route baru; `view:cache` OK; `ClinicProfileTest` baru 9 test lolos (view, update, slug/status diabaikan meski dikirim, isolasi antar-klinik, upload logo + hapus file, validasi warna, redirect superadmin overview, guest); `Phase4WebAdminTest` 15 test tetap lolos (total 24 passed, 117 assertions).

## 2026-10-02 â€” Fase 0 selesai
- Audit backend: 36 migration single-tenant, 14 model, route web/api dipetakan. Tidak ada `clinics`/`clinic_id`.
- Audit Android: 1 APK `com.christopheraldoo.petheal`, branding hardcoded, tanpa konsep klinik.
- Fix: `routes/web.php` `/` pakai `app()->isDownForMaintenance()` (sebelumnya `config('app.maintenance')` array â†’ redirect abadi ke `/maintenance`). Verifikasi `/` = 200.
- Verifikasi ngrok: `/admin/login` 200, `/api/health` success (DB, Firebase, Midtrans Sandbox OK).
- Keputusan final: shared DB + clinic_id; 1 APK dinamis; user terikat 1 klinik; super-admin approval; 100% gratis.
- File konteks dibuat: `AGENTS.md` + `docs/` (9 file) backend, `AGENTS.md` + `docs/ANDROID_ARCH.md` Android.

## 2026-10-02 â€” Redesign UI register admin (join-request.blade.php)
- File diubah: `resources/views/admin/auth/join-request.blade.php` (satu-satunya halaman register AKTIF â€” route `admin.register` â†’ `AdminAuthController@showJoinRequestForm`; file lama `register.blade.php` sudah orphan/tidak dipakai).
- Perubahan: wizard 2 langkah (1 Pilih Klinik â†’ 2 Data diri) + indikator progres; dropdown klinik diganti kartu radio visual (avatar inisial warna `primary_color` per klinik / logo bila ada, nama + alamat, ring + centang saat dipilih); panel brand gradient + blob animasi + kartu statistik (jumlah klinik aktif); password strength meter 5 level + indikator cocok/tidak; error per-field via `@error`; ringkasan klinik terpilih di step 2 + tombol Ganti; loading anti-double-submit; responsif + `prefers-reduced-motion`; bahasa Indonesia.
- Kontrak form TIDAK berubah: POST `admin.register.post`, field `clinic_id,name,phone,email,password,password_confirmation` + `@csrf` + `old()` â€” controller tanpa perubahan.
- Verifikasi: `GET /admin/register` = 200 (39KB, 3 klinik ter-render dengan warna), `GET /admin/login` = 200 (tak terpengaruh).

## 2026-10-02 â€” Avatar ikut logo custom + hapus kata PetHeal (join-request)
- Avatar klinik dibuat bulletproof: inisial selalu di-render sebagai latar, `<img logo_url>` menutupinya secara absolut; bila file logo rusak/hilang (`onerror`) img dihapus otomatis sehingga inisial warna klinik muncul kembali. Ringkasan klinik di step 2 (JS `data-logo`) juga ikut logo custom.
- Alur logo terverifikasi end-to-end tanpa ubah DB: `ClinicController@store/update` (upload max 2MB â†’ `ImageService::process` â†’ `logo_path=clinics/*.jpg`) â†’ accessor `logo_url` â†’ `asset('storage/...')` (symlink `public/storage` ada). Tes accessor: `logo_path=clinics/contoh.jpg` â†’ `https://.../storage/clinics/contoh.jpg`; kosong â†’ NULL (fallback inisial).
- Hapus SEMUA kata "PetHeal" di `join-request.blade.php` (grep bersih): title â†’ `Request Gabung Klinik`; logo mobile & brand diganti badge ðŸ¾ + teks netral `Klinik Hewan` / `Jaringan Klinik` (tidak lagi pakai `/logo.png` lama di halaman ini).
- Verifikasi: `GET /admin/register` = 200, 3 avatar warna per klinik ter-render.

## 2026-10-02 â€” Redesign UI login (login.blade.php) senada register
- File diubah: `resources/views/admin/auth/login.blade.php` (ditulis ulang penuh, satu file tanpa build tools).
- Perubahan: brand panel kiri disamakan (gradient + blob animasi + fitur + kutipan testimoni + badge keamanan); form kanan: eyebrow `Login Admin`, error per-field `@error` + highlight merah, checkbox `Ingat saya` (pertahankan `old()`), tombol loading anti-double-submit, kartu promo `Request gabung klinik` (ganti link teks polos), footer + hint gembok; branding netral ðŸ¾ `Klinik Hewan` / `Jaringan Klinik` (nol kata PetHeal, tidak pakai `/logo.png`); full Bahasa Indonesia.
- Bonus fungsional: tambah `success-box` (`session('success')`) â€” sebelumnya pesan "Permintaan telah dikirim" dari `submitJoinRequest` tidak pernah tampil di halaman login.
- Kontrak form TIDAK berubah: POST `admin.login.post`, field `email,password,remember` + `@csrf` + `old()`.
- Verifikasi: `GET /admin/login` = 200, `GET /admin/register` = 200 (tak terpengaruh).

## 2026-10-03 â€” Fix tombol show/hide password melorot (login + register)
- Penyebab: `.pw-toggle` (`absolute, top:50%` + `margin-top:0.9rem`) diposisikan relatif ke `.input-wrap` yang berisi label + input + meter + teks error â€” tombol jatuh ke area meter/teks.
- Perbaikan: input + tombol dibungkus `.pw-field{position:relative}` (2 field di register, 1 di login); `margin-top` hack dihapus. Tombol kini selalu center terhadap input saja.
- Verifikasi: kedua halaman 200.

## 2026-10-02 â€” Emoji â†’ SVG (login + register)
- File diubah: `login.blade.php`, `join-request.blade.php`. Semua emoji (ðŸ¾âœ…ðŸ”ðŸ”’ + favicon emoji) diganti SVG inline: ikon paw custom (fill `currentColor`), gembok + centang-lingkaran (stroke, gaya feather senada ikon lain), favicon jadi paw hijau `#18C964`.
- CSS: ukuran eksplisit per konteks (badge 22px, mobile 20px, eyebrow 12px, lock-hint 11px inline-flex).
- Verifikasi: grep file + HTML render nol emoji; SVG ter-render 11 (login) + 15 (register, termasuk ikon password & centang kartu klinik); kedua halaman tetap 200.

## 2026-10-02 â€” Fix 500 `currentClinicId()` undefined (GET /admin)
- Penyebab: `app/helpers.php` (definisi `currentClinic*`, `applyClinicScope`) sudah terdaftar di `composer.json` (`autoload.files`), tapi `vendor/composer/autoload_files.php` Basi â€” tidak memuatnya (vendor di-dump sebelum helpers.php dibuat). Akibat: semua controller yang memanggil `currentClinicId()` tanpa namespace â†’ 500.
- Perbaikan: `composer dump-autoload --no-scripts --no-plugins` â†’ `autoload_files.php:128` kini memuat `app/helpers.php`. Verifikasi: ketiga helper `function_exists = true`, `/admin/login` = 200, `/admin` = 302 (redirect login saat anonim = normal).
- WAJIB: restart `php artisan serve` (proses lama masih memegang autoload lama di memori). Ngrok tidak perlu direstart.

## 2026-10-02 â€” Fase 4 selesai
- **Admin layout dinamis**: `layouts/admin.blade.php` â€” clinic name, logo, primary color, title semua dari `currentClinic()`. CSS variables + tailwind config dynamic.
- **Clinic switcher**: super_admin di navbar ada dropdown pilih klinik â†’ POST `/admin/switch-clinic` â†’ redirect. Clinic_admin tidak melihat switcher.
- **Sidebar**: super_admin melihat "Clinics" + "Join Requests" link. Clinic_admin melihat nama klinik di user info card.
- **Clinic CRUD**: `ClinicController` (index/create/store/edit/update/toggle-active). Routes di-protect `super_admin` middleware. Views: index (table + stats), create (form), edit (form + current logo preview).
- **Settings page**: menampilkan info klinik aktif (name, slug, color, address, phone, email, status) + link edit untuk super_admin.
- **Dashboard title**: dynamic `$clinicName â€” Executive Dashboard`.
- **File baru**: `ClinicController.php`, `clinics/index.blade.php`, `clinics/create.blade.php`, `clinics/edit.blade.php`.
- **FASE 3 regression**: X-Clinic-Slug mismatch 403 PASS, cross-clinic service 404 PASS, doctor isolation PASS, health 200 PASS.
- **Deferred**: Login page branding (standalone page, no clinic context before auth). Logo upload for demo clinics (FASE 4 creates upload, but demo data has no logo files yet).

## 2026-10-02 â€” Fase 3.1 Security Audit selesai
- **Bug fixed**: `AdminAuthController::joinRequests()` tidak scoped by clinic â†’ clinic_admin bisa lihat request klinik lain. Fix: tambah `->when($clinicId, ...)`. Approve/reject juga di-scope.
- **Bug fixed**: `Admin\PaymentController::confirm()` cache invalidation pakai key `dashboard_stats_all` tapi dashboard pakai `dashboard_stats_c{clinicId}_all` â†’ stale cache. Fix: invalidate key yang benar.
- **Audit lengkap**: 9 Admin controller + 16 API controller diperiksa. Semua tenant-scoped resource sudah terisolasi.
- **Resource classification**: pets/vaccinations/weight_records = USER-OWNED (aman via user_id). notifications/device_tokens = USER-OWNED. payment_methods = GLOBAL (intentional). Midtrans webhook = GLOBAL (signature-verified). services public endpoint = GLOBAL PUBLIC CATALOG (backward compat).
- **Export audit**: booking PDF, medical record PDF/CSV, payment PDF â€” semua scoped via `currentClinicId()`. Service template = global (empty template).
- **HTTP cross-clinic tests**: doctor isolation PASS (404), service isolation PASS (404), booking cross-clinic PASS (422), X-Clinic-Slug mismatch PASS (403), correct slug PASS (200), no header backward compat PASS (200), same-clinic booking PASS (201).
- **Admin ID manipulation**: HP admin â†’ Pusat doctor/booking/service/MR/Meow doctor = all BLOCKED.
- **Super admin switch**: MeowCare=2 doctors/3 services, Happy Paws=2 doctors/3 services â€” correct.
- **Database integrity**: doctors/services/bookings=0 null clinic_id. users: super_admin=2 (null), clinic_admin=3, user=6. audit_logs: 16 null (historical, pre-FASE 3).

## 2026-10-02 â€” Fase 3 selesai
- **ApiAuthenticate middleware diubah**: validasi `X-Clinic-Slug` header â€” jika user punya clinic dan slug tidak cocok â†’ 403.
- **helpers.php diubah**: tambah `applyClinicScope()` helper untuk konsistensi filter clinic_id.
- **8 Admin controller diisolasi**: DashboardController (semua query/chart/stats), DoctorController (CRUD+show), BookingController (list/show/confirm/complete/cancel/export), ServiceController (CRUD), UserController (list/show/create/edit/destroy), MedicalRecordController (list/create/show/edit/export), PaymentController (list/show/confirm/export). Semua query difilter `clinic_id` via `currentClinicId()`.
- **3 API controller diisolasi**: DoctorController (index/show/slots/reviews scoped ke user clinic), ServiceController (index/show scoped), BookingController (store validasi doctor+service clinic sama, double-book scoped per clinic, clinic_id diisi dari doctor).
- **AuditLog::log()**: otomatis menangkap `clinic_id` dari `currentClinicId()`.
- **Deferrred**: Blade UI dinamis (FASE 4), Android (FASE 5).
- **Verifikasi**: SanityTest PASS, /api/health 200, /api/public/clinics â†’ 3 klinik, doctor isolation (HP user hanya lihat 2 dokter clinic_id=2), service isolation (HP user hanya lihat 3 layanan clinic_id=2), X-Clinic-Slug mismatch â†’ 403, X-Clinic-Slug correct â†’ 200, cross-clinic booking logic validated via tinker.

## 2026-10-02 â€” Fase 2 selesai
- **Migration baru**: `create_clinic_join_requests_table` (clinic_id, name, email, phone, password_hash, status, reviewed_by, reviewed_at).
- **Model baru**: `ClinicJoinRequest.php` (relasi clinic, reviewedBy, scope pending).
- **Middleware baru**: `EnsureSuperAdmin` (403 jika bukan super_admin), `EnsureClinicAccess` (clinic_admin dikunci ke clinic_id miliknya, super_admin boleh switch via `?clinic_id=`).
- **Helper**: `app/helpers.php` â€” `currentClinic()`, `currentClinicId()` (autoload via composer.json).
- **AdminAuth middleware diubah**: menerima role `super_admin`, `clinic_admin`, dan `admin` legacy. Super_admin auto-set session `current_clinic_id`.
- **AdminAuthController diubah**: login mendukung 3 role, `/admin/register` berubah menjadi "Request Gabung Klinik" (membuat ClinicJoinRequest, bukan user). Tambah: `switchClinic()`, `joinRequests()`, `approveJoinRequest()`, `rejectJoinRequest()`.
- **routes/web.php diubah**: tambah `/admin/switch-clinic`, `/admin/join-requests`, approve/reject routes.
- **Blade baru**: `admin/auth/join-request.blade.php` (form pilih klinik + data diri), `admin/join-requests.blade.php` (tabel approve/reject untuk super_admin).
- **Public Clinic API**: `GET /api/public/clinics` (list 3 klinik aktif), `GET /api/public/clinics/{slug}` (detail + doctors_count, services_count).
- **API AuthController diubah**: semua endpoint login/register/firebase-login/register-direct mendukung `clinic_slug` nullable. Semua response user menyertakan objek `clinic:{id,name,slug,logo_url,primary_color}`.
- **bootstrap/app.php diubah**: tambah alias `super_admin` dan `clinic.access`.
- **Verifikasi**: /api/public/clinics â†’ 3 klinik, /api/public/clinics/happy-paws â†’ detail + counts, /api/public/clinics/not-found â†’ 404, /admin/login â†’ 200, /admin/register â†’ 200 (join request form), API login + clinic_slug â†’ OK, cross-clinic login â†’ 403, register-direct + clinic_slug â†’ OK, /api/health â†’ success, SanityTest PASS.
- **Filter katalog (doctors/services/booking) ditunda ke FASE 3**.

## 2026-10-02 â€” Fase 1 selesai
- **7 migration baru**: create_clinics_table, add_clinic_id_to_users/doctors/services/bookings, add_clinic_id_to_reports_tables, backfill_clinic_data.
- **1 model baru**: `app/Models/Clinic.php` (hasMany doctors/services/bookings/users, accessor logo_url).
- **6 model diubah**: User (clinic_id, isSuperAdmin/isClinicAdmin, clinic relation), Doctor (clinic_id, clinic), Service (clinic_id, clinic), Booking (clinic_id, clinic), AuditLog (clinic_id, clinic), MedicalRecord (clinic), Notification (clinic).
- **1 seeder baru**: `ClinicSeeder.php` â€” 3 klinik demo (PetHeal Pusat Jakarta #18C964, Happy Paws Bandung #F97316, MeowCare Surabaya #8B5CF6), masing-masing 2 dokter + 3 layanan + 1 clinic_admin + 1 user demo.
- **Backfill**: semua data lama (doctors, services, bookings, users non-super_admin) â†’ klinik default petheal-pusat. medical_records/payment_events di-backfill dari booking. admin lama â†’ super_admin (clinic_id NULL).
- **NOT NULL**: doctors/services/bookings.clinic_id = NOT NULL setelah backfill. users.clinic_id tetap NULLABLE (super_admin).
- **Verifikasi**: migrate --force OK (7 migration), seeder OK (3 clinics), tinker cek relasi Eloquent OK, SanityTest PASS, /admin/login 200, / 200.
- **Catatan**: PetHeal Pusat punya data lebih banyak (6 dokter, 11 layanan) karena data lama yang sudah ada + data demo baru. Happy Paws/MeowCare masing-masing 2 dokter + 3 layanan.

## 2026-10-03 â€” PHASE 1 Critical Security & Data Isolation Fixes selesai
- **D1 fail-open scope**: `app/helpers.php` tambah `isSuperAdmin()`, `tenantClinicId()`, `requireTenantClinicId()`, `applyClinicScope()` (fail-closed: tenant tanpa klinik â†’ `whereRaw('1 = 0')`, super_admin overview dipertahankan) + `currentClinic()` request-cache keyed per user. `AdminAuth.php` + `ApiAuthenticate.php` menolak tenant role dengan `clinic_id NULL` (web: redirect login + error; API: 403 JSON). Â±40 `when($clinicId)` call-site tidak diubah â€” kini unreachable untuk tenant null via gate terpusat.
- **D3 booking bypass**: `Api/BookingController@store` fail-closed (tenant null â†’ 403; mismatch doctor/service â†’ 422 pesan existing) + cast int comparison. `Api/DoctorController` index/show/slots/storeReview/getReviews fail-closed + cache key dipisah per scope (`c{id}`/`all`/`none`) + review wajib satu klinik (doctor vs booking vs reviewer).
- **C4 mass-assignment**: `MedicalRecord` fillable + `clinic_id` (kolom ada via `2026_10_02_000006`, backfill `000007` â€” tanpa migration baru). `Booking::payment_method_id` input tidak ada kolomnya di migration manapun â†’ dipetakan ke kolom string `payment_method` existing via lookup `PaymentMethod.name` (tanpa migration, tanpa ubah format respons).
- **C5 import isolation**: `ServicesImport` ctor terima `?int $clinicId`; lookup `where clinic_id`, create isi `clinic_id`, null â†’ row failed (tidak ada orphan/cross-update). `Admin/ServiceController@import` oper `currentClinicId()` + tolak bila null.
- **D4 public services**: `Api/ServiceController` tambah `resolveTenant()`: Bearer+klinik (aliran Android existing, tak berubah) > `?clinic_slug=` eksplisit untuk anonim > super_admin unscoped > anonim tanpa slug â†’ 422, slug tak dikenal/inactive â†’ 404. Cache key `call` untuk unscoped (entry lama `cpublic` kedaluwarsa sendiri).
- **Verifikasi**: `tests/Feature/Phase1TenantIsolationTest.php` (20 test, 44 assertion) â€” Clinic A vs B: baca silang 404, booking silang 422, user null 403 API + redirect web, super_admin overview utuh, import terisolasi, payment_method tersimpan. Hasil: OK (20/20). `tests/Unit` tetap OK. Dev DB bersih (0 sisa audit, rollback transaksi). Ditemukan saat testing: guard Sanctum memoize user antar request dalam satu proses test â†’ diatasi via `auth()->forgetGuards()` di helper test (artefak harness, bukan bug produksi).
- **Sisa/blocker**: lihat laporan Phase 1 (rate-limit envelope, `exists:` oracle ringan, `pets` tanpa `clinic_id`, duplikat prefix migrasi `2026_04_06_000001`) â€” diusulkan untuk API contract freeze / Phase 2.

## 2026-10-03 â€” PHASE 2 API Contract Freeze selesai
- **Sumber kebenaran**: `php artisan route:list --path=api` (64 routes) + baca seluruh `Api/*Controller` + inspeksi read-only pemakaian Android (`ApiService.kt`, `Models.kt`, `*Repository.kt`, `NetworkInterceptor.kt`). Android: Bearer-only tanpa slug/header; parse `{success,message,data}` (kecuali raw transaction-status); 401 by code; `limit` hanya untuk notifications; pagination respons saja.
- **Envelope**: `bootstrap/app.php` + handler `ValidationException` (422 `{success:false,message,errors}`, aditif) + `NotFound/ModelNotFound` (404 `{success:false,message}`). 401 kanonik tunggal `Unauthenticated.` (`ApiAuthenticate` Ã—2, `bootstrap`, `PaymentController` Ã—2 â€” perilaku/status tak berubah).
- **Error payment**: key `detail`/`status_code` â†’ `errors:{upstream...}` (4 titik; teks `message` identik; parser Android baca `message`).
- **Pagination**: `getReviews` + top-level `pagination` kanonik (aditif; `data.*` utuh). Nested weight/vaccination dibekukan apa adanya (DTO Android dependen).
- **Tenant exists**: `Booking@store` (`pet` milik user, `doctor`/`service` seklinik+aktif via `Rule::exists`) + `Doctor@storeReview` (`booking` milik reviewer+completed+seklinik dokter); lintas klinik â†’ 422 envelope; super_admin unscoped (existing).
- **Naming**: mapping freeze di docs; nol endpoint dihapus/diubah (alias tidak dibuat â€” kosmetik murni).
- **Docs**: `API_DOCUMENTATION.md` ditulis ulang dari kode (64 routes + envelope + tenant + naming freeze + koreksi: id_token, tanpa PUT bookings, tanpa write medical-records, slots shape, 401, switch-clinic path). `docs/API_CONTRACT.md` ditulis ulang (frozen + compat list). `docs/PROJECT_CONTEXT.md` tenancy BELUM ADA â†’ ADA.
- **Tests**: `tests/Feature/Phase2ApiContractTest.php` 19 test/127 assertion (envelope, 401Ã—2, 404Ã—2, 422Ã—3, paginationÃ—5, null-contract, 201, notifications, services slug, snap-token validation). Phase1 tetap hijau 20/20. Dev DB bersih.
- **STOP**: tidak lanjut Android. Siap untuk track Android (kontrak beku + proteksi kompatibilitas 1â€“7 di API_CONTRACT.md).

## 2026-10-03 â€” PHASE 3 Backend Final Audit & Stabilization selesai
- **Baseline**: Laravel 12.62/PHP 8.3.31, 64 API routes, migrate:status semua Ran (termasuk prefix ganda `2026_04_06_000001_*` batch 9/10), audit 4 track (tenancy+authz, mass-assignment+validasi, business logic, infra) read-only.
- **Security fix**: Doctor admin update whitelist `only()` (F-01 clinic smuggle) + store `is_active` rule + orphan guard (Doctor/Service/User store tolak null-clinic); `notification-settings` â†’ `super_admin` (F-02); inactive-clinic gate di `AdminAuth`, `ApiAuthenticate`, admin login + API login 403 (F-03); device-token takeover â†’ 409 (F-05); `device_type` whitelist saat sync (V-04); sanitizer 500 generik `api/*` non-HttpException (E-01, sub-500 lolos).
- **Payment fix**: monotonic status (paid/dp_paid/partial tak turun ke pending/failed; DP leg wajib â‰¥ dp_amount; grossâ‰¤0 diabaikan) + cache key benar per klinik (B1/B2/B3/B12); full booking `remaining=total` (B4); remaining endpoint tolak cancelled/completed, wajib paid>0, pakai kolom tersimpan, order id millis (B5/B17); MEDREC order id millis (B17); 401 sisa â†’ kanonik.
- **Data integrity**: admin medical store tolak duplikat + cancelled + transaksi atomik + exists scoped (B10/D-08/V-01); admin payment confirm transaksi+lock + direction whitelist (D-09/V-03); admin booking confirm/complete/cancel lock (C-01); import blank-preserve + duration integer|min:1 (B6); weight recompute + zero guard (B7); vaccination before_or_equal:today + cross-check update (B13); dashboard outstanding + extra balance & follow-up lower bound (B15); cancel reason null (B16); notifikasi clinic_id terisi (J-06); reminder per-item try/catch + overdue marker (J-02); prune token reset harian (J-05); midtrans counter via payment_events (B11); doctor withAvg (MH-01); service cache versioning (B12).
- **Migration baru (index-only)**: `2026_10_03_000001` (`medical_records.clinic_id`, `payment_events.clinic_id`). Fresh `migrate` terverifikasi di scratch DB `pet_heal_fresh` (lolos penuh, lalu drop) â€” chain duplikat prefix aman untuk fresh install.
- **Tests**: `Phase3StabilizationTest` 15 test/48 assertion (regression semua fix). Regresi: Phase1 20/20, Phase2 19/19, Unit 1/1. Total 55/55 hijau. Dev DB bersih (rollback).
- **Kontrak**: tidak ada endpoint/field dihapus; aditif saja (`pagination` reviews sudah Phase 2, `reviews_avg_rating` preload, kasus 400/409/422 baru envelope-kanonik). `API_DOCUMENTATION.md`/`API_CONTRACT.md` tetap berlaku.
- **STOP**: tidak lanjut Phase 4/Android. Siap review untuk Web Admin phase.

## 2026-10-03 â€” PHASE 4 Web Admin Final Audit & Completion selesai
- **Inventaris**: matrix 12 modul (auth, dashboard, settings, audit-logs, users, bookings, doctors, medical-records, services+import, payments, notification-settings gated, super-admin routes reachability-only). Tidak ada panel web: pets, vaccinations, weight, reviews CRUD, payment-methods, reports khusus, clinic edit (read-only card), device tokens â€” by design (data tampil sebagai relasi/rias).
- **Fix**: sidebar sembunyikan link notification-settings untuk non-super_admin (dead-end 403); toast `warning` dirender + tutup handler DOMContentLoaded yang bocor; export bookings hormati filter status/date sesuai hint; medical export validasi filter + PDF limit(200) sesuai subtitle; banner @error di create/edit dokter & layanan; notes konfirmasi payment â†’ audit trail (kolom appointment notes tak tersentuh); remember-me di-wire backend; 3 view orphan dihapus (`auth/register`, `exports/bookings`, `exports/payments` â€” nol caller terverifikasi); `<html lang>` ikut locale; pesan klinik nonaktif â†’ key `auth.inactive_clinic` (id/en).
- **Tidak diubah**: desain besar, arsitektur i18n, business rule, kontrak API, fitur Super Admin. Hardcoded dashboard/i18n parsial, paginasi EN, Vite tak terbuild, statistik buckets dp_pending/partial, export CSV tanpa cap, booking show tanpa tombol cancel â†’ technical debt/deferred (laporan).
- **Tests**: `Phase4WebAdminTest` 15 test/86 assertion (auth, isolasi URL Aâ†”B, boundary super_admin, smuggle role/clinic, CRUD dokter/layanan, booking flow, payment audit, medical+export, bilingual). Regresi: Phase1 20/20, Phase2 19/19, Phase3 15/15, Unit 1/1. Total 70/70 hijau. Dev DB bersih.
- **STOP**: tidak lanjut Phase 5/Android. Siap review untuk Web Super Admin phase.

## 2026-10-03 â€” PHASE 5 Web Super Admin Final Audit & Completion selesai
- **Inventaris**: 12 route super_admin (switch, join list/approve/reject, clinics CRUD+toggle, notif settings) + overview/scoped dashboard; semua di balik `admin.auth`+`super_admin`; tak ada orphan method/view/route.
- **Fix**: approve join transaksional + row-lock (SA-02 race); password admin default acak 12 char + guard tabrakan email (SA-04); checkbox is_active jujur (SA-05, absent=false); withCount selaras kartu (dokter/layanan aktif, users role=user); konfirmasi approve + toggle; empty state super-dashboard; bilingual clinics/* via key `clinics.*` (+7 key baru id/en).
- **Terverifikasi tanpa ubah**: switch murni session (nol mutasi DB); logout invalidate + login tak pernah set konteks (re-login selalu overview); authz guest=302/admin=403; eskalasi nihil (whitelist); join fail-closed + auto-reject email; audit log bersih secret; session/inactive/active end-to-end.
- **Sengaja tidak diubah**: switch ke klinik inactive (oversight sah â†’ Needs Product Decision); multi-pending lintas klinik (auto-reject menangani); paginasi tabel super-dashboard; password `admin123` legacy existing.
- **Tests**: `Phase5SuperAdminTest` 11 test/84 assertion. Regresi: Phase1 20/20, Phase2 19/19, Phase3 15/15, Phase4 15/15, Unit 1/1. Total 81/81 hijau. Dev DB bersih.
- **STOP**: tidak lanjut Phase 6/Android. Siap review untuk Full Integration Testing.

## 2026-10-03 â€” PHASE 6 Full Integration / Regression Testing selesai
- **Baseline**: 81/81 hijau sebelum perubahan (20+19+15+15+11+1). Env: Laravel 12.62, PHP 8.3.31, MySQL 8.0.30, APP_ENV=local, UTC.
- **Tests baru**: `Phase6IntegrationWorkflowsTest` 9 test/85 assertion (lifecycle klinik, join E2E, rantai bookingâ†’paymentâ†’medical API+web, double-booking 409, switch cross-tenant, CSV isolation, invalidasi cache, UI walk admin+super) + `Phase6SecurityMatrixTest` 7 test/43 assertion (IDOR PUT/DELETE web+API, smuggling, notif/token isolasi, 401+CSRF-wired, inactive full-deny).
- **Temuan selama testing (test bug, bukan bug produk)**: klinik tanpa checkbox = inactive (bukti SA-05 bekerja); assertContains int-vs-float strict; actingAs persisten antar-call; CSRF tak teramati di APP_ENV=testing (framework bypass) â†’ diganti asersi middleware terdaftar.
- **Perubahan produk**: NOL. Tidak ada fix, migrasi, kontrak, atau fitur baru pada Phase 6 â€” sistem lolos apa adanya.
- **Verifikasi**: 208 pemakaian `__()` di admin+layouts, 0 key hilang (id/en); nol duplikat method+URI; migrate:status bersih (21 batch, index Phase 3 ada); regression search bersih (view terhapus tanpa referensi).
- **Total: 97/97 hijau** (20+19+15+15+11+9+7+1). Dev DB bersih (rollback).
- **STOP**: tidak lanjut Phase 7/Android. Menunggu verdict READY FOR PHASE 7.

## 2026-10-03 â€” PHASE 7 Android Foundation & Full Backend Integration selesai- **Prinsip**: ANDROID ADAPT TO BACKEND. Nol perubahan backend (file produk tak tersentuh; kontrak frozen intact).
- **Android audit**: 25+ screen, VMâ†’Repoâ†’Api, Bearer interceptor, DataStore; temuan: nol konsep klinik, 7 endpoint declared-tak-terpakai, Home panggil Api langsung, cache dokter global, 401 tanpa logout, reschedule jam hardcoded, retry tanpa guard.
- **Foundation**: DTO klinik + `clinic` di User + `clinic_slug` di request register + `pagination` di list + `payment_method` di Booking; `GET public/clinics(+/{slug})`; `clinic_slug` di getServices; ClinicRepository + picker sheet + branding aman (ClinicTheme); X-Clinic-Slug header (kecuali auth login/register); 401 â†’ clear sesi + event â†’ login (tanpa loop); cache dokter key-by-slug; register wajib slug + role guard user-only; DashboardRepository; forgot 3 langkah; delete weight/vaksinasi UI+repo; slot live di reschedule; guard retry payment; parser `errors[]`; endpoint `DELETE auth/account`.
- **Tests Android**: 9 parsing kontrak + 8 integrasi backend nyata (login-bind, tenant reads, slug rules, 401, cross-booking 422, register-bind-delete, 422 envelope) â€” 17/17 hijau. APK debug build sukses (~30MB).
- **Regresi backend**: 97/97 hijau sesudah Phase 7. Dev DB bersih.
- **Fix lanjutan (bug backend nyata, minimal, kontrak intact)**: akun tanpa klinik tak bisa hapus akun sendiri karena gate `ApiAuthenticate` memblokir SEMUA endpoint proteksi (termasuk `DELETE /auth/account`) â€” alur perbaikan akun Google di Android ("Simpan & Lanjutkan") gagal dengan 403 tersebut. `deleteAccount` strictly self-scoped (hanya baris + token milik caller), jadi gate dikecualikan untuk `DELETE api/auth/account` (`ApiAuthenticate.php`). Regression: `test_null_clinic_user_can_still_delete_own_account` (tenant reads tetap 403). Total backend: 98/98 hijau. APK tidak perlu diubah (flow Android sudah benar).
- **Fix susulan**: aplikasi selalu mengirim header `X-Clinic-Slug` tersimpan, sehingga pengecualian di atas masih tersangkut cek header kedua ("tidak terikat pada klinik manapun"). Hapus-akun-sendiri kini melewati KEDUA cek tenant (token valid tetap wajib). Regression: `test_null_clinic_user_can_delete_own_account_with_slug_header`. Total backend: 99/99 hijau.
- **STOP**: menunggu verdict READY FOR PRODUCTION-LIKE USER TESTING.

## 2026-10-19 â€” Hardening pasca UAT OTP (tanpa ubah kontrak & alur)
- **Test suite dihidupkan**: `phpunit.xml` sebelumnya hanya punya testsuite `Unit`, jadi `php artisan test` cuma menjalankan 1 test dari 117 yang tersedia. Kini Feature ikut jalan di DB terpisah `pet_heal_test` (`phpunit.xml` `DB_DATABASE`) â€” data demo `pet_heal` tak tersentuh. Hasil: **117 passed / 593 assertions**.
- **OTP email jujur**: `OtpService::send()` mengembalikan `bool`. `request-otp` & `resend-otp` kini membalas `mail_sent` + pesan "email gagal dikirim" saat SMTP menolak, bukan lagi mengklaim terkirim. `forgot-password` sengaja TIDAK diubah (anti-enumeration). Diverifikasi dengan SMTP mati: `mail_sent=false`, pesan sesuai.
- **Reset sandi konsisten**: `AuthController::resetPassword` meneruskan `$result['message']` + `$result['status']` dari `OtpService` (sebelumnya selalu 400 "Invalid reset code", sehingga "sisa percobaan" hilang).
- **Android**: `app/src/debug/res/xml/network_security_config.xml` mengizinkan cleartext HANYA untuk `10.0.2.2`/`127.0.0.1`/`localhost` di build debug; release tetap melarang total. `BackendIntegrationTest` pakai `Assume` (skip rapi saat backend mati) + `-Dbackend.url=` benar-benar diteruskan ke JVM (`app/build.gradle.kts`). Hasil: 20/20 lulus dengan backend hidup, 11 lulus + 9 skip saat backend mati.
- **Diketahui belum diperbaiki**: `assembleRelease` gagal di R8 ("Library class java.util.* implements program class ...") â€” pre-existing, butuh sesi terpisah; APK debug tetap normal.
- **Tidak diubah**: routing, limiter, kontrak API, alur UI, data demo.

## 2026-10-23 â€” FASE 5 Admin Console: konsolidasi + bilingual + hardening selesai
- **Konsolidasi**: `/admin/clinic-profile` kini hanya redirect ke `admin.settings?tab=klinik` (update lewat `PUT /admin/settings/clinic`); tab `tim` dihapus dan query lama fallback ke tab akun; menu "Pasien" menjadi "Pengguna" (satu halaman dengan tab peran); route/method `services.show` dan view `settings/partials/tim` dihapus. Booking list + schedule board tetap satu modul via tab. Redirect `payments/{id}` ke detail booking tetap dipertahankan.
- **Bug fungsional**: filter pembayaran `sort`/`direction` tidak lagi memicu redirect â€” `applySort()` melakukan whitelist + fallback `updated_at desc`; overpayment manual ditolak dengan transaksi + row lock; outstanding mengecualikan booking cancelled; statistik rekam medis dihitung dari seluruh hasil filter; cache dashboard dinaikkan ke `dashboard_stats_v3`.
- **Keamanan data**: hapus user hanya untuk role `user`; akun sendiri dan akun admin ditolak dengan pesan spesifik; pasien dengan riwayat booking dipertahankan agar invoice/rekam medis tidak putus; penghapusan pasien tanpa riwayat dilakukan dalam transaksi bersama pets/device token/token akses.
- **Bilingual & konsistensi**: `app/Support/AdminStatus.php` menjadi satu sumber label/tone booking, pembayaran, tipe pembayaran, extra payment, dan aksi audit; controller admin memakai flash message `__()`; tanggal, foto (`photo_url`), invoice PDF, dan export PDF mengikuti locale. Key `admin` 687/687, `dashboard` 96/96, tanpa duplikat.
- **Verifikasi**: `php artisan test` **168 passed (949 assertions)**; `view:cache` sukses; `npm run build` sukses (CSS 109.22 kB, JS 258.46 kB); `route:list --path=admin` 80 route; smoke ngrok 21 halaman admin x ID/EN = 200; `/api/health` 200; `/admin/login` 200; `settings?tab=tim` fallback 200.
- **Sisa**: cache dashboard berdate-range belum bisa diinvalidate per rentang (key `_all` sudah); kartu statistik pembayaran bersifat ringkasan klinik, bukan hasil filter; deskripsi audit log lama tidak diterjemahkan ulang; belum ada uji visual browser/emulator. Laporan detail: `docs/phases/PHASE_5_ADMIN_CONSOLE.md`.
- **Tidak di-commit/push** â€” semua perubahan tetap di working tree.

## 2026-10-24 â€” Audit isolasi portal dokter (lintas klinik)
- **Audit kode**: seluruh controller portal dokter memakai basis `DoctorPortalController::doctor()` dan setiap query baca/tulis di-scope `where('doctor_id', $doctor->id)->where('clinic_id', $doctor->clinic_id)` â€” booking (`DoctorBookingController.php:157-172`), rekam medis (`DoctorMedicalRecordController.php:38-40,61-64,105-109,172-175,200-203`), jadwal (`DoctorScheduleController.php:38-40,90-94,143-146`), dashboard (`DoctorDashboardController.php:25-27,52-54,73-75`), serta service jadwal (`DoctorScheduleService.php:30-34,104-107,196-200`). Tidak ada parameter `clinic_id`/`doctor_id` dari request yang dipakai untuk memilih data.
- **Hardening**: `DoctorAuth.php:51-59` kini menolak akun yang `clinic_id`-nya berbeda dengan baris `doctors` tertaut (logout + pesan jelas); `DoctorPortalController.php:26-31` mengulang cek yang sama sebagai lapis kedua bila ada route baru lupa middleware; `DoctorAuthController.php:67-73` menolak login dengan pesan yang sama.
- **Permukaan lain**: panel admin tetap tertutup untuk role dokter (`AdminAuth` redirect ke `/doctor`), API hanya membaca data milik `user` sendiri (`Api/MedicalRecordController` scoped `pets()`/`bookings()`), layout dokter tidak memuat tautan admin (`layouts/admin.blade.php:10-13,78-125`).
- **Test baru**: `tests/Feature/DoctorPortalIsolationTest.php` 7 test / 51 assertion â€” dua klinik + dua dokter: dashboard/list hanya data sendiri, booking lawan 404 (confirm/complete/cancel tidak mengubah status), rekam medis lawan 404 (show/edit/create/update + `booking_id` asing ditolak validasi), pengecualian jadwal lawan 404, update profil hanya mengubah dirinya dan mengabaikan `email`/`specialization`/`clinic_id`/`available_days`/`is_active`, ganti sandi hanya akun sendiri, dan tautan akunâ€“profil beda klinik ditolak di gerbang portal.
- **Verifikasi**: `php artisan test` **186 passed / 1083 assertions**; `php -l` bersih; `php artisan config:clear` sukses; `/`, `/admin/login`, `/doctor/login`, `/api/health` lokal & ngrok = 200.

## 2026-10-24 â€” Perjelas alur undangan akun dokter (email + halaman aktivasi)
- **Masalah UX**: email undangan hanya berisi kode tanpa tombol/tautan, sedangkan halaman aktivasi baru bisa dibuka dari URL di panel admin. Dokter penerima email tidak tahu kode itu harus dimasukkan di mana.
- **Email**: `OtpMail::buildDoctorInviteMail()` (`app/Mail/OtpMail.php:127-168`) kini mengirim `ctaUrl` + `ctaLabel` + `ctaHint`; `OtpService::send()` meneruskan alamat penerima (`app/Services/OtpService.php:126-132`). Template `resources/views/emails/otp-admin.blade.php:65-86` menampilkan tombol hijau **Aktivasi Akun Dokter**, hint, dan tautan cadangan (plain-text ikut, `otp-admin-text.blade.php:19-26`). Email admin lama tidak berubah karena CTA opsional.
- **Halaman aktivasi** (`resources/views/doctor/auth/activate.blade.php`): stepper 1-2-3 (buka email â†’ masukkan kode â†’ buat sandi), email dari tautan ditampilkan terkunci dengan label "dari undangan" + link "Bukan email ini?", hint lokasi kode (termasuk folder Spam/Promosi), autofocus ke digit pertama, dan toggle "Tampilkan kata sandi".
- **Panel admin** (`resources/views/admin/doctors/show.blade.php:152-197`): URL mentah diganti panduan 3 langkah + tautan aktivasi cadangan dengan tombol **Salin**; tombol undangan tetap bisa dipakai untuk kirim ulang. Flash message `Admin/DoctorController.php:223-229` tidak lagi menyuruh menyalin URL, tetapi mengeklik tombol di email.
- **Test**: `tests/Feature/DoctorInviteMailTest.php` 3 test / 9 assertion (email memuat URL aktivasi + label tombol + kode; halaman aktivasi prefill email; login dokter menautkan halaman aktivasi). `php artisan test` **189 passed / 1092 assertions**; `view:cache` sukses; `/doctor/activate?email=...` lokal & ngrok 200.

## 2026-10-24 â€” Undangan dokter tanpa OTP (satu klik â†’ buat kata sandi)
- **Keputusan**: OTP undangan dokter dihapus. Tautan di email sudah membuktikan kepemilikan alamat email, jadi meminta kode 6 digit lagi hanya menambah langkah. OTP tetap dipakai untuk aksi akun pet owner dan verifikasi admin.
- **Mekanisme**: admin klik **Kirim Undangan** â†’ server membuat token acak 64 karakter, menyimpan hash SHA-256 di `doctors.invite_token` + `invite_token_expires_at` (60 menit), lalu mengirim `App\Mail\DoctorInviteMail` dengan tombol **Buat Kata Sandi Portal Dokter**. Migration: `database/migrations/2026_10_24_000002_add_invite_token_to_doctors_table.php`.
- **Halaman**: `/doctor/activate/{token}` menampilkan email terkunci + form kata sandi (tanpa input kode). `/doctor/activate` tanpa token hanya panduan, sehingga email tidak bisa ditebak lewat `?email=`. Submit membuat `users` role doctor + menautkan `doctors.user_id` + menghapus token dalam satu transaksi, lalu diarahkan ke layar sukses `/doctor/welcome` (`DoctorAuthController.php:130-213`).
- **Layar sukses**: `resources/views/doctor/auth/welcome.blade.php` menampilkan konfirmasi "Akun dokter Anda sudah aktif", nama/email/klinik, tiga pintasan (booking, rekam medis, jadwal), dan tombol **Buka Dashboard Dokter**. Flash `doctor_activation` sekali pakai; refresh langsung dialihkan ke dashboard.
- **Tombol aktivasi**: label "Aktivasi Akun & Masuk Dashboard" + spinner "Mengaktifkan akunâ€¦" saat submit. Tombol sempat tak terlihat karena `public/build` basi (build 22 Okt tanpa `bg-emerald-950`); setelah `npm run build` (`app-EkV3V1n0.css`) normal.
- **Keamanan**: token sekali pakai, kedaluwarsa 60 menit, hash di DB, kirim ulang merotasi token (tautan lama mati), cabut akses mengosongkan token, aktivasi menolak email terpakai/klinik nonaktif, row lock mencegah dua akun.
- **UI**: panel admin menampilkan status "Tautan undangan aktif sampai â€¦" + tombol kirim ulang dan panduan 2 langkah; halaman login menautkan panduan aktivasi; email baru `emails/doctor-invite(.blade).php` tanpa kode.
- **Bersih-bersih**: `PURPOSE_DOCTOR_INVITE`, `OtpMail::buildDoctorInviteMail()`, dan CTA OTP admin dihapus agar tidak ada alur/kode mati.
- **Test**: `DoctorInviteMailTest` **9 test / 82 assertion** (email tanpa OTP, aktivasi sandi saja, layar sukses + flash sekali pakai, sekali pakai, kedaluwarsa, konfirmasi sandi, rotasi token, ganti email membatalkan tautan, halaman panduan/login, scoping klinik). `php artisan test` **195 passed / 1165 assertions**; `view:cache` sukses; `/doctor/activate` 200, token palsu 302, `/doctor/welcome` tanpa sesi 302 ke login (lokal & ngrok); migration dijalankan di `pet_heal` + `pet_heal_test`.
- **Penting**: aset produksi tidak ikut berubah saat Blade diedit â€” jalankan `npm run build` + `php artisan view:cache` setiap menambah kelas Tailwind baru.
- **Desain ulang halaman aktivasi/sukses (revisi UX)**: `activate.blade.php` dan `welcome.blade.php` (plus `activate-notice.blade.php`) ditulis ulang memakai bahasa desain yang sama dengan halaman login (`admin/auth/login.blade.php`) â€” latar `#F4F1ED`, panel kiri hijau hutan (`#1B2A1E`/`#23402C`) dengan stepper undangan, ikon SVG inline, komponen `eyebrow`/`btn-submit`/`error-box` identik. Gradien emerald-teal + blur orb + kartu Tailwind bergaya generik dihapus supaya tidak terlihat beda keluarga dari produk. `npm run build` menghasilkan `app-DVGZWQfv.css`; `php artisan test` tetap **195 passed / 1165 assertions**; `/doctor/activate` lokal & ngrok 200.
- **Perbaikan layar sukses kepotong**: kartu `welcome` dipaksa center dalam `100vh` sehingga saat isinya lebih tinggi dari viewport (laptop `1366Ã—768`) bagian atas-bawah terpotong sampai di-zoom 80%. Sekarang wrapper memakai `min-height:100vh` + `display:flex` dan kartu `margin:auto` (center saat muat, scroll mulus saat tidak), kartu dipadatkan (pintasan 3 kolom ikon kecil, tanpa deskripsi), plus media query `max-height:720px` untuk layar pendek.
- **Portal dokter â€” Jadwal & Cuti** (`resources/views/doctor/schedule/index.blade.php`): panel atas kini papan jadwal mingguan nyata â€” 7 kartu hari (Seninâ€“Minggu) dengan label `08:00â€“17:00` / `Tidak praktik` dari `available_days` + badge "Hari ini", dan legenda jumlah hari praktik & pengecualian. Form: radio jenis (cuti/jam khusus) dipindah ke atas dengan kartu terpilih ber-ring emerald (kelas toggled di JS, ter-scan Tailwind dari konten Blade), grup jam diberi kotak + opacity/disable saat cuti penuh + hint "diabaikan", catatan info diganti netral slate, tombol submit dikunci saat diproses. Tabel pengecualian: tanggal/jenis/dampak dipadatkan, hint "tidak dibatalkan otomatis" di baris berbentrok, catatan amber menggantikan panel "Catatan".
- **Portal dokter â€” Profil Saya** (`resources/views/doctor/profile/edit.blade.php`): dl identitas jadi baris berkatah dengan ikon (telepon, hari praktik sebagai chip, jam praktik, akun dibuat), nomor telepon sebagian ditutup (â€¢â€¢â€¢â€¢) di ringkasan, grup field terkunci admin diberi container bersama dengan label "dikelola admin" lencana kunci, foto profil jadi thumbnail klikabel dengan tombol pensil + pratinjau langsung via FileReader, tips kata sandi, tombol simpan dikunci saat submit.
- **Fix ParseError `/doctor/schedule`**: redo edit menimbulkan `@foreach` ganda tanpa pasangan `@endforeach` di `doctor/schedule/index.blade.php` (blos fail `syntax error, unexpected token "endif"` saat view di-cache). Blok strip di ulang bersih; seluruh 234 compiled view di-lint `php -l` (semua OK); regresi ditambah `DoctorPortalIsolationTest::test_portal_pages_render` (GET `/doctor/schedule` & `/doctor/profile` harus 200). Suite **196 passed / 1169 assertions**.
- **Urutan UI/UX Jadwal & Cuti dirapikan**: aksi utama "Atur cuti atau jam khusus" dipindah ke paling atas kolom utama (dulu terkubur di bawah panel strip selebar halaman), diikuti daftar "Pengecualian mendatang". Jadwal mingguan berubah dari strip 7 kartu selebar layar menjadi daftar 7 baris ringkas di sidebar kanan (hari praktik vs Libur, baris "Hari ini" disorot, footer `N hari praktik Â· 08:00â€“17:00`). Form diurutkan ulang: tanggal & alasan â†’ jenis pengecualian â†’ jam (kondisional) â†’ catatan â†’ aksi. Panel amber "Catatan" dihapus karena menduplikasi tabel dan pesan yang sudah ada di form. Panel booking mendapat tautan "Semua booking". Build `app-vRb8hIwM.css`; suite **196 passed / 1169 assertions**.

- **Ganti kata sandi dokter tanpa sandi lama + verifikasi email**: `DoctorProfileController` kini dua langkah â€” `POST /doctor/profile/password/otp` menyimpan **hash** sandi baru di sesi (bukan plaintext) lalu mengirim kode 6 digit via `OtpService::PURPOSE_DOCTOR_PASSWORD` (TTL 10 menit, template `emails.otp-admin` dengan label "Portal Dokter"); `PUT /doctor/profile/password` hanya memverifikasi kode lalu memakai hash tersebut. Kolom "Kata sandi saat ini" dihapus dari `doctor/profile/edit.blade.php`; UI punya langkah 1 (sandi baru + konfirmasi) dan langkah 2 (6 kotak kode, kirim ulang dengan hitung mundur, batalkan). Kode sekali pakai, state sesi terikat `user_id`, kirim dibatasi 2/menit + 10/hari, verifikasi 10/menit. Test baru `DoctorPasswordOtpTest` 6 test / 55 assertion; `DoctorPortalIsolationTest` 8 test / 61 assertion. Suite **202 passed / 1230 assertions**. Build `app-DdWd86Ev.css`.

## 2026-11-13 â€” Inventaris obat: batch, karantina, dan mutasi berstatus
- **Masalah existing**: stok hanya satu angka di `medicines` (tanpa batch); `expiry_date` hanya di level obat; mutasi belum punya header/status/dokumen; pemusnahan langsung memotong stok tanpa karantina, sehingga tidak ada tindak lanjut atau bukti retur.
- **DB (aditif, non-destruktif)**: `medicine_batches` (stock + quarantined_stock per batch), `medicine_stock_transactions` (status pending/processing/completed/cancelled, audit petugas, supplier/retur, pemusnahan, lokasi karantina, sumber tindak lanjut), kolom `transaction_id`/`batch_id`/`stock_state` di `medicine_stock_movements`, `medicines.quarantined_stock`; backfill batch `AWAL` dari stok lama.
- **Stok**: `MedicineStockService` kini batch-aware â€” FEFO, batch ED tidak pernah dipakai resep, resep mengembalikan stok ke batch asal, karantina memindahkan availableâ†’quarantine tanpa mengubah total fisik. `medicines.expiry_date` dicerminkan dari batch tersedia terdekat agar filter lama tetap jalan.
- **Mutasi**: `MedicineMutationService` â€” stok hanya berubah sekali saat `completed`; retur langsung dari available, retur/pemusnahan dari karantina, obat rusak write-off, penyesuaian in/out; pembatalan hanya sebelum selesai; karantina selesai bisa dibalik lewat transaksi pembalik (riwayat lama utuh).
- **UI**: `/admin/medicines/expiry` (4 kartu ringkasan, filter status, cari, sort, tabel batch), `/admin/medicines/mutations` (filter tanggal/jenis/status/obat), form mutasi dinamis dengan pratinjau saldo + modal konfirmasi + upload bukti/berita acara, halaman detail dengan timeline & audit, panel batch di detail obat, tautan sidebar baru, lang `inventory` id/en. Ambang ED lewat `config/medicines.php` + AppSetting `medicine_expiry_warning_days`.
- **Test**: `MedicineMutationTest` 12 test / 82 assertion (deteksi ED, blokir dispensing ED, karantina, retur, pemusnahan, double deduction, batas stok, batal, isolasi klinik, role, upload, alur penuh); `php artisan test` **361 passed / 1879 assertions** dan targeted 37 passed setelah perubahan kompatibilitas disposal. `npm run build` + `view:cache` sukses.
- **Sisa**: berita acara pemusnahan lama (`/medicines/disposals`) tetap memakai kolom `disposed_*` dan hanya terisi saat seluruh stok obat habis; API Android tidak diubah; belum ada uji browser visual.

## 2026-11-14 â€” Pet Shop multi-klinik & payment terpusat
- **Ruang lingkup**: modul Pet Shop baru (katalog â†’ keranjang â†’ pesanan â†’ pickup) plus layanan pembayaran terpusat Midtrans **Partner** dengan split dana per merchant klinik. Modul medis, booking, dan konsultasi tidak diubah alurnya.
- **DB (aditif)**: 3 migration baru â€” `product_categories` (global, super admin), `clinic_products`, `product_variants`, `product_orders`, `product_order_items`, `product_order_status_histories`, `product_stock_movements`, `clinic_merchant_configs`, `payments`, `payment_notifications`, `payment_status_histories`, `payment_refunds`. Sudah dijalankan di `pet_heal` dan `pet_heal_test`.
- **Stok**: tanpa tabel reservasi terpisah. Reservasi = `product_variants.stock_reserved` + penanda idempoten di order (`stock_reserved_at`, `stock_released_at`, `stock_committed_at`); tersedia = `stock_on_hand - stock_reserved`; setiap perubahan tercatat di `product_stock_movements`. `ProductStockService` menangani reserve/commit/release, `petshop:expire-orders` melepas reservasi kedaluwarsa.
- **Pesanan**: `ProductOrderService` menghitung seluruh harga dari varian di database (payload `total_amount` client diabaikan), menolak pesanan yang mencampur klinik, dan memakai `ProductOrder::TRANSITIONS` sebagai satu-satunya aturan perpindahan status. Status pesanan dan status pembayaran dipisah (mis. `ready_for_pickup` + `unpaid` untuk bayar di klinik).
- **Pembayaran**: `PaymentService` + `MidtransPartnerGateway` (endpoint Partner, bukan merchant biasa) + `PaymentSplitCalculator` (komisi `HALF_UP`, sisa ke klinik, invarian `platform + clinic === gross`, komisi >0 tanpa merchant platform ditolak). Online payment hanya ditawarkan bila Partner enabled + kredensial lengkap + merchant klinik ada, `active`, terverifikasi, dan online diaktifkan; jika tidak, hanya **Bayar di Klinik** â€” tidak ada fallback ke merchant pusat. Katalog API menyertakan `clinic.online_payment_available` agar checkout Android tidak membuat order online yang pasti dibatalkan.
- **Webhook**: prefix `SHOP-*` diverifikasi dengan signature Partner (`SHA512(order_id+status_code+gross_amount+PartnerServerKey)`) atau merchant, merchant/partner/gross/currency dicocokkan, semua notifikasi (termasuk invalid) disimpan, dan pemrosesan idempoten. Refund tercatat di `payment_refunds`; `payments:reconcile` mencocokkan transaksi tertinggal. Pembayaran konsultasi lama hanya ditulis ke `payments` (write-through) tanpa mengubah `PaymentStatusService`/`RefundService`.
- **API**: 10 endpoint `/api/pet-shop/*` (kategori, penjual, produk, detail, buat/daftar/detail/batal/bayar pesanan, status pembayaran) dengan Sanctum; akses pesanan pengguna lain menghasilkan 404.
- **VCMS**: 22 route `admin.pet-shop.*` dan 9 view (dashboard, produk + varian + riwayat stok, pesanan + timeline + transisi + refund, riwayat penjualan + ekspor CSV, kategori global, merchant klinik). Scoping lewat `Concerns/ResolvesPetShopScope`; UI memakai komponen `x-admin.*` yang sudah ada.
- **Android**: model DTO, 10 endpoint, repository + keranjang in-memory single-clinic, 5 ViewModel, 5 layar (katalog, detail, checkout, pesanan, detail pesanan), kartu Pet Shop di Beranda, route di `Screen.kt`/`PetHealNavHost.kt`. Pembayaran online membuka `redirect_url` di browser dan status hanya dikonfirmasi lewat `payment-status` (UI tidak pernah menganggap lunas).
- **Test**: `PetShopTest` **12 passed / 89 assertions**, `PaymentSplitCalculatorTest` **6 passed / 91 assertions**, `AdminConsoleSmokeTest` **7 passed / 141 assertions**. `view:cache` sukses; `route:list` 22 route admin + 10 route API; `./gradlew.bat assembleDebug` **BUILD SUCCESSFUL**. Full suite tidak selesai dalam batas 10 menit mesin ini, jadi tidak diklaim lulus seluruhnya.
- **Sisa**: kredensial Midtrans Partner + onboarding merchant tiap klinik belum ada (online payment nonaktif by design); header `X-Partner-Id` perlu dicek ulang saat onboarding resmi; scheduler harus berjalan agar expire/reconcile aktif; belum ada test instrumentasi Android; ekspor penjualan baru CSV.

## 2026-11-14 â€” Import katalog Pet Shop (CSV/Excel)
- **Tujuan**: mengisi produk + varian Pet Shop secara massal tanpa mengetik satu per satu, dengan format yang sama untuk template, ekspor, dan impor ulang.
- **Bentuk file**: satu baris = satu varian; kolom produk diulang dan baris dengan `product_name` sama otomatis digabung menjadi satu produk. Kolom: `category, product_name, brand, description, sku, variant_name, price, discount_price, stock, min_stock, status`.
- **Importer** (`app/Imports/PetShopProductsImport.php`): header dicari sendiri hingga 20 baris (BOM Excel, judul di baris 1, header Indonesia/Inggris, pemisah CSV dideteksi dari baris header). Kategori yang belum ada dibuat otomatis (sekali per nama) dan dicatat di ringkasan supaya bisa dirapikan; kategori kosong memakai â€œUmumâ€. Varian tanpa nama memakai â€œStandarâ€. Harga menerima `Rp`, titik/koma ribuan, dan notasi `185.000,-`. Baris header yang diulang per halaman dilewati. SKU unik global: SKU klinik lain atau SKU milik produk lain ditolak, SKU ganda dalam satu file ditolak. Stok hanya dipakai untuk varian baru dan tetap lewat `ProductStockService` (mutasi â€œStok awalâ€); stok varian lama tidak ditimpa. Satu baris gagal tidak menghentikan baris lain, dan panel hasil menampilkan 3 alasan gagal pertama.
- **Controller & route**: `PetShopProductController@import` + `products.import`, `products.import.error-report`, `products.template.{csv,xlsx}`, `products.export.{csv,xlsx}`. Rute statis didaftarkan sebelum `/products/{product}` agar `products/import` tidak dibaca sebagai id produk. Wajib ada klinik aktif; tanpa klinik import ditolak.
- **Ekspor**: `PetShopProductsTemplateExport` (template contoh dengan kategori nyata + ekspor katalog klinik aktif dalam format sama), `PetShopProductsImportErrorReportExport` (laporan baris gagal).
- **UI**: tombol **Impor Produk** di header halaman produk (hanya saat klinik dipilih), modal dialog dengan pemilih file, strategi duplikat (perbarui/lewati), kartu template & ekspor, catatan stok, panduan kolom yang bisa dilipat, serta panel ringkasan hasil (baris dibaca, produk baru, varian baru/diperbarui/dilewati/gagal) dengan unduhan laporan kesalahan. Memakai komponen `x-admin.*` dan token warna yang sudah ada.
- **Lang**: blok `import_*` di `resources/lang/{id,en}/petshop.php`.
- **Test**: `tests/Feature/PetShopProductImportTest.php` **11 test / 52 assertion** â€” CSV grouping + stok awal, XLSX, kategori baru otomatis, default varian/kategori, header berulang, update tanpa mengubah stok, strategi skip, SKU klinik lain, header tidak dikenali, halaman produk merender kontrol import, unduhan template/ekspor. `view:cache` sukses.
- **URL aset di tunnel**: `ASSET_URL` yang masih menunjuk loopback (127.0.0.1) membuat @vite dan logo klinik dimuat dari `http://127.0.0.1:8000` saat halaman dibuka lewat ngrok (mixed content + CORS). Middleware `app/Http/Middleware/UseRequestAssetOrigin.php` menyelaraskan origin aset (termasuk disk `public`) dengan host request hanya bila konfigurasi menunjuk loopback; CDN/asset URL lain tidak ditimpa. Test: `tests/Feature/TunnelAssetOriginTest.php` **1 test / 4 assertion**.
- **Sisa**: belum ada impor gambar produk (foto tetap diunggah per produk); varian lama yang stoknya berubah lewat file harus disesuaikan dari halaman produk agar bermutasi.

## 2026-11-14 â€” Midtrans multi-klinik & routing pembayaran otomatis
- **Ruang lingkup**: addendum lanjutan Pet Shop. Kredensial Midtrans per klinik + routing otomatis untuk booking DP, lunas, pelunasan, dan Pet Shop. Konsultasi/rekam medis tidak diubah alurnya.
- **DB (aditif)**: migration `2026_11_14_100001_create_clinic_payment_account_tables` â€” `clinic_payment_accounts`, `payment_credential_versions`, `payment_routing_logs`, plus kolom `payments.payment_account_id`, `payment_credential_version_id`, `routing_source`, `merchant_id`. Sudah dijalankan di `pet_heal` dan `pet_heal_test`.
- **Routing** (`PaymentAccountResolver`): (1) route terkunci pada payment, (2) kredensial klinik aktif+valid untuk environment aplikasi, (3) fallback pusat hanya bila klinik belum pernah konfigurasi + gate, (4) selain itu tolak. Konfigurasi invalid/pending/disabled TIDAK fallback diam-diam. Pelunasan memakai `lockedRouteForBooking` sehingga mengikuti route DP walau kredensial berubah.
- **Gateway**: `MidtransAccountGateway` membuat transaksi/status/refund dengan kredensial hasil resolver; `PaymentService` tidak lagi memakai `MidtransService` global untuk booking & Pet Shop. Split komisi tidak difabrikasi pada direct merchant; `PaymentSplitCalculator` & alur Partner lama dipertahankan.
- **Keamanan**: Server Key encrypted + hidden, tidak pernah masuk API/log/UI/Android. Simpan kredensial = versi baru + status `pending_verification` sampai uji koneksi & aktivasi. Aktivasi production butuh persetujuan super admin. Kredensial pusat hanya dari env `MIDTRANS_CENTRAL_*`.
- **Webhook**: signature SHA512 diverifikasi dengan versi kredensial transaksi (bukan key global), merchant & gross amount dicocokkan, transaksi legacy tetap memakai key pusat/`MIDTRANS_SERVER_KEY`, notifikasi invalid disimpan, pemrosesan idempoten.
- **API**: `/api/payment/snap-token`, `/api/payment/remaining/{booking}`, `/api/pet-shop/orders/{id}/pay` kini mengembalikan `order_id`, `payment_id`, `client_key`, `environment`, `routing_source` selain field lama. Penolakan routing 422 `online_payment_unavailable` + `reason`.
- **VCMS**: menu **Pengaturan Pembayaran** (`admin/payment-settings.*`, 7 route) + view `admin/payment-settings/index.blade.php`; super admin melihat ringkasan semua klinik, clinic admin hanya kliniknya. Aksi simpan/uji/aktifkan/nonaktifkan/setujui production. Lang `payments.php` id/en.
- **Env**: `.env.example` ditambah `MIDTRANS_CENTRAL_*` dan `MIDTRANS_CENTRAL_FALLBACK_*`; fallback default aktif di sandbox, nonaktif di production.
- **Test**: `ClinicPaymentRoutingTest` **11 passed / 70 assertions** (Aâ€“L). Regresi `PetShopTest` 12/89, `Phase2ApiContractTest` + `Phase3StabilizationTest` + `AdminConsoleSmokeTest` + `RefundTest` total **52 passed / 335 assertions**. `php artisan view:cache` sukses; `route:list --name=payment-settings` 7 route.
- **Dokumen**: `docs/phases/MULTI_CLINIC_MIDTRANS_ROUTING.md`.
- **Sisa**: pembayaran tambahan `MEDREC-*` masih memakai kredensial pusat legacy; belum ada uji browser visual halaman VCMS; fallback production harus diaktifkan sadar lewat env.

## 2026-11-14 â€” Midtrans: MEDREC routing, rekonsiliasi, & penguatan VCMS
- **Ruang lingkup**: melengkapi addendum routing multi-klinik. Semua transaksi online kini melewati satu jalur (Clinic Context â†’ PaymentAccountResolver â†’ MidtransAccountGateway), termasuk biaya tambahan rekam medis.
- **MEDREC**: `PaymentService::createMedicalRecordPayment()` + `Payment::TYPE_MEDICAL_RECORD`. Nominal dari `extra_payment_amount - extra_payment_paid_amount`, order id `MEDREC-{id}-{millis}`, payment pending dipakai ulang. `MedicalRecordController::createExtraPayment` tidak lagi memanggil `MidtransService` pusat; respons tetap membawa `token`/`redirect_url`/`transaction_id` + `payment_id`/`gross_amount`/`client_key`/`environment`/`routing_source`.
- **Webhook**: `MEDREC-*`, `BOOKING-*`, dan `SHOP-*` memvalidasi merchant/gross/currency. MEDREC dengan baris `payments` diproses lewat `PaymentService::applyProviderNotification()` sehingga status payment, riwayat, dan `extra_payment_*` konsisten; transaksi legacy tanpa payment tetap memakai jalur lama.
- **Rekonsiliasi**: `PaymentReconciliationService` memakai `resolveLocked()` + `MidtransAccountGateway` untuk payment ber-route, bukan `MidtransService` pusat. Route tidak valid menulis `reconcile_note` tanpa fallback diam-diam. `sync-status` manual juga memperbarui baris `payments` lebih dulu.
- **VCMS**: panel Sandbox & Production terpisah (status, merchant, versi, waktu uji/pembaruan), tombol salin Notification URL, penjelasan sumber dana, monitor routing (penolakan 7 hari + signature invalid), jejak audit perubahan kredensial, dan konfirmasi password 15 menit untuk simpan/aktivasi/persetujuan production.
- **Dokumen**: `docs/phases/MULTI_CLINIC_MIDTRANS_ROUTING.md` diperbarui; panduan admin baru `docs/MIDTRANS_CLINIC_ADMIN_GUIDE.md`.
- **Test**: `ClinicPaymentRoutingTest` **21 passed / 129 assertions** (termasuk MEDREC, currency/merchant webhook, sync manual, rekonsiliasi, gate production, re-auth, isolasi versi, dokter ditolak). Regresi `PetShopTest` 12/89, `AdminConsoleSmokeTest` 7/141, `RefundTest` 11/16, `PaymentSplitCalculatorTest` 6/91 â†’ **36 passed / 337 assertions**. `view:cache` sukses; `php -l` bersih.
- **Sisa**: refund MEDREC belum memakai gateway (refund provider dibatasi Pet Shop); belum ada uji browser visual/Lighthouse/axe halaman VCMS.

## 2026-11-14 - VCMS: perbaikan aksesibilitas, validasi Indonesia, dan verifikasi akhir
- **Aksesibilitas**: `admin/payment-settings` diperiksa dengan axe-core 4.10.2 (light + dark, 7 posisi scroll). Ditemukan kontras < 4,5:1 pada teks `slate-400`; dinaikkan ke `slate-500` dengan varian `dark:text-slate-400` di `resources/views/admin/payment-settings/index.blade.php`, `components/admin/page-header.blade.php` (eyebrow), dan `layouts/admin.blade.php` (kbd Ctrl K, tombol bahasa non-aktif). Tombol bahasa aktif diubah dari putih-di-atas-warna-klinik menjadi pil netral + ring primer. Hasil akhir: 0 violation.
- **Validasi form kredensial**: pesan bawaan Laravel (Inggris) diganti pesan Indonesia lewat `__('payments.validation_*')` di `PaymentSettingsController::storeCredentials()`. Error kini tampil di panel environment yang dikirim saja (`old('environment')`), input ditandai `aria-invalid` + `aria-describedby`, dan ringkasan error memakai `role="alert"`.
- **Keamanan form**: `bootstrap/app.php` menambahkan `$exceptions->dontFlash(['server_key'])` agar Server Key tidak ikut ter-flash ke session saat validasi gagal.
- **Test**: `ClinicPaymentRoutingTest` **22 passed / 139 assertions** (tambah kasus pesan Indonesia, error hanya di panel terkirim, Server Key tidak ter-flash/tidak muncul di HTML). Regresi `PetShopTest` 12/89 + `AdminConsoleSmokeTest` 7/141 -> total **41 passed / 369 assertions**.
- **Scan**: Semgrep (`p/php` + `p/security-audit`) 23 rule pada 239 file `app/`, `routes/`, `database/migrations/`, `config/` -> 0 finding. `composer audit`: 48 advisory lama pada dependency (dompdf, guzzle, laravel/framework, league/commonmark, symfony/*, maatwebsite/excel), tidak ada dependency baru di addendum ini. Snyk belum dijalankan karena `snyk whoami` 401 (butuh `snyk auth`).
- **Performa**: FCP/LCP 1,22 s, DOMContentLoaded 1,18 s, transfer awal 65 KB (Playwright lokal). Lighthouse tidak dijalankan karena halaman butuh login admin dan tool Lighthouse MCP tidak bisa memakai sesi.
- **Sisa**: `admin-btn-primary` (putih di atas `--color-primary` klinik) masih < 4,5:1 untuk warna klinik terang; temuan ini global (dasbor `/admin` menghasilkan 19 temuan serupa) dan menunggu keputusan design system.

## 2026-11-15 - Pet Shop: sinkronisasi pembayaran online (bukan webhook saja)
- **Ruang lingkup**: pembayaran online Pet Shop kini bisa diverifikasi langsung dari aplikasi, tanpa menunggu webhook Midtrans diterima.
- **API**: `POST /api/pet-shop/orders/{id}/payment/sync` (`PetShopOrderController::syncPayment`). Membaca route terkunci payment (`PaymentAccountResolver::resolveLocked`), mengambil status transaksi dari Midtrans (`MidtransAccountGateway::getTransactionStatus`), lalu menerapkannya lewat `PaymentService::applyProviderNotification($payment, $payload, 'app_sync')`. Status tetap dibaca dari provider â€” tidak pernah diasumsikan lunas dari sisi klien. `paymentStatus` & `sync` memakai payload yang sama (`paymentStatusPayload`).
- **Otorisasi**: hanya pemilik pesanan yang bisa menyinkronkan; pesanan milik user lain dibalas 404.
- **Android**: halaman pembayaran Pet Shop pindah dari browser luar (ACTION_VIEW) ke WebView in-app (`PetShopPaymentWebView.kt`); setelah callback/finish, aplikasi memverifikasi ke server lalu langsung kembali ke halaman detail pesanan dengan status pembayaran terbaru.
- **Test**: `PetShopPaymentSyncTest` **4 passed / 18 assertions** (status provider settlement -> order paid + status lanjut ke awaiting_confirmation; provider pending -> belum lunas; isolasi pemilik pesanan; provider gagal -> 502 tanpa mengubah status). `php -l` bersih, `route:list` menampilkan route baru. Regresi `PetShopTest` 2 kegagalan yang sudah ada sebelumnya (fallback pusat aktif di `.env` lokal) â€” tidak terkait perubahan ini.
- **Sisa**: belum ada uji visual di perangkat untuk WebView Midtrans (butuh emulator + login sandbox).

## 2026-11-15 - VCMS Pengambilan: kamera jadi jalur utama, kode manual jadi cadangan
- **Ruang lingkup**: halaman `/admin/pet-shop/pickups` diubah supaya **memindai QR dengan kamera adalah cara pertama**, dan kode/token manual hanya dipakai sebagai cadangan (kamera tidak ada, izin ditolak, atau QR tidak terbaca karena layar gelap).
- **UI/UX**: panel kiri diganti jadi panel kamera: bingkai bidik empat sudut + garis pemindaian, label status live, tombol senter (lampu) bila perangkat mendukung, tombol hentikan, dan tombol "Aktifkan Kamera" untuk kondisi gagal. Jalur kode manual berupa bagian yang tersembunyi (`is-hidden`) dan terbuka otomatis saat kamera tidak bisa dipakai / QR belum terbaca dalam ~9 detik, dengan pesan yang menjelaskan penyebab (konteks aman, browser tidak mendukung, izin ditolak, kamera tidak ditemukan, kamera dipakai aplikasi lain).
- **Perilaku**: kamera dinyalakan otomatis saat halaman dibuka, dinyalakan ulang saat tab dikembalikan, dimatikan saat tab ditinggalkan. Hasil pindai dinormalisasi (token 64 karakter, kode 8 karakter `TQ42-UZMU`, JSON, atau URL `?code=`) sebelum diverifikasi. Tombol "Hentikan" tidak memicu hidupkan otomatis.
- **Jejak**: query `via=qr|manual` dipakai untuk membedakan cara verifikasi; nilainya disimpan pada `product_pickup_handover.verification_method` dan ditampilkan pada pesan hasil verifikasi.
- **Teknis**: gaya baru di `resources/css/app.css` (prefix `pickup-scan-`, keyframes `pickup-scan-beam` dengan `prefers-reduced-motion`), utilitas `.is-hidden` untuk element yang disembunyikan lewat JS; aset dibangun ulang (`npm run build`).
- **Test**: `PetShopPickupTest` **14 passed / 102 assertions** (2 test baru: panel kamera jadi prioritas dengan kode manual sebagai cadangan; `via=qr` tercatat berbeda dari manual). `php -l` bersih, `php artisan view:cache` sukses, sintaks JS dicek dengan `node --check`.
- **Sisa**: belum ada uji kamera sungguhan di perangkat (butuh HP dengan kamera + HTTPS); alur fallback manual sudah ter-cover test.

## 2026-11-15 - VCMS Pengambilan: decode QR tanpa BarcodeDetector (jsQR) + unggah foto
- **Masalah**: di Chrome desktop `BarcodeDetector` tidak ada sama sekali, sehingga kamera selalu ditolak dengan pesan "Browser ini belum mendukung pemindaian QR" â€” padahal klinik memakai PC/laptop.
- **Perbaikan**: logika pemindai dipindah ke modul `resources/js/pickup-scanner.js` (diimpor `resources/js/app.js`). Decode memakai dua mesin: `BarcodeDetector` bila tersedia (Android/ChromeOS, paling cepat) dan **jsQR** sebagai pengganti. jsQR dimuat dengan `import()` dinamis â†’ jadi chunk terpisah (130 KB / 47 KB gzip) yang hanya diambil di halaman pengambilan, bukan di semua halaman admin.
- **Tambahan**: fallback "unggah foto QR" (input file) untuk memotret layar pelanggan lalu didekode di perangkat â€” dipakai kalau kamera tidak bisa dipakai sama sekali.
- **Struktur**: teks UI dipindahkan dari inline `<script>` ke `data-scan-strings` (JSON) pada elemen `data-scan-root`, supaya tidak ada logika bisnis di JavaScript. `@json([...])` tidak dipakai karena Blade salah memotong array dengan `__()` di dalamnya.
- **Aset**: `npm run build` â†’ `app-*.js` 266 KB + `jsQR-*.js` 131 KB (chunk terpisah).
- **Test**: `PetShopPickupTest` **14 passed / 106 assertions** (test diperbarui: cek `data-scan-strings`/`data-scan-file` di halaman + modul scanner memakai `import('jsqr')`, `getUserMedia`, `startCamera()`). `node --check` modul JS OK, `php artisan view:cache` sukses.
- **Sisa**: uji kamera sungguhan di perangkat belum dilakukan (butuh HP/PC dengan kamera + HTTPS ngrok).

## 2026-11-16 â€” Antrean klinik nyata, permintaan layanan (service request), dan FCM dengan status token
- **Ruang lingkup**: audit 47 file perubahan (antrean + service request + FCM), perbaikan celah yang ditemukan, dan verifikasi ulang. Tidak menyentuh resep obat, inventaris obat, `/admin/medical-records/create`, dan payment.
- **Antrean (QueueService)**: nomor terbit hanya saat check-in, idempoten (booking yang sudah punya nomor tidak dapat nomor baru), unik per `(clinic_id, queue_date)` lewat unique index, retry 3x saat bentrok INSERT, transaksi + `lockForUpdate`. Status memakai vocabulary existing (`waiting/called/in_service/done/no_show`) dengan tabel transisi eksplisit; `no_show` menyimpan alasan (`queue_note`) dan boleh dipanggil ulang; status antrian tidak pernah mengubah `bookings.status` (dua sumbu terpisah). Admin: papan per hari + filter dokter + check-in + panggil + lewati + riwayat AuditLog. Dokter: `/doctor/queue` hanya booking miliknya (`doctor_id` + `clinic_id`), tanpa membuat rekam medis duplikat. Rekaman medis tersimpan â†’ antrian ditutup otomatis (`Admin/MedicalRecordController`, `Doctor/DoctorMedicalRecordController`).
- **Service request (tabel baru `service_requests`)**: pengajuan â†’ review admin â†’ evaluasi dokter â†’ penawaran (harga final atau estimasi) â†’ persetujuan/penolakan pemilik â†’ konversi menjadi booking. Booking hanya lahir setelah penawaran disetujui; snapshot harga/jadwal diambil dari penawaran, bukan dari katalog. Penawaran kedaluwarsa tidak bisa dibayar dengan harga lama (`accept()` menolak + status `expired`). Admin menentukan harga; dokter hanya memberi rekomendasi medis (kolom `offer_price` tidak diisi dari sisi dokter).
- **FCM**: satu service (`FCMService`) sudah ada dan dipakai â€” tidak ada implementasi kedua. Event antrean & service request dikirim **setelah commit**, dan hanya saat status benar-benar berubah. Payload memakai `data` (bukan blok `notification`) supaya deep link selalu membawa id dan tidak ada notifikasi tampil dua kali. Channel Android dipisah: `petheal_queue` (IMPORTANCE_HIGH + suara `notif_queue`), `petheal_services` (suara `notif_service`), plus channel existing (general/bookings/reminders/payments). Channel dibuat sekali di `PetHealApplication.onCreate()`; importance milik pengguna tidak ditimpa.
- **Perbaikan dari audit (tambahan sesi ini)**:
  - `device_tokens` dapat status token: migration `2026_11_16_000003` menambah `status` (default `active`) + `last_used_at` + index `(user_id, status)`. `FCMService` hanya mengirim ke token `active`, dan token yang ditolak FCM (`UNREGISTERED`/`INVALID_ARGUMENT`) otomatis ditandai `invalid` sehingga tidak dicoba lagi. Registrasi ulang / login menghidupkan kembali token.
  - `ServiceRequestService::advance()` tidak lagi mengirim notifikasi ulang saat status tidak berubah (anti push ganda); kasus "minta informasi tambahan" dikecualikan lewat flag `forceNotify` agar notifikasi pemilik tidak hilang.
  - Android `QueueStrip` (`BookingsScreen.kt`) kini status-aware: "Dipanggil" tampil menonjol (amber + instruksi "Silakan menuju ruang dokter {nama}"), "Sedang diperiksa dokter" (biru), "Selesai" (hijau + arah ke rekam medis), "Tidak datang" (netral). Badge memakai label dari backend (`A-01`), bukan angka mentah. Tidak ada nomor/posisi karangan â€” blok hanya dirender bila `queueNumber != null`.
- **Test**: `ClinicQueueTest` 21 test, `ServiceRequestFlowTest` 17 test, `FcmNotificationTest` **5 test baru** (hanya token active terkirim; token UNREGISTERED dinonaktifkan; token invalid bisa diaktifkan ulang; status sama tidak menghasilkan notifikasi ganda; isi notifikasi antrean tidak memuat diagnosis). Total suite `php artisan test` **459 passed / 2480 assertions**, 2 failure (`PetShopTest`) yang **sudah ada sebelum perubahan ini** â€” diverifikasi ulang dengan `git stash` (gagal identik tanpa perubahan), terkait konfigurasi fallback payment center di `.env` lokal, di luar ruang lingkup.
- **Verifikasi lain**: `semgrep scan --config=p/php --config=p/security-audit` pada 9 file backend baru = 0 finding. `snyk code test` **NOT RUN** (401 `snyk auth` belum dijalankan di mesin ini). `.\gradlew.bat assembleDebug` (Android) **BUILD SUCCESSFUL**. `php artisan migrate --force` (DB dev + DB test) sukses.
- **Sisa / manual**: Snyk belum bisa dijalankan tanpa `snyk auth`; uji perangkat (emulator/HP) untuk suara channel, permission Android 13+, dan alur FCM foreground/background belum dilakukan â€” butuh perangkat nyata + token FCM aktif; notifikasi ke petugas klinik (admin/dokter) belum ada, FCM saat ini hanya ke pemilik; `offer_expiring` (pengingat kedaluwarsa) sudah punya template FCM tetapi belum ada scheduler yang mengirimkannya otomatis.

## 2026-11-17 â€” Fix: simpan jam kerja dokter ditolak "must match the format H:i"
- **Gejala**: membuka **Edit dokter** lalu menekan Simpan tanpa mengubah jam menghasilkan `The start time field must match the format H:i.` dan `The end time field must match the format H:i.`.
- **Akar masalah**: kolom `doctors.start_time`/`end_time` bertipe MySQL `TIME`, sehingga Eloquent mengembalikan `"09:00:00"`. `resources/views/admin/doctors/edit.blade.php` merender nilai itu apa adanya ke `<input type="time">`, lalu browser mengirim balik `"09:00:00"`. Validator memakai `date_format:H:i` dan menolak nilai berdetik. Jadi menyimpan jam yang sama pun selalu gagal.
- **Perbaikan (dua lapisan, supaya tidak rapuh bila klien lain mengirim format lama)**:
  - `app/Services/DoctorScheduleService.php:237` â€” `normalizeTime()` dijadikan `public static`, menangani `null`/string kosong, dan memotong nilai ke `H:i`. Semua pemakaian internal diganti `self::`.
  - `app/Http/Controllers/Admin/DoctorController.php` â€” `$request->merge()` menormalkan `start_time`/`end_time` **sebelum** `validate()` pada `store()` dan `update()`.
  - `app/Http/Controllers/Admin/DoctorScheduleController.php` dan `app/Http/Controllers/Doctor/DoctorScheduleController.php` â€” normalisasi yang sama untuk jam pengecualian jadwal (cuti/jam khusus).
  - `resources/views/admin/doctors/edit.blade.php:99,104` â€” nilai input memakai `substr((string) $doctor->start_time, 0, 5)` sehingga form menampilkan `09:00`, bukan `09:00:00`.
- **Test baru** `tests/Feature/DoctorWorkingHoursTest.php` (4 test): form edit merender `value="09:00"`; `PUT /admin/doctors/{id}` menerima `09:00:00`/`17:00:00` tanpa error dan menyimpannya; jam tidak valid (`25:99`) tetap ditolak; `POST .../schedule-exceptions` menerima jam berdetik.
- **Verifikasi**: `php -l` 4 file bersih; `php artisan view:cache` + `view:clear` sukses; `php artisan test` pada 8 kelas terkait (queue, service request, FCM, jadwal, portal dokter, admin web, day picker, working hours) **96 passed / 397 assertions**. Belum dijalankan: uji browser visual, Lighthouse, axe-core, Snyk (butuh `snyk auth`).
- **Sisa kosmetik**: beberapa tampilan lain masih mencetak jam mentah `"09:00:00"` (daftar dokter, detail dokter, halaman jadwal) â€” tidak memblokir penyimpanan, hanya format tampilan.

## 2026-11-17 â€” Check-in & antrean kini tampil di layar detail booking Android
- **Masalah**: tombol check-in hanya ada di kartu daftar tab Bookings, sehingga pasien yang membuka detail booking menyimpulkan fitur antrean tidak ada. Layar detail juga tidak menampilkan nomor/status/posisi antrean.
- **Perbaikan**:
  - `BookingDetailUiState` (`ui/screens/booking/BookingViewModel.kt:144`) mendapat `isCheckInLoading`, `checkInMessage`, `checkInError` supaya layar detail punya status sendiri.
  - `BookingViewModel.checkInBooking()` menulis hasil ke **state daftar dan detail sekaligus**, tetap menolak double-submit dari dua layar, dan menambahkan `clearDetailCheckInNotice()`.
  - `BookingDetailScreen` (`ui/screens/booking/BookingsScreen.kt:1669+`) menampilkan `QueueStrip` bila sudah punya nomor, tombol "Check-in & ambil nomor antrian" bila booking hari ini + confirmed + belum punya nomor, alasan "Menunggu konfirmasi klinikâ€¦" bila masih pending, serta pesan sukses/gagal yang bisa ditutup.
- **Verifikasi**: `.\gradlew.bat assembleDebug` **BUILD SUCCESSFUL**. Uji di emulator/perangkat **NOT RUN** (tidak ada perangkat di sesi ini). Perubahan backend tidak ada.

## 2026-11-17 â€” Fix: check-in dari papan tanggal lain membuat baris "hilang"
- **Gejala**: staf membuka papan antrian pada tanggal lain (mis. besok), menekan Check-in, lalu baris pasien hilang dari papan itu sehingga nomor tidak bisa dipanggil. Papan dokter pada tanggal yang sama juga kosong.
- **Akar masalah**: `Admin/QueueController@checkIn` memanggil `QueueService::checkIn($booking)` tanpa tanggal, sehingga `queue_date` selalu dicap **hari ini** (waktu server). Papan yang sedang dibuka memfilter `queue_date` sesuai tanggal pilihan, jadi baris berpindah tanggal dan tampak hilang. Ini juga membuat `booking_date` (18 Nov) berbeda dengan `queue_date` (17 Nov).
- **Perbaikan**:
  - `app/Http/Controllers/Admin/QueueController.php` â€” Check-in memakai `$this->resolveDate($request)`, yaitu tanggal papan yang sedang dibuka (fallback hari ini). Pesan sukses menyebut tanggalnya.
  - `resources/views/admin/queue/index.blade.php` â€” form Check-in mengirim `date` tersembunyi; panel "Menunggu" mendapat tombol **Panggil** / **Panggil ulang** (sebelumnya hanya "Mulai layani" dan "Tidak datang", sehingga nomor tidak bisa dipanggil satu per satu); ditambah jalan pintas **Hari ini** / **Besok**.
  - `resources/views/doctor/queue/index.blade.php` â€” jalan pintas **Hari ini** / **Besok** agar pindah tanggal saat presentasi tidak perlu date picker.
  - API pasien tetap menolak check-in bila `booking_date` bukan hari ini (`Api/BookingController.php:411`) â€” pasien tidak bisa mengambil nomor untuk hari lain.
- **Cara presentasi tanpa menunggu besok**: buka `/admin/queue`, klik **Besok** (atau pilih tanggal booking), Check-in, lalu **Panggil**. Buka `/doctor/queue`, klik **Besok**, pasien yang sama muncul dan bisa Dipanggil / Mulai pemeriksaan. Di Android, kartu booking pemilik hewan menampilkan nomor + status antrean (QueueStrip) setelah check-in.
- **Test baru** (`tests/Feature/ClinicQueueTest.php`, 2 test): check-in memakai tanggal papan (baris tetap terlihat + bisa dipanggil) dan dokter melihat pasien yang di-check-in untuk tanggal papan tersebut. Total `ClinicQueueTest` **23 passed / 53 assertions**.
- **Verifikasi**: `php artisan view:cache` + `view:clear` sukses; `ClinicQueueTest` 23 passed. Uji browser/emulator **NOT RUN**.

## 2026-11-17 â€” Fix: booking dengan nomor antrian bertanggal lain hilang dari kedua papan
- **Gejala**: booking #682/#683 bertanggal 18 Nov tetapi `queue_date` 17 Nov (sisa bug check-in sebelumnya). Di papan 18 Nov barisnya tidak muncul di daftar antrian (filter `queue_date`), dan juga tidak muncul di panel "Belum check-in" karena query lama hanya memeriksa `queue_number IS NULL`. Akibatnya pasien tidak bisa di-check-in maupun dipanggil pada tanggal booking sebenarnya.
- **Perbaikan**:
  - `app/Http/Controllers/Admin/QueueController.php:66` dan `app/Http/Controllers/Doctor/DoctorQueueController.php:42` â€” panel "Belum check-in" memakai grup `queue_number IS NULL OR queue_date != tanggal papan`, sehingga booking dengan nomor "salah tanggal" tetap bisa di-check-in ulang di tanggal booking-nya (nomor dihitung per tanggal, jadi mulai dari 1 lagi).
  - `resources/views/admin/queue/index.blade.php:174` â€” baris seperti itu diberi keterangan nomor lama + tanggalnya, agar staf tahu kenapa perlu check-in ulang (bukan diam-diam menimpa).
  - `resources/lang/{id,en}/admin.php` â€” tambah key `queue_finished_desc` yang sebelumnya tampil mentah sebagai `admin.queue_finished_desc` di panel "Selesai & tidak hadir".
- **Data demo dirapikan**: #683 dijadwalkan **hari ini (17 Nov)**, antrian kosong; #682 tetap **18 Nov**, antrian kosong. Alur live (check-in â†’ nomor 1 â†’ panggil) sudah dicoba pada data nyata lalu direset kembali ke kondisi belum check-in.
- **Test baru**: `test_booking_with_stale_queue_date_can_be_checked_in_on_its_booking_date` â€” memastikan baris tampil di papan tanggal booking dan check-in ulang memberi nomor untuk tanggal itu.
- **Verifikasi**: `ClinicQueueTest` + `AdminConsoleSmokeTest` **31 passed / 200 assertions**; `php -l` 2 controller bersih; `view:cache`/`view:clear` sukses. Uji browser/emulator **NOT RUN**.

## 2026-11-17 â€” Pengumuman suara antrian (TTS bahasa Indonesia) di aplikasi Android
- **Tujuan**: panggilan dokter tidak lagi hanya berbunyi nada default; saat aplikasi terbuka, nomor antrian dibacakan dengan suara Indonesia. Di background/terminated tetap memakai notifikasi channel (suara fallback). FCM, project Firebase, dan autentikasi tidak diubah.
- **Backend** (`app/Services/FCMService.php:468`): payload antrian mendapat `doctor_name`, `room`, `queue_event`, dan `queue_event_id`. `queue_event_id` = `booking:event[:called_at]`, sehingga retry FCM memakai id sama (diabaikan aplikasi) sedangkan panggil ulang menghasilkan id baru. `room` dibaca dari pengaturan `queue.announcement_room`; bila kosong, aplikasi memakai kalimat umum tanpa mengarang nomor ruang. Tidak ada data medis di payload.
- **Android â€” teks & suara**:
  - `util/QueueAnnouncement.kt`: penyusun kalimat murni. Label `A-01` diucapkan "A, nol satu" (nol depan dibaca per digit) agar tidak terdengar "A satu".
  - `service/QueueAnnouncementPlayer.kt`: `TextToSpeech` `id-ID`, voice offline kualitas terbaik, rate 0.95, pitch 1.02, audio `USAGE_NOTIFICATION_EVENT`. Mengembalikan `false` (fallback notifikasi) bila engine/locale Indonesia tidak tersedia, silent mode, atau DND.
  - `service/QueueAnnouncementLedger.kt`: idempotensi lintas proses via SharedPreferences; satu `queue_event_id` hanya diumumkan sekali.
  - `service/AppVisibilityTracker.kt` + `PetHealApplication.kt:22`: foreground = TTS, background/terminated = notifikasi channel.
- **Android â€” FCM & channel** (`service/PetHealFirebaseService.kt:53+`): hanya `type=queue_called` + status `called` yang diumumkan. Duplikat FCM (id sama) diabaikan total (tidak menambah riwayat/notifikasi). Bila TTS berbunyi, notifikasi tetap tampil tetapi memakai channel senyap baru `petheal_queue_voice` (`NotificationChannels.kt:108`) agar satu pemanggilan tidak menghasilkan dua suara. Kanal `petheal_queue` lama tetap dipakai sebagai fallback background.
- **Android â€” pengaturan**: saklar "Pengumuman suara antrian" di Privasi & Keamanan (`PrivacySecurityScreen.kt:289`), tersimpan sebagai `queue_voice_enabled` (default aktif) di DataStore (`PreferencesManager.kt:102`). Penjelasan di layar menyebut perilaku silent/DND.
- **Manifest**: `<queries>` `android.intent.action.TTS_SERVICE` agar engine TTS terlihat di Android 11+ (`AndroidManifest.xml:38`).
- **Test**:
  - Backend `FcmNotificationTest`: payload memuat dokter/label/id, dan id stabil saat retry serta berubah saat panggil ulang (`called_at` baru). **30 passed / 75 assertions** (bersama `ClinicQueueTest`).
  - Android `QueueAnnouncementTest` (5 test, teks & label) + seluruh unit test: **PASS**; `.\gradlew.bat assembleDebug` **BUILD SUCCESSFUL**.
- **Belum diuji**: perangkat/emulator (tidak ada adb di sesi ini) â€” foreground/background/terminated, perangkat tanpa voice Indonesia, DND, dan notifikasi berulang **NOT RUN** di perangkat fisik. Uji manual wajib sebelum demo.

- **Perbaikan regresi (notifikasi tidak muncul saat antrian dipanggil)**: `showNotification` dan klaim `queue_event_id` dipindah kembali ke jalur sinkron `onMessageReceived`; hanya penulisan riwayat dan TTS yang berjalan di `service/AppCoroutineScope.kt` (scope aplikasi). Sebelumnya keduanya berada di `serviceScope`, yang dibatalkan oleh `FirebaseMessagingService.onDestroy` tepat setelah callback selesai. Saklar suara kini dibaca tanpa suspend lewat `PreferencesManager.isQueueVoiceEnabledNow()` (cermin SharedPreferences `petheal_queue_voice`), sehingga service tidak perlu menunggu DataStore. Bila TTS gagal/locale Indonesia tidak ada, notifikasi diposting ulang di channel bersuara (`petheal_queue`) sebagai fallback. `assembleDebug` + 80 unit test **PASS**.

## 2026-11-22 - Remediasi audit backend: siklus refund booking, notifikasi webhook, rotasi log

- **Latar**: `docs/DEEP_AUDIT_REMEDIATION.md` menandai 4 item masih terbuka (PB-H-01 sebagian, PB-H-04, PB-M-03, PB-M-01). Batch ini menutup PB-H-01 dan PB-M-03 tanpa perubahan skema; PB-H-04 dan PB-M-01 tetap ditunda beserta alasannya (lihat doc).
- **Keputusan user**: batch ini **tanpa migrasi**, sehingga unique index slot booking tidak dibuat dan duplikasi slot masih dicegah di level aplikasi.
- **PB-H-01 selesai**: `Booking::syncRefundPaymentStatus()` (satu-satunya implementasi aturan `paid - refund tercatat -> refund_pending | refunded`) dipanggil dari pembatalan admin (`Admin/BookingController::cancel`), pembatalan pasien (`Api/BookingController::cancel`), pembatalan dokter (`Doctor/DoctorBookingController::cancel` + `transition`), pencatatan refund (`RefundService::record`), dan webhook setelah pembatalan (`PaymentStatusService::applyTransactionStatus`). `RefundService::refundedTotal/refundableAmount` kini meneruskan ke model (tidak ada dua hitungan refund).
- **Uang setelah batal**: `Admin/PaymentController::confirm` menolak booking `cancelled` (pesan `admin.payment_confirm_cancelled`); webhook settlement untuk booking batal tetap mencatat `paid_amount` + `payment_events`, memaksa `remaining_amount = 0`, menulis `refund_pending`, dan mencatat `Log::warning` (sebelumnya menulis `paid`).
- **Laporan**: `Admin/PaymentController::paymentStats` mengembalikan `refund_due_count` + `refund_due_amount`; halaman `/admin/payments` mendapat kartu "Refund belum dicatat" (hanya muncul bila ada kewajiban, menautkan ke `?status=refund_pending`) dan opsi filter `refund_pending`/`refunded`. Label/tone ditambahkan di `App\Support\AdminStatus` + `resources/lang/{id,en}/common.php`.
- **PB-M-03 selesai tanpa tabel baru**: payload webhook memang sudah tersimpan di `payment_notifications`. Yang ditambah adalah permukaan tindak lanjut: `$notificationIssues` (processed=false, 30 hari, dibatasi klinik) + panel "Notifikasi webhook bermasalah" di `admin/payment-settings/index.blade.php` dan route `POST admin/payment-settings/notifications/{id}/review` (`PaymentSettingsController::resolveNotification`, hanya menulis `processed` + `AuditLog payment_notification.reviewed`, tidak menyentuh status pembayaran; admin klinik lain 404).
- **Log**: `config/logging.php` default `LOG_STACK=daily` (14 hari) agar `laravel.log` tidak tumbuh tanpa batas. `.env` tidak diubah.
- **Test baru**: `tests/Feature/BookingRefundLifecycleTest.php` (11 test) dan `tests/Feature/PaymentNotificationReviewTest.php` (2 test).
- **Verifikasi**: `php artisan test` **534 passed / 3185 assertions** (0 gagal); `php -l` bersih; `route:list --path=admin/payment-settings` 8 route; smoke login admin demo -> `/admin/payments` 200, `/admin/payment-settings` 200 (panel tampil), `/admin/bookings` 200. Uji browser visual **NOT RUN**.
- **Sisa**: PB-H-04 (unique slot, butuh migrasi) dan PB-M-01 (unified ledger, harus bersama laporan keuangan). Rencana langkahnya ada di `docs/DEEP_AUDIT_REMEDIATION.md` bagian 4.

## 2026-11-22 - Super admin dapat menghapus akun admin klinik (tanpa menghapus klinik)

- **Latar**: akun `clinic_admin` lahir dari approval join request (`AdminAuthController::approveJoinRequest`), tetapi salah approve tidak bisa dibatalkan. `Admin/UserController::destroy` menolak semua peran non-`user` (`admin.cannot_delete_admin`) dan tombol hapus di `/admin/users` hanya dirender untuk `role === 'user'`. Halaman `/admin/join-requests` hanya punya approve/reject untuk status `pending`.
- **Keputusan user**: hapus **akun admin saja**; klinik beserta datanya tidak disentuh (hapus klinik total sudah tersedia terpisah di `/admin/clinics`).
- **Perilaku baru** (`Admin/UserController::destroy`):
  - `clinic_admin`/`admin` + pelaku `super_admin` -> `destroyClinicAdmin()`. Akun dihapus, klinik utuh, audit `user.delete_admin` ditulis sebelum delete dengan `clinic_id` eksplisit (super admin tidak punya konteks klinik) dan identitas akun di deskripsi.
  - Sesi (`sessions.user_id`) dan token (`personal_access_tokens`, `device_tokens`) akun itu dicabut, jadi tidak bisa lanjut login.
  - `clinic_admin` (bukan super admin) -> tetap ditolak `admin.cannot_delete_admin`.
  - `super_admin` -> ditolak `admin.cannot_delete_super_admin`; akun tanpa `clinic_id` -> `admin.cannot_delete_clinicless_admin`; akun yang juga punya riwayat booking -> `admin.cannot_delete_user_with_history` (cascade `bookings.user_id` akan menghapus riwayat klinis).
- **UI**: tombol hapus di `resources/views/admin/users/index.blade.php` kini juga muncul untuk baris admin bila pelaku `super_admin`, dengan konfirmasi khusus `admin.confirm_delete_admin` (satu klik, tanpa ketik ulang). Akses: `/admin/users?role=admin`.
- **Lang**: `admin.clinic_admin_deleted`, `admin.confirm_delete_admin`, `admin.delete_admin_account`, `admin.cannot_delete_super_admin`, `admin.cannot_delete_clinicless_admin` (id+en, paritas diverifikasi); teks `admin.cannot_delete_admin` diperjelas.
- **Test baru**: `tests/Feature/ClinicAdminDeletionTest.php` (5 test: hapus berhasil + klinik utuh + token/sesi cabut + audit, admin klinik tetap ditolak, super admin tidak bisa dihapus, akun dengan riwayat booking ditolak, tombol hanya untuk super admin).
- **Verifikasi**: `php artisan test` **539 passed / 3211 assertions** (0 gagal). Smoke nyata: buat `clinic_admin` sementara -> hapus dari `/admin/users?role=admin` (POST+`_method=DELETE`) -> 302 + pesan sukses, user hilang dari DB, klinik tetap ada, `audit_logs` berisi `user.delete_admin` dengan `clinic_id` benar. Uji browser visual **NOT RUN**.
- **Catatan**: tidak ada perubahan skema; tidak ada perubahan pada alur hapus pasien dan hapus klinik.

## 2026-11-22 - Data contoh layanan & dokter unik per klinik

- **Permintaan user**: setiap klinik di database diberi layanan dan dokter contoh yang acak, berbeda antar klinik (tidak ada nama layanan/dokter yang sama), semuanya dalam konteks klinik hewan.
- **Perintah baru**: `php artisan petheal:demo-clinic-catalog` (`app/Console/Commands/SeedDemoClinicCatalog.php`).
  - `--min-services=8` / `--min-doctors=4` (default): hanya menambah sampai batas minimum, **tidak menghapus/mengubah data yang ada**.
  - `--clinic=id|slug` untuk satu klinik; `--dry-run` untuk melihat rencana tanpa menulis.
  - Keunikan nama dicek terhadap **seluruh isi database** (bukan per klinik) dan diperbarui selama proses, jadi dua klinik tidak mungkin mendapat nama yang sama.
  - Konteks hewan dijaga: setiap pola nama punya daftar hewan yang masuk akal (mis. `Vaksin FVRCP` hanya kucing, `Vaksin Parvovirus`/`DHPP` hanya anjing, grooming hanya hewan berbulu), kategori layanan diambil dari `service_categories`, harga/durasi per kategori, dokter selalu `Dr. …` dengan spesialisasi veteriner, jadwal 2–4 hari + jam praktik, spesialisasi dalam satu klinik diusahakan tidak kembar.
- **Dijalankan pada DB dev**: 25 layanan + 11 dokter ditambahkan (klinik 1 sudah penuh sehingga tidak disentuh). Hasil akhir: PetHeal Pusat 10/5, Happy Paws 8/4, MeowCare 8/4, Klinik Hewan 8/4, KucingGarong 8/4 (layanan/dokter).
- **Verifikasi**: tidak ada nama layanan duplikat; nama dokter duplikat hanya pasangan LAMA `Christopher Aldo Natanael` (clinic 1 id 1961 & clinic 2577 id 1962, keduanya terhubung akun user nyata) — tidak diubah karena milik akun. API: `GET /api/public/clinics/{slug}/services` dan `GET /api/doctors?clinic_slug=…` mengembalikan 8–10 layanan & 4–5 dokter untuk kelima klinik. `GET /admin/doctors` dan `/admin/services` 200. Test baru `tests/Feature/DemoClinicCatalogCommandTest.php` (3 test: isi+keunikan+konteks, idempoten, dry-run) lulus 117 assertion.
- **Mengulang/menambah**: `php artisan petheal:demo-clinic-catalog --min-services=12 --min-doctors=6` (aman diulang; yang sudah memenuhi batas dilewati).

## 2026-11-22 - Koordinat contoh untuk klinik yang belum punya lokasi

- **Permintaan user**: klinik yang belum punya koordinat diberi lokasi dummy.
- **Kondisi awal**: 3 dari 5 klinik `latitude`/`longitude` NULL (Happy Paws, MeowCare, Klinik Hewan) sehingga tidak pernah muncul di peta maupun pencarian "klinik terdekat" (Haversine `ClinicDiscoveryService`).
- **Perintah baru**: `php artisan petheal:demo-clinic-location` (`app/Console/Commands/SeedDemoClinicLocation.php`).
  - Kota ditebak dari `clinics.address` (20 pusat kota Indonesia: Jakarta, Bandung, Surabaya, Yogyakarta, Semarang, Malang, Solo, Medan, Makassar, Denpasar, Bekasi, Depok, Tangerang, Bogor, Palembang, Balikpapan, Samarinda, Banjarmasin, Manado, Padang).
  - Titik digeser acak ±0,012° (±1,3 km) supaya tidak menumpuk di satu titik.
  - Klinik yang sudah punya koordinat **tidak disentuh** (kecuali `--force`); alamat yang kotanya tidak dikenali **dilewati** dan dilaporkan, bukan ditaruh sembarangan.
  - Opsi: `--clinic=id|slug`, `--force`, `--dry-run`.
- **Dijalankan**: Happy Paws → Bandung (-6.923332, 107.627020); MeowCare → Surabaya (-7.266932, 112.758376); Klinik Hewan → Surabaya (-7.248176, 112.756720). Klinik PetHeal Pusat & KucingGarong tidak diubah (sudah punya koordinat). Sekarang **5/5 klinik** punya koordinat.
- **Verifikasi**: `GET /api/public/clinics` mengembalikan lat/lng kelima klinik. `GET /api/pet-shop/clinics/nearby?latitude=-7.2575&longitude=112.7521` → Klinik Hewan 1,16 km, MeowCare 1,26 km, KucingGarong 21,9 km; dari pusat Bandung → Happy Paws 1,09 km. Test baru `tests/Feature/DemoClinicLocationCommandTest.php` (5 test: isi sesuai kota, yang sudah ada tidak ditimpa, `--force`, kota tak dikenal dilewati, `--dry-run`) lulus 21 assertion.
- **Catatan**: kolom `city`/`district`/`postal_code` masih kosong (isi kota hanya ada di `address`). Bisa diisi terpisah bila filter kota di aplikasi perlu data terstruktur.

## 2026-11-22 - Perbaikan validasi `open_now` (filter "Buka sekarang" di aplikasi)

- **Bug**: `GET /api/public/clinics?open_now=true` (dan `public/services/compare`)
  dijawab **422** karena rule `nullable|boolean` Laravel hanya menerima
  `1`/`0`/`true`/`false` asli, sedangkan klien HTTP mengirim string `"true"`.
  Akibatnya filter Status "Buka sekarang" di aplikasi Android selalu gagal.
- **Perbaikan**: `Api\PublicClinicController::normalizeBooleanQuery()` menormalkan
  `open_now` (dan `sync_rating`) dari query string sebelum validasi. `true/false/1/0`
  diterima; nilai lain tetap 422 supaya bug klien tetap kelihatan.
- **Verifikasi**: `curl ?open_now=true` → 200 (2 klinik buka), `?open_now=kemarin` → 422;
  test baru `test_open_now_filter_accepts_true_false_text_from_http_clients` di
  `tests/Feature/MultiClinicDiscoveryTest.php` lulus.
- Aplikasi juga diperbaiki agar mengirim `1`/`0` (lihat `PetHeal_Android/docs/FIXES_REPORT.md` §16).

## 2026-11-22 - Alur refund booking dibuat utuh (Midtrans + WhatsApp + bukti)

**Masalah.** Panel refund hanya berkata "kembalikan dana lewat bank, tunai, atau e-wallet, lalu catat di sini". Untuk pasien yang membatalkan sebelum pernah datang, klinik tidak punya nomor rekening pasien dan tidak ada langkah menghubungi/membuktikan apa pun — alurnya berhenti di tengah.

**Perbaikan.**

- **Jalur otomatis untuk pembayaran online.** Opsi baru `midtrans` pada `booking_refunds.method`. `PaymentService::requestRefund()` sekarang menerima pembayaran `TYPE_CONSULTATION` (sebelumnya hanya Pet Shop), sehingga admin bisa meminta Midtrans mengembalikan dana ke **metode pembayaran asal** (VA/QRIS/e-wallet) tanpa nomor rekening. Nomor refund provider disimpan di `booking_refunds.provider_refund_id`, dan `booking_refunds.reference` diisi kode refund.
- **Jalur manual terbimbing.** Halaman booking menampilkan kartu kontak pasien: tombol **Chat WhatsApp** (`wa.me/62…`) dengan pesan siap kirim berisi nama pasien, nomor booking, tanggal, nama klinik, dan nominal; tombol **Salin pesan** untuk SMS/telepon; bila nomor HP kosong, tampil petunjuk + email pasien. Helper: `app/Support/WhatsApp.php` (normalisasi `08…`/`+62…`/`8…` → `62…`).
- **Bukti transparan.** Refund manual bisa menyertakan `proof` (JPG/PNG/WEBP/PDF, maks 2 MB) yang disimpan di disk `public` (`refund-proofs/`) dan ditautkan di riwayat refund.
- **Batas uang tetap dijaga.** Nominal dicek dengan `RefundService::refundableAmount()` **sebelum** provider dipanggil, jadi Midtrans tidak pernah diminta mengembalikan uang yang belum masuk. Refund tetap hanya untuk booking `cancelled`, dan `Booking::syncRefundPaymentStatus()` tetap satu-satunya penentu `payment_status`.
- **Pemilihan transaksi yang benar.** `Booking::refundableOnlinePayment()` menjadi satu-satunya tempat memilih pembayaran Midtrans yang masih punya sisa dana; dipakai halaman booking (menampilkan opsi) dan controller (mengeksekusi).
- **Notifikasi pasien** kini menyebut jalur pengembalian ("lewat Midtrans ke metode pembayaran awal Anda" / "lewat Transfer bank").

**Migrasi.** `2026_11_22_000001_add_refund_proof_and_provider_to_booking_refunds.php` (dua kolom nullable). Sudah dijalankan di DB dev **dan** DB test (`DB_DATABASE=pet_heal_test php artisan migrate`).

**i18n.** 15 kunci baru di `admin.php` id/en; paritas diverifikasi (966 kunci di kedua bahasa).

**Verifikasi.**
- `tests/Feature/BookingRefundFlowTest.php` (10 test, 46 assertion): normalisasi WA, bukti transfer tersimpan, tipe bukti salah ditolak, nominal melebihi dana ditolak **sebelum** provider dipanggil (`shouldReceive('requestRefund')->never()`), refund Midtrans sukses (provider_refund_id + ledger + payment_status `refunded`), tanpa pembayaran online → petunjuk manual, provider menolak → tidak ada catatan refund, halaman menampilkan/menyembunyikan tombol WA & opsi Midtrans.
- Suite penuh: **558 passed / 3407 assertions / 0 failed** (~12,5 menit).
- Smoke nyata (server dev, booking #682): halaman 200, tautan `wa.me/6285731279959` dengan pesan "Halo Christopher Aldo Natanael, booking #682 (18 Nov 2026) di Klinik PetHeal Pusat dibatalkan. Kami akan mengembalikan dana Rp60.000…". Booking #687 (pasien tanpa nomor HP) menampilkan petunjuk nomor belum ada, tanpa tautan rusak.

**Belum dijalankan.** Refund Midtrans sungguhan ke sandbox (butuh kredensial merchant + fitur Refund aktif) dan verifikasi visual browser.

## 2026-11-22 - Nomor WhatsApp pasien dijaga dari pendaftaran sampai profil

Backend tidak butuh kolom baru (`users.phone` sudah ada), tetapi alurnya belum
pernah diuji: nomor yang diisi di form daftar harus benar-benar tersimpan pada
akun yang baru dibuat setelah kode OTP diverifikasi.

- `POST /api/auth/register/request-otp` menerima `phone` dan menyimpannya sebagai
  bagian payload OTP; `verify-otp` memakainya saat `User::create()`.
- Akun Google boleh tetap tanpa nomor (Google tidak mengirimkannya); nomor bisa
  menyusul lewat `PUT /api/auth/profile`, yang sudah dipakai layar pengisian
  nomor di aplikasi Android.
- `tests/Feature/RegisterPhoneCaptureTest.php` (3 test, 12 assertion) mengunci
  ketiga jalur itu: daftar dengan nomor, daftar tanpa nomor, dan penambahan nomor
  setelah akun jadi.

## Cara Update File Ini
- Setiap selesai fase di PLAN.md: tambah seksi `## YYYY-MM-DD â€” Fase N ...`, isi: file diubah, keputusan, hasil tes (curl/http code), masalah tersisa.
- Contoh: `- Ubah Admin/BookingController.php:12 tambah where clinic_id. Tes: admin A /admin/bookings hanya 5 data A. Sisa: export PDF belum filter.`

## 2026-12-13 - Enam perbaikan fitur (PetShop, Turnstile, lencana chat, biometrik, portrait, resep)

Rincian lengkap (akar masalah, perubahan, hasil tes, risiko): `docs/LAPORAN_IMPLEMENTASI_FITUR.md`.

- **Lencana "Pesan Pemilik"**: endpoint baru `GET /doctor/chats/unread-count`
  (agregat per dokter + klinik, tanpa pesan dokter sendiri), lencana sidebar
  + `resources/js/admin/chat-badge.js` (poll 15 dtk, segar saat tab aktif,
  `BroadcastChannel`, sinyal `petheal:chat-sync`). Mekanisme + batasnya di
  `docs/CHAT_REALTIME.md`. Tes: `DoctorChatUnreadBadgeTest` (7).
- **Turnstile**: token sekali pakai (cache 5 menit), validasi aksi + hostname,
  callback per kartu (`hvOk<hvUid>`), status kedaluwarsa/gagal yang jelas, dan
  `submit` dicegat selama verifikasi belum selesai (celah Enter). Tes:
  `TurnstileHardeningTest` (11). Dokumentasi: `docs/VERIFIKASI_MANUSIA.md` §3a.
- **Resep**: combobox pencarian obat (`doctor/medicines/search`,
  `admin/medicines/search` + `MedicineSearchService`), tombol hapus baris,
  subtotal per obat, ringkasan total, `medicine_cost` terisi otomatis, batas
  jumlah 100000, dan penolakan baris "obat tanpa jumlah" (dulu dilewati
  diam-diam). Harga tetap 100% dari master obat di server. Tes:
  `DoctorPrescriptionFlowTest` (15).
- **Tipe relasi**: `Medicine::batches()`, `User::doctor()`, `Doctor::clinic()`
  diberi anotasi agar Larastan bisa memeriksa agregasi baru (PHPStan kini 0 error).
- **Verifikasi**: `phpunit` penuh **865 test / 7708 assertion OK**; Pint PASS;
  PHPStan level 5 tanpa error; `view:cache` OK; `npm run build` OK
  (`public/build` diperbarui).

### Susulan: combobox obat (ketik + dropdown)

- Kolom **Obat** kini combobox dua arah: tombol panah `[data-medicine-toggle]`,
  klik kolom, fokus Tab, dan panah keyboard membuka daftar obat klinik;
  mengetik tetap menyaring (`openList()` di partial resep). Setelah memilih,
  klik panah menampilkan daftar penuh untuk mengganti obat.
- Endpoint `doctor.medicines.search` tanpa `q` mengembalikan daftar (maks 20,
  urut nama, tanpa obat nonaktif) — diuji di `DoctorPrescriptionFlowTest`.
- Interaksi diverifikasi di Chrome headless (harness statis, data palsu):
  dropdown 4 opsi, filter "melo" → 1 opsi "stok habis" (disabled), panah+Enter
  memilih obat & mengisi subtotal/total/biaya obat, baris baru ikut berfungsi.
- `DoctorPrescriptionFlowTest` **17 test** lulus; Pint PASS.

### Susulan: tombol form web mati dari server + notifikasi Pet Shop

- Enam form ber-Turnstile kini merender `<button type="submit" disabled
  data-hv-locked>`; `lock()` hanya membuka tombol yang punya atribut itu, skrip
  kunci perangkat melewatinya, dan `<noscript>` menjelaskan kebutuhan
  JavaScript. Diuji di Chrome headless: login/forgot/register `disabled=true`
  sebelum verifikasi, lalu `disabled=false` + `POST 302` setelah soal alternatif
  dijawab. `TurnstileHardeningTest` **13 test** (termasuk pemeriksaan keenam
  berkas Blade).
- Android: Snackbar Pet Shop diganti `PetShopToast` (kartu putih, ikon status,
  judul + konteks, aksi "Lihat keranjang"), pesan dipisah judul/konteks di
  ViewModel; gerbang design system tetap lulus (512/1300/175/336).
