@extends('layouts.admin')

@section('title', __('admin.monitoring.issues_title') . ' — PetHeal Admin')
@section('header', __('admin.monitoring.issues_title'))

@php
    $issue = $detail['issue'];
    $event = $detail['event'];
    $result = $detail['result'];
    $eventResult = $detail['event_result'] ?? null;

    $fmt = function ($value, string $format = 'd M Y H:i:s') {
        if (! $value) {
            return '—';
        }
        try {
            return \Illuminate\Support\Carbon::parse($value)->locale(app()->getLocale())->translatedFormat($format);
        } catch (\Throwable $e) {
            return '—';
        }
    };

    $levelTone = in_array(($issue['level'] ?? 'error'), ['fatal', 'critical', 'error'], true) ? 'rose' : 'amber';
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

    <div>
        <a href="{{ route('admin.system-monitoring.issues', array_filter(['environment' => $environment, 'period' => $period])) }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 transition hover:text-primary dark:text-slate-400">
            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">arrow_back</span>
            {{ __('admin.monitoring.issue_back') }}
        </a>
    </div>

    @if(! $configured)
        @include('admin.system-monitoring.partials.setup', ['setup' => $setup])
    @elseif(! $detail['available'])
        @include('admin.system-monitoring.partials.api-error', ['api' => [
            'ok' => false,
            'status' => $result->status,
            'status_code' => $result->statusCode,
            'message' => $result->message,
            'retry_after' => $result->retryAfter,
        ]])
    @else
        {{-- Judul & metadata issue --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-4 px-5 py-5 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-admin.badge :label="strtoupper($issue['level'])" :tone="$levelTone" dot />
                        <x-admin.badge :label="strtoupper($issue['status'])" :tone="$issue['status'] === 'resolved' ? 'primary' : 'slate'" />
                        <span class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $issue['short_id'] }}</span>
                        @if($issue['is_unhandled'])
                            <span class="rounded-md bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-rose-600 dark:bg-rose-900/30 dark:text-rose-300">
                                {{ __('admin.monitoring.issue_unhandled') }}
                            </span>
                        @endif
                    </div>

                    <h3 class="mt-2.5 text-lg font-bold leading-7 tracking-tight text-slate-900 dark:text-white">
                        {{ $issue['title'] }}
                    </h3>
                    @if($issue['culprit'])
                        <p class="mt-1 font-mono text-xs text-slate-500">{{ $issue['culprit'] }}</p>
                    @endif
                </div>

                <div class="flex flex-shrink-0 flex-wrap items-center gap-2">
                    <a href="{{ $issue['permalink'] ?: $sentryProjectUrl }}" target="_blank" rel="noopener noreferrer"
                       class="admin-btn-primary !px-3 !py-1.5 !text-[11px]">
                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">open_in_new</span>
                        {{ __('admin.monitoring.issue_open') }}
                    </a>
                </div>
            </div>

            <dl class="grid grid-cols-2 gap-px border-t border-slate-100 bg-slate-100 dark:border-slate-800 dark:bg-slate-800 sm:grid-cols-3 xl:grid-cols-6">
                @foreach([
                    ['label' => __('admin.monitoring.col_events'), 'value' => number_format($issue['count'], 0, ',', '.')],
                    ['label' => __('admin.monitoring.col_users'), 'value' => number_format($issue['user_count'], 0, ',', '.')],
                    ['label' => __('admin.monitoring.issue_first_seen'), 'value' => $fmt($issue['first_seen'])],
                    ['label' => __('admin.monitoring.issue_last_seen'), 'value' => $fmt($issue['last_seen'])],
                    ['label' => __('admin.monitoring.issue_release'), 'value' => ($event['release'] ?? null) ?: ($issue['release'] ?? null) ?: '—'],
                    ['label' => __('admin.monitoring.issue_environment'), 'value' => ($event['environment'] ?? null) ?: $environment],
                ] as $meta)
                    <div class="bg-white px-5 py-3.5 dark:bg-slate-900">
                        <dt class="text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ $meta['label'] }}</dt>
                        <dd class="mt-1 truncate text-sm font-semibold text-slate-800 dark:text-slate-100" title="{{ $meta['value'] }}">{{ $meta['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        @if($eventResult && ! $eventResult->success)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-300">
                {{ $eventResult->message ?: __('admin.monitoring.issue_no_event') }}
            </div>
        @endif

        <div class="grid grid-cols-1 gap-5 xl:grid-cols-3">
            {{-- Stack trace --}}
            <x-admin.panel :title="__('admin.monitoring.issue_stack')"
                           :subtitle="$event['exception']['type'] ?? null"
                           class="xl:col-span-2" flush>
                @if($event && $event['exception'])
                    <div class="border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                        <p class="font-mono text-xs font-bold text-rose-600 dark:text-rose-400">
                            {{ $event['exception']['type'] }}@if($event['exception']['value']): {{ $event['exception']['value'] }}@endif
                        </p>
                    </div>

                    @if(count($event['exception']['frames']) > 0)
                        <ul class="divide-y divide-slate-100/70 dark:divide-slate-800/70">
                            @foreach(array_reverse($event['exception']['frames']) as $frame)
                                <li class="flex items-start gap-3 px-5 py-2.5 {{ $frame['in_app'] ? 'bg-rose-50/40 dark:bg-rose-900/10' : '' }}">
                                    <span class="mt-0.5 flex-shrink-0 rounded px-1.5 py-0.5 font-mono text-[9px] font-bold uppercase tracking-wide
                                                 {{ $frame['in_app'] ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' }}">
                                        {{ $frame['in_app'] ? 'app' : 'vendor' }}
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-mono text-[11px] font-semibold text-slate-700 dark:text-slate-200">
                                            {{ $frame['function'] !== '' ? $frame['function'] . '()' : '—' }}
                                        </p>
                                        <p class="truncate font-mono text-[10px] text-slate-500">
                                            {{ $frame['filename'] }}@if($frame['line']):{{ $frame['line'] }}@endif
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="px-5 py-8 text-center text-xs text-slate-500">{{ __('admin.monitoring.issue_stack_empty') }}</p>
                    @endif
                @else
                    <p class="px-5 py-10 text-center text-xs text-slate-500">{{ __('admin.monitoring.issue_no_event') }}</p>
                @endif
            </x-admin.panel>

            <div class="space-y-5">
                {{-- Request --}}
                <x-admin.panel :title="__('admin.monitoring.issue_request')">
                    @if($event && $event['request'])
                        <div class="flex items-center gap-2">
                            <span class="rounded-md bg-slate-900 px-1.5 py-0.5 font-mono text-[10px] font-bold text-white dark:bg-slate-700">{{ $event['request']['method'] ?: '—' }}</span>
                            <p class="min-w-0 truncate font-mono text-[11px] text-slate-600 dark:text-slate-300" title="{{ $event['request']['url'] }}">
                                {{ $event['request']['url'] ?: '—' }}
                            </p>
                        </div>
                        <p class="mt-2 text-[10px] leading-4 text-slate-500">
                            {{ __('admin.monitoring.issue_tags') }}: {{ __('admin.monitoring.read_only') }}
                        </p>
                    @else
                        <p class="py-4 text-center text-xs text-slate-500">—</p>
                    @endif
                </x-admin.panel>

                {{-- Tags --}}
                <x-admin.panel :title="__('admin.monitoring.issue_tags')" flush>
                    @if($event && count($event['tags']) > 0)
                        <dl class="divide-y divide-slate-100 text-xs dark:divide-slate-800">
                            @foreach($event['tags'] as $key => $value)
                                <div class="flex items-start justify-between gap-3 px-5 py-2">
                                    <dt class="font-mono text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $key }}</dt>
                                    <dd class="min-w-0 break-all text-right font-mono text-[11px] text-slate-700 dark:text-slate-200">{{ $value !== '' ? $value : '—' }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @else
                        <p class="px-5 py-6 text-center text-xs text-slate-500">{{ __('admin.monitoring.issue_tags_empty') }}</p>
                    @endif
                </x-admin.panel>

                {{-- Breadcrumbs --}}
                @if($event && count($event['breadcrumbs']) > 0)
                    <x-admin.panel :title="__('admin.monitoring.issue_breadcrumbs')">
                        <ol class="space-y-2.5">
                            @foreach($event['breadcrumbs'] as $crumb)
                                <li class="flex items-start gap-2 text-[11px] leading-5">
                                    <span class="mt-1 h-1.5 w-1.5 flex-shrink-0 rounded-full
                                                 {{ $crumb['level'] === 'error' ? 'bg-rose-400' : ($crumb['level'] === 'warning' ? 'bg-amber-400' : 'bg-slate-300 dark:bg-slate-600') }}"
                                          aria-hidden="true"></span>
                                    <div class="min-w-0">
                                        <p class="truncate text-slate-700 dark:text-slate-200">{{ $crumb['message'] ?: $crumb['category'] }}</p>
                                        @if($crumb['category'])
                                            <p class="font-mono text-[9px] uppercase tracking-wide text-slate-400">{{ $crumb['category'] }}</p>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </x-admin.panel>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
    @vite('resources/js/system-monitoring.js')
@endpush
