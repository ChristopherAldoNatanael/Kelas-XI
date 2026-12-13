# MATRIKS PENGUJIAN — PetHeal

> Tujuan: setiap kebutuhan di `SRS.md` punya bukti. Bukti boleh berupa **test
> otomatis** (nama berkas) atau **prosedur uji manual** (kolom hasil diisi saat
> dijalankan).
>
> Status terakhir diukur pada 2026-12-08.

---

## 1. Ringkasan eksekusi otomatis

| Lapisan | Jumlah | Perintah | Status |
|---|---|---|---|
| Backend (PHPUnit) | **812 test**, 4.891 assertion | `vendor/bin/phpunit` | Lulus semua |
| Android unit (JVM) | **135 test** (1 skip: probe backend) | `.\gradlew testDebugUnitTest` | Lulus semua |
| Android instrumentasi | **6 test** (Keystore + cache) | `.\gradlew connectedDebugAndroidTest` | Belum dijalankan (butuh emulator) |
| Web E2E (Playwright) | **8 test** (4 publik + 4 panel) | `cd e2e && npx playwright test` | Lulus semua |
| Kontrak API | 134 operasi / 116 path | `tests/Feature/OpenApiContractTest.php` | Lulus |
| Gaya kode | 621 berkas | `vendor/bin/pint --test` | Lulus |
| Analisis statis | level 5 + baseline | `vendor/bin/phpstan analyse` | Lulus |

Angka "lulus" di atas adalah hasil perintah yang benar-benar dijalankan, bukan
perkiraan. Peringatan `No code coverage driver available` di laptop hanya berarti
Xdebug/PCOV tidak aktif; di CI driver terpasang.

---

## 2. Keterlacakan kebutuhan → bukti otomatis

