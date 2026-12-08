# MONITORING & ALERTING — PetHeal

> Dokumen ini menjawab satu pertanyaan: **"kalau ada yang rusak jam 2 pagi,
> siapa yang tahu, dan apa yang dilakukan?"**
>
> Yang sudah ada di kode dijelaskan dulu, lalu hal yang harus dikonfigurasi di
> luar kode (Sentry alert, uptime monitor), lalu runbook saat alert berbunyi.

---

## 1. Yang sudah tersedia di aplikasi

| Komponen | Lokasi | Isi |
|---|---|---|
| Health check publik | `GET /api/health` | status database, kredensial Firebase, koneksi Midtrans, dsb. Tidak membocorkan pesan error |
| Halaman System Monitoring | `/admin/system-monitoring` (super admin) | error & transaksi Sentry, cache 60 detik |
| Sentry backend | `config/sentry.php`, `Services/Monitoring` | exception + trace; PII disaring `SentrySanitizer` |
| Sentry Android | `io.sentry.android.gradle` | crash & ANR aplikasi pemilik |
| Audit log | tabel `audit_logs` + halaman admin | login gagal, perubahan data, akses rekam medis |
| Pemeriksaan keamanan | `php artisan petheal:security-check` | debug mode, akun demo, masa token, 2FA, verifikasi manusia |
| Pemeriksaan rekam medis | `php artisan petheal:medical-record-health-check` | tautan rekam medis rusak / yatim |
| Backup harian | `php artisan petheal:backup` (jadwal 02:30) | dump terenkripsi + SHA-256 |
| Prune data sensitif | `php artisan petheal:prune-security-data` (03:15) | audit 365 hari, OTP 1 hari |

Artinya: **datanya sudah ada**, yang belum adalah "bel alarm".

---

## 2. Yang harus dikonfigurasi (sekali saja, gratis)

### 2.1 Uptime monitor → `/api/health`

Pakai UptimeRobot / BetterStack / cron-job.org (semua punya paket gratis).

| Setelan | Nilai |
|---|---|
| URL | `https://<domain>/api/health` |
| Interval | 5 menit |
| Metode | GET |
| Keyword | `ok` (memastikan bukan halaman error yang tetap 200) |
| Alert ke | email pemilik + Telegram/WhatsApp bila tersedia |

Buat **dua** monitor:
1. Domain produksi.
2. `https://<domain>/klinik` (memastikan halaman publik, bukan hanya API).

### 2.2 Sentry alert rules

Di Sentry → Project → **Alerts**, buat tiga aturan:

| Nama | Kondisi | Aksi |
|---|---|---|
| Error baru | *A new issue is created* | email segera |
| Lonjakan error | *The issue is seen more than 50 times in 1 hour* | email + Slack/Telegram |
| Performa | *p95 transaction duration > 2s selama 10 menit* | email (harian saja cukup) |

Tambahkan juga **Cron Monitor** (Sentry Crons) untuk dua hal:
- `php artisan schedule:run` setiap menit (lewat cron server, bukan Sentry).
- Job `petheal:backup` harian → kirim ping ke Sentry bila berhasil, alert bila
  tidak ada ping > 26 jam.

### 2.3 Pemeriksaan berkala (mingguan)

```bash
php artisan petheal:security-check
php artisan petheal:medical-record-health-check
php artisan petheal:prune-security-data --dry-run
```

Simpan keluarannya di `docs/production/CHECKLIST_MINGGUAN.md` (buat sekali,
tempel tanggal + hasil). Bukti seperti ini yang membedakan "sudah dicoba" dan
"dirawat".

---

## 3. Ambang yang dipakai (angka nyata, bukan karangan)

| Metrik | Normal | Waspada | Kritis |
|---|---|---|---|
| `/api/health` | 200 + `ok` | 1 kali gagal | 3 kali gagal berturut |
| Error rate Sentry | < 1% request | 1–5% | > 5% |
| p95 API (warm) | < 500 ms | 500 ms – 1,5 s | > 1,5 s |
| Antrean job (`jobs` table) | < 50 | 50–500 | > 500 atau terus naik |
| Scheduler | jalan tiap menit | 1 menit terlewat | > 5 menit terlewat |
| Backup | 1/hari, ukuran wajar | telat 1 hari | 2 hari tanpa backup |
| Disk | < 70% | 70–85% | > 85% |

Angka p95 diambil dari grafik Sentry/APM setelah 24 jam data, bukan tebakan.

---

## 4. Runbook: apa yang dilakukan saat alert

### 4.1 Situs mati / health gagal

1. Cek apakah server hidup: `curl -I https://<domain>/` dan `systemctl status nginx php8.3-fpm`.
2. Cek PHP-FPM: `systemctl status php8.3-fpm`; lihat `tail -100 /var/log/nginx/error.log`.
3. Cek database: `mysqladmin -u root -p ping`.
4. Cek disk: `df -h` (disk penuh = gejala paling sering).
5. Bila perlu, restart berurutan: `php8.3-fpm` → `nginx`.
6. Bila tetap gagal: restore dari backup terakhir (lihat `RESTORE_DRILL.md`).

### 4.2 Error rate naik setelah deploy

1. Cek commit terakhir: `git log -1`; bandingkan waktu deploy dengan waktu error pertama.
2. Rollback aplikasi: `git checkout <tag-sebelumnya> && php artisan config:cache && php artisan route:cache`.
3. Jangan rollback database tanpa membaca `RESTORE_DRILL.md`.

### 4.3 Antrean menumpuk (notifikasi/email telat)

1. `php artisan queue:work --once -v` untuk melihat error job.
2. Cek supervisor: `supervisorctl status petheal-worker`.
3. Bila ada job gagal: `php artisan queue:failed`, perbaiki penyebab, lalu `queue:retry all`.

### 4.4 Scheduler berhenti (reminder & backup tidak jalan)

1. `crontab -l | grep schedule:run` — pastikan ada.
2. `php artisan schedule:list` untuk melihat jadwal aktif.
3. Jalankan manual sekali: `php artisan schedule:run -v`.

### 4.5 Backup gagal

1. `php artisan petheal:backup --keep=7` manual, baca pesan error.
2. Penyebab umum: `mysqldump` tidak ada di PATH, kredensial DB salah, disk penuh.
3. Pastikan `BACKUP_KEY` tersimpan di tempat aman **di luar server** — tanpa kunci
   ini backup tidak bisa dibuka.

---

## 5. Eskalasi (untuk laporan TA)

| Tingkat | Contoh | Target respons |
|---|---|---|
| S1 | Seluruh situs mati, data tidak bisa diakses | 15 menit |
| S2 | Fitur inti terganggu (booking/pembayaran) | 2 jam |
| S3 | Fitur pendukung / tampilan | 1 hari kerja |
| S4 | Kosmetik / peningkatan | minggu berikutnya |

Saat ini tim hanya satu orang (pemilik project). Bagian ini ditulis agar
penilaian "kesiapan operasional" punya dasar, bukan sekadar klaim.
