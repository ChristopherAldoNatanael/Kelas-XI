<?php

namespace App\Mail;

use App\Support\VerificationMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Pengingat melengkapi kredensial pembayaran online.
 *
 * Klinik bisa beroperasi berbulan-bulan tanpa Midtrans sehingga pasien gagal
 * membayar DP (audit P1-13). Pengingat dikirim maksimal dua kali per klinik
 * oleh command `clinics:remind-payment-setup`.
 */
class PaymentSetupReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $clinicName,
        public ?string $recipientName = null,
        public int $bookingCount = 0,
        public string $setupUrl = '',
    ) {
    }

    public function build()
    {
        $name = trim((string) $this->recipientName);
        $greeting = $name !== '' ? 'Halo ' . $name . ',' : 'Halo,';

        $mailable = $this
            ->subject('PetHeal: aktifkan pembayaran online di ' . $this->clinicName)
            ->view('emails.payment-setup-reminder')
            ->text('emails.payment-setup-reminder-text')
            ->with(['greeting' => $greeting]);

        return VerificationMailer::applyTo($mailable);
    }
}