| FR | Modul | Bukti otomatis |
|---|---|---|
| FR-01, FR-02 | Registrasi & login pemilik | `AccountOtpFlowTest`, `RegisterPhoneCaptureTest`, `FirebaseLoginTest` |
| FR-03, FR-08 | Lupa sandi, login Google | `OtpMailDeliveryTest`, `FirebaseLoginTest` |
| FR-04 | 2FA staf | `AdminOtpFlowTest`, `tests/Concerns/LogsInAsStaff.php` (dipakai lintas test) |
| FR-05, FR-06 | Captcha, lockout | `SecurityHardeningTest`, `DeviceLockoutTest`, `TurnstileUnavailableCacheTest` |
| FR-10…13 | Discovery klinik | `MultiClinicDiscoveryTest`, `ApiClinicIdentityTest`, `ClinicProfileTest` |
| FR-14 | Katalog toko | `PetShopTest`, `PetShopProductImportTest` |
| FR-20…22 | Booking & isolasi tenant | `Phase1TenantIsolationTest`, `Phase2ApiContractTest`, `BookingSlotAvailabilityTest` (Android) |
| FR-23…24 | Konfirmasi, antrean, check-in | `ClinicQueueTest`, `Phase6IntegrationWorkflowsTest` |
| FR-25 | Pengingat | `FcmNotificationTest`, `SendReminders` (command) |
| FR-26 | Walk-in / darurat | `P47WalkInEmergencyUiTest` |
| FR-30…32 | Pembayaran online / di klinik / DP | `PetShopPaymentSyncTest`, `PayAtClinicBookingTest`, `PaymentSettlementTest` (Android) |
| FR-33 | Refund | `BookingRefundFlowTest`, `BookingRefundLifecycleTest`, `RefundTest` |
| FR-34 | Riwayat status bayar | `PaymentNotificationReviewTest`, `Phase4OperationalTrustTest` |
| FR-35 | Struk / ekspor | `Phase4WebAdminTest` (ekspor), `MedicalRecordPdfNameTest` (Android) |
| FR-40…42 | SOAP, versi, amendemen | `MedicalRecordSoapAndAttachmentsTest`, `MedicalRecordGovernanceTest`, `P03LifecycleAndAuditChainTest` |
| FR-43 | Resep & dispensing | `P12PharmacyDispensingTest`, `MedicineStockTest` |
| FR-44 | Laboratorium | `P21LaboratoryWorkflowTest`, `OwnerLabResultTest` |
| FR-45 | Rawat inap | `P23TemplatesReferralsExportsInpatientTest` |
| FR-46 | Ekspor rekam medis | `P32ExportSigningAndAuditTest`, `P34OwnerPortalAmendmentExportPrivacyTest` |
| FR-47 | Audit akses rekam medis | `MedicalRecordGovernanceTest` (`medical_record.viewed`) |
| FR-48 | Consent & kesejahteraan hewan | `P22ConsentWelfareEmergencyTest` |
| FR-49 | Penyakit wajib lapor | `P31NotifiableDiseaseReportTest` |
| FR-50 | Profil, peta, jam buka | `ClinicLocationPickerTest`, `ClinicHoursSchedulingTest` |
| FR-51 | Jadwal dokter | `DoctorWorkingHoursTest`, `DoctorDayPickerTest`, `ClinicHoursSchedulingTest` |
| FR-52 | Layanan & harga | `Phase5SuperAdminTest`, `Phase4WebAdminTest` |
| FR-53 | Stok obat | `MedicineStockTest`, `MedicineImportTest`, `MedicineMutationTest` |
| FR-54 | Staf & akses | `ClinicAdminDeletionTest`, `DoctorInviteMailTest` |
| FR-55 | Laporan & ekspor | `Phase4WebAdminTest`, `P43PerformancePaginationTest` |
| FR-56 | Log audit | `AuditFollowUpTest`, `P03LifecycleAndAuditChainTest`, `VerifyAuditChain` (command) |
| FR-60, FR-61 | Pendaftaran & gabung klinik | `ClinicSelfRegistrationTest`, `AdminOtpFlowTest` |
| FR-62 | Nonaktifkan klinik | `Phase5SuperAdminTest` |
| FR-63 | Satu APK multi-klinik | `MultiClinicDiscoveryTest`, `Phase1TenantIsolationTest` |
| FR-70…72 | Notifikasi, chat, email | `FcmNotificationTest`, `ChatConversationTest`, `VerificationMailerTest`, `BrevoApiTransportTest` |
| FR-09 | Perangkat & sesi akun | `AuthDeviceSecurityTest` (13 kasus), `DeviceSecurityFormattingTest` (Android) |
| FR-10, FR-11 | Rekening refund & validasi format lokal (tanpa API bank) | `BankAccountValidationTest` (10 kasus), `RefundAccountApiTest` (9 kasus), `RefundAccountLogicTest` (Android, 8 kasus) |
| FR-84, FR-85 | Pemantauan aktivitas mencurigakan | `AuthDeviceSecurityTest` (perangkat baru, banyak IP, sesi dicabut), `AuthDeviceSecurityTest::test_aktivitas_keamanan_bisa_dibaca_dan_ditandai` |
| FR-80…83 | Privasi, retensi, backup | `P33PrivacyRetentionLegalHoldTest`, `P44AdminPrivacyDashboardTest`, `P42KeyBackupAndAlertTest` |
| NFR-03 | Header keamanan | `SecurityHeadersTest` |
| NFR-04 | Isolasi tenant (25 kasus) | `Phase1TenantIsolationTest` |
| NFR-07 | Integritas data | `DataIntegrityGuardsTest` |
| NFR-10 | Gaya & tipe | `pint --test`, `phpstan` |

---

## 3. Uji manual (black-box) untuk sidang

Isi kolom **Hasil** dengan "Sesuai / Tidak" dan catat anomali. Minimal 12 kasus
di bawah dijalankan di depan penguji.

