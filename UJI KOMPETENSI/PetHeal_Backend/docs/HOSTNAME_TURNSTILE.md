# Mendapatkan Hostname untuk Cloudflare Turnstile

Cloudflare **hanya menerima hostname yang merupakan zona di akun Anda**
(domain yang nameserver-nya sudah diarahkan ke Cloudflare). Domain gratis
seperti `*.ngrok-free.app` atau `*.trycloudflare.com` tidak bisa dipakai —
bukan karena salah isi, memang tidak diizinkan.

Ada dua jalan: beli domain murah (tercepat) atau pakai subdomain gratis yang
bisa didelegasikan ke Cloudflare.

---

## Pilihan A — Domain `.my.id` (rekomendasi, ±Rp15–25 rb/tahun)

Aktivasi biasanya beberapa menit, dan bisa dibeli dengan e-wallet/transfer.

1. Beli domain di registrar lokal (Domainesia, Rumahweb, IDCloudHost, Exabytes).
   Contoh hasil: `petheal.my.id`.
2. Cloudflare → **Add a site** → masukkan `petheal.my.id` → pilih paket **Free**.
3. Cloudflare menampilkan 2 nameserver, misalnya:
   ```
   arya.ns.cloudflare.com
   kyle.ns.cloudflare.com
   ```
4. Ganti nameserver domain tersebut di halaman pengaturan registrar.
5. Tunggu status zona menjadi **Active** (biasanya 5–60 menit).
6. Baru buat widget Turnstile dengan hostname `petheal.my.id`.

## Pilihan B — Subdomain gratis dengan delegasi NS

Cocok kalau memang tidak ingin keluar biaya, tetapi lebih ribet.

1. Daftar di `freedns.afraid.org` → **Subdomains** → pilih salah satu domain
   publik yang menyediakan delegasi NS.
2. Buat subdomain, mis. `petheal`, lalu pilih tipe **NS** dan isi dua
   nameserver Cloudflare dari langkah A.3.
3. Tambahkan domain itu ke Cloudflare seperti langkah A.2–A.5.

Hindari layanan yang tidak mengizinkan delegasi NS (mis. `eu.org` butuh
persetujuan berminggu-minggu, `js.org` lewat pull request GitHub).

---

## Menghubungkan domain ke backend (tanpa ngrok acak)

Domain sudah di Cloudflare, jadi sekalian pakai **Cloudflare Tunnel**: tidak ada
URL yang berubah-ubah, tidak perlu buka port, dan Turnstile tidak akan protes.

```bash
winget install --id Cloudflare.cloudflared
cloudflared tunnel login
cloudflared tunnel create petheal
cloudflared tunnel route dns petheal petheal.my.id
```

`%USERPROFILE%\.cloudflared\config.yml`:

```yaml
tunnel: petheal
credentials-file: C:\Users\<anda>\.cloudflared\<id-tunnel>.json

ingress:
  - hostname: petheal.my.id
    service: http://127.0.0.1:8000
  - service: http_status:404
```

Jalankan:

```bash
cloudflared tunnel run petheal
```

Untuk uji cepat saja (URL acak, tidak bisa dipakai Turnstile):

```bash
cloudflared tunnel --url http://127.0.0.1:8000
```

### Yang perlu diubah di `.env`

```env
APP_URL=https://petheal.my.id

# tunnel berjalan di mesin yang sama → loopback sudah dipercaya (default)
TRUSTED_PROXIES=

# cookie sesi hanya dikirim lewat HTTPS
SESSION_SECURE_COOKIE=true

# kunci dari dashboard Cloudflare → Turnstile → widget Anda
TURNSTILE_SITE_KEY=0x4AAAAAAA...
TURNSTILE_SECRET_KEY=0x4AAAAAAA...
TURNSTILE_ALLOW_TEST_KEYS=false
```

Lalu:

```bash
php artisan config:clear
php artisan optimize:clear
```

---

## Verifikasi setelah kunci terpasang

```bash
# 1. Provider harus "turnstile" dan site_key terisi
curl -s https://petheal.my.id/api/auth/captcha/config

# 2. Tidak ada peringatan kunci uji
php artisan petheal:security-check

# 3. Halaman web memuat widget, bukan soal aritmetika
curl -s https://petheal.my.id/admin/login | grep -c cf-turnstile   # hasil: 1
```

Kalau langkah 1 masih mengembalikan `"provider":"native"`, berarti kunci belum
terbaca (`config:clear`) atau kuncinya berpola uji (`1x0…`, `2x0…`, `3x0…`)
sehingga sengaja ditolak oleh `TurnstileService::enabled()`.

---

## Selama hostname belum ada

Sistem tetap berjalan dengan **captcha mandiri** (`provider: native`):

- tanpa spanduk "hanya untuk pengujian";
- token tetap diverifikasi di server, sekali pakai, kedaluwarsa 5 menit;
- rate-limit + lockout tetap aktif, jadi bukan satu-satunya lapisan pertahanan.

Tidak ada yang perlu dikodekan ulang saat nanti domain siap — cukup isi dua
kunci di `.env`.
