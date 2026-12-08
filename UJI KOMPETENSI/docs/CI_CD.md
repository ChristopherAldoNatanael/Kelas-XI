# CI/CD & MUTU KODE — PetHeal

> Sumber kebenaran untuk pertanyaan: "apa yang diperiksa otomatis, di mana,
> dan bagaimana menjalankannya di laptop?" Dokumen ini dibuat setelah pipeline
> `PetHeal CI` ditambahkan (2026-12-08).

---

## 1. Di mana workflow-nya

| Berkas | Isi |
|---|---|
| `<root repo>/.github/workflows/petheal-ci.yml` | Job **backend** (Laravel) + job **Android** |

**Kenapa di root repo, bukan di `PetHeal_Backend/.github/`?**
GitHub Actions **hanya** membaca `.github/workflows/` pada **root repository**.
Repository sekolah ini (`Kelas-XI`) berisi banyak folder project, jadi workflow
di dalam subfolder tidak akan pernah jalan. Setiap job menunjuk foldernya
sendiri lewat `defaults.run.working-directory`.

Bila nanti PetHeal dipecah menjadi repository sendiri:

1. Salin `petheal-ci.yml` ke `PetHeal_Backend/.github/workflows/`.
2. Ubah `working-directory` menjadi `.` (dan buang job `android` bila terpisah).
3. Hapus job yang tidak relevan dari repositori lama.

> Catatan: `PetHeal_Android/.github/workflows/android-ci.yml` adalah salinan
> lama yang **tidak aktif** di monorepo ini. Versi yang berjalan adalah job
> `android` di `petheal-ci.yml` (isinya sama).

---

## 2. Apa yang dijaga pipeline

### Job `backend`

| Langkah | Alat | Gagal bila |
|---|---|---|
| Validasi dependency | `composer validate --strict` | `composer.json`/`composer.lock` tidak konsisten |
| Instalasi bersih | `composer install` | ada paket yang hilang |
| Migrasi | `php artisan migrate` | migrasi rusak / tidak bisa diulang |
| Gaya kode | `vendor/bin/pint --test` | ada berkas yang tidak mengikuti Laravel Pint |
| Analisis statis | `vendor/bin/phpstan analyse` (Larastan level 5) | ada error baru di luar baseline |
| Test | `php artisan test` (776 test) | satu test gagal |
| Coverage | PHPUnit + PCOV | laporan tidak terbentuk (angka tidak dipaksa minimum) |
| Kontrak API | `php artisan scramble:export` + `git diff` | `public/openapi.json` tidak sinkron dengan kode |

### Job `android`

| Langkah | Gagal bila |
|---|---|
| `./gradlew assembleDebug` | kompilasi error |
| `./gradlew testDebugUnitTest` | unit test JVM gagal |

Test **instrumentasi** (`connectedDebugAndroidTest`) tidak dijalankan di CI:
emulator menambah ±15 menit per run. Jalankan manual di perangkat/emulator
(lihat bagian 5).

---

## 3. Menjalankan pemeriksaan yang sama di laptop

```powershell
cd "C:\Kelas XI RPL\UJI KOMPETENSI\PetHeal_Backend"

# 1. Gaya kode
vendor\bin\pint --test          # periksa saja
vendor\bin\pint                 # perbaiki otomatis

# 2. Analisis statis
vendor\bin\phpstan analyse --memory-limit=2G --no-progress

# 3. Test (memakai .env.testing + DB pet_heal_test)
vendor\bin\phpunit

# 4. Coverage (butuh Xdebug atau PCOV)
vendor\bin\phpunit --coverage-text
#    laporan HTML: build\coverage\html\index.html

# 5. Regenerasi kontrak API
php artisan scramble:export --path=public/openapi.json

# 6. Audit keamanan instalasi
php artisan petheal:security-check
```

---

## 4. Baseline Larastan & Pint (penting, jangan bingung)

- `phpstan-baseline.neon` menyimpan **1.235 temuan lama** pada level 5.
  Artinya: kode lama belum sepenuhnya bertipe, tetapi **tidak boleh bertambah**.
  Setiap error baru akan menggagalkan CI.
  - Perbaiki perlahan: hapus entri baseline setelah berkas terkait dibersihkan,
    lalu jalankan ulang `vendor/bin/phpstan` tanpa baseline untuk memastikan.
  - Jangan menambah entri baseline baru untuk kode baru.
- `pint --test` dijalankan penuh. Seluruh kode sudah diformat sekali
  (commit "style: apply Laravel Pint"), jadi hasilnya harus selalu hijau.
- `.env.testing` **ikut di-commit** karena tidak berisi kredensial:
  `HUMAN_VERIFICATION_ENABLED=false`, `MAIL_MAILER=array`, DB `pet_heal_test`.
  Ini yang membuat 776 test deterministik tanpa jaringan Cloudflare.

---

## 5. Android: test unit & instrumentasi

```powershell
cd "C:\Kelas XI RPL\UJI KOMPETENSI\PetHeal_Android"

# unit test JVM
.\gradlew testDebugUnitTest

# test instrumentasi (butuh emulator/perangkat aktif)
.\gradlew connectedDebugAndroidTest
```

Laporan HTML: `app\build\reports\androidTests\connected\index.html`.

---

## 6. Dokumentasi API (OpenAPI)

| Alamat | Isi |
|---|---|
| `/docs/api` | UI interaktif (Stoplight Elements) |
| `/docs/api.json` | Spesifikasi OpenAPI 3.1 yang dihasilkan saat request |
| `public/openapi.json` | Salinan statis yang di-commit dan dijaga CI |

Akses:
- `APP_ENV=local` → selalu boleh.
- Server produksi → hanya **super admin** yang login.
- Demo/sidang → set `API_DOCS_PUBLIC=true` di `.env` (lalu `config:clear`),
  kembalikan ke `false` setelah selesai.

`servers` di spesifikasi sengaja eksplisit (`API_DOCS_SERVER_URL`, default
`http://127.0.0.1:8000/api`) supaya hasil ekspor sama di laptop dan CI.

---

## 7. Menambah endpoint baru (checklist)

1. Tulis route + controller + validasi seperti biasa.
2. `php artisan scramble:export --path=public/openapi.json` → commit hasilnya.
3. `vendor\bin\pint` pada berkas yang diubah.
4. `vendor\bin\phpstan analyse` → harus hijau (tanpa menambah baseline).
5. `vendor\bin\phpunit` → hijau.
6. Bila endpoint dipakai Android, tambah test kontrak di
   `tests/Feature/Phase2ApiContractTest.php` / `OpenApiContractTest.php`.

---

## 8. Troubleshooting

| Gejala | Sebab & solusi |
|---|---|
| `No code coverage driver available` | Xdebug/PCOV belum aktif. Di CI sudah dipasang; di laptop boleh dilewati (hanya peringatan). |
| Test gagal "verifikasi keamanan" | `.env.testing` tidak terpakai. Pastikan `APP_ENV=testing` (phpunit.xml) dan berkas ada. |
| `Route [docs/api] not defined` | Route cache lama. Jalankan `php artisan route:clear`. |
| `git diff` OpenAPI selalu beda di CI | `API_DOCS_SERVER_URL` berbeda antar mesin. Jangan mengubah `servers` per mesin; pakai default. |
| MySQL service CI belum siap | Job menunggu healthcheck 12×10 detik; naikkan bila runner lambat. |
