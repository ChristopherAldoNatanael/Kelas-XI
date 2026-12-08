# SENTRY_CHANGELOG

Ringkasan perubahan integrasi Sentry & halaman Super Admin → System Monitoring.

Tanggal: 2026-12-02
Scope: `PetHeal_Backend` (Laravel 12) + `PetHeal_Android` (lihat §14).

---

## 1. Dependency

| Perubahan | Detail |
| --- | --- |
| Tambah | `sentry/sentry-laravel:^4.31` (terpasang 4.31.0; `sentry/sentry` 4.38.0) |
| Tambah | `@sentry/browser:^10` (devDependency tidak; masuk `dependencies`) |
| Tidak berubah | Chart.js, axios, jsQR, dan seluruh dependency lain |

Perintah:

```bash
composer require sentry/sentry-laravel
npm install @sentry/browser
npm run build
```

---

## 2. Konfigurasi baru

| File | Isi |
| --- | --- |
| `config/sentry.php` | Disalin dari stub SDK lalu disesuaikan: `send_default_pii=false`, `data_collection` dimatikan untuk data sensitif, `ignore_exceptions` untuk alur normal, `breadcrumbs.sql_bindings=false`, tracing default mati. Tidak memakai closure agar `config:cache` aman. |
| `config/monitoring.php` | Konfigurasi dashboard: token API, org/project, environment list, timeout, cache, periode, DSN frontend. |
| `.env.example` | Blok `SENTRY_*` lengkap dengan catatan sensitivitas. |

---

## 3. Kode backend baru

| File | Ringkasan |
| --- | --- |
| `app/Support/Monitoring/SentrySanitizer.php` | Scrubber event/breadcrumb: token, password, OTP, cookie, kredensial pembayaran, isi SOAP/diagnosis, email, telepon, query string. |
| `app/Services/Monitoring/SentryApiResult.php` | Value object hasil API (success, status, pesan, cursor, total, cache age). |
| `app/Services/Monitoring/SentryApiClient.php` | HTTP client Bearer + timeout + cache + cursor pagination + pemetaan 401/403/404/429/5xx. |
| `app/Services/Monitoring/SentryMonitoringService.php` | Query overview, trend, issue scan, issue list/detail, performance, releases, release health, health runtime, test event. |
| `app/Http/Controllers/Admin/SystemMonitoringController.php` | 5 halaman + test event; seluruhnya di balik middleware `super_admin`. |

## 4. Kode backend yang dimodifikasi

| File | Perubahan |
| --- | --- |
| `bootstrap/app.php` | `Sentry\Laravel\Integration::handles($exceptions)` di `withExceptions`. |
| `app/Providers/AppServiceProvider.php` | Mendaftarkan `SentrySanitizer` sebagai global event processor (runtime, bukan closure config). |
| `routes/web.php` | Grup `admin/system-monitoring` (7 route) dengan `middleware('super_admin')`, throttle pada test event. |

---

## 5. Frontend

| File | Perubahan |
| --- | --- |
| `resources/js/sentry.js` (baru) | Init `@sentry/browser` dinamis, scrub PII, tag route/role/surface, user hanya ID. |
| `resources/js/system-monitoring.js` (baru) | Chart tren (Chart.js), refresh via `refresh=1`, auto-submit filter, re-render saat tema berubah. |
| `resources/js/app.js` | Panggil `initSentryFrontend()`. |
| `vite.config.js` | Entry `system-monitoring.js`. |
| `resources/views/layouts/admin.blade.php` | Menu System Monitoring (super admin, di bagian Administrasi) + injeksi JSON DSN frontend (tanpa token). |
| `resources/css/app.css` | Perbaikan drawer sidebar mobile: `.app-sidebar { position: fixed }` pada `<1024px` (aturan `#sidebar` di `@layer components` kalah oleh `.app-sidebar` unlayered). |

## 6. Halaman baru

`resources/views/admin/system-monitoring/`

