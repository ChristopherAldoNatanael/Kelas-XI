# ROADMAP TUGAS AKHIR — PetHeal

> Dibuat 2026-12-01 setelah membaca isi repo (bukan asumsi).
> Tujuan: project ini bukan "UKOM selesai", tapi **karya yang bisa dipertahankan
> di sidang Tugas Akhir SMK** — punya bukti rekayasa, bukan cuma fitur yang jalan.
>
> **Status 2026-12-08:** item 1–12 sudah dikerjakan. Yang tersisa hanya latihan
> yang butuh manusia (usability test, restore drill) — lembar hasilnya sudah
> disediakan. Rincian bukti ada di bagian 0.

---

## 0. Status pekerjaan (bukti, bukan klaim)

| Item | Status | Bukti |
|---|---|---|
| CI backend + Android | ✅ Selesai | `.github/workflows/petheal-ci.yml`, `docs/CI_CD.md` |
| Coverage | ✅ Selesai | `phpunit.xml` (blok `<source>` + laporan), artifact CI |
| Static analysis | ✅ Selesai | `phpstan.neon` level 5 + `phpstan-baseline.neon`, lulus |
| OpenAPI/Swagger | ✅ Selesai | `config/scramble.php`, `public/openapi.json`, `/docs/api`, `OpenApiContractTest` |
| Docker | ⏭️ Dilewati | atas permintaan pemilik proyek |
| Offline Android | ✅ Selesai | `OfflineCache.kt`, `OfflineCacheBanner.kt`, 5 unit test |
| Android instrumentasi | ✅ Ditulis | `SecurityAndCacheInstrumentedTest.kt` (6 test, perlu emulator) |
| E2E web | ✅ Selesai | `PetHeal_Backend/e2e/` — 8 test lulus |
| Monitoring & alert | ✅ Selesai | `docs/production/MONITORING_ALERTS.md` |
| Restore drill | ✅ Prosedur siap | `docs/production/RESTORE_DRILL.md` (lembar hasil latihan) |
| SRS + UML + ERD | ✅ Selesai | `docs/ta/SRS.md`, `docs/ta/ARSITEKTUR_DAN_DIAGRAM.md` |
| Manual pengguna | ✅ Selesai | `docs/ta/MANUAL_ADMIN.md`, `MANUAL_DOKTER.md`, `MANUAL_PEMILIK.md` |
| Matriks uji black-box | ✅ Selesai | `docs/ta/MATRIKS_PENGUJIAN.md` |
| Usability test | ✅ Instrumen siap | `docs/ta/INSTRUMEN_USABILITY.md` (perlu dijalankan) |
| Perangkat & keamanan akun | ✅ Selesai | `PetHeal_Backend/docs/SECURITY_DEVICES.md`, `tests/Feature/AuthDeviceSecurityTest.php` (13 test) |

Angka uji terakhir: **793 test backend**, **129 test Android**, **8 test E2E**,
**139 operasi API** terdokumentasi, Pint & Larastan hijau.

---

## 0. Posisi sekarang (jujur)

Yang sudah kuat (bisa dibuktikan dari repo):

| Aspek | Angka |
|---|---|
| API | 134 route `/api`, kontrak dibekukan + diuji |
| Backend | Laravel 12, 128 migrasi, ±30 controller API, 85 model |
| Test backend | 99 file Feature + Unit, ±750 test |
| Web admin | 170 view Blade (admin, dokter, publik, email, PDF) |
| Android | Kotlin + Compose, 35 layar, 16 file unit test (±112 test) |
| Keamanan | captcha, lockout, 2FA admin, audit log ber-chain, backup terenkripsi |
| Deploy | nginx + systemd + supervisor + cron + skrip backup |
| Riwayat | git 83 commit, CI Android aktif |

**Kesimpulan:** fondasi produk sudah di atas rata-rata project SMK.
Yang kurang bukan "fitur kurang banyak", tapi **bukti rekayasa** (CI, coverage,
pengujian end-to-end, manual, pengujian pengguna) dan **beberapa lubang produk**
(offline, monitoring, pembayaran produksi). Itu yang membedakan nilai A dari B.

---

## 1. Gap yang benar-benar tersisa (hasil pemeriksaan)

Urut dari yang paling berdampak ke penilaian sidang.

