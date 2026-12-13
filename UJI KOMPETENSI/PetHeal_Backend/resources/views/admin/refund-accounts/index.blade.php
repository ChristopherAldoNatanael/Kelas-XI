@extends('layouts.admin')
@section('title', __('admin.refund_accounts.page_title', ['clinic' => $clinicName ?? 'PetHeal']))
@section('header', __('admin.refund_accounts.header'))

{{--
    Peninjauan rekening refund (super_admin).
    Semua teks lewat resources/lang/{id,en}/admin.php bagian refund_accounts.
    Kode status berasal dari App\Models\UserRefundAccount; label yang dikirim
    API tetap konstanta model (dipakai APK) dan tidak diambil dari katalog ini.
--}}
@php
    // Kode → label web. Fallback ke konstanta model untuk status yang belum
    // punya kunci, supaya kode mentah tidak pernah tampil di layar.
    $statusLabel = fn (string $code, string $fallback): string => trans()->has("admin.refund_accounts.statuses.{$code}")
        ? __("admin.refund_accounts.statuses.{$code}")
        : $fallback;
@endphp

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        :title="__('admin.refund_accounts.title')"
        :eyebrow="__('admin.refund_accounts.eyebrow')"
        icon="account_balance_wallet"
        :description="__('admin.refund_accounts.description')" />

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach([
            __('admin.refund_accounts.stats.total') => $stats['total'],
            __('admin.refund_accounts.stats.pending') => $stats['pending'],
            __('admin.refund_accounts.stats.confirmed') => $stats['confirmed'],
            __('admin.refund_accounts.stats.rejected') => $stats['rejected'],
        ] as $label => $value)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold text-slate-900 dark:text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" class="flex flex-wrap items-end gap-3">
        <div class="min-w-[220px] flex-1">
            <label class="mb-1 block text-[11px] font-semibold text-slate-500" for="search">{{ __('admin.refund_accounts.search_label') }}</label>
            <input id="search" type="search" name="search" value="{{ $search }}" class="admin-input" placeholder="{{ __('admin.refund_accounts.search_placeholder') }}">
        </div>
        <div class="w-64">
            <label class="mb-1 block text-[11px] font-semibold text-slate-500" for="status">{{ __('admin.refund_accounts.status_label') }}</label>
            <select id="status" name="status" class="admin-input">
                <option value="">{{ __('admin.refund_accounts.all_statuses') }}</option>
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $statusLabel($value, $label) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="admin-btn-primary">{{ __('common.apply') }}</button>
    </form>

    <x-admin.panel :title="__('admin.refund_accounts.panel_title')" flush>
        @if($accounts->isEmpty())
            <x-admin.empty-state
                :title="__('admin.refund_accounts.empty_title')"
                icon="account_balance"
                :description="__('admin.refund_accounts.empty_description')" />
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-left">
                    <thead class="admin-table-head">
                        <tr>
                            <th scope="col">{{ __('admin.refund_accounts.columns.user') }}</th>
                            <th scope="col">{{ __('admin.refund_accounts.columns.bank') }}</th>
                            <th scope="col">{{ __('admin.refund_accounts.columns.number') }}</th>
                            <th scope="col">{{ __('admin.refund_accounts.columns.status') }}</th>
                            <th scope="col">{{ __('admin.refund_accounts.columns.created') }}</th>
                            <th scope="col" class="text-right">{{ __('admin.refund_accounts.columns.review') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach($accounts as $account)
                            <tr class="admin-table-row align-top">
                                <td>
                                    <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $account->user?->name ?? __('admin.refund_accounts.deleted_user') }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $account->user?->email }}</p>
                                </td>
                                <td class="text-xs text-slate-600 dark:text-slate-300">
                                    {{ $account->bank?->name ?? __('admin.refund_accounts.unknown_bank') }}
                                </td>
                                <td>
                                    <p class="font-mono text-xs text-slate-700 dark:text-slate-200">{{ $account->maskedNumber() }}</p>
                                    <p class="text-[11px] text-slate-500">{{ __('admin.refund_accounts.account_holder', ['name' => $account->account_holder_name]) }}</p>
                                </td>
                                <td>
                                    <x-admin.badge :label="$statusLabel($account->verification_status, $account->statusLabel())" :tone="$account->verification_status === 'admin_confirmed' ? 'primary' : ($account->verification_status === 'pending_review' ? 'amber' : 'slate')" />
                                    @if($account->is_primary)
                                        <x-admin.badge :label="__('admin.refund_accounts.primary')" tone="sky" />
                                    @endif
                                    @if($account->review_note)
                                        <p class="mt-1 max-w-[200px] text-[10px] leading-4 text-slate-500">{{ $account->review_note }}</p>
                                    @endif
                                </td>
                                <td class="text-[11px] text-slate-500">{{ format_tanggal($account->created_at, 'datetime', '—') }}</td>
                                <td class="text-right">
                                    <details class="inline-block text-left">
                                        <summary class="admin-btn-ghost cursor-pointer list-none !px-3 !py-1.5 text-xs">{{ __('admin.refund_accounts.review_action') }}</summary>
                                        <form method="POST" action="{{ route('admin.refund-accounts.review', $account) }}" class="mt-3 w-72 space-y-3 rounded-xl border border-slate-200 bg-white p-4 text-left shadow-lg dark:border-slate-700 dark:bg-slate-900">
                                            @csrf
                                            <label class="block text-[11px] font-semibold text-slate-500">{{ __('admin.refund_accounts.review_status_label') }}
                                                <select name="status" class="admin-input mt-1" required>
                                                    <option value="admin_confirmed">{{ __('admin.refund_accounts.review_options.admin_confirmed') }}</option>
                                                    <option value="rejected">{{ __('admin.refund_accounts.review_options.rejected') }}</option>
                                                    <option value="disabled">{{ __('admin.refund_accounts.review_options.disabled') }}</option>
                                                </select>
                                            </label>
                                            <label class="block text-[11px] font-semibold text-slate-500">{{ __('admin.refund_accounts.review_note_label') }}
                                                <textarea name="review_note" rows="2" maxlength="255" class="admin-input mt-1" placeholder="{{ __('admin.refund_accounts.review_note_placeholder') }}"></textarea>
                                            </label>
                                            <button type="submit" class="admin-btn-primary w-full !py-2 text-xs">{{ __('admin.refund_accounts.review_save') }}</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-800">{{ $accounts->links() }}</div>
        @endif
    </x-admin.panel>
</div>
@endsection