- `index.blade.php` — Overview: strip metrik, tren, ringkasan kesehatan, distribusi platform/severity/environment, issue terbaru.
- `issues.blade.php` — Error Monitoring: search, filter status/level/platform, sort, cursor pagination.
- `issue.blade.php` — Detail: metadata, stack trace (app/vendor), request, tag aman, breadcrumb.
- `performance.blade.php` — Transaksi + p95/avg, crash-free sessions, status sampling.
- `releases.blade.php` — Rilis + release health + peringatan `SENTRY_RELEASE`.
- `health.blade.php` — Pemeriksaan runtime (DB, cache, queue, storage, log, SDK) dan konfigurasi monitoring.
- `partials/head.blade.php`, `partials/setup.blade.php`, `partials/api-error.blade.php`.

## 7. Internasionalisasi

- `resources/lang/id/admin.php`, `resources/lang/en/admin.php`: grup `monitoring` (±95 kunci).
- `resources/lang/id/menu.php`, `resources/lang/en/menu.php`: `system_monitoring`.

---

## 8. Perilaku yang perlu diketahui

- **Tidak ada data dummy.** Bila Sentry belum dikonfigurasi, tampil checklist
  variabel. Bila API gagal, tampil status + pesan; halaman tetap 200.
- **Metrik tidak mengarang.** Jika stats per kategori tidak tersedia, grafik
  memakai endpoint `stats/received` dan diberi catatan. Jika total issue tidak
  tersedia, angka diberi tanda `+` saat batas pemindaian tercapai.
- **Auth Token tidak pernah ke browser.** Hanya DSN publik yang dikirim ke
  layout.
- **Tracing mati secara default** (`SENTRY_TRACES_SAMPLE_RATE=0`) agar kuota
  gratis tidak terpakai tanpa keputusan sadar.
- **Test event** mengirim exception nyata dan dibatasi 10/menit.

---

## 9. Hasil pengujian

| Uji | Hasil |
| --- | --- |
| `php artisan test --filter=SystemMonitoringTest` | 12 passed (44 assertions) |
| Regression: `AdminConsoleSmokeTest`, `AdminSidebarMenuTest`, `AdminFilterConsistencyTest`, `AdminBootDataTest`, `SystemMonitoringTest` | 32 passed (688 assertions) |
| `php artisan view:cache` | OK |
| `php artisan config:cache` | OK (tanpa closure di config) |
| `npm run build` | OK (chunk `system-monitoring` 2,44 kB; `@sentry/browser` dimuat dinamis ±152 kB gzip hanya bila DSN ada) |
| Sanitizer unit | Lulus: password/OTP/token/diagnosis/email/telepon disaring |
| Boot SDK dengan DSN uji | OK (tidak ada error opsi `data_collection`) |
| Visual: desktop 1440px, dark mode, mobile 390px | Diperiksa via screenshot; layout responsif, tabel memakai scroll horizontal |

Tidak dijalankan (butuh credential nyata): pengiriman event ke project Sentry
sungguhan, pembacaan issue nyata, upload source map.

---

## 10. Yang belum dikerjakan / tindakan manual

1. Isi `.env`: `SENTRY_LARAVEL_DSN`, `SENTRY_FRONTEND_DSN`, `SENTRY_AUTH_TOKEN`,
   `SENTRY_ORG`, `SENTRY_PROJECT`, `SENTRY_RELEASE`.