| # | Gap | Bukti di repo | Dampak |
|---|---|---|---|
| G1 | **Backend tidak punya CI** | `PetHeal_Backend/.github/` tidak ada; hanya Android punya `android-ci.yml` | Perubahan backend bisa merusak 750 test tanpa ada yang tahu. Di sidang: "kok tidak ada pipeline?" |
| G2 | **Tidak ada ukuran coverage** | `phpunit.xml` tanpa `<source>` / `--coverage` | Tidak bisa menjawab "berapa persen kode diuji?" |
| G3 | **Tidak ada static analysis** | `require-dev` hanya pint, phpunit; tanpa larastan/phpstan | Bug tipe & dead code lolos |
| G4 | **Tidak ada OpenAPI/Swagger** | `API_DOCUMENTATION.md` manual; tidak ada `openapi.json` | Penguji tidak bisa coba API sendiri; dokumentasi bisa basi |
| G5 | **Tidak ada Docker / environment reproducible** | hanya `deploy/` bare-metal | Demo di laptop penguji = risiko; "cara install" jadi cerita, bukan skrip |
| G6 | **Android tanpa test instrumentasi** | `app/src/androidTest/` tidak ada | Alur kritis (booking, bayar, rekam medis) hanya diuji manual |
| G7 | **Android tanpa cache offline** | deps tanpa Room (ada di `libs.versions.toml` tapi tidak dipakai); `RetryInterceptor` hanya retry | Klinik sinyal lemah → layar kosong. Ini kelemahan nyata di lapangan |
| G8 | **Tidak ada E2E web** | tanpa Dusk/Playwright test di repo | 5 alur utama web tidak diuji otomatis |
| G9 | **Monitoring pasif** | `/api/health` ada, Sentry ada, tapi tanpa alert & uptime monitor | "Kalau server mati jam 2 pagi, siapa yang tahu?" |
| G10 | **Pembayaran masih sandbox** | `PRESENTASI_READY.md`: Midtrans sandbox | Harus jelas: demo vs produksi (jangan diklaim produksi) |
| G11 | **Tanpa manual pengguna** | tidak ada panduan admin/dokter/pemilik | Sidang sering minta buku manual |
| G12 | **Tanpa UML/SRS/ERD formal** | hanya `DB_SCHEMA.md` naratif + 1 diagram mermaid | BAB 3 TA butuh use case, activity, sequence, class, ERD |
| G13 | **Tanpa pengujian pengguna (usability)** | belum ada SUS/task success | Bukti "aplikasi ini dipakai dan berguna" paling kuat di sidang |
| G14 | **Tanpa backup restore drill** | `EncryptedBackup` ada, restore belum pernah dibuktikan | RTO/RPO tidak bisa dijawab dengan angka |

Catatan: G1–G5 adalah **"bukti rekayasa"**. Murah dikerjakan (2–4 hari) tapi
paling menaikkan kesan profesional. G6–G14 adalah **isi laporan & kualitas**.

---

## 2. Roadmap 3 tahap

### Tahap A — Fondasi bukti (P0, ±4 hari)

Tujuan: setiap klaim punya mesin yang membuktikannya.

1. **CI backend** — `.github/workflows/backend-ci.yml`:
   - service MySQL + Redis, `composer install`, `php artisan migrate --force`
   - `php artisan test` (semua 99 file)
   - `vendor/bin/pint --test` (gaya kode)
   - unggah laporan coverage sebagai artifact
   - badge status di README root
   *Selesai bila:* PR yang merusak 1 test berubah merah.
2. **Coverage** — tambah `<source>` di `phpunit.xml`, jalankan dengan Xdebug/PCOV,
   simpan `coverage.xml` + badge. Target realistis: **60% baris** dulu, bukan 100%.
3. **Static analysis** — pasang `larastan/larastan`, level 5, baseline untuk
   error lama. Jalankan di CI supaya tidak menambah utang.
4. **OpenAPI** — `dedoc/scramble` (atau tulis `openapi.yaml` manual) →
   `/docs/api` + `openapi.json` di repo + Postman collection. Cocokkan dengan
   134 route yang ada; jadikan test kontrak sebagai penjaga.
5. **Docker Compose** — `php-fpm + nginx + mysql + redis + queue + scheduler`,
   satu `make up`, satu `make seed-demo`. Ini yang dipakai saat demo sidang.

### Tahap B — Lubang produk (P1, ±10 hari)

6. **Offline-first ringan (Android)** — Room untuk 3 hal: daftar hewan, jadwal
   booking terdekat, riwayat rekam medis terakhir. Tampilkan banner
   "data tersimpan, terakhir diperbarui …". Bukan full offline, cukup tahan
   sinyal jelek.
7. **androidTest** — 3 alur: login → booking, lihat rekam medis, bayar.
   Jalankan di CI (emulator) atau minimal terjadwal.
