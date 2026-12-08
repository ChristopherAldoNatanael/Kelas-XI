@php
    /**
     * Kepala halaman System Monitoring: judul, tab antar-subhalaman, dan
     * kontrol environment/rentang waktu. Semua kontrol di sini berfungsi:
     * - form GET mengubah environment/period (dan mempertahankan filter lain);
     * - tombol sinkronisasi memuat ulang dengan refresh=1 (melewati cache);
     * - tautan Sentry membuka project asli di tab baru.
     */
    $active = $active ?? 'overview';
    $lastSynced = $lastSynced ?? null;
    $fromCache = $fromCache ?? false;
    $configured = $configured ?? false;
    $sentryProjectUrl = $sentryProjectUrl ?? '#';

    $tabs = [
        'overview' => ['label' => __('admin.monitoring.tab_overview'), 'icon' => 'dashboard', 'route' => 'admin.system-monitoring.index'],
        'errors' => ['label' => __('admin.monitoring.tab_errors'), 'icon' => 'bug_report', 'route' => 'admin.system-monitoring.issues'],
        'performance' => ['label' => __('admin.monitoring.tab_performance'), 'icon' => 'speed', 'route' => 'admin.system-monitoring.performance'],
        'releases' => ['label' => __('admin.monitoring.tab_releases'), 'icon' => 'rocket_launch', 'route' => 'admin.system-monitoring.releases'],
        'health' => ['label' => __('admin.monitoring.tab_health'), 'icon' => 'monitor_heart', 'route' => 'admin.system-monitoring.health'],
    ];

    $queryBase = request()->except(['environment', 'period', 'refresh', 'cursor']);
@endphp

<x-admin.page-header
    :title="__('admin.monitoring.title')"
    :eyebrow="__('admin.monitoring.eyebrow')"
    icon="monitoring"
    :description="__('admin.monitoring.description')">
    <x-slot:actions>
        <span class="hidden items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 sm:inline-flex">
            <span class="material-symbols-outlined text-[14px]" aria-hidden="true">lock</span>
            {{ __('admin.monitoring.read_only') }}
        </span>
        @if($configured)
            <form method="POST" action="{{ route('admin.system-monitoring.test-event') }}">
                @csrf
                <button type="submit" class="admin-btn-secondary" title="{{ __('admin.monitoring.send_test_hint') }}">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">science</span>
                    {{ __('admin.monitoring.send_test') }}
                </button>
            </form>
        @endif
        <a href="{{ $sentryProjectUrl }}" target="_blank" rel="noopener noreferrer"
           class="admin-btn-secondary">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">open_in_new</span>
            {{ __('admin.monitoring.open_sentry') }}
        </a>
    </x-slot:actions>
</x-admin.page-header>

{{-- Tab subhalaman --}}
<nav class="inline-flex w-full max-w-full flex-wrap gap-1 rounded-xl border border-slate-200/80 bg-white p-1 dark:border-slate-700 dark:bg-slate-900"
     aria-label="{{ __('admin.monitoring.title') }}">
    @foreach($tabs as $key => $tab)
        @php
    $isActive = $active === $key;
@endphp
        <a href="{{ route($tab['route'], array_filter(['environment' => $environment ?? null, 'period' => $period ?? null, 'status' => request('status'), 'level' => request('level'), 'platform' => request('platform'), 'sort' => request('sort'), 'q' => request('q')])) }}"
           @if($isActive) aria-current="page" @endif
           class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors
                  {{ $isActive
                        ? 'bg-primary text-white shadow-sm'
                        : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' }}">
            <span class="material-symbols-outlined text-[17px]" aria-hidden="true">{{ $tab['icon'] }}</span>
            {{ $tab['label'] }}
        </a>
    @endforeach
</nav>

{{-- Kontrol global: environment, rentang waktu, sinkronisasi --}}
<div class="flex flex-col gap-3 rounded-xl border border-slate-200/70 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-900 lg:flex-row lg:items-center lg:justify-between">
    <form method="GET" action="{{ url()->current() }}" data-monitoring-filters
          class="flex flex-1 flex-wrap items-end gap-2">
        @foreach($queryBase as $key => $value)
            @if(is_scalar($value) && (string) $value !== '')
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach

        <label class="sr-only" for="monitoring-environment">{{ __('admin.monitoring.environment') }}</label>
        <div class="min-w-[9.5rem]">
            <span class="mb-1 block text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.environment') }}</span>
            <select id="monitoring-environment" name="environment" class="admin-input !py-1.5 !text-xs">
                @foreach($environments as $env)
                    <option value="{{ $env }}" @selected($env === $environment)>{{ $env }}</option>
                @endforeach
            </select>
        </div>

        <label class="sr-only" for="monitoring-period">{{ __('admin.monitoring.period') }}</label>
        <div class="min-w-[8.5rem]">
            <span class="mb-1 block text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('admin.monitoring.period') }}</span>
            <select id="monitoring-period" name="period" class="admin-input !py-1.5 !text-xs">
                @foreach($periods as $p)
                    <option value="{{ $p }}" @selected($p === $period)>{{ __('admin.monitoring.period_' . $p) }}</option>
                @endforeach
            </select>
        </div>

        <button type="submit" class="admin-btn-ghost !px-3 !py-1.5 !text-[11px]">
            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">filter_alt</span>
            {{ __('admin.monitoring.apply') }}
        </button>
    </form>

    <div class="flex flex-wrap items-center gap-2">
        @if($lastSynced)
            <span class="inline-flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                <span class="material-symbols-outlined text-[14px]" aria-hidden="true">schedule</span>
                {{ __('admin.monitoring.last_sync') }}
                {{ \Illuminate\Support\Carbon::createFromTimestamp($lastSynced)->diffForHumans() }}
                <span class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                    {{ $fromCache ? __('admin.monitoring.from_cache') : __('admin.monitoring.live') }}
                </span>
            </span>
        @endif

        <a href="{{ url()->current() . '?' . http_build_query(array_filter(['environment' => $environment ?? null, 'period' => $period ?? null, 'refresh' => '1', 'status' => request('status'), 'level' => request('level'), 'platform' => request('platform'), 'sort' => request('sort'), 'q' => request('q')])) }}"
           data-monitoring-refresh
           class="admin-btn-primary !px-3 !py-1.5 !text-[11px]">
            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">sync</span>
            {{ __('admin.monitoring.refresh') }}
        </a>
    </div>
</div>
