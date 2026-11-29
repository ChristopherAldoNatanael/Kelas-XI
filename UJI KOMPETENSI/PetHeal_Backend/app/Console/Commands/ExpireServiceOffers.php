<?php

namespace App\Console\Commands;

use App\Models\ServiceRequest;
use Illuminate\Console\Command;

/**
 * Tandai penawaran layanan yang sudah lewat masa berlaku.
 *
 * `ServiceRequest::isOfferExpired()` sudah ada sejak awal tetapi hanya dipakai
 * API untuk menghitung tombol; daftar admin tetap menampilkan penawaran mati
 * sebagai "Ditawarkan" selamanya (audit P1-14 / N-2). Command ini membuat
 * status di database ikut benar, sehingga filter daftar dan panel kesiapan
 * klinik bisa memakai satu sumber.
 */
class ExpireServiceOffers extends Command
{
    protected $signature = 'service-requests:expire-offers {--dry-run : Tampilkan tanpa mengubah data}';

    protected $description = 'Ubah status penawaran layanan yang lewat masa berlaku menjadi expired';

    public function handle(): int
    {
        $query = ServiceRequest::query()
            ->where('status', ServiceRequest::STATUS_OFFERED)
            ->whereNotNull('offer_valid_until')
            ->where('offer_valid_until', '<', now());

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("Akan kedaluwarsa: {$count} penawaran (dry run, tidak ada perubahan).");

            return self::SUCCESS;
        }

        $updated = 0;

        $query->orderBy('id')->chunkById(200, function ($requests) use (&$updated) {
            foreach ($requests as $request) {
                // Transisi diperiksa sekali lagi agar permintaan yang baru
                // diterima pasien di antara query dan update tidak ikut diubah.
                if ($request->status !== ServiceRequest::STATUS_OFFERED) {
                    continue;
                }

                $request->forceFill(['status' => ServiceRequest::STATUS_EXPIRED])->save();
                $updated++;
            }
        });

        $this->info("Penawaran ditandai kedaluwarsa: {$updated}");

        return self::SUCCESS;
    }
}
