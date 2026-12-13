# INDEX DOKUMENTASI — PetHeal

> **Baca berkas ini lebih dulu.** Tujuannya: siapa pun (manusia atau AI agent)
> langsung tahu dokumen mana yang menjadi sumber kebenaran, tanpa menebak dan
> tanpa membuat dokumen baru yang tumpang tindih.

Terakhir diperbarui: 2026-12-08.

---

## 1. Peta folder

```
UJI KOMPETENSI/
├─ PetHeal_Backend/      Laravel 12 — API + panel admin + portal dokter
├─ PetHeal_Android/      Kotlin/Compose — aplikasi pemilik hewan
├─ docs/                 Semua dokumentasi proyek (lihat bagian 2)
├─ e2e berada di PetHeal_Backend/e2e/  (Playwright)
└─ .github/workflows/petheal-ci.yml    (pipeline CI di root repo)
```

---

## 2. Dokumen sumber kebenaran (source of truth)

Baca sesuai kebutuhan, **jangan** menyalin isi dokumen lain ke sini.

| Topik | Dokumen | Catatan |
|---|---|---|
| Aturan kerja agent (wajib dipatuhi tiap sesi) | `PetHeal_Backend/AGENTS.md`, `PetHeal_Android/AGENTS.md` | Dibaca otomatis |
| Kebutuhan & ruang lingkup (SRS) | `docs/ta/SRS.md` | FR/NFR bernomor |
| Diagram sistem | `docs/ta/ARSITEKTUR_DAN_DIAGRAM.md` | Mermaid, harus ikut kode |
| Bukti pengujian | `docs/ta/MATRIKS_PENGUJIAN.md` | FR → test |
| Manual pengguna | `docs/ta/MANUAL_{ADMIN,DOKTER,PEMILIK}.md` | Lampiran laporan |
| CI, Pint, Larastan, coverage, OpenAPI | `docs/CI_CD.md` | Cara menjalankan semua gerbang mutu |
| Monitoring & alert | `docs/production/MONITORING_ALERTS.md` | Runbook insiden |
| Backup & restore | `docs/production/RESTORE_DRILL.md` | Prosedur + lembar hasil |
| Roadmap pekerjaan besar | `docs/ROADMAP_TUGAS_AKHIR.md` | Status per item |
| Keamanan (temuan → perbaikan → bukti) | `SECURITY_GAPS.md` | Audit A1–E4 |
| Audit hasil kerja agent 2026-12-12 (status per temuan) | `AUDIT_AI_AGENT_2026-12-12.md` | Semua temuan P0/P1 sudah diperbaiki; P2 sisa = aksi manual |
| Perangkat, sesi & aktivitas mencurigakan | `PetHeal_Backend/docs/SECURITY_DEVICES.md` | Skema, aturan deteksi, API, UI |
| Rekening pengembalian dana (validasi lokal) | `PetHeal_Backend/docs/REFUND_ACCOUNT.md` | 136 bank, validasi format di Laravel tanpa API bank/berbayar |
| Lencana "Pesan Pemilik" portal dokter | `PetHeal_Backend/docs/CHAT_REALTIME.md` | Angka otoritatif server + polling 15 dtk |
| Laporan implementasi fitur terbaru | `PetHeal_Backend/docs/LAPORAN_IMPLEMENTASI_FITUR.md` | Akar masalah, perubahan, hasil tes, risiko |
| Kontrak API | `PetHeal_Backend/API_DOCUMENTATION.md` + `public/openapi.json` | Dijaga `OpenApiContractTest` |
| Aturan multi-tenant | `PetHeal_Backend/docs/TENANCY_RULES.md`, `CONSTRAINTS.md` | Fail-closed |
| Skema database | `PetHeal_Backend/docs/DB_SCHEMA.md` | 96 tabel |
| UI/UX Android | `PetHeal_Android/docs/UI_CONVENTIONS.md` | Token warna, ukuran |
| Riwayat fase UI | `PetHeal_Backend/docs/UIUX_ROADMAP.md`, `docs/phases/*` | Jangan lompat fase |

> Jika dua dokumen berbeda, urutan kemenangan: **kode → test → SRS → dokumen
> lain**. Perbaiki dokumen yang salah, jangan mengubah kode agar cocok dengan
> dokumen lama.

---

## 3. Perintah penting (satu tempat)

