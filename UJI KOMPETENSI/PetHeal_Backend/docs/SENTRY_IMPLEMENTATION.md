# Sentry Implementation — PetHeal System Monitoring

Dokumen ini menjelaskan integrasi Sentry (error monitoring + APM) pada PetHeal
dan halaman **Super Admin → System Monitoring**. Semua data yang tampil berasal
dari Sentry Web API atau kondisi runtime server; tidak ada angka contoh.

- Backend: Laravel 12, PHP 8.3
- Frontend: Blade + Vite (Chart.js, `@sentry/browser`)
- SDK backend: `sentry/sentry-laravel` 4.31
- Halaman: `/admin/system-monitoring`

---

## 1. Arsitektur

```
┌──────────────────────────┐        HTTPS (DSN publik)        ┌───────────────┐
│  Browser (admin/dokter)  │ ───────────────────────────────▶ │               │
│  resources/js/sentry.js  │   error JS + trace (sampling)    │               │
└──────────────────────────┘                                  │    SENTRY     │
                                                              │  (SaaS/self)  │
┌──────────────────────────┐        HTTPS (DSN publik)        │               │
│  Laravel (PHP-FPM)       │ ───────────────────────────────▶ │               │
│  sentry/sentry-laravel   │   exception + transaction         │               │
└──────────────────────────┘                                  └───────┬───────┘
                                                                      │ Web API (Bearer)
┌──────────────────────────┐     server-side, Auth Token             │
│  System Monitoring UI    │ ◀───────────────────────────────────────┘
│  Blade + Chart.js        │     SentryMonitoringService
└──────────────────────────┘     (cache 60s, timeout 6s)
```

Prinsip penting:

1. **Auth Token tidak pernah ke browser.** Token hanya dibaca
   `App\Services\Monitoring\SentryApiClient` di server.
2. **DSN berbeda dari Auth Token.** DSN hanya kunci ingest (menulis event),
   tidak dapat membaca data organisasi. DSN backend & frontend boleh diketahui
   publik.
3. **Dashboard tidak memanggil Sentry langsung dari JavaScript.** Semua request
   melewati controller Laravel dengan middleware `super_admin`.
4. **Kegagalan Sentry bukan kegagalan PetHeal.** Timeout/401/429 ditampilkan
   sebagai state UI, bukan error 500.

---

## 2. File yang ditambahkan

### Konfigurasi

| File | Isi |
| --- | --- |
| `config/sentry.php` | Opsi SDK backend: DSN, environment, release, sampling, data collection, breadcrumb. Tanpa closure agar `config:cache` aman. |
| `config/monitoring.php` | Konfigurasi dashboard: token API, org/project, timeout, cache, daftar environment, periode, DSN frontend. |

### Backend

| File | Fungsi |
| --- | --- |
| `app/Support/Monitoring/SentrySanitizer.php` | Menghapus data sensitif dari event (request body, cookie, token, OTP, kredensial pembayaran, isi SOAP/rekam medis, email, nomor telepon). |
| `app/Services/Monitoring/SentryApiClient.php` | Klien Sentry Web API: timeout, cache, cursor pagination, pemetaan error (401/403/404/429/5xx). |
| `app/Services/Monitoring/SentryApiResult.php` | Value object hasil request (success/status/message/cursor/total/fetched_at). |
| `app/Services/Monitoring/SentryMonitoringService.php` | Seluruh query dashboard: overview, tren, issue, detail event, performa, rilis, release health, health runtime. |
| `app/Http/Controllers/Admin/SystemMonitoringController.php` | Controller 6 halaman + endpoint kirim event uji. |

### Frontend

| File | Fungsi |
| --- | --- |
| `resources/js/sentry.js` | Inisialisasi `@sentry/browser` secara dinamis (hanya bila DSN terisi), scrub PII, route tag. |
| `resources/js/system-monitoring.js` | Grafik tren (Chart.js), tombol sinkronisasi, auto-submit filter. |
| `resources/views/admin/system-monitoring/index.blade.php` | Overview. |
| `resources/views/admin/system-monitoring/issues.blade.php` | Error Monitoring (filter, search, sort, cursor). |
| `resources/views/admin/system-monitoring/issue.blade.php` | Detail issue + stack trace + tag. |
| `resources/views/admin/system-monitoring/performance.blade.php` | Performance + crash-free sessions. |
| `resources/views/admin/system-monitoring/releases.blade.php` | Releases + release health. |
| `resources/views/admin/system-monitoring/health.blade.php` | System Health (runtime + konfigurasi). |
| `resources/views/admin/system-monitoring/partials/head.blade.php` | Header, tab, kontrol environment/periode/sinkronisasi. |
| `resources/views/admin/system-monitoring/partials/setup.blade.php` | Empty state konfigurasi (bukan data palsu). |
| `resources/views/admin/system-monitoring/partials/api-error.blade.php` | Error state Sentry API. |

