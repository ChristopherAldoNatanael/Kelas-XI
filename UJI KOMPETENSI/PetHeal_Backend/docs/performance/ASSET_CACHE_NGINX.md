# Cache & Kompresi Aset — Contoh Nginx

`public/.htaccess` sudah menangani Apache (mod_deflate/mod_expires). Nginx
tidak membaca `.htaccess`, jadi gunakan konfigurasi berikut di server block
aplikasi (letakkan sebelum `location ~ \.php$`).

```nginx
# Kompresi teks
gzip on;
gzip_comp_level 5;
gzip_min_length 1024;
gzip_proxied any;
gzip_vary on;
gzip_types
    text/html text/plain text/css text/xml
    application/javascript application/json application/xml
    image/svg+xml font/ttf font/otf;

# Cache aset ber-hash dari Vite (nama file berubah setiap build)
location /build/ {
    expires 1y;
    add_header Cache-Control "public, immutable";
    try_files $uri =404;
}

# Logo/foto publik: cache lebih pendek agar bisa diganti tanpa menunggu setahun
location /storage/ {
    expires 7d;
    add_header Cache-Control "public";
    try_files $uri =404;
}

# Jangan cache dokumen sensitif
location /refund-proofs/ {
    add_header Cache-Control "private, no-store";
}

# PHP-FPM
location ~ \.php$ {
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}
```

Catatan:

- Aplikasi juga mengirim `Cache-Control` untuk aset lewat middleware
  `CacheStaticAssets`; aturan Nginx/Apache di atas memastikan aset yang
  dilayani langsung oleh web server tetap ter-cache tanpa menyentuh PHP.
- Bukti transfer refund **tidak boleh** di-cache publik; aksesnya lewat URL
  bertanda tangan dan header `private, no-store`.
- Untuk produksi, jalankan `php artisan config:cache route:cache view:cache`
  setelah setiap deploy.
