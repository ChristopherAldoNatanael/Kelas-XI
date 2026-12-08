@extends('layouts.admin')

@section('title', __('admin.monitoring.releases_title') . ' — PetHeal Admin')
@section('header', __('admin.monitoring.releases_title'))

@php
    $result = $releases['result'];
    $items = $releases['items'];
    $crashFree = $releaseHealth['crash_free_sessions'] ?? null;

    $fmt = function ($value, string $format = 'd M Y H:i') {
        if (! $value) {
            return '—';
        }
        try {
            return \Illuminate\Support\Carbon::parse($value)->locale(app()->getLocale())->translatedFormat($format);
        } catch (\Throwable $e) {
            return '—';
        }
    };
@endphp

@section('content')
<div class="space-y-5" data-monitoring-page>
    @include('admin.system-monitoring.partials.head', [
        'active' => 'releases',
        'lastSynced' => $result->fetchedAt,
        'fromCache' => $result->fromCache,
        'environment' => $environment,
        'period' => $period,
        'environments' => $environments,
        'periods' => $periods,
        'configured' => $configured,
        'sentryProjectUrl' => $sentryProjectUrl,
    ])

    @if(! $configured)
        @include('admin.system-monitoring.partials.setup', ['setup' => $setup])
    @elseif(! $releases['available'])
        @include('admin.system-monitoring.partials.api-error', ['api' => [
            'ok' => false,
            'status' => $result->status,
            'status_code' => $result->statusCode,
            'message' => $result->message,
            'retry_after' => $result->retryAfter,
        ]])
    @else
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
            <x-admin.panel class="lg:col-span-2" :title="__('admin.monitoring.releases_title')" :subtitle="__('admin.monitoring.releases_desc')">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] {{ $configuredRelease ? 'text-emerald-500' : 'text-amber-500' }}" aria-hidden="true">
                        {{ $configuredRelease ? 'verified' : 'warning' }}
                    </span>
                    <p class="text-xs text-slate-600 dark:text-slate-300">
                        {{ $configuredRelease
                            ? __('admin.monitoring.releases_config', ['release' => $configuredRelease])
                            : __('admin.monitoring.releases_config_none') }}
                    </p>
                </div>
                <p class="mt-2 font-mono text-[11px] text-slate-500">
                    SENTRY_RELEASE={{ $configuredRelease ?: '—' }}
                </p>
            </x-admin.panel>

            <x-admin.panel :title="__('admin.monitoring.releases_health_title')" :subtitle="__('admin.monitoring.releases_health_hint')">
                @if($crashFree !== null)
                    <p class="text-3xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white">{{ number_format($crashFree, 2, ',', '.') }}%</p>
                    <p class="mt-1 text-[11px] text-slate-500">
                        {{ __('admin.monitoring.perf_sessions') }}: {{ number_format((int) $releaseHealth['sessions'], 0, ',', '.') }}
                    </p>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                        <div class="h-full rounded-full {{ $crashFree >= 99 ? 'bg-emerald-500' : ($crashFree >= 95 ? 'bg-amber-500' : 'bg-rose-500') }}"
                             style="width: {{ max(2, min(100, round($crashFree, 1))) }}%"></div>
                    </div>
                @else
                    <p class="py-6 text-center text-xs text-slate-500">{{ __('admin.monitoring.perf_health_unavailable') }}</p>
                @endif
            </x-admin.panel>
        </div>

        <x-admin.panel flush>
            @if(count($items) > 0)
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left">
                        <thead class="admin-table-head">
                            <tr>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.releases_col_version') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.releases_col_created') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.releases_col_released') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.releases_col_new') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.releases_col_commits') }}</th>
                                <th scope="col" class="px-5 py-3 text-right">{{ __('admin.monitoring.open_sentry') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                            @foreach($items as $release)
                                <tr class="admin-table-row">
                                    <td class="px-5 py-3">
                                        <p class="font-mono text-xs font-semibold text-slate-800 dark:text-slate-100">{{ $release['version'] }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-500">{{ $fmt($release['date_created']) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-500">{{ $fmt($release['date_released']) }}</td>
                                    <td class="px-5 py-3">
                                        @if($release['new_groups'] > 0)
                                            <x-admin.badge :label="(string) $release['new_groups']" tone="rose" dot />
                                        @else
                                            <span class="text-xs tabular-nums text-slate-500">0</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-xs tabular-nums text-slate-600 dark:text-slate-300">{{ number_format($release['commit_count'], 0, ',', '.') }}</td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ $release['url'] }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-primary dark:hover:bg-slate-800"
                                           aria-label="{{ __('admin.monitoring.open_sentry') }}">
                                            <span class="material-symbols-outlined text-[17px]" aria-hidden="true">open_in_new</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-admin.empty-state
                    :title="__('admin.monitoring.releases_empty')"
                    icon="rocket_launch"
                    :description="__('admin.monitoring.releases_config_none')" />
            @endif
        </x-admin.panel>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/system-monitoring.js')
@endpush