### Dokumentasi & test

| File | Isi |
| --- | --- |
| `docs/SENTRY_IMPLEMENTATION.md` | Dokumen ini. |
| `docs/SENTRY_CHANGELOG.md` | Ringkasan perubahan. |
| `tests/Feature/SystemMonitoringTest.php` | 12 test akses, render, sanitisasi, kegagalan API. |

---

## 3. File yang dimodifikasi

| File | Perubahan |
| --- | --- |
| `composer.json` / `composer.lock` | Menambah `sentry/sentry-laravel:^4.31`. |
| `package.json` / `package-lock.json` | Menambah `@sentry/browser:^10`. |
| `bootstrap/app.php` | `Integration::handles($exceptions)` agar exception tak tertangani dikirim ke Sentry. |
| `app/Providers/AppServiceProvider.php` | Mendaftarkan `SentrySanitizer` sebagai global event processor (tanpa closure di config). |
| `routes/web.php` | Grup route `admin/system-monitoring/*` dengan middleware `super_admin`. |
| `resources/views/layouts/admin.blade.php` | Menu sidebar System Monitoring (khusus Super Admin) + injeksi konfigurasi frontend (DSN publik saja). |
| `resources/js/app.js` | Memanggil `initSentryFrontend()` (dynamic import). |
| `vite.config.js` | Entry `resources/js/system-monitoring.js`. |
| `resources/lang/{id,en}/admin.php` | Label halaman (bilingual). |
| `resources/lang/{id,en}/menu.php` | Label menu sidebar. |
| `resources/css/app.css` | Perbaikan drawer sidebar mobile (`position: fixed`) yang sebelumnya kalah oleh `.app-sidebar` unlayered. |
| `.env.example` | Blok variabel Sentry. |

---

## 4. Dependencies

```bash
composer require sentry/sentry-laravel
npm install @sentry/browser
npm run build
```

| Paket | Versi terpasang | Alasan |
| --- | --- | --- |
| `sentry/sentry-laravel` | 4.31.0 | SDK resmi Laravel 11/12. |
| `sentry/sentry` | 4.38.0 | Dependency SDK (event API, sanitizer). |
| `@sentry/browser` | 10.x | Error browser + tracing. Dimuat dinamis, bukan bundle utama. |

`nyholm/psr7` dan `symfony/psr-http-message-bridge` ikut terpasang sebagai
dependency resmi `sentry-laravel`.

---

## 5. Environment variables

Isi di `.env` (jangan commit kredensial). Keterangan “publik” berarti aman
dilihat browser; “rahasia” berarti hanya server.

| Variabel | Wajib | Sensitivitas | Keterangan |
| --- | --- | --- | --- |
| `SENTRY_LARAVEL_DSN` | ya (untuk kirim error) | publik | DSN project backend. Kosong = SDK tidak mengirim apa pun. |
| `SENTRY_FRONTEND_DSN` | opsional | publik | DSN browser. Boleh sama dengan DSN backend. |
| `SENTRY_FRONTEND_ENABLED` | tidak | – | `true` (default) / `false`. |
| `SENTRY_AUTH_TOKEN` | ya (untuk dashboard) | **RAHASIA** | Token baca API (Personal Token di User settings, atau Organization Token). Scope: `event:read`, `project:read`, `org:read`. |
| `SENTRY_ORG` | ya | semi-publik | Slug organisasi, mis. `petheal`. |
| `SENTRY_PROJECT` | ya | semi-publik | Slug project, mis. `petheal-backend`. |
| `SENTRY_ENVIRONMENT` | tidak | – | Default `APP_ENV`. |
| `SENTRY_MONITORING_ENVIRONMENTS` | tidak | – | Daftar environment di dropdown, pisahkan koma. |
| `SENTRY_RELEASE` | disarankan | publik | Versi rilis, mis. `petheal@2026.12.01` atau SHA commit. |
| `SENTRY_TRACES_SAMPLE_RATE` | tidak | – | 0 = tracing mati (default). 0.05 = 5% request. |
| `SENTRY_FRONTEND_TRACES_SAMPLE_RATE` | tidak | – | Default `0.05`. |
| `SENTRY_MONITORING_ENABLED` | tidak | – | Master switch dashboard (`true`). |
| `SENTRY_API_BASE` | tidak | – | `https://sentry.io/api/0` atau domain self-hosted. |
| `SENTRY_API_TIMEOUT` / `SENTRY_API_CONNECT_TIMEOUT` | tidak | – | Default 6s / 3s. |
| `SENTRY_API_CACHE_TTL` | tidak | – | Default 60 detik. `0` = tanpa cache. |
| `SENTRY_ISSUE_PAGE_SIZE` | tidak | – | Default 25. |
| `SENTRY_ISSUE_SCAN_LIMIT` | tidak | – | Default 500 (batas hitung ringkasan). |
| `SENTRY_DEFAULT_STATS_PERIOD` | tidak | – | Default `24h`. |
| `SENTRY_SAMPLE_RATE` | tidak | – | Error sampling (default 1.0). |

