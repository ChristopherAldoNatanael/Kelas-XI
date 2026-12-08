# RESTORE DRILL — PetHeal

> **Tujuan:** membuktikan bahwa backup benar-benar bisa dipulihkan, bukan hanya
> "file backup ada". Tanpa latihan restore, backup hanyalah asumsi.
>
> Status: prosedur siap. **Kolom hasil di bagian 6 harus diisi setelah latihan
> pertama** — jangan ditandai selesai sebelum benar-benar dijalankan.

---

## 1. Fakta backup yang dipakai PetHeal

| Hal | Nilai |
|---|---|
| Perintah | `php artisan petheal:backup --keep=7` |
| Jadwal | setiap hari 02:30 (lihat `app/Console/Kernel` / `routes/console.php`) |
| Lokasi | `storage/app/backups/` |
| Nama berkas | `petheal-YYYYMMDD-HHMMSS.sql.gz.enc` |
| Enkripsi | AES-256-CBC, IV 16 byte di awal berkas |
| Kunci | `sha256('petheal-backup|' . (BACKUP_KEY ?: APP_KEY))`, 32 byte biner |
| Integritas | berkas `.sha256` berisi hash isi database **sebelum** enkripsi |
| Retensi | 7 berkas terbaru (ubah dengan `--keep=N`) |

> **Penting:** `BACKUP_KEY` (atau `APP_KEY` bila `BACKUP_KEY` kosong) harus
> disimpan **di luar server** (password manager / amplop tersegel). Tanpa kunci,
> backup tidak bisa dibuka.

---

## 2. Target pemulihan

| Ukuran | Target | Arti |
|---|---|---|
| **RPO** (data boleh hilang) | ≤ 24 jam | backup harian |
| **RTO** (waktu pulih) | ≤ 30 menit | dari server sehat + backup tersedia |

Angka ini target, bukan klaim. Isi hasil nyata di bagian 6.

---

## 3. Latihan restore (jangan di server produksi)

Lakukan di laptop/VM terpisah dengan database baru, mis. `pet_heal_restore`.

### 3.1 Siapkan database kosong

```bash
mysql -u root -p -e "CREATE DATABASE pet_heal_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### 3.2 Cek integritas berkas

```bash
cd storage/app/backups
ls -lh petheal-*.enc            # pilih berkas terbaru
cat petheal-XXXXXXXX-XXXXXX.sql.gz.sha256   # simpan nilai hash-nya
```

### 3.3 Turunkan kunci enkripsi

Jalankan dari folder aplikasi (butuh `.env` yang sama dengan saat backup dibuat):

```bash
php -r '$m = getenv("BACKUP_KEY") ?: config("app.key");' # ilustrasi
```

Praktisnya, pakai skrip PHP kecil yang memakai nilai yang sama:

```bash
php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$material = (string) (env("BACKUP_KEY") ?: config("app.key"));
echo bin2hex(hash("sha256", "petheal-backup|" . $material, true)), PHP_EOL;
'
```

Simpan keluaran (64 karakter hex) sebagai `$KEY_HEX`.

### 3.4 Dekripsi

```bash
F=petheal-XXXXXXXX-XXXXXX.sql.gz.enc
head -c 16 "$F" > iv.bin
tail -c +17 "$F" > body.bin
IV_HEX=$(xxd -p -l 16 "$F" | tr -d '\n')

openssl enc -d -aes-256-cbc -K "$KEY_HEX" -iv "$IV_HEX" -in body.bin -out db.sql.gz
gzip -t db.sql.gz && echo "gzip OK"
```

### 3.5 Cocokkan checksum

```bash
sha256sum db.sql.gz        # harus sama dengan isi berkas .sha256
```

Catatan: nilai `.sha256` adalah hash **SQL mentah** sebelum gzip. Bila berbeda,
dekompres dulu lalu bandingkan:

```bash
gunzip -c db.sql.gz | sha256sum
```

### 3.6 Impor

```bash
gunzip -c db.sql.gz | mysql -u root -p pet_heal_restore
```

### 3.7 Verifikasi isi (wajib, bukan opsional)

```sql
SELECT COUNT(*) FROM users;
SELECT COUNT(*) FROM clinics;
SELECT COUNT(*) FROM bookings;
SELECT COUNT(*) FROM medical_records;
-- rekam medis harus punya versi (governance)
SELECT COUNT(*) FROM medical_record_versions;
-- audit chain tidak boleh putus
SELECT COUNT(*) FROM audit_logs;
```

Lalu jalankan dari aplikasi yang menunjuk DB restore:

```bash
DB_DATABASE=pet_heal_restore php artisan petheal:medical-record-health-check
DB_DATABASE=pet_heal_restore php artisan migrate:status
```

Keduanya harus sukses. Setelah itu buka halaman login di instance uji dan
pastikan bisa masuk dengan akun staf (bukan akun demo).

---

## 4. Restore di server produksi (keadaan darurat)

1. Hentikan penulisan: aktifkan maintenance (`php artisan down --secret="..."`).
2. Backup kondisi sekarang dulu (walau rusak) agar bisa dianalisis:
   `php artisan petheal:backup --no-encrypt` **hanya bila disk cukup**.
3. Ikuti langkah 3.2–3.6 tetapi target database `pet_heal`.
4. Jalankan `php artisan migrate --force` (bila backup lebih lama dari kode).
5. `php artisan config:cache && php artisan route:cache && php artisan queue:restart`.
6. `php artisan up`.
7. Cek `/api/health`, login admin, satu booking, satu rekam medis.

---

## 5. Yang membuat restore gagal (periksa sebelum panik)

| Gejala | Penyebab umum |
|---|---|
| `bad decrypt` | `BACKUP_KEY`/`APP_KEY` berbeda dari saat backup |
| `gzip: unexpected end of file` | berkas terpotong (disk penuh saat backup) |
| checksum tidak cocok | dump tidak selesai; pakai berkas sebelumnya |
| impor sukses tapi aplikasi error | migrasi lebih baru dari backup → `php artisan migrate` |
| login gagal setelah restore | `APP_KEY` berbeda → token/sesi lama tidak valid (wajar) |

---

## 6. Catatan latihan (isi setelah dijalankan)

| Tanggal | Berkas dipakai | Ukuran | Waktu dekripsi | Waktu impor | Total (RTO nyata) | Hasil verifikasi |
|---|---|---|---|---|---|---|
| _belum dilakukan_ | | | | | | |

Aturan: **satu baris per latihan**. Bila total > 30 menit, perbaiki prosedur
(atau tambah resource) lalu latih ulang — jangan mengubah target agar cocok
dengan hasil.
