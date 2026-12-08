@extends('layouts.admin')

@section('title', __('admin.monitoring.issues_title') . ' — PetHeal Admin')
@section('header', __('admin.monitoring.issues_title'))

@php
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

    $statusTones = [
        'unresolved' => 'amber',
        'resolved' => 'primary',
        'ignored' => 'slate',
        'muted' => 'slate',
    ];

    $filterActive = request()->hasAny(['status', 'level', 'platform', 'sort', 'q']);
    $linkQuery = function (array $overrides = []) use ($environment, $period, $filters) {
        return array_filter(array_merge([
            'environment' => $environment,
            'period' => $period,
            'status' => $filters['status'],
            'level' => $filters['level'],
            'platform' => $filters['platform'],
            'sort' => $filters['sort'],
            'q' => $filters['q'],
        ], $overrides), fn ($value) => $value !== null && $value !== '');
    };
@endphp

@section('content')
<div class="space-y-5" data-monitoring-page>
    @include('admin.system-monitoring.partials.head', [
        'active' => 'errors',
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
    @elseif(! $result->success)
        @include('admin.system-monitoring.partials.api-error', ['api' => [
            'ok' => false,
            'status' => $result->status,
            'status_code' => $result->statusCode,
            'message' => $result->message,
            'retry_after' => $result->retryAfter,
        ]])
    @else
        <x-admin.panel flush>
            <form method="GET" action="{{ route('admin.system-monitoring.issues') }}"
                  class="border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                <input type="hidden" name="environment" value="{{ $environment }}">
                <input type="hidden" name="period" value="{{ $period }}">

                <div class="grid gap-3 lg:grid-cols-[minmax(0,2fr)_repeat(4,minmax(0,1fr))] lg:items-end">
                    <div>
                        <label for="monitoring-q" class="mb-1 block text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">
                            {{ __('admin.monitoring.search') }}
                        </label>
                        <div class="relative">
                            <span class="material-symbols-outlined pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[17px] text-slate-400" aria-hidden="true">search</span>
                            <input id="monitoring-q" type="search" name="q" value="{{ $filters['q'] }}"
                                   class="admin-input !pl-9" placeholder="{{ __('admin.monitoring.search') }}">
                        </div>
                    </div>

                    <div>
                        <label for="monitoring-status" class="mb-1 block text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.status') }}</label>
                        <select id="monitoring-status" name="status" class="admin-input">
                            <option value="unresolved" @selected($filters['status'] === 'unresolved')>Unresolved</option>
                            <option value="resolved" @selected($filters['status'] === 'resolved')>Resolved</option>
                            <option value="ignored" @selected($filters['status'] === 'ignored')>Ignored</option>
                            <option value="all" @selected($filters['status'] === 'all')>{{ __('admin.monitoring.all') }}</option>
                        </select>
                    </div>

                    <div>
                        <label for="monitoring-level" class="mb-1 block text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.level') }}</label>
                        <select id="monitoring-level" name="level" class="admin-input">
                            <option value="all" @selected($filters['level'] === 'all')>{{ __('admin.monitoring.all') }}</option>
                            @foreach(['fatal', 'error', 'warning', 'info', 'debug'] as $level)
                                <option value="{{ $level }}" @selected($filters['level'] === $level)>{{ ucfirst($level) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="monitoring-platform" class="mb-1 block text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.platform') }}</label>
                        <select id="monitoring-platform" name="platform" class="admin-input">
                            <option value="all" @selected($filters['platform'] === 'all')>{{ __('admin.monitoring.all') }}</option>
                            @foreach(['php', 'javascript', 'java', 'kotlin', 'other'] as $platform)
                                <option value="{{ $platform }}" @selected($filters['platform'] === $platform)>{{ $platform }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="monitoring-sort" class="mb-1 block text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.sort') }}</label>
                        <select id="monitoring-sort" name="sort" class="admin-input">
                            @foreach(['date' => 'sort_date', 'new' => 'sort_new', 'freq' => 'sort_freq', 'user' => 'sort_user'] as $value => $key)
                                <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ __('admin.monitoring.' . $key) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button type="submit" class="admin-btn-primary !px-3 !py-1.5 !text-[11px]">
                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">filter_alt</span>
                        {{ __('admin.monitoring.apply_filters') }}
                    </button>
                    @if($filterActive)
                        <a href="{{ route('admin.system-monitoring.issues', ['environment' => $environment, 'period' => $period]) }}"
                           class="admin-btn-ghost !px-3 !py-1.5 !text-[11px]">
                            {{ __('admin.monitoring.reset') }}
                        </a>
                    @endif
                    <span class="ml-auto text-[11px] text-slate-500">
                        {{ __('admin.monitoring.filtered_count', ['count' => count($items)]) }}
                    </span>
                </div>
            </form>

            @if(count($items) > 0)
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[960px] text-left">
                        <thead class="admin-table-head">
                            <tr>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_issue') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_platform') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_events') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_users') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_last_seen') }}</th>
                                <th scope="col" class="px-5 py-3">{{ __('admin.monitoring.col_status') }}</th>
                                <th scope="col" class="px-5 py-3 text-right">{{ __('admin.monitoring.open_sentry') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                            @foreach($items as $issue)
                                <tr class="admin-table-row">
                                    <td class="px-5 py-3">
                                        <div class="flex items-start gap-3">
                                            <span class="mt-0.5 flex-shrink-0 rounded-md px-1.5 py-0.5 font-mono text-[10px] font-bold uppercase
                                                         {{ in_array($issue['level'], ['fatal', 'critical', 'error'], true)
                                                                ? 'bg-rose-50 text-rose-600 dark:bg-rose-900/30 dark:text-rose-300'
                                                                : 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300' }}">
                                                {{ $issue['level'] }}
                                            </span>
                                            <div class="min-w-0">
                                                <a href="{{ route('admin.system-monitoring.issues.show', ['issue' => $issue['id']]) }}?{{ http_build_query(array_filter(['environment' => $environment, 'period' => $period])) }}"
                                                   class="line-clamp-1 text-sm font-semibold text-slate-800 hover:text-primary dark:text-slate-100">
                                                    {{ $issue['title'] }}
                                                </a>
                                                <p class="mt-0.5 line-clamp-1 font-mono text-[11px] text-slate-500">
                                                    {{ $issue['short_id'] }}@if($issue['culprit']) · {{ $issue['culprit'] }}@endif
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                            {{ $issue['platform_label'] ?? $issue['platform'] }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3 text-sm font-bold tabular-nums text-slate-800 dark:text-slate-200">{{ number_format($issue['count'], 0, ',', '.') }}</td>
                                    <td class="px-5 py-3 text-sm tabular-nums text-slate-600 dark:text-slate-300">{{ number_format($issue['user_count'], 0, ',', '.') }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-xs text-slate-500">{{ $fmt($issue['last_seen']) }}</td>
                                    <td class="px-5 py-3">
                                        <x-admin.badge :label="strtoupper($issue['status'])" :tone="$statusTones[$issue['status']] ?? 'slate'" dot />
                                    </td>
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

                <footer class="flex flex-col items-center justify-between gap-3 border-t border-slate-100 px-5 py-3.5 dark:border-slate-800 sm:flex-row">
                    <p class="text-[11px] text-slate-500">{{ __('admin.monitoring.cursor_note') }}</p>
                    <div class="flex items-center gap-1">
                        @if($result->prevCursor)
                            <a href="{{ route('admin.system-monitoring.issues', $linkQuery(['cursor' => $result->prevCursor])) }}"
                               class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">chevron_left</span>
                                {{ __('admin.monitoring.prev') }}
                            </a>
                        @else
                            <span class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-300 dark:border-slate-800 dark:text-slate-600" aria-disabled="true">
                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">chevron_left</span>
                                {{ __('admin.monitoring.prev') }}
                            </span>
                        @endif

                        @if($result->nextCursor)
                            <a href="{{ route('admin.system-monitoring.issues', $linkQuery(['cursor' => $result->nextCursor])) }}"
                               class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                                {{ __('admin.monitoring.next') }}
                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">chevron_right</span>
                            </a>
                        @else
                            <span class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-300 dark:border-slate-800 dark:text-slate-600" aria-disabled="true">
                                {{ __('admin.monitoring.next') }}
                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">chevron_right</span>
                            </span>
                        @endif
                    </div>
                </footer>
            @else
                <x-admin.empty-state
                    :title="__('admin.monitoring.empty_issues')"
                    icon="search_off"
                    :description="__('admin.monitoring.empty_issues_hint')">
                    <x-slot:actions>
                        <a href="{{ route('admin.system-monitoring.issues', ['environment' => $environment, 'period' => $period]) }}"
                           class="admin-btn-secondary !px-3 !py-1.5 !text-[11px]">
                            {{ __('admin.monitoring.reset') }}
                        </a>
                    </x-slot:actions>
                </x-admin.empty-state>
            @endif
        </x-admin.panel>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/system-monitoring.js')
@endpush
