<?php

namespace App\Console\Commands;

use App\Mail\PaymentSetupReminderMail;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Clinic;
use App\Models\ClinicPaymentAccount;
use App\Models\User;
use App\Services\PaymentAccountResolver;
use App\Support\VerificationMailer;
use Illuminate\Console\Command;

/**
 * Ingatkan klinik yang menerima booking tetapi belum mengaktifkan pembayaran
 * online.
 *
 * Aturan: maksimal DUA pengingat per klinik seumur hidup, jeda minimal 3 hari.
 * Batas ini disimpan sebagai audit log (`clinic.payment_reminder`) sehingga
 * tidak butuh kolom baru dan tetap bisa ditelusuri. Klinik yang memang hanya
 * menerima pembayaran di tempat tidak dipaksa — email terakhir menjelaskan
 * bahwa pengingat boleh diabaikan.
 */
class RemindPaymentSetup extends Command
{
    protected $signature = 'clinics:remind-payment-setup {--dry-run : Tampilkan tanpa mengirim email}';

    protected $description = 'Kirim pengingat ke klinik yang belum mengaktifkan pembayaran online';

    private const MAX_REMINDERS = 2;

    private const MIN_DAYS_BETWEEN = 3;

    public function handle(): int
    {
        $candidates = Clinic::query()
            ->where('is_active', true)
            ->whereHas('bookings')
            ->withCount('bookings')
            ->orderBy('id')
            ->get();

        $sent = 0;
        $skipped = 0;

        foreach ($candidates as $clinic) {
            $status = ClinicPaymentAccount::where('clinic_id', $clinic->id)->value('status');

            if ($status === ClinicPaymentAccount::STATUS_ACTIVE) {
                continue;
            }

            // Klinik yang belum punya akun sendiri TETAPI akun pusat (demo)
            // tersedia sudah bisa menerima pembayaran online — tidak perlu
            // dikejar untuk setup. Pengingat hanya untuk klinik yang benar-benar
            // tidak punya jalur pembayaran online.
            if ($status !== ClinicPaymentAccount::STATUS_PENDING_VERIFICATION
                && app(PaymentAccountResolver::class)->centralFallbackUsable()) {
                $skipped++;

                continue;
            }

            $history = AuditLog::query()
                ->where('clinic_id', $clinic->id)
                ->where('action', 'clinic.payment_reminder')
                ->latest('id')
                ->get();

            if ($history->count() >= self::MAX_REMINDERS) {
                $skipped++;

                continue;
            }

            if ($history->isNotEmpty() && $history->first()->created_at->gt(now()->subDays(self::MIN_DAYS_BETWEEN))) {
                $skipped++;

                continue;
            }

            // Pastikan ada data booking yang cukup baru (klinik masih beroperasi).
            $recentBookings = Booking::where('clinic_id', $clinic->id)
                ->where('created_at', '>=', now()->subDays(30))
                ->count();

            if ($recentBookings === 0) {
                $skipped++;

                continue;
            }

            $recipients = User::query()
                ->where('clinic_id', $clinic->id)
                ->where('role', 'clinic_admin')
                ->whereNull('disabled_at')
                ->get(['id', 'name', 'email']);

            if ($recipients->isEmpty()) {
                $skipped++;

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("[dry-run] {$clinic->name} → {$recipients->count()} admin, {$clinic->bookings_count} booking.");

                continue;
            }

            $delivered = false;

            foreach ($recipients as $recipient) {
                $ok = VerificationMailer::send(
                    $recipient->email,
                    new PaymentSetupReminderMail(
                        clinicName: $clinic->name,
                        recipientName: $recipient->name,
                        bookingCount: (int) $clinic->bookings_count,
                        setupUrl: route('admin.payment-settings.index'),
                    ),
                    ['clinic_id' => $clinic->id, 'tujuan' => 'pengingat_pembayaran']
                );

                $delivered = $delivered || $ok;
            }

            if ($delivered) {
                AuditLog::create([
                    'user_id' => null,
                    'clinic_id' => $clinic->id,
                    'action' => 'clinic.payment_reminder',
                    'model_type' => Clinic::class,
                    'model_id' => $clinic->id,
                    'description' => 'Pengingat melengkapi pembayaran online dikirim ke admin klinik.',
                ]);
                $sent++;
            }
        }

        $this->info("Pengingat terkirim: {$sent}. Dilewati: {$skipped}.");

        return self::SUCCESS;
    }
}
