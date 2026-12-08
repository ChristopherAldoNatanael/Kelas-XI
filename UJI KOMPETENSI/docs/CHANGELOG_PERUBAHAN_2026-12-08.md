# CHANGELOG PERUBAHAN — 2026-12-08

> Untuk menjawab "kenapa ada ratusan berkas berubah?".
> Ringkasnya: **±95% perubahan adalah format otomatis** (Laravel Pint, satu kali),
> sisanya perbaikan logika, test, konfigurasi, dan dokumen baru.
>
> Tidak ada berkas proyek yang dihapus. Tidak ada `git commit`/`push`.

---

## 1. Ringkasan angka

| Kategori | Jumlah berkas | Isi |
|---|---|---|
| Format otomatis (Pint) | ±410 | Spasi, urutan import, kutip, koma, line ending — **tanpa ubah logika** |
| Perbaikan logika (backend) | 5 | Lihat bagian 2 |
| Perubahan test | 95 | Password fixture, helper 2FA, test lama yang usang |
| Konfigurasi & dependency | 8 | `phpunit.xml`, `.env.testing`, `composer.*`, `phpstan.*`, `config/*` |
| Android (logika/UI) | 9 + 4 baru | Cache offline + banner |
| Dokumen baru | 12 | `docs/INDEX.md`, `docs/CI_CD.md`, `docs/ta/*`, dll. |
| Pipeline CI | 1 baru | `.github/workflows/petheal-ci.yml` |

Verifikasi: `pint --test` lulus (621 berkas), `phpstan` level 5 lulus,
**780 test backend lulus**, **124 test Android lulus**, **8 test E2E lulus**.

---

## 2. Perbaikan logika (yang benar-benar mengubah perilaku)

| Berkas | Perubahan | Dampak |
|---|---|---|
| `app/Models/User.php` | `fill()` sekarang menghormati `forceFill()` (cek `isUnguarded()`) | **Bug kritis:** sebelumnya `forceFill()` diam-diam membuang `two_factor_secret`, `disabled_at`, `clinic_id`, `password_policy_version`. Artinya 2FA tidak benar-benar tersimpan dan menonaktifkan staf tidak berefek. Kini tersimpan, dan `update()` tetap diblokir (perlindungan C1 tetap ada) |
| `app/Services/HumanVerificationGate.php` | Menghormati `security.human_verification_enabled` | Test otomatis tidak lagi memanggil Cloudflare (deterministik, tanpa jaringan) |
| `config/security.php` | Flag `human_verification_enabled` | Pengendali di atas |
| `app/Console/Commands/SecurityCheck.php` | FATAL bila verifikasi manusia dimatikan di luar `testing`/`local` | Mencegah konfigurasi uji terbawa ke produksi |
| `app/Http/Controllers/Admin/StaffController.php` | Set `password_policy_version` saat menyetujui permintaan gabung | Staf baru tidak dipaksa ganti sandi yang baru saja ia buat |
| `app/Providers/AppServiceProvider.php` | Gate `viewApiDocs` (super admin / `API_DOCS_PUBLIC`) | `/docs/api` aman dibuka untuk demo, tertutup di produksi |

---

## 3. Konfigurasi & dependency

| Berkas | Perubahan |
|---|---|
| `phpunit.xml` | Blok `<source>` (cakupan hanya `app/`), komentar; laporan cakupan dibuat lewat flag CI |
| `.env.testing` (baru) | Lingkungan uji deterministik: DB `pet_heal_test`, array cache/mail/session, captcha mati |
| `.env.example` | `API_VERSION`, `API_DOCS_PUBLIC`, `API_DOCS_TITLE` |
| `composer.json` | `barryvdh/laravel-dompdf` `*` → `^3.1` (kompatibel `composer validate --strict`) |
| `composer.lock` | `composer update` → Laravel 12.76, Symfony/Guzzle patch. **`composer audit`: 0 celah** (sebelumnya 82 advisory) |
| `phpstan.neon` + `phpstan-baseline.neon` (baru) | Larastan level 5; 1.235 temuan lama dibekukan, kode baru wajib bersih |
| `config/scramble.php` (baru) | OpenAPI 3.1, Bearer otomatis, server eksplisit agar hasil ekspor stabil |
| `public/openapi.json` (baru) | 134 operasi / 116 path; dijaga `OpenApiContractTest` |
| `.gitignore` | Abaikan `e2e/node_modules`, hasil E2E, kredensial uji, `build/` |
| `AGENTS.md` (backend) | Perintah gerbang mutu + koreksi info akun demo + pintu masuk `docs/INDEX.md` |

---

## 4. Test yang berubah (95 berkas)

Alasan, bukan sembarang edit:

1. **Password fixture** (`password123`, `rahasia123`, `sandi-baru-123`, …) tidak
   memenuhi kebijakan kata sandi yang sudah ada (huruf besar + bukan kata umum).
   Diganti nilai kuat yang konsisten antara `Hash::make()` dan `Hash::check()`.
2. **2FA** kini wajib; test login panel memakai helper baru
   `tests/Concerns/LogsInAsStaff.php` untuk menyelesaikan langkah TOTP.
3. **`forceFill()`** dipakai di fixture yang mengubah `clinic_id`/`disabled_at`
   (sebelumnya `update()` diblokir guard — itu benar, test-nya yang salah).
4. Test baru: `tests/Feature/OpenApiContractTest.php`.

---

## 5. Berkas baru (34)

- `.github/workflows/petheal-ci.yml`
- `PetHeal_Backend/config/scramble.php`, `phpstan.neon`, `phpstan-baseline.neon`,
  `public/openapi.json`, `tests/Concerns/LogsInAsStaff.php`,
  `tests/Feature/OpenApiContractTest.php`, `app/Console/Commands/ProvisionE2eEnvironment.php`
- `PetHeal_Backend/e2e/` (Playwright: config, 8 test, helper TOTP/login, README)
- `PetHeal_Android/.../data/local/OfflineCache.kt`,
  `ui/components/OfflineCacheBanner.kt`, `test/.../OfflineFileStoreTest.kt`,
  `androidTest/.../SecurityAndCacheInstrumentedTest.kt`, `docs/OFFLINE_CACHE.md`
- `docs/INDEX.md`, `docs/CI_CD.md`, `docs/ROADMAP_TUGAS_AKHIR.md`,
  `docs/production/MONITORING_ALERTS.md`, `docs/production/RESTORE_DRILL.md`,
  `docs/ta/` (7 berkas), `docs/CHANGELOG_PERUBAHAN_2026-12-08.md`

---

## 6. Cara memeriksa dengan cepat

```powershell
# hanya perubahan logika (bukan format)
git diff --stat -- "UJI KOMPETENSI/PetHeal_Backend/app/Models/User.php" `
  "UJI KOMPETENSI/PetHeal_Backend/app/Services/HumanVerificationGate.php" `
  "UJI KOMPETENSI/PetHeal_Backend/app/Http/Controllers/Admin/StaffController.php"

# daftar berkas yang berubah
git status --short

# memastikan tidak ada berkas terhapus
git status --short | Select-String "^ D"
```

Bila ingin **membatalkan** reformat Pint saja (diff jadi lebih kecil), jalankan
`vendor\bin\pint --test` untuk melihat daftar, lalu `git checkout --` pada berkas
yang **tidak** ada di bagian 2 dokumen ini. Jangan membatalkan berkas yang
memang diperbaiki logikanya.
