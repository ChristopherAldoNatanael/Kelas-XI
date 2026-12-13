<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Katalog bank Indonesia (lokal).
 *
 * `validation_rule_status` menjelaskan seberapa kuat aturan panjang nomor:
 * - `verified`  : panjang resmi diketahui dan dicatat sumbernya;
 * - `unverified`: ada rujukan tetapi belum terverifikasi;
 * - `fallback`  : memakai kebijakan format internal PetHeal (bukan aturan bank).
 *
 * Sistem ini TIDAK pernah menyatakan rekening aktif atau nama pemilik cocok
 * dengan data bank.
 */
class Bank extends Model
{
    public const CATEGORY_BUMN = 'bumn';

    public const CATEGORY_SWASTA = 'swasta_nasional';

    public const CATEGORY_BPD = 'bpd';

    public const CATEGORY_SYARIAH = 'syariah';

    public const CATEGORY_ASING = 'asing';

    public const CATEGORY_DIGITAL = 'digital';

    public const CATEGORY_EWALLET = 'ewallet';

    public const RULE_VERIFIED = 'verified';

    public const RULE_UNVERIFIED = 'unverified';

    public const RULE_FALLBACK = 'fallback';

    public const CATEGORY_LABELS = [
        self::CATEGORY_BUMN => 'Bank BUMN',
        self::CATEGORY_SWASTA => 'Bank swasta nasional',
        self::CATEGORY_BPD => 'Bank pembangunan daerah',
        self::CATEGORY_SYARIAH => 'Bank syariah',
        self::CATEGORY_ASING => 'Bank asing',
        self::CATEGORY_DIGITAL => 'Bank digital',
        self::CATEGORY_EWALLET => 'Dompet digital',
    ];

    protected $fillable = [
        'code',
        'name',
        'short_name',
        'bank_category',
        'account_number_min_length',
        'account_number_max_length',
        'validation_rule_status',
        'validation_source',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'account_number_min_length' => 'integer',
        'account_number_max_length' => 'integer',
        'sort_order' => 'integer',
    ];

    public function refundAccounts(): HasMany
    {
        return $this->hasMany(UserRefundAccount::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'like', $like)
                ->orWhere('short_name', 'like', $like)
                ->orWhere('code', 'like', $like);
        });
    }

    public function scopeOfCategory(Builder $query, ?string $category): Builder
    {
        return $category ? $query->where('bank_category', $category) : $query;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->bank_category] ?? 'Bank';
    }

    /** Label aturan yang jujur untuk ditampilkan di aplikasi & admin. */
    public function validationRuleLabel(): string
    {
        return match ($this->validation_rule_status) {
            self::RULE_VERIFIED => 'Aturan panjang terverifikasi',
            self::RULE_UNVERIFIED => 'Aturan panjang belum terverifikasi',
            default => 'Kebijakan format internal PetHeal',
        };
    }

    public function usesFallbackRule(): bool
    {
        return $this->validation_rule_status !== self::RULE_VERIFIED;
    }

    /** Apakah nomor berada dalam batas yang dikonfigurasi untuk bank ini. */
    public function acceptsLength(int $length): bool
    {
        return $length >= $this->account_number_min_length
            && $length <= $this->account_number_max_length;
    }

    public function lengthLabel(): string
    {
        if ($this->account_number_min_length === $this->account_number_max_length) {
            return $this->account_number_min_length.' digit';
        }

        return $this->account_number_min_length.'–'.$this->account_number_max_length.' digit';
    }
}
