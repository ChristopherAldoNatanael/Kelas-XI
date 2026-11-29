<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Pemberitahuan ke super admin bahwa ada permintaan akses admin baru.
 *
 * Sebelumnya tidak ada notifikasi apa pun: permintaan bisa menggantung tanpa
 * batas, sementara halaman login menjanjikan "diverifikasi < 24 jam". Email ini
 * melengkapi notifikasi dalam panel (lonceng) supaya permintaan tidak diam.
 */
class NewClinicJoinRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $requesterName,
        public string $requesterEmail,
        public string $clinicName,
        public string $requestType,
        public string $reviewUrl,
    ) {
    }

    public function build()
    {
        return $this
            ->subject("PetHeal: permintaan akses admin baru — {$this->clinicName}")
            ->view('emails.new-join-request')
            ->text('emails.new-join-request-text')
            ->with([
                'requesterName' => $this->requesterName,
                'requesterEmail' => $this->requesterEmail,
                'clinicName' => $this->clinicName,
                'requestType' => $this->requestType,
                'reviewUrl' => $this->reviewUrl,
            ]);
    }
}
