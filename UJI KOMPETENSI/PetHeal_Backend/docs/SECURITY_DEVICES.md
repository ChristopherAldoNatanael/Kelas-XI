# PERANGKAT & KEAMANAN AKUN — PetHeal

> Fitur: daftar perangkat yang masuk, keluarkan perangkat lain, dan pemantauan
> aktivitas mencurigakan otomatis. Berlaku untuk aplikasi pemilik (Android).
>
> Dokumen ini sumber kebenaran untuk skema, aturan deteksi, kontrak API, dan
> peta berkas. Bila perilaku berubah, ubah dokumen ini di commit yang sama.

---

## 1. Apa yang dilihat pengguna

| Layar | Isi |
|---|---|
| **Pengaturan → Perangkat & Keamanan** | Ringkasan status, perangkat ini, daftar perangkat lain, tombol "Keluarkan semua perangkat lain", riwayat aktivitas keamanan |
| Aksi per perangkat | Ganti nama, keluarkan (token langsung mati) |
| Notifikasi | Peringatan (perangkat baru, banyak IP, gagal masuk berulang) masuk ke pusat notifikasi + daftar aktivitas |

Prinsip tampilan: **data dari server**. Klien tidak menebak perangkat aktif.

---

## 2. Skema database

### `auth_devices`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | PK |
| `user_id` | FK users | Pemilik akun |
| `token_id` | bigint nullable | `personal_access_tokens.id` yang aktif saat ini |
| `device_key` | string(64) | UUID perangkat dari aplikasi (`X-Device-Id`) atau `ua-<sha1>` |
| `name` | string(80) | Label yang bisa diganti pengguna |
| `platform` | string(20) | `android` / `ios` / `web` |
| `app_version` | string(30) | Versi aplikasi saat login |
| `ip_address` | string(45) | IP terakhir (disamarkan saat dikirim ke klien) |
| `user_agent` | string(500) | Untuk audit; tidak dikirim ke klien |
| `is_trusted` | bool | Dicadangkan (belum dipakai UI) |
| `last_seen_at` | timestamp | Diperbarui maksimal sekali/5 menit per token |
| `revoked_at` | timestamp | Diisi saat logout/dikeluarkan; baris **tidak dihapus** |

Unik: `(user_id, device_key)`. Indeks: `(user_id, last_seen_at)`, `(token_id)`.

### `security_events`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | PK |
| `user_id` | FK users | Pemilik akun |
| `type` | string(40) | `new_device_login`, `multiple_ips`, `failed_login_burst`, `sessions_revoked`, `device_revoked`, `password_changed` |
| `severity` | string(12) | `info` / `warning` / `critical` |
| `title` | string(120) | Judul singkat untuk pengguna |
| `description` | string(500) | Penjelasan + saran tindakan |
| `ip_address`, `device_name` | | Konteks kejadian |
| `metadata` | json | Angka pendukung (jumlah IP, jumlah percobaan) |
| `read_at` | timestamp | Null = belum dibaca |

Indeks: `(user_id, created_at)`, `(user_id, severity)`.

---

## 3. Aturan deteksi (server, otomatis)

| Aturan | Kapan | Severity | Batas frekuensi |
|---|---|---|---|
| Perangkat baru | `device_key` belum pernah terlihat **atau** terakhir aktif > 30 hari | warning | Sekali per login baru |
| Banyak lokasi | ≥ 3 IP berbeda pada perangkat aktif dalam 24 jam | warning | Maks 1 per 6 jam per akun |
| Gagal masuk berulang | ≥ 5 `auth.login_failed` dalam 1 jam sebelum login berhasil | warning | Maks 1 per jam per akun |
| Sesi lain dicabut | `DELETE /auth/sessions` mencabut ≥ 1 perangkat | info | Setiap aksi |
| Perangkat dikeluarkan | `DELETE /auth/devices/{id}` | info | Setiap aksi |
| Sandi diubah | Reset sandi berhasil | info | Setiap aksi |

Catatan penting:

- **Tidak ada pemblokiran** dari aturan ini; pemblokiran tetap milik
  `LoginSecurityService` (captcha + lockout). Tujuan pemantauan adalah memberi
  tahu pemilik akun, bukan mengunci orang.
- **Tanpa geolokasi.** "Banyak lokasi" memakai jumlah IP berbeda, bukan negara,
  karena layanan geolokasi berbayar dan tidak akurat untuk IP seluler.
- **Warning** juga membuat baris di tabel `notifications` (`type = security`)
  supaya muncul di pusat notifikasi. Kegagalan membuat notifikasi tidak
  membatalkan login.

---

## 4. Kontrak API

Semua endpoint di grup `ApiAuthenticate` (Bearer token). Tidak ada `user_id`
dari klien.

### `GET /api/auth/devices`

```json
{
  "success": true,
  "data": {
    "devices": [
      {
        "id": 12, "name": "Xiaomi Redmi Note 12", "platform": "android",
        "app_version": "1.2.0", "ip_address": "103.28.*.*",
        "last_seen_at": "2026-12-08T10:12:00+07:00",
        "created_at": "2026-12-01T09:00:00+07:00",
        "is_current": true, "is_trusted": false
      }
    ],
    "current_device_id": 12,
    "unread_security_events": 2
  }
}
```

