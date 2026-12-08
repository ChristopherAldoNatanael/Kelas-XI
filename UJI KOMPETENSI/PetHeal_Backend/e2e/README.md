# E2E — Playwright (panel web PetHeal)

Test end-to-end untuk alur yang **paling terlihat pengguna**: halaman publik dan
panel klinik. Tujuannya menangkap kerusakan integrasi (Blade + route + session
+ 2FA) yang tidak terlihat dari unit/feature test.

---

## 1. Prasyarat

1. Backend hidup di `http://127.0.0.1:8000`:

   ```powershell
   cd "C:\Kelas XI RPL\UJI KOMPETENSI\PetHeal_Backend"
   php artisan serve --host=127.0.0.1 --port=8000
   ```

2. Data uji (klinik `e2e-clinic`, admin + 2FA, booking hari ini):

   ```powershell
   $env:APP_ENV="local"; php artisan petheal:e2e-provision
   ```

   Perintah ini menulis `storage/app/e2e/credentials.json` (di-gitignore) dan
   hanya boleh jalan di `APP_ENV=local`/`testing`.

3. Dependency test:

   ```powershell
   cd e2e
   npm install
   ```

---

## 2. Menjalankan

```powershell
cd e2e
npx playwright test                 # semua test
npx playwright test --headed        # lihat browser
npx playwright test tests/public.spec.js
npx playwright show-report          # laporan HTML
```

Untuk menguji server lain (mis. ngrok):

```powershell
$env:E2E_BASE_URL="https://xxxx.ngrok-free.app"; npx playwright test
```

---

## 3. Isi test

| Berkas | Yang dijaga |
|---|---|
| `tests/public.spec.js` | Landing, direktori klinik dari database, antrean publik, header keamanan |
| `tests/admin.spec.js` | Redirect tanpa sesi, penolakan sandi salah, login + 2FA, data booking tampil, logout |

Login 2FA diselesaikan dengan menghitung kode TOTP (`helpers/totp.js`) dari
rahasia uji. Server menolak kode yang sudah dipakai, jadi helper menunggu
jendela 30 detik berikutnya bila perlu (`helpers/login.js`).

---

## 4. Kenapa tidak otomatis di CI

Job E2E butuh: MySQL + seed + server PHP + browser Chromium. Itu menambah
±3–5 menit per run dan rawan flaky di runner gratis. Pipeline default
(`.github/workflows/petheal-ci.yml`) menjalankan test backend + Android saja.

Bila ingin menambahkannya, tambahkan job berikut (contoh ringkas):

```yaml
  e2e:
    runs-on: ubuntu-latest
    defaults:
      run:
        working-directory: "UJI KOMPETENSI/PetHeal_Backend"
    services:
      mysql:
        image: mysql:8.0
        env: { MYSQL_ROOT_PASSWORD: root, MYSQL_DATABASE: pet_heal }
        ports: ["3306:3306"]
        options: --health-cmd="mysqladmin ping -h 127.0.0.1 -proot" --health-interval=10s --health-retries=12
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with: { php-version: "8.3", extensions: mbstring, pdo_mysql }
      - run: composer install --no-interaction
      - run: cp .env.example .env && php artisan key:generate
      - run: php artisan migrate --force && php artisan db:seed --force
      - run: APP_ENV=local php artisan petheal:e2e-provision
      - run: php artisan serve --port=8000 &
      - uses: actions/setup-node@v4
        with: { node-version: 20 }
      - run: cd e2e && npm ci && npx playwright install --with-deps chromium
      - run: cd e2e && npx playwright test
```

---

## 5. Troubleshooting

| Gejala | Sebab |
|---|---|
| `Kredensial E2E tidak ditemukan` | Belum menjalankan `petheal:e2e-provision` |
| Semua test gagal "connection refused" | Server `php artisan serve` belum hidup / port beda |
| Test 2FA timeout | Jam server/klien jauh berbeda, atau kode sudah dipakai (helper menunggu 31 detik) |
| Login admin gagal "klinik tidak aktif" | Data uji terhapus; jalankan provision ulang |
| Halaman publik kosong | Database belum di-seed (`php artisan db:seed`) |

---

## 6. Keamanan

- `storage/app/e2e/credentials.json` berisi kata sandi & rahasia TOTP **uji**.
  Berkas ini di-gitignore; jangan pernah memakai kredensial yang sama di server
  nyata.
- Command provisioning menolak `APP_ENV=production`, sehingga tidak bisa
  membuat akun uji di server produksi.
