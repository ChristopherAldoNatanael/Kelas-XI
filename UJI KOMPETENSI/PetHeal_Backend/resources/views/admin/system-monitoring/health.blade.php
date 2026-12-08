@extends('layouts.admin')

@section('title', __('admin.monitoring.health_page_title') . ' — PetHeal Admin')
@section('header', __('admin.monitoring.health_page_title'))

@section('content')
<div class="space-y-5" data-monitoring-page>
    @include('admin.system-monitoring.partials.head', [
        'active' => 'health',
        'lastSynced' => null,
        'fromCache' => false,
        'environment' => $environment,
        'period' => $period,
        'environments' => $environments,
        'periods' => $periods,
        'configured' => $configured,
        'sentryProjectUrl' => $sentryProjectUrl,
    ])

    @if(! $configured)
        @include('admin.system-monitoring.partials.setup', ['setup' => $setup])
    @endif

    @if($runtime['maintenance'])
        <div class="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 dark:border-amber-900/60 dark:bg-amber-900/20">
            <span class="material-symbols-outlined text-[20px] text-amber-600 dark:text-amber-400" aria-hidden="true">construction</span>
            <p class="text-xs font-semibold text-amber-800 dark:text-amber-300">{{ __('admin.monitoring.health_maintenance') }}</p>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">
        {{-- Pemeriksaan runtime --}}
        <x-admin.panel :title="__('admin.monitoring.health_local')" class="xl:col-span-2" flush>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach($checks as $check)
                    <li class="flex flex-col gap-1 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="material-symbols-outlined mt-0.5 text-[19px] {{ $check['ok'] ? 'text-emerald-500' : 'text-rose-500' }}"
                                  aria-hidden="true">{{ $check['ok'] ? 'check_circle' : 'error' }}</span>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $check['label'] }}</p>
                                @if($check['note'])
                                    <p class="mt-0.5 truncate text-[11px] text-slate-500" title="{{ $check['note'] }}">{{ $check['note'] }}</p>
                                @endif
                            </div>
                        </div>
                        <div class="ml-8 flex flex-shrink-0 items-center gap-2 sm:ml-0">
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">{{ $check['value'] }}</span>
                            <x-admin.badge
                                :label="$check['ok'] ? __('admin.monitoring.health_ok') : __('admin.monitoring.health_fail')"
                                :tone="$check['ok'] ? 'primary' : 'rose'"
                                dot />
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-admin.panel>

        {{-- Informasi runtime --}}
        <x-admin.panel :title="__('admin.monitoring.health_runtime')" flush>
            <dl class="divide-y divide-slate-100 text-xs dark:divide-slate-800">
                @foreach([
                    'Environment' => $runtime['environment'],
                    'PHP' => $runtime['php'],
                    'Laravel' => $runtime['laravel'],
                    __('admin.monitoring.health_debug') => $runtime['debug'] ? __('admin.monitoring.health_debug_on') : __('admin.monitoring.health_debug_off'),
                    'Timezone' => $runtime['timezone'],
                    __('admin.monitoring.health_traces') => number_format((float) $runtime['sdk']['traces_sample_rate'] * 100, 1, ',', '.') . '%',
                    __('admin.monitoring.health_release') => $runtime['sdk']['release'] ?: '—',
                ] as $label => $value)
                    <div class="flex items-start justify-between gap-3 px-5 py-2.5">
                        <dt class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ $label }}</dt>
                        <dd class="min-w-0 break-all text-right font-mono text-[11px] font-semibold {{ $label === __('admin.monitoring.health_debug') && $runtime['debug'] ? 'text-amber-600 dark:text-amber-400' : 'text-slate-700 dark:text-slate-200' }}">
                            {{ $value }}
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-admin.panel>
    </div>

    {{-- Konfigurasi monitoring --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <x-admin.panel :title="__('admin.monitoring.health_sdk')" :subtitle="__('admin.monitoring.description')">
            <dl class="space-y-3 text-xs">
                @foreach([
                    [__('admin.monitoring.health_backend_dsn'), $runtime['sdk']['backend_dsn']],
                    [__('admin.monitoring.health_frontend_dsn'), $runtime['sdk']['frontend_dsn']],
                    [__('admin.monitoring.health_api'), $runtime['sdk']['api']],
                ] as [$label, $enabled])
                    <div class="flex items-center justify-between gap-3">
                        <dt class="font-semibold text-slate-600 dark:text-slate-300">{{ $label }}</dt>
                        <dd>
                            <x-admin.badge
                                :label="$enabled ? __('admin.monitoring.health_enabled') : __('admin.monitoring.health_disabled')"
                                :tone="$enabled ? 'primary' : 'amber'"
                                dot />
                        </dd>
                    </div>
                @endforeach
            </dl>

            <div class="mt-4 rounded-lg border border-slate-100 bg-slate-50/60 px-3 py-2.5 text-[11px] leading-5 text-slate-500 dark:border-slate-800 dark:bg-slate-950/40">
                {{ __('admin.monitoring.api_error_hint') }}
            </div>
        </x-admin.panel>

        <x-admin.panel :title="__('admin.monitoring.setup_title')" flush>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach($setup as $item)
                    <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                        <div class="flex min-w-0 items-center gap-2">
                            <span class="material-symbols-outlined text-[16px] {{ $item['ok'] ? 'text-emerald-500' : 'text-slate-300 dark:text-slate-600' }}"
                                  aria-hidden="true">{{ $item['ok'] ? 'check_circle' : 'radio_button_unchecked' }}</span>
                            <span class="font-mono text-[11px] font-semibold text-slate-700 dark:text-slate-200">{{ $item['label'] }}</span>
                        </div>
                        <span class="text-[10px] font-bold uppercase tracking-wider {{ $item['ok'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                            {{ $item['ok'] ? __('admin.monitoring.setup_ready') : __('admin.monitoring.setup_missing') }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-admin.panel>
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/system-monitoring.js')
@endpush
