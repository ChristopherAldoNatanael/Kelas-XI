<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Services\AuditTrailService;
use Illuminate\Http\Request;

/**
 * Katalog bank lokal — khusus super_admin (rute dijaga middleware).
 *
 * Admin dapat mengubah batas panjang, status aturan, sumber, dan aktivasi.
 * Perubahan dicatat di audit log tanpa memuat data rekening pengguna.
 */
class BankController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $category = (string) $request->query('category', '');

        $banks = Bank::query()
            ->search($search)
            ->ofCategory($category ?: null)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.banks.index', [
            'banks' => $banks,
            'search' => $search,
            'category' => $category,
            'categories' => Bank::CATEGORY_LABELS,
            'stats' => [
                'total' => Bank::count(),
                'active' => Bank::where('is_active', true)->count(),
                'fallback' => Bank::where('validation_rule_status', Bank::RULE_FALLBACK)->count(),
                'verified' => Bank::where('validation_rule_status', Bank::RULE_VERIFIED)->count(),
            ],
        ]);
    }

    public function update(Request $request, Bank $bank, AuditTrailService $audit)
    {
        $data = $request->validate([
            'account_number_min_length' => ['required', 'integer', 'min:4', 'max:34'],
            'account_number_max_length' => ['required', 'integer', 'min:4', 'max:34', 'gte:account_number_min_length'],
            'validation_rule_status' => ['required', 'in:verified,unverified,fallback'],
            'validation_source' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ], [
            'account_number_min_length.*' => __('admin.bank_catalog.validation.min_invalid'),
            'account_number_max_length.gte' => __('admin.bank_catalog.validation.max_gte'),
            'validation_rule_status.in' => __('admin.bank_catalog.validation.rule_unknown'),
        ]);

        $before = $bank->only([
            'account_number_min_length', 'account_number_max_length',
            'validation_rule_status', 'is_active',
        ]);

        $bank->fill([
            'account_number_min_length' => $data['account_number_min_length'],
            'account_number_max_length' => $data['account_number_max_length'],
            'validation_rule_status' => $data['validation_rule_status'],
            'validation_source' => $data['validation_source'] ?? null,
            'is_active' => $request->boolean('is_active'),
            'sort_order' => $data['sort_order'] ?? $bank->sort_order,
        ])->save();

        $audit->record(
            action: 'bank_catalog.update',
            model: $bank,
            actor: $request->user(),
            result: 'allowed',
            reason: 'Ubah aturan validasi bank',
            metadata: [
                'before' => $before,
                'after' => $bank->only(array_keys($before)),
            ],
        );

        return back()->with('success', __('admin.bank_catalog.saved', ['name' => $bank->name]));
    }
}
