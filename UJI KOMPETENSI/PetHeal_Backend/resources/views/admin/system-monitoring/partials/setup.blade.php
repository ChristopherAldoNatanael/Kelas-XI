@php
    $setup = $setup ?? [];
    $missing = collect($setup)->where('ok', false)->count();
@endphp

<section class="overflow-hidden rounded-2xl border border-slate-200/70 bg-white dark:border-slate-800 dark:bg-slate-900">
    <div class="flex flex-col gap-4 border-b border-slate-100 px-5 py-6 dark:border-slate-800 sm:flex-row sm:items-start">
        <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-900/30 dark:text-amber-400">
            <span class="material-symbols-outlined text-[22px]" aria-hidden="true">cable</span>
        </span>
        <div class="min-w-0">
            <h3 class="text-base font-bold tracking-tight text-slate-900 dark:text-white">{{ __('admin.monitoring.setup_title') }}</h3>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('admin.monitoring.setup_desc') }}</p>
            <p class="mt-2 text-[11px] font-semibold text-slate-500 dark:text-slate-400">{{ __('admin.monitoring.setup_doc') }}</p>
        </div>
    </div>

    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
        @foreach($setup as $item)
            <li class="flex flex-col gap-1 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex min-w-0 items-start gap-3">
                    <span class="material-symbols-outlined mt-0.5 text-[18px] {{ $item['ok'] ? 'text-emerald-500' : 'text-slate-300 dark:text-slate-600' }}"
                          aria-hidden="true">{{ $item['ok'] ? 'check_circle' : 'radio_button_unchecked' }}</span>
                    <div class="min-w-0">
                        <p class="font-mono text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $item['label'] }}</p>
                        <p class="mt-0.5 text-[11px] leading-5 text-slate-500 dark:text-slate-400">{{ $item['hint'] }}</p>
                    </div>
                </div>
                <span class="ml-7 flex-shrink-0 rounded-full border px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider sm:ml-0
                             {{ $item['ok']
                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-900/30 dark:text-emerald-300'
                                    : 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-900/60 dark:bg-amber-900/30 dark:text-amber-300' }}">
                    {{ $item['ok'] ? __('admin.monitoring.setup_ready') : __('admin.monitoring.setup_missing') }}
                </span>
            </li>
        @endforeach
    </ul>

    <div class="border-t border-slate-100 px-5 py-3 dark:border-slate-800">
        <p class="text-[11px] text-slate-500 dark:text-slate-400">
            {{ __('admin.monitoring.setup_progress', ['missing' => $missing, 'total' => count($setup)]) }}
            <code class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">php artisan config:clear</code>
        </p>
    </div>
</section>
