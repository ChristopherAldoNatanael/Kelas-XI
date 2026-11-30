<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    /**
     * Membuat akun admin awal.
     *
     * Kata sandi TIDAK lagi ditulis di kode. Seeder lama memakai `admin123`
     * dan kata sandi itu ikut terbawa ke database demo, sehingga siapa pun yang
     * membaca repositori dapat masuk sebagai admin. Sekarang kata sandi diambil
     * dari env `SEED_ADMIN_PASSWORD` bila ada; jika tidak, dibuat acak dan
     * ditampilkan sekali di console.
     */
    public function run(): void
    {
        $password = (string) env('SEED_ADMIN_PASSWORD', '');

        if ($password === '') {
            $password = Str::password(18);
        }

        User::updateOrCreate(
            ['email' => 'admin@petheal.com'],
            [
                'name' => 'Administrator',
                'password' => Hash::make($password),
                'role' => 'super_admin',
                'firebase_uid' => null,
                'phone' => '081234567890',
            ]
        );

        $this->command->warn('Akun admin awal: admin@petheal.com');
        $this->command->warn('Kata sandi (simpan sekarang, tidak ditampilkan lagi): '.$password);
    }
}