```powershell
# --- Backend ---
cd "C:\Kelas XI RPL\UJI KOMPETENSI\PetHeal_Backend"
php artisan serve --host=127.0.0.1 --port=8000
vendor\bin\phpunit --do-not-fail-on-warning        # 780 test
vendor\bin\pint --test                             # gaya kode
vendor\bin\phpstan analyse --memory-limit=2G       # level 5 + baseline
php artisan scramble:export --path=public/openapi.json
php artisan petheal:security-check

# --- Android ---
cd "..\PetHeal_Android"
.\gradlew testDebugUnitTest                        # 124 test JVM
.\gradlew connectedDebugAndroidTest                # 6 test (butuh emulator)
.\gradlew assembleDebug

# --- E2E web ---
cd "..\PetHeal_Backend\e2e"
npm install                                        # sekali saja
APP_ENV=local php ..\artisan petheal:e2e-provision # data uji
npx playwright test                                # 8 test
```

Dijalankan otomatis oleh `.github/workflows/petheal-ci.yml` (lihat `docs/CI_CD.md`).

---

## 4. Data & akun uji

| Keperluan | Cara membuat | Catatan |
|---|---|---|
| Data E2E (klinik + admin 2FA + booking) | `APP_ENV=local php artisan petheal:e2e-provision` | Menulis `storage/app/e2e/credentials.json` (jangan dibagikan) |
| Data demo klinik | `php artisan db:seed` / `petheal:seed-demo-clinic-catalog` | Lihat `docs/TESTING.md` |
| Akun staf/dokter | Buat dari panel **Staf & Akses** | Jangan menulis sandi di dokumen |

**Peringatan:** database lokal masih berisi akun lama `admin@petheal.com`
(super admin). Akun ini **akan dilaporkan FATAL** oleh `petheal:security-check`.
Jangan dipakai untuk demo, dan **jangan dihapus tanpa izin pemilik proyek** —
cukup dicatat sebagai utang keamanan.

---

## 5. Aturan untuk AI agent berikutnya

1. **Jangan** menjalankan `git commit`, `git push`, atau operasi git yang
   mengubah riwayat tanpa diminta eksplisit.
2. **Jangan** menghapus berkas/data karena "terlihat tidak dipakai"; cek dulu
   pemakaiannya (`grep`) dan tanyakan bila ragu.
3. Setelah mengubah route/controller, **regenerasi** `public/openapi.json`
   (`OpenApiContractTest` akan gagal bila lupa).
4. Setelah mengubah perilaku User yang menyentuh `role`, `clinic_id`,
   `disabled_at`, `two_factor_*`, atau `password_policy_version`, ingat:
   atribut itu hanya bisa diubah lewat `forceFill()` (lihat `app/Models/User.php`).
5. Setelah mengubah perilaku, perbarui **satu** dokumen yang relevan
   (SRS/Matriks/Manual) — jangan menulis dokumen baru yang isinya mirip.
6. Jalankan Pint pada berkas yang diubah, lalu `phpunit` (minimal test terkait).
7. Jangan menambahkan layanan berbayar baru (aturan proyek: 100% gratis).

---

## 6. Perubahan besar terakhir (2026-12-08)

| Perubahan | Bukti |
|---|---|
| Pipeline CI backend + Android | `.github/workflows/petheal-ci.yml`, `docs/CI_CD.md` |
| Coverage PHPUnit | `phpunit.xml`, laporan di artifact CI |
| Larastan level 5 + baseline | `phpstan.neon`, `phpstan-baseline.neon` |
| OpenAPI dari kode | `config/scramble.php`, `public/openapi.json`, `tests/Feature/OpenApiContractTest.php` |
| Test backend hijau | 812 test (sebelumnya 42 gagal karena captcha/2FA/policy) |
| Perbaikan bug `forceFill` | `app/Models/User.php` (2FA & status nonaktif kini benar-benar tersimpan) |
| Cache offline Android + banner | `data/local/OfflineCache.kt`, `ui/components/OfflineCacheBanner.kt` |
| Perangkat & keamanan (Android) | `ui/screens/settings/DevicesSecurityScreen.kt`, `data/repository/SecurityRepository.kt` |
| Rekening refund (Android) | `ui/screens/profile/RefundAccountSheet.kt`, `data/repository/RefundAccountRepository.kt` |
| Test instrumentasi Android | `app/src/androidTest/.../SecurityAndCacheInstrumentedTest.kt` |
| E2E web | `PetHeal_Backend/e2e/` (8 test) |
| Dokumen TA | `docs/ta/*` |
| Perangkat & keamanan akun | `PetHeal_Backend/docs/SECURITY_DEVICES.md` — daftar perangkat, cabut sesi, pemantauan aktivitas otomatis |
| Rekening refund + validasi lokal | `PetHeal_Backend/docs/REFUND_ACCOUNT.md`, `tests/Feature/BankAccountValidationTest.php`, `tests/Feature/RefundAccountApiTest.php` |
