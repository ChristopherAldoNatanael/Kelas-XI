@echo off
setlocal
echo ==========================================
echo  LARAVEL PERFORMANCE OPTIMIZATION
echo ==========================================
echo.

php -v | findstr /i "OPcache" >nul
if errorlevel 1 (
    echo [PERINGATAN] OPcache tidak terdeteksi di CLI.
    echo Aktifkan zend_extension=opcache + opcache.enable_cli=1 di php.ini.
    echo.
)

echo [1/5] Membersihkan cache lama...
php artisan optimize:clear

echo.
echo [2/5] Cache konfigurasi...
php artisan config:cache

echo.
echo [3/5] Cache route...
php artisan route:cache

echo.
echo [4/5] Cache view + event...
php artisan view:cache
php artisan event:cache

echo.
echo [5/5] Autoload classmap...
composer dump-autoload --optimize --no-interaction

echo.
echo ==========================================
echo  SELESAI
echo ==========================================
echo.
echo Catatan:
echo  - Jalankan ulang file ini SETIAP kali .env / route / view berubah.
echo  - Untuk produksi, sajikan lewat Apache/Nginx (bukan `php artisan serve`).
echo  - Pastikan queue worker berjalan: php artisan queue:work --tries=3
echo.
pause
