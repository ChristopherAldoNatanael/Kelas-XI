# PetHeal — Panduan Performa (Backend & Web)

Dokumen ini merangkum penyebab aplikasi terasa lambat, perbaikan yang sudah
diterapkan, dan langkah deployment agar tetap cepat.

## 1. Hasil pengukuran (lokal, database demo)

| Halaman | Sebelum | Sesudah (warm) |
|---|---:|---:|
| `/` landing | 467 ms | 23 ms |
| `/klinik` | 623 ms | 26 ms |
| `/admin/login` | 500 ms+ | 24 ms |
| `/admin` dashboard | 2.149 ms | 44 ms |
| `/admin/bookings` | 977 ms | 77 ms |
| `/admin/medical-records` | 1.288 ms | 82 ms |
| `/admin/payments` | 1.167 ms | 61 ms |
| `/api/public/clinics` | 541 ms | 99 ms |

Jumlah query per halaman admin: **8** (sudah termasuk query sesi/middleware).
Landing: 9 query saat cache statistik dingin, jauh lebih sedikit saat hangat.

## 2. Penyebab utama

1. **OPcache tidak aktif** — PHP mengompilasi ulang ratusan file setiap request.
2. **Config/route/view cache kosong** — Laravel membaca `.env`, mengeksekusi
   `routes/web.php`, dan mengecek timestamp Blade setiap request.
3. **Route closure** (`/`, `/maintenance`, `/down.json`) membuat
   `php artisan route:cache` gagal, sehingga route cache tidak pernah bisa dipakai.
4. **`php artisan serve` single-thread** — satu request lambat menahan semua
   request lain (aset, polling notifikasi, API).
5. **Respons HTML tidak dikompresi** saat tidak ada Apache/Nginx di depan
   (halaman admin 150–170 KB terkirim apa adanya).
6. **Aset pihak ketiga** — Google Fonts + Material Symbols dimuat dari jaringan
   luar; pada koneksi lambat ini terasa lebih berat daripada backend.

## 3. Perbaikan yang sudah diterapkan

| Perbaikan | Lokasi |
|---|---|
| OPcache aktif (CLI + web), 256 MB, 20.000 file | `php.ini` (backup: `php.ini.petheal.bak`) |
| Rute closure dipindahkan ke `LandingController` | `app/Http/Controllers/LandingController.php`, `routes/web.php` |
| `env()` di controller dihapus (aman untuk `config:cache`) | `Api/HealthController.php` |
| Kompresi gzip untuk HTML/CSS/JS/SVG/JSON, bukan hanya API | `app/Http/Middleware/CompressResponse.php` |
| Skrip optimasi diperbaiki (tidak lagi menghapus cache setelah membuatnya) | `optimize.bat` |
| Panduan nginx untuk cache aset | `docs/performance/ASSET_CACHE_NGINX.md` |

## 4. Cara menjalankan setelah mengubah kode

```bash
# Sekali setiap .env / route / view berubah
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
composer dump-autoload --optimize
```

Atau di Windows: `optimize.bat`.

> Jangan menjalankan `optimize.bat` di tengah development aktif tanpa perlu:
> setelah config/route di-cache, perubahan `.env`/route tidak terbaca sampai
> cache dibersihkan.

## 5. Deployment yang disarankan (jauh lebih cepat dari `artisan serve`)

1. Arahkan Apache/Nginx ke folder `public/` proyek (bukan root Laravel).
2. Aktifkan OPcache dengan `opcache.validate_timestamps=0` di produksi.
3. Aktifkan gzip/brotli + cache aset (lihat `ASSET_CACHE_NGINX.md`).
4. Jalankan queue worker permanen:
   ```bash
   php artisan queue:work --tries=3 --timeout=90
   ```
5. Set `APP_ENV=production`, `APP_DEBUG=false`, lalu jalankan cache di atas.
6. Untuk trafik tinggi, pertimbangkan Laravel Octane (RoadRunner/Swoole) —
   opsional, bukan syarat.

## 6. Catatan aset frontend

- `public/build/assets/app-*.css` ±155 KB (Vite sudah minify; gzip ±20 KB).
- `dashboard-*.js` ±206 KB hanya dimuat di halaman dashboard (Chart.js).
- `jsQR` dimuat dinamis hanya di halaman pickup pass.
- Font eksternal (Inter, Fraunces, Material Symbols) memakai `display=swap`.
  Bila ingin benar-benar offline/cepat, self-host font yang dipakai saja.
- Semua aset statis memakai `Cache-Control: public, max-age=31536000, immutable`
  dari `CacheStaticAssets` + aturan Apache/Nginx.

## 7. Batasan pengukuran

Angka di atas diukur di mesin lokal dengan `php artisan serve`, data demo, dan
tanpa beban bersamaan. Ini bukan benchmark kapasitas produksi; untuk klaim
kapasitas perlu load test (mis. k6/Artillery) pada 50–100 pengguna bersamaan.

## 8. Menjalankan lewat Apache Laragon (disarankan saat demo)

`php artisan serve` adalah server pengembangan **satu proses**: satu request
yang lambat (mis. dashboard) menahan request lain, termasuk aset dan polling.
Apache yang sudah berjalan di Laragon (port 80) jauh lebih responsif.

Langkah (sekali saja):

1. Buat junction dari folder `public` proyek ke `C:\laragon\www`:
   ```bat
   mklink /J "C:\laragon\www\petheal" "C:\Kelas XI RPL\UJI KOMPETENSI\PetHeal_Backend\public"
   ```
2. Laragon otomatis membuat virtual host `http://petheal.test`.
   Bila belum muncul, klik **Reload** di Laragon → **Apache**.
3. Buka `http://petheal.test` (bukan `:8000`). Semua route, `/admin`, dan `/api`
   tetap sama karena `.htaccess` meneruskan ke `index.php`.
4. Set `APP_URL=http://petheal.test` di `.env`, lalu jalankan `optimize.bat`.

Untuk kembali ke `artisan serve`, cukup hapus junction tersebut:
```bat
rmdir "C:\laragon\www\petheal"
```

Catatan: symlink/junction adalah konfigurasi di luar repositori dan tidak
mengubah source code aplikasi.

## 9. Cakupan optimasi (semua route & URL)

| Lapisan | Cakupan | Bukti |
|---|---|---|
| OPcache | Semua request PHP (web + API + artisan) | `php -m` → Zend OPcache; `opcache.enable_cli=On` |
| Config/route/view/event cache | Seluruh 426 route web + 131 route API | `route:cache` sukses; `route:list` tetap normal |
| Kompresi gzip | Semua respons PHP GET/HEAD: HTML, JSON, CSS, JS, SVG | middleware global `CompressResponse` |
| Cache publik | `/`, `/klinik*`, `/privasi`, `/api/public/*`, `/api/services*`, `/api/payment-methods`, `/api/health`, `/up` | header `Cache-Control` + `stale-while-revalidate` |
| Cache privat | `/admin/*`, `/doctor/*`, `/api/*` lainnya, `/akun/*`, `/medical-records/*`, `/refund-proofs/*` | header `no-store, private` |
| Aset statis | `public/build/*`, `/storage/*` | Vite hash + `CacheStaticAssets` + `.htaccess`/nginx |
| Smoke test | 120 route GET tanpa parameter | 15×200, 80×302, 22×401, 2×422, 1×503 (`/down.json` by design), **0×500** |

Catatan: hit pertama setelah `php artisan serve`/Apache restart masih lebih
lambat (OPcache kompilasi). Itu normal; hit berikutnya memakai cache.
