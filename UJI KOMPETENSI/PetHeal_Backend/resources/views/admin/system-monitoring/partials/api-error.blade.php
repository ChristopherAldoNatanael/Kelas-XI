@php
    $api = $api ?? [];
    $status = $api['status'] ?? 'not_configured';
    $message = $api['message'] ?? null;
@endphp

<section class="overflow-hidden rounded-2xl border border-rose-200/80 bg-white dark:border-rose-900/60 dark:bg-slate-900">
    <div class="flex flex-col gap-3 px-5 py-5 sm:flex-row sm:items-start">
        <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-600 dark:bg-rose-900/30 dark:text-rose-400">
            <span class="material-symbols-outlined text-[20px]" aria-hidden="true">cloud_off</span>
        </span>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ __('admin.monitoring.api_error_title') }}</h3>
                <span class="rounded-full border border-rose-200 bg-rose-50 px-2 py-0.5 font-mono text-[10px] font-bold uppercase tracking-wider text-rose-700 dark:border-rose-900/60 dark:bg-rose-900/30 dark:text-rose-300">
                    {{ $status }}@if(!empty($api['status_code'])) · HTTP {{ $api['status_code'] }}@endif
                </span>
            </div>

            @if($message)
                <p class="mt-1.5 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $message }}</p>
            @endif

            <p class="mt-1.5 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('admin.monitoring.api_error_hint') }}</p>

            @if(!empty($api['retry_after']))
                <p class="mt-1.5 text-[11px] font-semibold text-amber-600 dark:text-amber-400">
                    Retry-After: {{ $api['retry_after'] }}s
                </p>
            @endif

            <div class="mt-3 flex flex-wrap items-center gap-2">
                <a href="{{ url()->current() . '?' . http_build_query(array_merge(request()->except(['refresh']), ['refresh' => '1'])) }}"
                   class="admin-btn-secondary !px-3 !py-1.5 !text-[11px]">
                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">refresh</span>
                    {{ __('admin.monitoring.retry') }}
                </a>
                <a href="{{ route('admin.system-monitoring.health') }}" class="admin-btn-ghost !px-3 !py-1.5 !text-[11px]">
                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">monitor_heart</span>
                    {{ __('admin.monitoring.tab_health') }}
                </a>
            </div>
        </div>
    </div>
</section>
