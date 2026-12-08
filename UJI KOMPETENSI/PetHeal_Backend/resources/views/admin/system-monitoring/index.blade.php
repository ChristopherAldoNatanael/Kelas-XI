@extends('layouts.admin')

@section('title', __('admin.monitoring.title') . ' — PetHeal Admin')
@section('header', __('admin.monitoring.title'))

@php
    $trend = $data['trend'];
    $issues = $data['issues'];
    $recent = $data['recent']['items'];
    $health = $data['health'];
    $api = $data['api'];

    $periodHours = match ($period) {
        '24h' => 24,
        '7d' => 168,
        '14d' => 336,
        '30d' => 720,
        default => 24,
    };
    $perHour = $trend['available'] ? $trend['total'] / max(1, $periodHours) : null;
    $delta = $trend['delta_percent'] ?? null;
    $labelFormat = $period === '24h' ? 'H:i' : 'd M';

    $chartLabels = array_map(
        fn ($point) => \Illuminate\Support\Carbon::createFromTimestamp($point['t'])->translatedFormat($labelFormat),
        $trend['points']
    );
    $chartValues = array_map(fn ($point) => $point['value'], $trend['points']);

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

    $healthTone = match ($health['status']) {
        'healthy' => ['dot' => 'bg-emerald-500', 'chip' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-900/30 dark:text-emerald-300', 'icon' => 'check_circle'],
        'degraded' => ['dot' => 'bg-amber-500', 'chip' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/30 dark:text-amber-300', 'icon' => 'warning'],
        'critical' => ['dot' => 'bg-rose-500', 'chip' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/60 dark:bg-rose-900/30 dark:text-rose-300', 'icon' => 'dangerous'],
        default => ['dot' => 'bg-slate-400', 'chip' => 'border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300', 'icon' => 'help'],
    };

    $totalPlatforms = array_sum($issues['platforms'] ?? []);
    $totalLevels = array_sum($issues['levels'] ?? []);
@endphp

@section('content')
<div class="space-y-5" data-monitoring-page>
    @include('admin.system-monitoring.partials.head', [
        'active' => 'overview',
        'lastSynced' => $data['fetched_at'],
        'fromCache' => $data['from_cache'],
        'environment' => $environment,
        'period' => $period,
        'environments' => $environments,
        'periods' => $periods,
        'configured' => $configured,
        'sentryProjectUrl' => $sentryProjectUrl,
    ])

    @if(! $configured)
        @include('admin.system-monitoring.partials.setup', ['setup' => $setup])
    @elseif(! $api['ok'] && ! $trend['available'] && ! $issues['available'])
        @include('admin.system-monitoring.partials.api-error', ['api' => $api])
        @include('admin.system-monitoring.partials.setup', ['setup' => $setup])
    @else
        @if(! $api['ok'])
            @include('admin.system-monitoring.partials.api-error', ['api' => $api])
        @endif

        {{-- Strip metrik: satu panel, bukan empat kartu terpisah --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4">
                {{-- Error events --}}
                <div class="border-b border-slate-100 p-5 sm:border-r dark:border-slate-800">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ __('admin.monitoring.stat_events') }}</p>
                    <div class="mt-1.5 flex items-end gap-2">
                        <span class="text-3xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white">
                            {{ $trend['available'] ? number_format($trend['total'], 0, ',', '.') : '—' }}
                        </span>
                        @if($delta !== null)
                            <span class="mb-1 inline-flex items-center gap-0.5 rounded-md px-1.5 py-0.5 text-[10px] font-bold tabular-nums
                                         {{ $delta > 0
                                                ? 'bg-rose-50 text-rose-600 dark:bg-rose-900/30 dark:text-rose-300'
                                                : ($delta < 0 ? 'bg-emerald-50 text-emerald-600 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300') }}">
                                <span class="material-symbols-outlined text-[12px]" aria-hidden="true">{{ $delta > 0 ? 'trending_up' : ($delta < 0 ? 'trending_down' : 'trending_flat') }}</span>
                                {{ number_format(abs($delta), 1, ',', '.') }}%
                            </span>
                        @endif
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">
                        {{ $delta !== null ? __('admin.monitoring.stat_delta') : __('admin.monitoring.stat_events_hint') }}
                    </p>
                </div>

                {{-- Per jam --}}
                <div class="border-b border-slate-100 p-5 xl:border-r dark:border-slate-800">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ __('admin.monitoring.stat_per_hour') }}</p>
                    <p class="mt-1.5 text-3xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white">
                        {{ $perHour !== null ? number_format($perHour, $perHour < 10 ? 1 : 0, ',', '.') : '—' }}
                    </p>
                    <p class="mt-1 text-[11px] text-slate-500">
                        @if(($trend['source'] ?? null) === 'project_stats')
                            {{ __('admin.monitoring.trend_fallback') }}
                        @else
                            {{ __('admin.monitoring.period_' . $period) }}
                        @endif
                    </p>
                </div>

                {{-- Unresolved --}}
                <div class="border-b border-slate-100 p-5 sm:border-r xl:border-b-0 dark:border-slate-800">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ __('admin.monitoring.stat_unresolved') }}</p>
                    <p class="mt-1.5 text-3xl font-bold tabular-nums tracking-tight {{ ($issues['unresolved'] ?? 0) > 0 ? 'text-slate-900 dark:text-white' : 'text-slate-400' }}">
                        {{ $issues['available'] ? number_format((int) $issues['unresolved'], 0, ',', '.') . ($issues['truncated'] ? '+' : '') : '—' }}
                    </p>
                    <p class="mt-1 text-[11px] text-slate-500">
                        {{ $issues['available']
                            ? __('admin.monitoring.stat_scan_note', ['count' => number_format($issues['scanned'], 0, ',', '.')])
                            : __('admin.monitoring.trend_unavailable') }}
                    </p>
                </div>

                {{-- Pengguna --}}
                <div class="p-5">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ __('admin.monitoring.stat_users') }}</p>
                    <p class="mt-1.5 text-3xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white">
                        {{ $issues['available'] ? number_format((int) $issues['users'], 0, ',', '.') : '—' }}
                    </p>
                    <p class="mt-1 text-[11px] text-slate-500">{{ __('admin.monitoring.stat_users_hint') }}</p>
                </div>
            </div>
        </section>

        {{-- Grafik + ringkasan kesehatan --}}
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">
            <x-admin.panel
                :title="__('admin.monitoring.trend_title')"
                :subtitle="__('admin.monitoring.trend_subtitle', ['period' => __('admin.monitoring.period_' . $period)])"
                class="xl:col-span-2">
                <x-slot:actions>
                    @if(($trend['source'] ?? null) === 'stats_v2')
                        <x-admin.badge :label="__('admin.monitoring.stat_events')" tone="primary" dot />
                    @elseif(($trend['source'] ?? null) === 'project_stats')
                        <x-admin.badge :label="__('admin.monitoring.stat_events_hint')" tone="slate" />
                    @endif
                </x-slot:actions>

                @if($trend['available'] && count($trend['points']) > 0)
                    <div class="h-64 sm:h-72">
                        <canvas id="monitoring-trend-chart" role="img"
                                aria-label="{{ __('admin.monitoring.trend_title') }}"></canvas>
                    </div>
                    <script type="application/json" id="monitoring-trend-data">{!! json_encode([
                        'labels' => $chartLabels,
                        'values' => $chartValues,
                        'label' => __('admin.monitoring.stat_events'),
                    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
                    @if(!empty($trend['note']))
                        <p class="mt-3 text-[11px] leading-5 text-amber-600 dark:text-amber-400">{{ $trend['note'] }}</p>
                    @endif
                @else
                    <div class="flex flex-col items-center justify-center py-16 text-center">
                        <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-slate-100 text-slate-400 dark:bg-slate-800">
                            <span class="material-symbols-outlined text-[24px]" aria-hidden="true">show_chart</span>
                        </span>
                        <p class="mt-3 text-sm font-semibold text-slate-600 dark:text-slate-300">{{ __('admin.monitoring.trend_empty') }}</p>
                    </div>
                @endif
            </x-admin.panel>

            <x-admin.panel :title="__('admin.monitoring.health_title')" :subtitle="__('admin.monitoring.health_derived')">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl border {{ $healthTone['chip'] }}">
                        <span class="material-symbols-outlined text-[22px]" aria-hidden="true">{{ $healthTone['icon'] }}</span>
                    </span>
                    <div>
                        <p class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-white">
                            <span class="h-2 w-2 rounded-full {{ $healthTone['dot'] }}" aria-hidden="true"></span>
                            {{ __('admin.monitoring.health_' . $health['status']) }}
                        </p>
                        <p class="text-[11px] text-slate-500">{{ $health['label'] }}</p>
                    </div>
                </div>

                <ul class="mt-4 space-y-2.5">
                    @foreach($health['reasons'] as $reason)
                        <li class="flex items-start gap-2 text-xs leading-5 text-slate-600 dark:text-slate-300">
                            <span class="mt-1 h-1.5 w-1.5 flex-shrink-0 rounded-full bg-slate-300 dark:bg-slate-600" aria-hidden="true"></span>
                            <span>{{ $reason }}</span>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-5 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.stat_resolved') }}</p>
                        <p class="mt-1 text-lg font-bold tabular-nums text-slate-900 dark:text-white">
                            {{ $issues['available'] ? number_format((int) $issues['resolved'], 0, ',', '.') : '—' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.level_title') }}</p>
                        <p class="mt-1 text-lg font-bold tabular-nums text-slate-900 dark:text-white">
                            {{ $issues['available'] ? number_format((int) ($issues['levels']['fatal'] ?? 0) + (int) ($issues['levels']['critical'] ?? 0), 0, ',', '.') : '—' }}
                            <span class="text-[10px] font-semibold uppercase tracking-wide text-rose-500">fatal</span>
                        </p>
                    </div>
                </div>
            </x-admin.panel>
        </div>

        {{-- Distribusi --}}
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
            <x-admin.panel :title="__('admin.monitoring.distribution_title')" :subtitle="__('admin.monitoring.distribution_hint')">
                @if(!empty($issues['platforms']))
                    <ul class="space-y-3">
                        @foreach(array_slice($issues['platforms'], 0, 5, true) as $platform => $count)
                            @php
    $pct = $totalPlatforms > 0 ? ($count / $totalPlatforms) * 100 : 0;
@endphp
                            <li>
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $platform }}</span>
                                    <span class="tabular-nums text-slate-500">{{ number_format($count, 0, ',', '.') }}</span>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div class="h-full rounded-full bg-emerald-500/80" style="width: {{ max(3, round($pct, 1)) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="py-8 text-center text-xs text-slate-500">{{ __('admin.monitoring.distribution_empty') }}</p>
                @endif
            </x-admin.panel>

            <x-admin.panel :title="__('admin.monitoring.level_title')" :subtitle="__('admin.monitoring.level_hint')">
                @if(!empty($issues['levels']))
                    @php
                        $levelTones = [
                            'fatal' => 'bg-rose-500',
                            'critical' => 'bg-rose-400',
                            'error' => 'bg-orange-400',
                            'warning' => 'bg-amber-400',
                            'info' => 'bg-sky-400',
                            'debug' => 'bg-slate-400',
                        ];
                    @endphp
                    <ul class="space-y-3">
                        @foreach(array_slice($issues['levels'], 0, 6, true) as $level => $count)
                            @php
    $pct = $totalLevels > 0 ? ($count / $totalLevels) * 100 : 0;
@endphp
                            <li>
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <span class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-200">
                                        <span class="h-2 w-2 rounded-full {{ $levelTones[$level] ?? 'bg-slate-400' }}" aria-hidden="true"></span>
                                        {{ ucfirst($level) }}
                                    </span>
                                    <span class="tabular-nums text-slate-500">{{ number_format($count, 0, ',', '.') }}</span>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div class="h-full rounded-full {{ $levelTones[$level] ?? 'bg-slate-400' }}" style="width: {{ max(3, round($pct, 1)) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="py-8 text-center text-xs text-slate-500">{{ __('admin.monitoring.distribution_empty') }}</p>
                @endif
            </x-admin.panel>

            <x-admin.panel :title="__('admin.monitoring.environment_title')" :subtitle="__('admin.monitoring.period_' . $period)">
                @if(!empty($data['environments']))
                    <ul class="space-y-2.5">
                        @foreach($data['environments'] as $envRow)
                            <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-100 px-3 py-2 dark:border-slate-800">
                                <span class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $envRow['name'] === $environment ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600' }}" aria-hidden="true"></span>
                                    {{ $envRow['name'] }}
                                </span>
                                <span class="text-xs font-bold tabular-nums text-slate-900 dark:text-white">
                                    {{ $envRow['available'] && $envRow['total'] !== null ? number_format((int) $envRow['total'], 0, ',', '.') : __('admin.monitoring.environment_pending') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="py-8 text-center text-xs text-slate-500">{{ __('admin.monitoring.environment_empty') }}</p>
                @endif

                @if(!empty($data['environments']))
                    <div class="mt-4 flex items-center justify-between gap-2 border-t border-slate-100 pt-3 text-[11px] dark:border-slate-800">
                        <span class="text-slate-500">{{ __('admin.monitoring.environment') }}</span>
                        <span class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-200">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                            {{ $environment }}
                        </span>
                    </div>
                @endif
            </x-admin.panel>
        </div>

        {{-- Issue terbaru --}}
        <x-admin.panel :title="__('admin.monitoring.recent_title')" :subtitle="__('admin.monitoring.recent_subtitle')" flush>
            <x-slot:actions>
                <a href="{{ route('admin.system-monitoring.issues', ['environment' => $environment, 'period' => $period]) }}"
                   class="admin-btn-secondary !px-3 !py-1.5 !text-[11px]">
                    {{ __('admin.monitoring.view_all') }}
                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">arrow_forward</span>
                </a>
            </x-slot:actions>

            @if(count($recent) > 0)
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left">
                        <thead class="admin-table-head">
                            <tr>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_issue') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_events') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_users') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_last_seen') }}</th>
                                <th scope="col" class="px-5 py-3 text-right">{{ __('admin.monitoring.open_sentry') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                            @foreach($recent as $issue)
                                <tr class="admin-table-row">
                                    <td class="px-5 py-3">
                                        <div class="flex items-start gap-3">
                                            <span class="mt-0.5 flex-shrink-0 rounded-md px-1.5 py-0.5 font-mono text-[10px] font-bold uppercase
                                                         {{ $issue['level'] === 'fatal' || $issue['level'] === 'error'
                                                                ? 'bg-rose-50 text-rose-600 dark:bg-rose-900/30 dark:text-rose-300'
                                                                : 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' }}">
                                                {{ $issue['level'] }}
                                            </span>
                                            <div class="min-w-0">
                                                <a href="{{ route('admin.system-monitoring.issues.show', ['issue' => $issue['id'], 'environment' => $environment, 'period' => $period]) }}"
                                                   class="line-clamp-1 text-sm font-semibold text-slate-800 hover:text-primary dark:text-slate-100">
                                                    {{ $issue['title'] }}
                                                </a>
                                                <p class="mt-0.5 line-clamp-1 text-[11px] text-slate-500">
                                                    {{ $issue['short_id'] }} · {{ $issue['platform'] }}@if($issue['culprit']) · <span class="font-mono">{{ $issue['culprit'] }}</span>@endif
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-sm font-bold tabular-nums text-slate-800 dark:text-slate-200">{{ number_format($issue['count'], 0, ',', '.') }}</td>
                                    <td class="px-5 py-3 text-sm tabular-nums text-slate-600 dark:text-slate-300">{{ number_format($issue['user_count'], 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-500">{{ $fmt($issue['last_seen']) }}</td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ $issue['permalink'] ?: $sentryProjectUrl }}" target="_blank" rel="noopener noreferrer"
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
                    :title="__('admin.monitoring.recent_empty')"
                    icon="check_circle"
                    tone="primary"
                    :description="__('admin.monitoring.trend_empty')" />
            @endif
        </x-admin.panel>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/system-monitoring.js')
@endpush
