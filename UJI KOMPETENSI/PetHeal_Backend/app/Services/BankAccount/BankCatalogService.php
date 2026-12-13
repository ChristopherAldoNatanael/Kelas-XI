<?php

namespace App\Services\BankAccount;

use App\Models\Bank;
use Illuminate\Database\Eloquent\Collection;

/**
 * Akses katalog bank lokal. Daftar bank berasal dari tabel `banks`, sehingga
 * bank baru tidak memerlukan rilis ulang APK.
 */
class BankCatalogService
{
    /**
     * @return Collection<int, Bank>
     */
    public function active(?string $search = null, ?string $category = null): Collection
    {
        return Bank::query()
            ->active()
            ->search($search)
            ->ofCategory($category)
            ->get();
    }

    public function findActiveByCode(string $code): ?Bank
    {
        return Bank::query()->where('code', $code)->where('is_active', true)->first();
    }

    public function findById(?int $id): ?Bank
    {
        return $id ? Bank::query()->find($id) : null;
    }

    /**
     * Ringkasan kebijakan validasi untuk ditampilkan di aplikasi.
     *
     * @return array<string, mixed>
     */
    public function policy(): array
    {
        return [
            'official_bank_verification' => false,
            'fallback_min_length' => (int) config('refund_account.fallback_min_length', 6),
            'fallback_max_length' => (int) config('refund_account.fallback_max_length', 20),
            'note' => 'PetHeal hanya memeriksa format dan panjang nomor sesuai aturan yang dikonfigurasi. '
                .'PetHeal tidak dapat memastikan rekening aktif atau nama pemilik terdaftar di bank.',
        ];
    }
}