Setelah mengubah `.env`:

```bash
php artisan config:clear
# produksi:
php artisan config:cache
```

> Catatan: `SENTRY_AUTH_TOKEN` **tidak boleh** muncul di view, log, APK, atau
> JavaScript. Test `SystemMonitoringTest` memastikan token tidak ada di HTML.

---

## 6. Membuat Sentry Project dan mendapatkan credential

### 6.1 Membuat project

1. Masuk ke <https://sentry.io> → **Projects → Create Project**.
2. Pilih platform **PHP → Laravel** untuk backend.
3. Nama project, mis. `petheal-backend`. Slug akan menjadi `SENTRY_PROJECT`.
4. Sentry menampilkan **DSN**, contoh:
   `https://<public-key>@o123456.ingest.sentry.io/7654321`
5. Salin ke `SENTRY_LARAVEL_DSN`.
6. (Opsional) Buat project kedua untuk browser/Android, atau pakai project yang
   sama. Untuk project yang sama, `SENTRY_FRONTEND_DSN` = DSN sebelumnya.

### 6.2 Mendapatkan Organization & Project slug

- Organization slug: **Settings → Organization → General → Slug** atau lihat URL
  `sentry.io/organizations/<slug>/`.
- Project slug: **Project Settings → General → Slug**.

### 6.3 Membuat Auth Token (hanya untuk dashboard)

Sentry mengganti nama menu ini. Yang benar saat ini:

**Personal Token (disarankan — scope bisa dipilih):**