| # | Fitur | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| BB-01 | Landing | Buka `/` | Halaman tampil, ada tautan Direktori klinik | |
| BB-02 | Direktori | Buka `/klinik`, cari "paws" | Hanya klinik yang cocok muncul | |
| BB-03 | Detail klinik | Klik salah satu kartu | Nama, alamat, dokter, layanan tampil | |
| BB-04 | Antrean publik | Buka `/klinik/<slug>/antrian` | Nomor sedang dilayani tampil | |
| BB-05 | Login admin salah sandi | `/admin/login` → sandi salah | Tetap di login, pesan kesalahan, tidak masuk | |
| BB-06 | Login admin + 2FA | Sandi benar → kode TOTP | Masuk ke dashboard | |
| BB-07 | Isolasi tenant | Login admin klinik A, buka data klinik B lewat URL | Ditolak / data tidak berubah | |
| BB-08 | Buat booking (Android) | Pilih hewan, dokter, slot → simpan | 201, muncul di daftar booking | |
| BB-09 | Slot lewat | Pilih jam yang sudah lewat hari ini | Tidak bisa dipilih / pesan jelas | |
| BB-10 | Bayar di klinik | Booking → bayar di klinik | Status berubah, sisa tagihan benar | |
| BB-11 | Rekam medis | Dokter isi SOAP → simpan | Tersimpan, versi bertambah | |
| BB-12 | Ekspor rekam medis | Pemilik buka rekam medis → unduh PDF | PDF terbentuk, data benar | |
| BB-13 | Offline Android | Matikan data → buka daftar hewan | Data terakhir tampil + banner "data tersimpan" | |
| BB-14 | Refund | Admin buat refund + bukti | Status refund tercatat, riwayat utuh | |
| BB-15 | Nonaktifkan staf | Admin nonaktifkan staf → staf coba masuk | Ditolak dengan pesan jelas | |
| BB-16 | Perangkat & keamanan | Login di dua perangkat → Settings → Perangkat & Keamanan | Dua perangkat tampil; yang dipakai berlabel "Perangkat ini" | |
| BB-17 | Keluarkan perangkat | Keluarkan perangkat lain → buka aplikasi di perangkat itu | Perangkat itu diminta login ulang; perangkat ini tetap masuk | |
| BB-18 | Peringatan otomatis | Login dari perangkat baru | Aktivitas "Login dari perangkat baru" + notifikasi muncul | |
| BB-19 | Rekening refund | Profil → Rekening pengembalian dana → pilih bank → isi nomor & nama pemilik → centang kepemilikan → Periksa format | Status jujur “format sesuai, belum diverifikasi bank”; tidak ada klaim verifikasi bank | |
| BB-20 | Nomor rekening salah | Pilih BCA, isi 0000000000, tekan Verifikasi | Pesan "rekening tidak ditemukan"; tombol simpan tidak muncul | |

---

## 4. Prosedur uji non-fungsional

| NFR | Cara uji | Alat | Target |
|---|---|---|---|
| NFR-01 | 50 virtual user, 5 menit, endpoint booking & discovery | k6 | p95 < 500 ms, error < 1% |
| NFR-02 | Matikan MySQL 1 menit | UptimeRobot + `/api/health` | Alert terkirim < 5 menit |
| NFR-03 | `php artisan petheal:security-check` | CLI | 0 temuan FATAL |
| NFR-06 | Periksa log & Sentry setelah error buatan | Sentry | Tidak ada token/PII |
| NFR-08 | 5 responden mengerjakan 5 tugas | Instrumen SUS | Lihat `INSTRUMEN_USABILITY.md` |
| NFR-12 | Jalankan semua perintah di bagian 1 | CLI | Semua hijau |
| FR-84 | Login dari 3 IP berbeda (perangkat berbeda) dalam 24 jam | Uji manual/otomatis | Satu peringatan "Akun dipakai dari beberapa lokasi" |

---

## 5. Bukti yang harus disiapkan saat sidang

1. Tangkapan layar terminal: test backend, test Android, E2E Playwright.
2. Tangkapan layar CI hijau (GitHub Actions).
3. `php artisan petheal:security-check` (0 fatal).
4. Halaman `/api/health` (status komponen) dan `/docs/api` (kontrak API).
5. Tabel hasil SUS yang sudah terisi.
6. Folder `e2e/playwright-report/` (laporan HTML dengan screenshot).

Tanpa bukti di atas, klaim "sudah diuji" tidak dihitung.
