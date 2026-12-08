<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom keamanan akun (audit SECURITY_GAPS.md).
 *
 * two_factor_secret         — kunci TOTP (terenkripsi lewat cast 'encrypted').
 * two_factor_confirmed_at   — kapan admin menyelesaikan pendaftaran 2FA.
 * password_policy_version   — versi kebijakan kata sandi saat sandi terakhir
 *                             diubah. Akun lama bernilai 0, sehingga dipaksa
 *                             mengganti sandi sekali setelah rilis ini.
 * last_login_ip             — dipakai untuk memberi tahu "login dari perangkat
 *                             baru" dan untuk menelusuri insiden.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->after('password');
            }
            if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            }
            if (! Schema::hasColumn('users', 'password_policy_version')) {
                $table->unsignedTinyInteger('password_policy_version')
                    ->default(0)
                    ->after('two_factor_confirmed_at');
            }
            if (! Schema::hasColumn('users', 'last_login_ip')) {
                $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['two_factor_secret', 'two_factor_confirmed_at', 'password_policy_version', 'last_login_ip'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