1. Klik avatar di kiri bawah → **User settings** (atau buka langsung
   <https://sentry.io/settings/account/api/auth-tokens/>).
2. Menu **Personal Tokens** → **Create New Token**.
3. Pilih scope minimum:
   - `event:read` — daftar issue, detail event, sessions.
   - `project:read` — daftar release, statistik project.
   - `org:read` — statistik organisasi (stats v2) dan daftar project.
4. Simpan token ke `SENTRY_AUTH_TOKEN`. Token hanya ditampilkan sekali.

**Organization Token (alternatif, scope tetap):**

1. **Settings → Developer Settings → Organization Tokens**
   (<https://sentry.io/settings/petheal/developer-settings/>).
2. Token berprefix `sntrys_`, berlaku untuk semua project di organisasi.
   Scope-nya tidak bisa diubah; jika halaman Performance/Overview kosong,
   gunakan Personal Token di atas.

> Menu lama “Settings → Auth Tokens” sudah tidak ada. Jika masih melihatnya
> di dokumentasi lain, gunakan **Personal Tokens**.

> Jika halaman Performance menampilkan “tidak tersedia”, biasanya endpoint
> Explore (`/organizations/{org}/events/`) memerlukan `event:read` pada
> organisasi, bukan hanya project.

---

## 7. Verifikasi konfigurasi

```bash
php artisan config:clear

# 1. Pastikan halaman terbuka sebagai super_admin
#    /admin/system-monitoring

# 2. Kirim exception uji dari UI: tombol “Kirim event uji”
#    (throttle 10/menit, hanya super_admin)

# 3. Cek dari CLI
php artisan sentry:test
```

Yang harus terlihat setelah konfigurasi benar:

- Overview menampilkan tren error, jumlah issue, platform, severity.
- Tombol “Sinkronkan” mengubah “Terakhir disinkronkan” dan mengambil data baru
  (`?refresh=1`, melewati cache).
- Filter environment/periode mengubah query Sentry.
- System Health: `DSN backend` dan `Akses API dashboard` berstatus aktif.

Bila belum dikonfigurasi, halaman menampilkan checklist variabel yang belum
diisi. Ini empty state yang disengaja, bukan data 0 palsu.

---

## 8. Endpoint Sentry Web API yang dipakai

| Kebutuhan | Endpoint | Catatan |
| --- | --- | --- |
| Daftar issue | `GET /projects/{org}/{project}/issues/` | `query`, `statsPeriod`, `environment`, `sort`, `limit`, `cursor`. |
| Detail issue | `GET /issues/{id}/` | Judul, status, count, first/last seen. |
| Event terbaru | `GET /issues/{id}/events/latest/` | Stack trace, tag, request URL. |
| Tren error | `GET /organizations/{org}/stats_v2/` | `category=error`, `outcome=accepted`, `groupBy=project`. |
| Fallback tren | `GET /projects/{org}/{project}/stats/` | `stat=received` bila stats_v2 tidak tersedia. |
| Performance | `GET /organizations/{org}/events/` | `dataset=spans` (`is_transaction:true`), fallback `dataset=transactions`. |
| Releases | `GET /projects/{org}/{project}/releases/` | 20 rilis terbaru. |
| Release health | `GET /organizations/{org}/sessions/` | Crash-free sessions (bila session tracking aktif). |
| Pagination | Header `Link` | Cursor `next`/`prev` diteruskan ke UI. |

Perilaku klien:

- **Timeout** 6 detik, connect 3 detik (bisa diubah lewat env).
- **Cache** 60 detik per kombinasi path + query. `?refresh=1` melewati cache.
- **Rate limit** 429 → pesan ramah + `Retry-After` ditampilkan; halaman tidak
  crash.
- **Total issue** memakai header `X-Hits` bila ada; jika tidak, klien memindai
  issue terbaru sampai `SENTRY_ISSUE_SCAN_LIMIT` dan menandai `+` bila terpotong
  (tidak mengarang angka).

---

## 9. Cara membaca error

### Overview

- **Error events** — jumlah event error yang diterima Sentry pada periode aktif.
- **Rata-rata per jam** — total ÷ jumlah jam periode.
- **Unresolved / Resolved** — jumlah issue per status (dari pemindaian issue).
- **Pengguna terdampak** — penjumlahan `userCount` per issue; bisa menghitung
  orang yang sama lebih dari sekali jika muncul di beberapa issue.
- **Ringkasan kesehatan** — status diturunkan dari perubahan jumlah error,
  unresolved issue, dan issue fatal/critical. Status “Belum ada data” muncul bila
  Sentry tidak mengembalikan data (tidak pernah “sehat” palsu).
- **Per environment** — hanya muncul bila lebih dari satu environment
  dikonfigurasi.

### Error Monitoring

- Filter status (`is:unresolved`, `is:resolved`, `is:ignored`), level, platform,
  kata kunci, dan urutan.
- Klik judul issue → detail: metadata, stack trace (baris `app` disorot), request
  (tanpa query string), tag aman, breadcrumb, tautan ke Sentry.
- Pagination mengikuti cursor Sentry (bukan nomor halaman).

### Performance

- Daftar transaksi paling sibuk + p95/avg (ms).
- “Crash-free sessions” hanya tampil bila session tracking/release health
  tersedia.
- Jika `SENTRY_TRACES_SAMPLE_RATE=0`, halaman menjelaskan bahwa tracing mati.

### Releases

- Versi rilis, tanggal dibuat/dirilis, jumlah issue baru, jumlah commit.
- Peringatan bila `SENTRY_RELEASE` kosong, karena error tidak bisa dikorelasikan
  dengan deploy.

---

## 10. Security & privacy

### Yang tidak pernah dikirim/ditampilkan

- Password, password confirmation, OTP, PIN, CVV.
- Access/refresh/session token, cookie, header `Authorization`.
- Payment credential (server key, client key, signature).
- Isi SOAP, diagnosis, resep, rekam medis (`SENTRY` di PetHeal tidak memuatnya).
- Email dan nomor telepon di dalam pesan error (diganti `[email]` / `[phone]`).
- Query string URL (bisa memuat nama pemilik atau kode booking).

### Di mana penyaringan dilakukan

1. **Konfigurasi SDK** (`config/sentry.php`): `send_default_pii=false`,
   `data_collection` mematikan user info, cookie, header, body, query params,
   database query data, dan stack frame variables; `sql_bindings=false`.
2. **Global event processor** (`SentrySanitizer`): menghapus kunci sensitif dari
   `request`, `extra`, `contexts`, tag, frame variables; mengganti pola
   `Bearer …`, `password=…`, email, nomor telepon.
3. **Browser SDK** (`resources/js/sentry.js`): `beforeSend`/`beforeBreadcrumb`
   dengan daftar kunci yang sama; user hanya `{ id, segment }`.
4. **Render UI**: detail event hanya menampilkan tag dari whitelist
   (`environment`, `release`, `runtime`, `server_name`, `transaction`, dst.).
   URL request dipotong pada `?`.

### Akses

- Semua route `/admin/system-monitoring/*` memakai middleware `super_admin`
  (`EnsureSuperAdmin`), termasuk endpoint test event.
- Menu sidebar hanya dirender untuk `isSuperAdmin()`.
- Test `SystemMonitoringTest` memastikan `clinic_admin` mendapat 403 dan token
  tidak muncul di HTML.

### Pemeriksaan cepat

```bash
php artisan test --filter=SystemMonitoringTest
grep -R "SENTRY_AUTH_TOKEN" resources/ public/ app/Http/Controllers/  # harus kosong
```

---

## 11. Integrasi browser (detail)

- SDK dimuat **dinamis** oleh `resources/js/app.js` → `initSentryFrontend()`.
  Bila `#sentry-frontend-config` tidak ada (DSN kosong), SDK tidak pernah
  diunduh, sehingga tidak menambah beban halaman.
- Konfigurasi dikirim lewat `<script type="application/json"
  id="sentry-frontend-config">` di layout admin. Hanya berisi:
  `dsn`, `environment`, `release`, `traces_sample_rate`, `surface`, `role`,
  `user_id`. **Tidak ada token.**
- `sendDefaultPii: false`; integrasi `HttpClient` dibuang agar body request
  tidak pernah terkirim.
- Yang dicatat: exception JavaScript, unhandled promise rejection (default),
  error resource, dan trace performa sesuai sampling.
- Tag `route` diambil dari `window.location.pathname` saat init. Untuk SPA
  (tidak dipakai di konsol ini) tambahkan `Sentry.setTag('route', …)` pada
  router.

### Source map

Secara default **source map tidak dipublikasikan** (`vite build` tidak memakai
`build.sourcemap`), sehingga source code tidak dapat diunduh publik. Akibatnya
stack trace browser menunjuk ke nama file hasil bundling.

Bila ingin stack trace asli tanpa membocorkan source code:

```bash
npm install --save-dev @sentry/vite-plugin
```

`vite.config.js`:

```js
import { sentryVitePlugin } from '@sentry/vite-plugin';

export default defineConfig({
  build: { sourcemap: 'hidden' }, // dibuat, tapi tidak direferensikan publik
  plugins: [
    laravel({ /* ... */ }),
    tailwindcss(),
    sentryVitePlugin({
      org: process.env.SENTRY_ORG,
      project: process.env.SENTRY_PROJECT,
      authToken: process.env.SENTRY_AUTH_TOKEN, // hanya saat build
    }),
  ],
});
```

Dengan `sourcemap: 'hidden'`, berkas `.map` tetap ada di `public/build` tetapi
tidak dirujuk oleh bundle. **Hapus folder `.map` dari server sebelum deploy**
atau set `sourcemap: false` bila tidak ingin risiko sama sekali.

---

## 12. Integrasi Android (sudah aktif)

Stack: Kotlin 1.9.22, Jetpack Compose, Hilt, Gradle 8.9 / AGP 8.7.
Aplikasi memakai **project Sentry yang sama** (`petheal/petheal`), jadi error
Android langsung muncul di dashboard System Monitoring tanpa perubahan kode
dashboard.

### Perubahan di `PetHeal_Android`

1. `build.gradle.kts` (root): plugin `io.sentry.android.gradle:6.28.0`.
2. `app/build.gradle.kts`:
   - `implementation("io.sentry:sentry-android:8.67.0")`
   - `buildConfigField SENTRY_DSN` dibaca dari `local.properties`
     (DSN publik; file itu sudah di `.gitignore`).
   - Blok `sentry { }`: `autoInstallation` dimatikan (dependensi ditulis
     eksplisit), `org=petheal`, `project=petheal`, dan ProGuard mapping hanya
     diunggah bila `SENTRY_AUTH_TOKEN` tersedia (env build/CI atau
     `local.properties`).
3. `AndroidManifest.xml`: `io.sentry.auto-init=false`. Inisialisasi dilakukan
   manual di `PetHealApplication` agar DSN kosong tidak membuat aplikasi crash
   (`Sentry.init` melempar "DSN is required" bila DSN null).
4. `PetHealApplication.initSentry()`:
   - `environment` = `development` (debug) / `production` (release)
   - `release` = `petheal-android@<versionName>+<versionCode>`
   - tracing 100% di debug, 10% di release
   - ANR + auto session tracking aktif, `sendDefaultPii=false`
5. `monitoring/SentryScrubber.kt`: `beforeSend`/`beforeBreadcrumb` menghapus
   user, request (data/cookie/query/header), serta meredaksi email, telepon,
   JWT/bearer token, dan kunci sensitif (password, OTP, NIK, kartu, diagnosis,
   rekam medis, SOAP).
6. Source set **debug** berisi `DebugCrashReceiver` untuk verifikasi:
   ```bash
   adb shell am broadcast -n com.christopheraldoo.petheal/.debug.DebugCrashReceiver        -a com.christopheraldoo.petheal.DEBUG_CRASH
   ```
   Receiver ini tidak ikut di build release.

### Cara memakai

- Isi `SENTRY_DSN` di `PetHeal_Android/local.properties` (contoh di
  `local.properties.example`).
- Build release dengan token agar stack trace tidak ter-obfuscate:
  ```bash
  SENTRY_AUTH_TOKEN=... ./gradlew :app:assembleRelease
  ```
- Di dashboard: filter Platform = `java`/`kotlin`; label otomatis tampil
  sebagai **Android**.

### Batasan yang diketahui

- ProGuard mapping hanya terunggah bila token diberikan saat build; tanpa itu
  stack trace release tetap masuk tetapi berisi nama kelas ter-obfuscate.
- Verifikasi emulator di mesin pengembang sempat tidak bisa mengirim ke
  Sentry karena emulator tidak mendapat default route (masalah jaringan
  emulator, bukan aplikasi); SDK tetap menyimpan envelope di cache perangkat.

## 13. Troubleshooting

| Gejala | Penyebab | Solusi |
| --- | --- | --- |
| Halaman menampilkan checklist konfigurasi | `SENTRY_AUTH_TOKEN`/`SENTRY_ORG`/`SENTRY_PROJECT` kosong | Isi `.env`, `php artisan config:clear` |
| “Token Sentry ditolak (401)” | Token salah/kedaluwarsa | Buat token baru, salin ulang |
| “Scope tidak cukup (403)” | Token hanya `project:read` | Tambah `event:read` + `org:read` |
| “Organisasi/project tidak ditemukan (404)” | Slug salah atau token milik org lain | Cek `SENTRY_ORG`, `SENTRY_PROJECT` |
| “Rate limit tercapai (429)” | Terlalu banyak request | Tunggu `Retry-After`; naikkan `SENTRY_API_CACHE_TTL` |
| “Sentry API tidak dapat dihubungi” | DNS/firewall/URL salah | Cek `SENTRY_API_BASE`, koneksi server |
| Grafik kosong | Belum ada event pada periode/env | Kirim event uji / ubah periode |
| Performance kosong | `SENTRY_TRACES_SAMPLE_RATE=0` atau belum ada transaksi | Set 0.05, kirim trafik |
| Release health kosong | Session tracking tidak aktif | Kirim `SENTRY_RELEASE`, aktifkan release health di Sentry |
| Token muncul di halaman | Bug keamanan | Hentikan deploy, cek view, ganti token |
| `config:cache` gagal | Closure di config | Jangan menaruh closure di `config/*.php` (sanitizer didaftarkan di provider) |

Perintah diagnosis:

```bash
php artisan sentry:test                 # kirim exception uji
php artisan about --only=environment    # cek env & debug mode
php artisan tinker --execute="dump(config('monitoring.sentry.auth_token') ? 'token terisi' : 'token kosong');"
```

---

## 14. Batasan free tier Sentry yang relevan

Angka dapat berubah; selalu cek halaman **Settings → Subscription** di akun.

- Kuota event error bulanan terbatas (developer plan ±5.000 event/bulan).
- **1 user** pada plan gratis; dashboard PetHeal tetap bisa dipakai karena
  mengakses lewat API token, tetapi akun Sentry hanya untuk satu orang.
- Retensi data singkat (mis. 30 hari), sehingga tren 30 hari bisa terpotong.
- Performance/transactions dan session health memakai kuota terpisah dan
  sering tidak tersedia di plan gratis.
- Rate limit API berlaku; cache 60 detik di PetHeal membantu.

Rekomendasi:

- `SENTRY_TRACES_SAMPLE_RATE=0` sampai kuota dipahami; naikkan bertahap (0.02–0.1).
- `SENTRY_SAMPLE_RATE` biarkan 1.0 untuk error (jangan sampling error).
- Filter exception yang tidak berguna lewat `ignore_exceptions`.
- Pantau halaman Overview setiap hari; lonjakan > 100% menandakan regresi.

---

## 15. Testing

### Otomatis

```bash
php artisan test --filter=SystemMonitoringTest
```

12 test:

1. Super admin melihat empty state konfigurasi (tanpa data palsu).
2. `clinic_admin` mendapat 403 pada overview/errors/health.
3. `clinic_admin` tidak bisa memicu test event.
4. Menu tidak muncul untuk admin klinik.
5. Menu muncul untuk super admin.
6. Overview merender payload API nyata (fake HTTP) + grafik.
7. Filter + cursor pagination pada Error Monitoring.
8. Detail issue tidak merender tag sensitif dan memotong query string.
9. Kegagalan API 401 → halaman 200 dengan error state.
10. Performance & Releases tetap 200 saat tracing mati.
11. System Health menampilkan pemeriksaan runtime.
12. `SentrySanitizer` menghapus kredensial & isi medis.

### Manual (butuh kredensial nyata)

1. Isi `.env` dengan DSN + token.
2. Buka `/admin/system-monitoring`, tekan **Kirim event uji**.
3. Buka **Error Monitoring** → cari issue `RuntimeException PetHeal System
   Monitoring test event`.
4. Klik issue → pastikan stack trace & tag tampil, tidak ada email/telepon.
5. Ubah environment/periode → angka berubah.
6. Tekan **Sinkronkan** → indikator waktu berubah.
7. Buka `/admin/system-monitoring/performance` dan `/releases`.
8. Login sebagai `clinic_admin` → akses langsung URL harus 403.
9. Cek `storage/logs/laravel.log` tidak berisi token.

---

## 16. Status onboarding terverifikasi (Sentry)

Verifikasi dilakukan langsung ke project Sentry milik pengguna, bukan hanya
test lokal.

| Item | Nilai |
| --- | --- |
| Organisasi | `petheal` |
| Project | `petheal` (platform `php-laravel`) |
| Release | `petheal@7a8dd4f` |
| Environment | `production` (`APP_ENV`) |
| Sampling tracing | `0.1` backend & frontend (naikkan/turunkan sesuai kuota) |
| Error backend | `PETHEAL-1` — exception uji SDK (artisan) |
| Error aplikasi | `PETHEAL-2` — `RuntimeException` lewat rute HTTP aplikasi berjalan |
| Error browser | `PETHEAL-3`, `PETHEAL-4` — `Error` dari JavaScript di layout admin |
| Stack trace | Frame `app/*` terbaca (file + baris); source map diunggah untuk JS |

Bukti konfirmasi:

- `php artisan sentry:test` → “Test event sent with ID: …”.
- Halaman admin memuat `#sentry-frontend-config` dengan DSN publik, tanpa
  `SENTRY_AUTH_TOKEN`.
- `sentry issue list petheal/petheal` menampilkan issue di atas.
- `sentry issue view PETHEAL-2` menampilkan stack trace dengan frame `app/` dan
  `inApp: true`, tanpa email/telepon/cookie/body request.

### Source map produksi

`vite.config.js` memakai `@sentry/vite-plugin` dan hanya membuat source map saat
`SENTRY_AUTH_TOKEN` tersedia (build CI/produksi). Setelah unggah, semua berkas
`.map` dihapus dari `public/build` oleh `scripts/cleanup-sourcemaps.mjs`:

```bash
SENTRY_AUTH_TOKEN=*** SENTRY_ORG=petheal SENTRY_PROJECT=petheal \
SENTRY_RELEASE=petheal@<sha> npm run build
```

Tanpa token, `sourcemap` bernilai `false` sehingga tidak ada `.map` yang
dibuat — source code tidak pernah dapat diunduh publik.

### Temuan yang diperbaiki saat verifikasi

- `SentrySanitizer::sanitizeException()` salah memakai konstruktor
  `ExceptionDataBag` (butuh `Throwable`, bukan string) sehingga **semua event
  ber-exception gagal dikirim**. Sekarang objek yang ada dimutasi
  (`setValue`, `setVars`) dan processor dibungkus try/catch: kegagalan
  sanitasi tidak boleh menjatuhkan event.
- Drawer sidebar mobile: `.app-sidebar` (unlayered) mengalahkan `#sidebar` di
  `@layer components`, sehingga sidebar selalu tampil di ponsel. Ditambahkan
  media query unlayered di `resources/css/app.css`.

---

## 17. Analisis performa & optimasi (dari data Sentry)

Data APM 24 jam (project `petheal`) menunjukkan:

| Transaksi | Request | Avg | p95 | Temuan dari trace |
| --- | --- | --- | --- | --- |
| `/admin/login` | 23 | 1.287 ms | 9.815 ms | `app.bootstrap` 18,7 s dan `middleware` 5,3 s pada satu request dingin; controller hanya 1,6 s. Query DB < 100 ms. |
| `/admin` | 14 | 291 ms | 1.920 ms | Controller + semua query ± 50 ms; 2,1 s habis di `http.route.response` (render Blade setelah `view:clear`). |
| `/admin/notifications/feed` | 12 | 85 ms | 190 ms | Polling 30 detik; query terindeks tetapi belum mencakup `clinic_id`. |
| `/admin/payments` | 10 | 48 ms | 48 ms | Sehat. |

Kesimpulan: angka besar berasal dari **cold start** (OPcache/Blade compile)
dan **Turnstile timeout** saat Cloudflare tidak dapat dihubungi — bukan query
database atau logika bisnis.

### Optimasi yang diterapkan

1. **Turnstile negative cache** (`app/Services/TurnstileService.php`)
   - Timeout 5 s → **2 s** (`TURNSTILE_TIMEOUT`).
   - Saat timeout/5xx, status “tidak tersedia” di-cache **60 detik**; percobaan
     berikutnya langsung memakai captcha mandiri tanpa menunggu Cloudflare.
   - Cache dihapus begitu verifikasi berhasil.
2. **Indeks feed notifikasi**
   `idx_notifications_feed (user_id, clinic_id, read_at, id)` — dua query
   polling (count + 8 baris) memakai satu index.
3. **Tracing noise dikurangi** (`config/sentry.php`): `/admin/notifications/feed`
   dan `/admin/search` tidak lagi dibuatkan transaksi (error tetap dilaporkan),
   sehingga kuota span tidak habis oleh polling.
4. **Cache produksi**: `optimize.bat` sudah menjalankan `config:cache`,
   `route:cache`, `view:cache`, `event:cache`. Wajib dijalankan setiap deploy.

### Checklist produksi (OPcache)

Di `php.ini` server produksi:

```ini
opcache.enable=1
opcache.enable_cli=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0   ; restart PHP-FPM setiap deploy
opcache.jit=off
```

Lalu setiap deploy:

```bash
php artisan optimize   # config + route + view + event
php-fpm -t && systemctl reload php8.3-fpm
```

Perkiraan setelah warm cache: login GET 50–100 ms, dashboard 50–150 ms
(tergantung jumlah data), feed 10–30 ms.

### Catatan pembacaan APM

- Nilai p95 pada sampel kecil (10–20 request) sangat sensitif; satu request
  dingin dapat mendominasi. Bandingkan setelah trafik normal.
- `app.bootstrap` tinggi = masalah opcache/deploy, bukan kode controller.
- `http.route.response` tinggi = render Blade; pastikan `view:cache`.
- Route polling sebaiknya tidak di-trace; fokus pada halaman yang dilihat
  pengguna.
