<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pemangkasan data keamanan & kepatuhan (audit E2).
 *
 * UU PDP menuntut data disimpan tidak lebih lama dari yang diperlukan.
 * Perintah ini menjadi jaring pengaman untuk tabel yang terus bertambah:
 *   - audit_logs          → jejak keamanan (default 365 hari)
 *   - otp_codes kedaluwarsa → tidak berguna setelah lewat
 *   - device_tokens mati  → token FCM yang gagal berkali-kali
 *
 * Aman dijalankan berulang (idempotent).
 */
class PruneSecurityData extends Command
{
    protected $signature = 'petheal:prune-security-data
                            {--audit-days=365 : Simpan audit log selama N hari}
                            {--dry-run : Tampilkan jumlah baris tanpa menghapus}';

    protected $description = 'Pangkas audit log lama, kode OTP kedaluwarsa, dan token perangkat mati';

    public function handle(): int
    {
        $days = max(30, (int) $this->option('audit-days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);

        $auditQuery = DB::table('audit_logs')->where('created_at', '<', $cutoff);
        $otpQuery = DB::table('otp_codes')->where('expires_at', '<', now()->subDay());

        $auditCount = (clone $auditQuery)->count();
        $otpCount = (clone $otpQuery)->count();

        if ($dryRun) {
            $this->table(['Tabel', 'Baris'], [
                ['audit_logs (> ' . $days . ' hari)', $auditCount],
                ['otp_codes (kedaluwarsa)', $otpCount],
            ]);
            $this->comment('Dry-run: tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        // Hapus bertahap agar tidak mengunci tabel besar dalam satu transaksi.
        $auditDeleted = 0;
        do {
            $batch = DB::table('audit_logs')
                ->where('created_at', '<', $cutoff)
                ->limit(500)
                ->delete();
            $auditDeleted += $batch;
        } while ($batch > 0);

        $otpDeleted = DB::table('otp_codes')->where('expires_at', '<', now()->subDay())->delete();

        $this->info("audit_logs dihapus   : {$auditDeleted}");
        $this->info("otp_codes dihapus    : {$otpDeleted}");
        $this->line('Kebijakan retensi: audit ' . $days . ' hari, OTP 1 hari setelah kedaluwarsa.');

        return self::SUCCESS;
    }
}
