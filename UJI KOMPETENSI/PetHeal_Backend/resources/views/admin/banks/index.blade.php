@extends('layouts.admin')
@section('title', __('admin.bank_catalog.page_title', ['clinic' => $clinicName ?? 'PetHeal']))
@section('header', __('admin.bank_catalog.header'))

{{--
    Katalog bank (super_admin).
    Semua teks tampilan lewat resources/lang/{id,en}/admin.php:
    - bank_catalog  : teks halaman & form
    - bank_categories / bank_rule_statuses : label dari kode model
    Label status di API sengaja tetap konstanta App\Models\Bank karena
    dikonsumsi APK; jangan menerjemahkan model hanya untuk halaman ini.
--}}
@php
    // Kode → label web. Fallback ke konstanta model supaya kategori/status
    // baru tidak pernah tampil sebagai kode mentah sebelum katalog diisi.
    $categoryLabel = fn (string $code, string $fallback): string => trans()->has("admin.bank_categories.{$code}")
        ? __("admin.bank_categories.{$code}")
        : $fallback;
    $ruleLabel = fn (string $code, string $fallback): string => trans()->has("admin.bank_rule_statuses.{$code}")
        ? __("admin.bank_rule_statuses.{$code}")
        : $fallback;
@endphp

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        :title="__('admin.bank_catalog.title')"
        :eyebrow="__('admin.bank_catalog.eyebrow')"
        icon="account_balance"
        :description="__('admin.bank_catalog.description')" />

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach([
            __('admin.bank_catalog.stats.total') => $stats['total'],
            __('admin.bank_catalog.stats.active') => $stats['active'],
            __('admin.bank_catalog.stats.fallback') => $stats['fallback'],
            __('admin.bank_catalog.stats.verified') => $stats['verified'],
        ] as $label => $value)
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $label }}</p>
                <p class="mt-1 text-2xl font-semibold text-slate-900 dark:text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" class="flex flex-wrap items-end gap-3">
        <div class="min-w-[220px] flex-1">
            <label class="mb-1 block text-[11px] font-semibold text-slate-500" for="search">{{ __('admin.bank_catalog.search_label') }}</label>
            <input id="search" type="search" name="search" value="{{ $search }}" class="admin-input" placeholder="{{ __('admin.bank_catalog.search_placeholder') }}">
        </div>
        <div class="w-56">
            <label class="mb-1 block text-[11px] font-semibold text-slate-500" for="category">{{ __('admin.bank_catalog.category_label') }}</label>
            <select id="category" name="category" class="admin-input">
                <option value="">{{ __('admin.bank_catalog.all_categories') }}</option>
                @foreach($categories as $value => $label)
                    <option value="{{ $value }}" @selected($category === $value)>{{ $categoryLabel($value, $label) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="admin-btn-primary">{{ __('common.apply') }}</button>
    </form>

    <x-admin.panel :title="__('admin.bank_catalog.panel_title')" flush>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] text-left">
                <thead class="admin-table-head">
                    <tr>
                        <th scope="col">{{ __('admin.bank_catalog.columns.bank') }}</th>
                        <th scope="col">{{ __('admin.bank_catalog.columns.category') }}</th>
                        <th scope="col">{{ __('admin.bank_catalog.columns.length') }}</th>
                        <th scope="col">{{ __('admin.bank_catalog.columns.rule_status') }}</th>
                        <th scope="col">{{ __('admin.bank_catalog.columns.source') }}</th>
                        <th scope="col" class="text-right">{{ __('admin.bank_catalog.columns.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($banks as $bank)
                        <tr class="admin-table-row align-top">
                            <td>
                                <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $bank->name }}</p>
                                <p class="font-mono text-[11px] text-slate-500">{{ $bank->code }}@if($bank->short_name) · {{ $bank->short_name }}@endif</p>
                            </td>
                            <td class="text-xs text-slate-600 dark:text-slate-300">{{ $categoryLabel($bank->bank_category, $bank->categoryLabel()) }}</td>
                            <td class="text-xs text-slate-600 dark:text-slate-300">
                                @if($bank->account_number_min_length === $bank->account_number_max_length)
                                    {{ __('admin.bank_length.exact', ['count' => $bank->account_number_min_length]) }}
                                @else
                                    {{ __('admin.bank_length.range', ['min' => $bank->account_number_min_length, 'max' => $bank->account_number_max_length]) }}
                                @endif
                            </td>
                            <td>
                                <x-admin.badge :label="$ruleLabel($bank->validation_rule_status, $bank->validationRuleLabel())" :tone="$bank->validation_rule_status === 'verified' ? 'primary' : 'amber'" />
                                @unless($bank->is_active)
                                    <x-admin.badge :label="__('common.inactive')" tone="slate" />
                                @endunless
                            </td>
                            <td class="max-w-[240px] text-[11px] leading-4 text-slate-500">{{ $bank->validation_source ?: '—' }}</td>
                            <td class="text-right">
                                <details class="inline-block text-left">
                                    <summary class="admin-btn-ghost cursor-pointer list-none !px-3 !py-1.5 text-xs">{{ __('admin.bank_catalog.edit') }}</summary>
                                    <div class="mt-3 w-80 rounded-xl border border-slate-200 bg-white p-4 shadow-lg dark:border-slate-700 dark:bg-slate-900">
                                        <form method="POST" action="{{ route('admin.banks.update', $bank) }}" class="space-y-3">
                                            @csrf
                                            @method('PUT')
                                            <div class="grid grid-cols-2 gap-2">
                                                <label class="text-[11px] font-semibold text-slate-500">{{ __('admin.bank_catalog.min') }}
                                                    <input type="number" name="account_number_min_length" value="{{ $bank->account_number_min_length }}" min="4" max="34" required class="admin-input mt-1">
                                                </label>
                                                <label class="text-[11px] font-semibold text-slate-500">{{ __('admin.bank_catalog.max') }}
                                                    <input type="number" name="account_number_max_length" value="{{ $bank->account_number_max_length }}" min="4" max="34" required class="admin-input mt-1">
                                                </label>
                                            </div>
                                            <label class="block text-[11px] font-semibold text-slate-500">{{ __('admin.bank_catalog.rule_status_field') }}
                                                <select name="validation_rule_status" class="admin-input mt-1">
                                                    @foreach(['fallback', 'unverified', 'verified'] as $value)
                                                        <option value="{{ $value }}" @selected($bank->validation_rule_status === $value)>{{ __('admin.bank_catalog.rule_status_options.'.$value) }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label class="block text-[11px] font-semibold text-slate-500">{{ __('admin.bank_catalog.source_field') }}
                                                <input type="text" name="validation_source" value="{{ $bank->validation_source }}" maxlength="255" class="admin-input mt-1">
                                            </label>
                                            <label class="block text-[11px] font-semibold text-slate-500">{{ __('admin.bank_catalog.sort_order') }}
                                                <input type="number" name="sort_order" value="{{ $bank->sort_order }}" min="0" max="65000" class="admin-input mt-1">
                                            </label>
                                            <label class="flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                                                <input type="checkbox" name="is_active" value="1" {{ $bank->is_active ? 'checked' : '' }} class="h-3.5 w-3.5 rounded border-slate-300 text-primary">
                                                {{ __('admin.bank_catalog.active_in_app') }}
                                            </label>
                                            <p class="text-[10px] leading-4 text-slate-400">{{ __('admin.bank_catalog.verified_hint') }}</p>
                                            <button type="submit" class="admin-btn-primary w-full !py-2 text-xs">{{ __('admin.bank_catalog.save') }}</button>
                                        </form>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-3 dark:border-slate-800">{{ $banks->links() }}</div>
    </x-admin.panel>
</div>
@endsection