### `PATCH /api/auth/devices/{id}`

Body: `{ "name": "HP Ibu" }`. Validasi: 2–60 karakter. Nama dibersihkan dari
karakter kontrol dan spasi ganda.

### `DELETE /api/auth/devices/{id}`

Menghapus token perangkat lalu menandai `revoked_at`. Perangkat saat ini
ditolak `422 { code: "current_device" }` (gunakan logout).

### `DELETE /api/auth/sessions`

Mencabut semua sesi **lain**, perangkat yang sedang dipakai tetap masuk.
Dipakai tombol "Keluarkan semua perangkat lain".

### `GET /api/auth/security-events?per_page=20&severity=warning`

`data` berisi daftar kejadian (terbaru dulu), `pagination`, dan `meta.unread`.

### `POST /api/auth/security-events/read`

Menandai semua kejadian sudah dibaca, mengembalikan `{ updated: n }`.

---

## 5. Peta berkas

### Backend

| Berkas | Peran |
|---|---|
| `database/migrations/2026_12_08_000010_create_auth_devices_and_security_events_tables.php` | Skema |
| `app/Models/AuthDevice.php` | Model perangkat |
| `app/Models/SecurityEvent.php` | Model kejadian + konstanta tipe/severity |
| `app/Services/SecurityMonitoringService.php` | Daftar login, aturan deteksi, cabut sesi, catat kejadian |
| `app/Http/Controllers/Api/DeviceSecurityController.php` | Endpoint |
| `app/Http/Middleware/TrackDeviceActivity.php` | "Terakhir aktif" (dibatasi 5 menit/token) |
| `routes/api.php` | 5 endpoint baru + middleware |
| `tests/Feature/AuthDeviceSecurityTest.php` | 13 test |

Titik integrasi login (semua memanggil `registerLogin`):
`AuthController::login`, `verifyRegisterOtp`, `firebaseLogin`,
`registerGoogle` (4 titik). Logout menandai perangkat nonaktif; reset sandi
mencabut semua perangkat + mencatat kejadian.

### Android

| Berkas | Peran |
|---|---|
| `data/model/DeviceSecurityModels.kt` | DTO + envelope |
| `data/remote/ApiService.kt` | 6 endpoint |
| `data/repository/SecurityRepository.kt` | Akses + normalisasi error |
| `ui/screens/settings/DevicesSecurityViewModel.kt` | State & aksi |
| `ui/screens/settings/DevicesSecurityScreen.kt` | UI |
| `ui/screens/settings/PrivacySecurityScreen.kt` | Pintu masuk menu |
| `ui/navigation/Screen.kt`, `PetHealNavHost.kt` | Route `devices-security` |
| `data/remote/NetworkInterceptor.kt` | Header `X-Device-Id`, `X-Device-Name`, `X-Platform`, `X-App-Version` |
| `util/Formatters.kt` | `formatRelativeTime` |
| `app/src/test/.../DeviceSecurityFormattingTest.kt` | 5 test JVM |

---

## 6. Privasi

- IP **disamarkan** sebelum dikirim ke klien (`103.28.*.*`), cukup untuk
  mengenali jaringan yang sama.
- `user_agent` dan `device_key` tidak pernah keluar dari server.
- Riwayat perangkat tidak dihapus saat logout; hanya ditandai `revoked_at`.
  Ini yang membuat "perangkat dikenali lagi" bekerja dan audit tetap utuh.
- Saat logout, cache offline aplikasi ikut dibersihkan (lihat
  `PetHeal_Android/docs/OFFLINE_CACHE.md`).

---

## 7. Cara menjalankan / memverifikasi

```powershell
cd "C:\Kelas XI RPL\UJI KOMPETENSI\PetHeal_Backend"
php artisan migrate --force
vendor\bin\phpunit --filter AuthDeviceSecurityTest
php artisan scramble:export --path=public/openapi.json

cd "..\PetHeal_Android"
.\gradlew testDebugUnitTest
```

Uji manual di aplikasi:

1. Masuk di dua perangkat (atau emulator + HP).
2. Buka **Pengaturan → Perangkat & Keamanan** → dua perangkat tampil, salah
   satunya "Perangkat ini".
3. Ganti nama perangkat lain → nama berubah.
4. "Keluarkan" perangkat lain → perangkat itu diminta login ulang.
5. "Keluarkan semua perangkat lain" → hanya perangkat ini tersisa.
6. Login dari perangkat baru → aktivitas "Login dari perangkat baru" muncul.

---

## 8. Batas yang disengaja

- Tidak ada "percayai perangkat ini" (trusted device) yang mematikan 2FA —
  belum ada kebutuhan produknya.
- Tidak ada push notification khusus untuk peringatan (baru masuk pusat
  notifikasi) agar tidak menambah biaya FCM dan aturan iOS.
- Deteksi tidak memakai data lokasi/GPS.
