@extends('layouts.admin')

@section('title', __('admin.monitoring.perf_title') . ' — PetHeal Admin')
@section('header', __('admin.monitoring.perf_title'))

@php
    $result = $performance['result'];
    $rows = $performance['rows'];
    $maxP95 = collect($rows)->max('p95_ms') ?: 0;

    $healthTone = 'slate';
    $crashFree = $releaseHealth['crash_free_sessions'] ?? null;
    if ($crashFree !== null) {
        $healthTone = $crashFree >= 99 ? 'primary' : ($crashFree >= 95 ? 'amber' : 'rose');
    }
@endphp

@section('content')
<div class="space-y-5" data-monitoring-page>
    @include('admin.system-monitoring.partials.head', [
        'active' => 'performance',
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
    @elseif(! $performance['available'])
        @include('admin.system-monitoring.partials.api-error', ['api' => [
            'ok' => false,
            'status' => $result->status,
            'status_code' => $result->statusCode,
            'message' => $result->message,
            'retry_after' => $result->retryAfter,
        ]])
        <x-admin.empty-state
            :title="__('admin.monitoring.perf_unavailable')"
            icon="speed"
            :description="__('admin.monitoring.perf_unavailable')" />
    @else
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
            <x-admin.panel :title="__('admin.monitoring.perf_crashfree')" :subtitle="__('admin.monitoring.releases_health_hint')">
                @if($crashFree !== null)
                    <div class="flex items-end gap-2">
                        <span class="text-3xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white">{{ number_format($crashFree, 2, ',', '.') }}%</span>
                        <x-admin.badge :label="__('admin.monitoring.perf_sessions') . ' · ' . number_format((int) $releaseHealth['sessions'], 0, ',', '.')" :tone="$healthTone" />
                    </div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                        <div class="h-full rounded-full {{ $healthTone === 'primary' ? 'bg-emerald-500' : ($healthTone === 'amber' ? 'bg-amber-500' : 'bg-rose-500') }}"
                             style="width: {{ max(2, min(100, round($crashFree, 1))) }}%"></div>
                    </div>
                    <p class="mt-2 text-[11px] text-slate-500">
                        {{ number_format((int) ($releaseHealth['crashed'] ?? 0), 0, ',', '.') }} crashed ·
                        {{ number_format((int) ($releaseHealth['abnormal'] ?? 0), 0, ',', '.') }} abnormal
                    </p>
                @else
                    <p class="py-6 text-center text-xs text-slate-500">{{ __('admin.monitoring.perf_health_unavailable') }}</p>
                @endif
            </x-admin.panel>

            <x-admin.panel :title="__('admin.monitoring.health_sdk')" :subtitle="__('admin.monitoring.perf_dataset', ['dataset' => $performance['dataset'] ?? '—'])">
                <div class="space-y-3">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.health_traces') }}</p>
                        <p class="mt-1 text-lg font-bold tabular-nums text-slate-900 dark:text-white">
                            {{ number_format((float) $tracesSampleRate * 100, 1, ',', '.') }}%
                        </p>
                    </div>
                    <p class="text-[11px] leading-5 {{ (float) $tracesSampleRate > 0 ? 'text-slate-500' : 'text-amber-600 dark:text-amber-400' }}">
                        {{ (float) $tracesSampleRate > 0
                            ? __('admin.monitoring.perf_traces_on', ['rate' => number_format((float) $tracesSampleRate * 100, 1, ',', '.')])
                            : __('admin.monitoring.perf_traces_off') }}
                    </p>
                </div>
            </x-admin.panel>

            <x-admin.panel :title="__('admin.monitoring.environment_title')" :subtitle="__('admin.monitoring.period_' . $period)">
                <div class="flex flex-wrap gap-2">
                    @foreach($environments as $env)
                        <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold
                                     {{ $env === $environment
                                            ? 'border-primary/30 bg-primary/10 text-primary dark:bg-primary/20'
                                            : 'border-slate-200 bg-white text-slate-500 dark:border-slate-700 dark:bg-slate-900' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $env === $environment ? 'bg-primary' : 'bg-slate-300' }}" aria-hidden="true"></span>
                            {{ $env }}
                        </span>
                    @endforeach
                </div>
                <p class="mt-3 text-[11px] leading-5 text-slate-500">{{ __('admin.monitoring.perf_desc') }}</p>
            </x-admin.panel>
        </div>

        <x-admin.panel :title="__('admin.monitoring.perf_title')" :subtitle="__('admin.monitoring.perf_desc')" flush>
            @if(count($rows) > 0)
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-left">
                        <thead class="admin-table-head">
                            <tr>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.perf_col_transaction') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.perf_col_count') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.perf_col_avg') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.perf_col_p95') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                            @foreach($rows as $row)
                                @php
    $pct = $maxP95 > 0 && $row['p95_ms'] !== null ? ($row['p95_ms'] / $maxP95) * 100 : 0;
@endphp
                                <tr class="admin-table-row">
                                    <td class="max-w-[26rem] px-5 py-3">
                                        <p class="truncate font-mono text-xs font-semibold text-slate-800 dark:text-slate-100" title="{{ $row['name'] }}">{{ $row['name'] }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-sm tabular-nums text-slate-600 dark:text-slate-300">
                                        {{ $row['count'] !== null ? number_format($row['count'], 0, ',', '.') : '—' }}
                                    </td>
                                    <td class="px-5 py-3 text-sm tabular-nums text-slate-600 dark:text-slate-300">
                                        {{ $row['avg_ms'] !== null ? number_format($row['avg_ms'], 0, ',', '.') . ' ms' : '—' }}
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <span class="w-20 text-right text-sm font-bold tabular-nums {{ $pct >= 80 ? 'text-rose-600 dark:text-rose-400' : ($pct >= 45 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-700 dark:text-slate-200') }}">
                                                {{ $row['p95_ms'] !== null ? number_format($row['p95_ms'], 0, ',', '.') . ' ms' : '—' }}
                                            </span>
                                            <div class="h-1.5 w-32 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                                <div class="h-full rounded-full {{ $pct >= 80 ? 'bg-rose-500/80' : ($pct >= 45 ? 'bg-amber-500/80' : 'bg-emerald-500/80') }}"
                                                     style="width: {{ max(2, round($pct, 1)) }}%"></div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-admin.empty-state
                    :title="__('admin.monitoring.perf_empty')"
                    icon="speed"
                    :description="__('admin.monitoring.perf_unavailable')" />
            @endif
        </x-admin.panel>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/system-monitoring.js')
@endpush
