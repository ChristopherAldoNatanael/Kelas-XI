<?php

namespace App\Services;

use App\Models\Medicine;
use Illuminate\Support\Collection;

/**
 * Pencarian obat untuk form resep (autocomplete "ketik nama obat").
 *
 * Kenapa endpoint terpisah, bukan mengirim seluruh stok ke browser: klinik
 * besar bisa punya ratusan obat aktif, dan mengirim semuanya ke setiap form
 * rekam medis membuat halaman berat serta membocorkan daftar stok yang tidak
 * dipakai. Pencarian dibatasi klinik pemanggil dan hanya mengembalikan
 * maksimal 50 baris.
 */
class MedicineSearchService
{
    public const DEFAULT_LIMIT = 20;

    public const MAX_LIMIT = 50;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(int $clinicId, string $term, int $limit = self::DEFAULT_LIMIT): array
    {
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $term = trim($term);

        $query = Medicine::query()
            ->where('clinic_id', $clinicId)
            ->where('is_active', true)
            ->whereNull('disposed_at');

        if ($term !== '') {
            $like = '%'.$this->escapeLike($term).'%';
            $prefix = $this->escapeLike($term).'%';

            $query->where(function ($inner) use ($like) {
                $inner->where('name', 'like', $like)
                    ->orWhere('manufacturer', 'like', $like)
                    ->orWhere('drug_class', 'like', $like)
                    ->orWhere('registration_number', 'like', $like);
            });

            // Nama yang diawali kata kunci tampil lebih dulu — jauh lebih cepat
            // dipakai saat dokter mengetik tiga huruf pertama.
            $query->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$prefix]);
        }

        return $query
            ->withCount('batches')
            ->withSum(['batches as dispensable_stock' => function ($batch) {
                $batch->withAvailableStock()->notExpired();
            }], 'stock')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Medicine $medicine) => $this->payload($medicine))
            ->all();
    }

    /**
     * Data satu obat untuk baris resep yang sudah tersimpan (mode edit).
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    public function byIds(int $clinicId, array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        if ($ids === []) {
            return collect();
        }

        return Medicine::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('id', $ids)
            ->withCount('batches')
            ->withSum(['batches as dispensable_stock' => function ($batch) {
                $batch->withAvailableStock()->notExpired();
            }], 'stock')
            ->get()
            ->map(fn (Medicine $medicine) => $this->payload($medicine))
            ->keyBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Medicine $medicine): array
    {
        // Samakan dengan Medicine::dispensableStock(): obat lama tanpa baris
        // batch memakai stok level obat, obat dengan batch memakai batch yang
        // belum kedaluwarsa. Tanpa ini form bisa menampilkan "stok habis"
        // untuk obat yang justru masih bisa diresepkan.
        $batchStock = (float) ($medicine->getAttribute('dispensable_stock') ?? 0);
        $hasBatches = (int) ($medicine->getAttribute('batches_count') ?? 0) > 0;

        $dispensable = $hasBatches
            ? $batchStock
            : ($medicine->isExpired() ? 0.0 : (float) $medicine->stock);

        $expiry = $medicine->expiry_date?->format('Y-m-d');

        return [
            'id' => (int) $medicine->id,
            'name' => (string) $medicine->name,
            'unit' => (string) ($medicine->unit ?? ''),
            'form' => $medicine->form,
            'drug_class' => $medicine->drug_class,
            'is_antibiotic' => (bool) $medicine->is_antibiotic,
            'price' => (float) $medicine->price,
            'stock' => (float) $medicine->stock,
            'dispensable_stock' => round(max(0, $dispensable), 2),
            'available' => $dispensable > 0,
            'expiry_date' => $expiry,
            'withdrawal_period' => $medicine->withdrawal_period,
        ];
    }

    /**
     * Netralkan wildcard LIKE dari input pengguna agar `%` dan `_` tidak
     * berubah menjadi pencarian seluruh stok.
     */
    private function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term);
    }
}