8. **E2E web** — Playwright/Dusk untuk 5 alur: login admin, buat booking,
   konfirmasi, rekam medis, refund. Sertakan screenshot otomatis.
9. **Monitoring aktif** — UptimeRobot/BetterStack ke `/api/health`, alert email
   + Telegram; Sentry alert rule untuk error rate; halaman status sederhana.
10. **Backup restore drill** — dokumen `docs/production/RESTORE_DRILL.md`:
    langkah restore, waktu yang dibutuhkan (RTO), data terakhir (RPO), hasil uji.
11. **Pembayaran** — putuskan tegas: demo sandbox (jujur di laporan) atau
    produksi Midtrans (butuh merchant + KYC). Tulis di `GO_LIVE` apa syaratnya.

### Tahap C — Kualitas & laporan TA (P2, ±12 hari)

12. **SRS + UML** — `docs/ta/`:
    - SRS ringkas (aktor, kebutuhan fungsional/non-fungsional, batasan)
    - Use case diagram + skenario (4 peran + caregiver)
    - Activity diagram: booking, rekam medis, refund
    - Sequence diagram: login OTP, booking + bayar, resep + dispensing
    - Class diagram ringkas (domain inti, bukan 85 model)
    - ERD (dari `DB_SCHEMA.md`, diformalkan)
    - Deployment diagram (Android ↔ nginx/PHP-FPM ↔ MySQL/Redis ↔ Midtrans/Brevo/FCM)
13. **Buku manual** — `docs/ta/MANUAL_ADMIN.md`, `MANUAL_DOKTER.md`,
    `MANUAL_PEMILIK.md` (screenshot + langkah bernomor).
14. **Matriks pengujian black-box** — tabel: fitur → langkah → hasil diharapkan →
    hasil aktual → status. Ambil dari 750 test + UAT checklist yang sudah ada.
15. **Usability test** — 5–10 responden (teman/guru/orang tua), 5 tugas,
    catat task success + waktu + SUS. Ini data BAB 4 yang tidak bisa dibantah.
16. **Load test** — k6: 50 virtual user, target p95 `/api/bookings` < 500 ms,
    dokumentasikan grafik sebelum/sesudah index/cache.

---

## 3. Definition of done (yang dipakai menilai "selesai")

Sebuah item hanya dicentang bila punya **bukti**, bukan cerita:

- CI: tautan run hijau di GitHub Actions.
- Coverage: file `coverage.xml` + angka di README.
- OpenAPI: URL `/docs/api` hidup dan spec di repo.
- Docker: `docker compose up` dari repo bersih lalu demo jalan.
- Offline: mode pesawat → 3 layar tetap menampilkan data + banner.
- E2E: laporan HTML + video/screenshot di artifact CI.
- Monitoring: tangkapan layar alert yang benar-benar terkirim.
- Restore: waktu restore tercatat dalam menit.
- UML/SRS: file `.md` + gambar di `docs/ta/`.
- Usability: tabel responden, skor SUS, kesimpulan.
- Load test: grafik + tabel p50/p95/p99.

---

## 4. Tiga hal yang paling sering ditanya penguji (siapkan jawabannya)

1. **"Apa bedanya dengan aplikasi yang sudah ada?"**
   → 1 APK multi-klinik, isolasi tenant fail-closed, rantai bayar penuh, rekam
   medis beraudit. Bukti: `Phase1TenantIsolation` + `docs/TENANCY_RULES.md`.
2. **"Bagaimana Anda tahu ini aman?"**
   → `SECURITY_GAPS.md` (temuan → perbaikan → bukti `file:baris`),
   `petheal:security-check`, 2FA, audit chain, backup terenkripsi.
3. **"Bagaimana Anda tahu ini dipakai dan berguna?"**
   → UAT checklist + hasil usability (SUS) + metrik nyata dari dashboard
   (bukan angka karangan).

---

## 5. Urutan eksekusi yang disarankan

```
Minggu 1 : G1 CI backend + G2 coverage + G3 larastan + G4 OpenAPI
Minggu 2 : G5 Docker + G8 E2E web + G9 monitoring + G10 keputusan bayar
Minggu 3 : G7 offline Android + G6 androidTest + G14 restore drill
Minggu 4 : G12 SRS/UML + G11 manual + G13 usability + G16 load test
Minggu 5 : buffer, rapikan laporan BAB 4–5, latihan demo 3x
```

**Aturan:** satu item selesai + ada bukti, baru pindah. Jangan buka item baru
saat ada item setengah jadi (aturan yang sudah dipakai di `UIUX_ROADMAP.md`).
