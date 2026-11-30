<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Menutup akun demo yang masih memakai kata sandi default.
 *
 * Database demo sering dibawa dari mesin pengembang dan masih menyimpan
 * `admin123` dari seeder lama. Perintah ini (1) mengganti kata sandi akun yang
 * cocok dengan daftar kata sandi lemah, (2) mencabut seluruh token API-nya, dan
 *
 * (3) menonaktifkan akun uji `*@petheal.test` yang tidak boleh hidup di
 * database yang didemokan.
 *
 * Tanpa `--apply` perintah hanya melaporkan temuan (dry-run).
 */
class SecureCredentials extends Command
{
    protected $signature = 'petheal:secure-credentials
                            {--apply : Terapkan perubahan (default hanya laporan)}
                            {--password= : Kata sandi pengganti; bila kosong dibuat acak}
                            {--roles=super_admin,clinic_admin : Role yang kata sandinya diputar, dipisah koma}';

    protected $description = 'Ganti kata sandi default, cabut token, dan nonaktifkan akun uji';

    /** Kata sandi yang pernah dipakai seeder/dokumentasi lama. */
    private const WEAK_PASSWORDS = ['admin123', 'password', 'petheal123', '12345678'];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $fixed = 0;
        $roles = array_filter(array_map('trim', explode(',', (string) $this->option('roles'))));

        $this->info($apply ? 'Menerapkan perbaikan kredensial...' : 'Mode laporan (tambahkan --apply untuk menerapkan).');

        foreach (User::query()->orderBy('id')->get() as $user) {
            $isWeak = false;
            foreach (self::WEAK_PASSWORDS as $candidate) {
                if (Hash::check($candidate, $user->password)) {
                    $isWeak = true;
                    break;
                }
            }

            $isTestAccount = Str::endsWith(strtolower((string) $user->email), '@petheal.test')
                && $user->disabled_at === null;

            $rotatePassword = $isWeak && in_array((string) $user->role, $roles, true);

            if (! $rotatePassword && ! $isTestAccount) {
                continue;
            }

            if (! $apply) {
                $this->line(sprintf(
                    '%-32s role=%-13s %s',
                    $user->email,
                    $user->role,
                    $isTestAccount
                        ? 'AKUN UJI - akan dinonaktifkan'
                        : ($rotatePassword ? 'KATA SANDI LEMAH - akan diputar' : 'KATA SANDI LEMAH - role tidak diputar')
                ));
                $fixed++;

                continue;
            }

            $updates = [];
            $newPassword = null;

            if ($rotatePassword) {
                $newPassword = (string) ($this->option('password') ?: Str::password(18));
                $updates['password'] = Hash::make($newPassword);
            }

            if ($isTestAccount) {
                $updates['disabled_at'] = $user->disabled_at ?? now();
            }

            if ($updates === []) {
                continue;
            }

            $user->forceFill($updates)->save();
            $user->tokens()->delete();

            $this->line(sprintf(
                '%-32s %s%s',
                $user->email,
                isset($updates['password']) ? 'kata sandi diganti' : 'akun uji dinonaktifkan',
                $newPassword !== null ? ' -> '.$newPassword : ''
            ));
            $fixed++;
        }

        $this->newLine();
        $this->info($fixed === 0 ? 'Tidak ada akun dengan kata sandi lemah.' : "{$fixed} akun diperiksa/diperbaiki.");

        return self::SUCCESS;
    }
}