2. Buat Personal Token (avatar kiri bawah → User settings → Personal Tokens, atau https://sentry.io/settings/account/api/auth-tokens/) dengan scope `event:read`, `project:read`, `org:read`, lalu isi `SENTRY_AUTH_TOKEN`.
3. Aktifkan tracing bertahap (`SENTRY_TRACES_SAMPLE_RATE=0.05`) bila kuota
   mencukupi.
4. (Opsional) Upload source map dengan `@sentry/vite-plugin` (lihat dokumen
   implementasi bagian 11).
5. Integrasi Sentry Android masih berupa rencana (bagian 12 dokumen).

---

## 11. Verifikasi onboarding Sentry (nyata)

| Item | Detail |
| --- | --- |
| Project | `petheal/petheal` (php-laravel), org `petheal` |
| DSN | `SENTRY_LARAVEL_DSN` & `SENTRY_FRONTEND_DSN` diisi di `.env` lokal |
| Release | `petheal@7a8dd4f` |
| Sampling | backend & frontend `0.1` |
| Error backend | PETHEAL-1 (SDK test) |
| Error aplikasi | PETHEAL-2 (rute HTTP sementara, sudah dihapus) |
| Error browser | PETHEAL-3, PETHEAL-4 (JS di layout admin) |
| Stack trace | frame `app/` terbaca; source map JS diunggah |

### Tambahan

- `@sentry/vite-plugin` (devDependency) + `scripts/cleanup-sourcemaps.mjs`.
- `vite.config.js`: `build.sourcemap` hanya aktif bila `SENTRY_AUTH_TOKEN` ada.
- Perbaikan bug `SentrySanitizer::sanitizeException()` — konstruktor
  `ExceptionDataBag` butuh `Throwable`, bukan string; sebelumnya semua event
  ber-exception gagal terkirim. Processor sekarang dibungkus try/catch.
- `.env.example` tetap netral; `.env` lokal berisi DSN project nyata.
- Test baru: DSN frontend hanya berisi DSN publik, token tidak pernah muncul.

### Hasil test

`php artisan test --filter="SystemMonitoringTest|AdminSidebarMenuTest|AdminConsoleSmokeTest"` → **22 passed** (195 assertions).

---

## 13. Optimasi performa (2026-12-03)

| Perubahan | Detail |
| --- | --- |
| Turnstile timeout | 5 s → 2 s (`TURNSTILE_TIMEOUT`), `.env.example` ikut |
| Turnstile negative cache | Gagal/timeout di-cache 60 s (`turnstile:unavailable`); percobaan berikut langsung ke captcha mandiri |
| Index notifikasi | `idx_notifications_feed (user_id, clinic_id, read_at, id)` |
| Tracing noise | `/admin/notifications/feed`, `/admin/search` masuk `ignore_transactions` |
| Test baru | `TurnstileUnavailableCacheTest` (3 test) |

Analisis span lengkap ada di `docs/SENTRY_IMPLEMENTATION.md` §17.

---

## 14. Integrasi Android (2026-12-03)

| File (`PetHeal_Android`) | Perubahan |
| --- | --- |
| `build.gradle.kts` (root) | Plugin `io.sentry.android.gradle:6.28.0` |
| `app/build.gradle.kts` | `io.sentry:sentry-android:8.67.0`, `BuildConfig.SENTRY_DSN` dari `local.properties`, blok `sentry { }` (org/project `petheal`, mapping upload hanya bila ada token) |
| `app/src/main/AndroidManifest.xml` | `io.sentry.auto-init=false` (init manual; menghindari crash "DSN is required") |
| `PetHealApplication.kt` | `initSentry()`: release `petheal-android@<version>+<code>`, environment, tracing 10% (release) / 100% (debug), ANR, `sendDefaultPii=false` |
| `monitoring/SentryScrubber.kt` | Hapus user/request; redaksi email, telepon, JWT/bearer, kunci sensitif |
| `app/src/debug/**` | `DebugCrashReceiver` untuk uji crash (tidak ada di release) |
| `local.properties.example` | Placeholder `SENTRY_DSN` |

Verifikasi: build `assembleDebug` sukses, crash receiver menghasilkan event
`platform=java` (PETHEAL-7) dengan stack trace `DebugCrashReceiver.onReceive`.
Envelope yang tersimpan di perangkat juga berhasil dikirim ulang ke Sentry
(HTTP 200) saat jaringan emulator bermasalah.

Dashboard: platform `java`/`kotlin` kini berlabel **Android** (filter tetap
memakai nilai mentah).
