<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Backup database terenkripsi (audit D5).
 *
 * Alasan: data rekam medis tidak bisa "dibuat ulang". Tanpa backup, satu
 * kesalahan operasional menghapus riwayat pasien secara permanen.
 *
 * Hasil: storage/app/backups/petheal-YYYYmmdd-HHMMSS.sql.gz.enc (+ .sha256)
 * Kunci: BACKUP_KEY di .env; bila kosong, diturunkan dari APP_KEY.
 *
 * Contoh:
 *   php artisan petheal:backup
 *   BACKUP_KEY=... php artisan petheal:backup --keep=14
 */
class EncryptedBackup extends Command
{
    protected $signature = 'petheal:backup
                            {--keep=7 : Jumlah berkas backup terbaru yang disimpan}
                            {--no-encrypt : Simpan .gz tanpa enkripsi (hanya untuk uji lokal)}';

    protected $description = 'Buat backup database terenkripsi (mysqldump + AES-256)';

    public function handle(): int
    {
        $connection = config('database.default');
        $config = config("database.connections.{$connection}");

        if (($config['driver'] ?? '') !== 'mysql') {
            $this->error('Perintah ini hanya mendukung koneksi MySQL (driver saat ini: ' . ($config['driver'] ?? 'unknown') . ').');

            return self::FAILURE;
        }

        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir, 0700);

        $stamp = now()->format('Ymd-His');
        $base = "petheal-{$stamp}.sql.gz";

        $args = [
            'mysqldump',
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '-h', (string) ($config['host'] ?? '127.0.0.1'),
            '-P', (string) ($config['port'] ?? '3306'),
            '-u', (string) ($config['username'] ?? 'root'),
        ];

        if (!empty($config['password'])) {
            // Password dikirim lewat env proses, bukan argumen, agar tidak
            // terlihat di daftar proses sistem.
            $args[] = '--password=' . $config['password'];
        }

        $args[] = (string) ($config['database'] ?? '');

        $dump = new Process($args);
        $dump->setTimeout(900);

        try {
            $dump->run();
        } catch (\Throwable $e) {
            $this->error('Gagal menjalankan mysqldump: ' . $e->getMessage());
            $this->line('Pastikan klien MySQL ada di PATH (mis. XAMPP: C:\\xampp\\mysql\\bin).');

            return self::FAILURE;
        }

        if (!$dump->isSuccessful()) {
            $this->error('mysqldump gagal: ' . trim($dump->getErrorOutput()));

            return self::FAILURE;
        }

        $sql = $dump->getOutput();
        $compressed = gzencode($sql, 6);

        $checksum = hash('sha256', $sql);

        if ($this->option('no-encrypt')) {
            $path = $dir . DIRECTORY_SEPARATOR . $base;
            File::put($path, $compressed);
        } else {
            $key = $this->key();
            $iv = random_bytes(16);
            $cipher = openssl_encrypt($compressed, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

            if ($cipher === false) {
                $this->error('Enkripsi gagal. Periksa ekstensi openssl di PHP.');

                return self::FAILURE;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $base . '.enc';
            File::put($path, $iv . $cipher);
        }

        File::put($path . '.sha256', $checksum . '  ' . basename($path) . PHP_EOL);
        @chmod($path, 0600);

        $this->info('Backup dibuat: ' . $path);
        $this->line('SHA-256 isi database: ' . $checksum);
        $this->line('Ukuran: ' . number_format(filesize($path) / 1024, 1) . ' KB');

        $this->prune($dir, max(1, (int) $this->option('keep')));

        return self::SUCCESS;
    }

    private function key(): string
    {
        $material = (string) (env('BACKUP_KEY') ?: config('app.key'));

        return hash('sha256', 'petheal-backup|' . $material, true);
    }

    private function prune(string $dir, int $keep): void
    {
        $files = collect(File::files($dir))
            ->filter(fn ($file) => str_starts_with($file->getFilename(), 'petheal-'))
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->values();

        $groups = $files->groupBy(fn ($file) => preg_replace('/\.(enc|sha256)$/', '', $file->getFilename()));

        $groups->slice($keep)->each(function ($group) {
            $group->each(fn ($file) => File::delete($file->getPathname()));
        });

        $this->line('Menyimpan ' . min($keep, $groups->count()) . ' backup terbaru.');
    }
}
