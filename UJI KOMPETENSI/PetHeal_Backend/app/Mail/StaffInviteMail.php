<?php

namespace App\Mail;

use App\Support\VerificationMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Undangan akun staf klinik (bukan pasien, bukan dokter).
 *
 * Sama seperti undangan portal dokter: tautan ber-token, 60 menit, sekali
 * pakai. Ini yang membuat pemilik klinik bisa menambah resepsionis atau admin
 * kedua tanpa menunggu super admin.
 */
class StaffInviteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $activationUrl,
        public string $clinicName,
        public ?string $recipientName = null,
        public string $roleLabel = 'Staf klinik',
        public int $validMinutes = 60,
        public ?string $invitedByName = null,
    ) {
    }

    public function build()
    {
        $name = trim((string) $this->recipientName);
        $greeting = $name !== '' ? 'Halo ' . $name . ',' : 'Halo,';

        $mailable = $this
            ->subject("PetHeal: undangan akses panel — {$this->clinicName}")
            ->view('emails.staff-invite')
            ->text('emails.staff-invite-text')
            ->with([
                'greeting' => $greeting,
                'validMinutes' => $this->validMinutes,
            ]);

        return VerificationMailer::applyTo($mailable);
    }
}
