@extends('layouts.admin')

@section('title', __('doctor.queue_title') . ' — ' . ($doctor->clinic?->name ?? 'PetHeal'))
@section('header', __('doctor.header_queue'))

@php
    use App\Services\QueueService;
@endphp

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        title="{{ __('doctor.queue_title') }}"
        eyebrow="{{ __('doctor.portal_eyebrow') }}"
        icon="groups"
        description="Pasien yang check-in untuk praktik Anda. Pemeriksaan selesai tercatat otomatis saat rekam medis disimpan.">
        <x-slot:actions>
            <form method="GET" action="{{ route('doctor.queue.index') }}" class="flex items-center gap-2">
                <input type="date" name="date" value="{{ $date }}" class="admin-input !w-40 !py-2">
                <button class="admin-btn-secondary !py-2">Tampilkan</button>
            </form>
            {{-- Jalan pintas tanggal agar perpindahan hari saat presentasi/uji
                 tidak perlu membuka date picker. --}}
            <div class="flex items-center gap-1">
                <a href="{{ route('doctor.queue.index', ['date' => today()->toDateString()]) }}"
                   class="admin-btn-ghost !py-2 text-xs @if($date === today()->toDateString()) !bg-primary/10 !text-primary @endif">{{ __('doctor.today') }}</a>
                <a href="{{ route('doctor.queue.index', ['date' => today()->addDay()->toDateString()]) }}"
                   class="admin-btn-ghost !py-2 text-xs @if($date === today()->addDay()->toDateString()) !bg-primary/10 !text-primary @endif">Besok</a>
                <a href="{{ route('doctor.queue.index', ['date' => $date]) }}"
                   class="admin-btn-ghost !py-2 text-xs" title="Muat ulang data antrian">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">refresh</span>
                    Muat ulang
                </a>
            </div>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Identitas papan: dokter + klinik + tanggal + jumlah menunggu. --}}
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
        <span class="inline-flex items-center gap-2 font-semibold text-slate-800 dark:text-slate-200">
            <span class="material-symbols-outlined text-[18px] text-primary" aria-hidden="true">stethoscope</span>
            {{ $doctor->name }}
        </span>
        <span class="text-slate-300 dark:text-slate-600">|</span>
        <span class="text-slate-600 dark:text-slate-300">{{ $doctor->clinic?->name ?? 'Klinik' }}</span>
        <span class="text-slate-300 dark:text-slate-600">|</span>
        <span class="text-slate-600 dark:text-slate-300">
            Tanggal {{ \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d F Y') }}
        </span>
        <span class="text-slate-300 dark:text-slate-600">|</span>
        <span class="inline-flex items-center gap-1.5 font-semibold text-amber-700 dark:text-amber-300">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">hourglass_top</span>
            {{ $stats['waiting'] }} menunggu
        </span>
    </div>

    @php
        // Kelas ditulis eksplisit (bukan "border-{{ $tone }}-200") agar tidak
        // hilang saat Tailwind memangkas kelas yang tidak terdeteksi.
        $flashStyles = [
            'success' => ['box' => 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-900/20 dark:text-emerald-200', 'icon' => 'check_circle'],
            'error' => ['box' => 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900/60 dark:bg-rose-900/20 dark:text-rose-200', 'icon' => 'error'],
            'warning' => ['box' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200', 'icon' => 'warning'],
        ];
    @endphp

    @foreach($flashStyles as $flash => $style)
        @if(session($flash))
            <div class="flex items-center gap-3 rounded-2xl border px-5 py-3.5 text-sm font-medium {{ $style['box'] }}">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">{{ $style['icon'] }}</span>
                <span>{{ session($flash) }}</span>
            </div>
        @endif
    @endforeach

    <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <x-admin.stat-card label="Menunggu" :value="$stats['waiting']" icon="hourglass_top" tone="amber" />
        <x-admin.stat-card label="{{ __('doctor.in_progress') }}" :value="$stats['serving']" icon="stethoscope" tone="primary" />
        <x-admin.stat-card label="Selesai" :value="$stats['done']" icon="task_alt" tone="blue" />
        <x-admin.stat-card label="{{ __('doctor.no_show') }}" :value="$stats['no_show']" icon="person_off" tone="rose" />
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-admin.panel title="{{ __('doctor.in_progress_title') }}" subtitle="{{ __('doctor.in_progress_hint') }}" flush>
            @forelse($serving as $booking)
                <div class="border-b border-slate-100 px-5 py-4 last:border-0 dark:border-slate-800">
                    <div class="flex items-start gap-4">
                        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-lg font-bold tabular-nums text-primary">
                            {{ $booking->queue_number }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                                {{ $booking->pet->name ?? '—' }}
                                <span class="text-xs font-normal text-slate-500">· {{ $booking->pet->species ?? '' }}</span>
                            </p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $booking->user->name ?? '—' }} · {{ $booking->booking_time }}
                            </p>
                            @if($booking->notes)
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Keluhan: {{ $booking->notes }}</p>
                            @endif
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if($booking->medicalRecord)
                            <a href="{{ route('doctor.medical-records.show', $booking->medicalRecord->id) }}" class="admin-btn-secondary !py-2 text-xs">{{ __('doctor.open_record') }}</a>
                        @else
                            <a href="{{ route('doctor.medical-records.create', $booking->id) }}" class="admin-btn-primary !py-2 text-xs">{{ __('doctor.create_record') }}</a>
                        @endif
                        <a href="{{ route('doctor.bookings.show', $booking->id) }}" class="admin-btn-ghost !py-2 text-xs">{{ __('doctor.booking_detail') }}</a>
                    </div>
                </div>
            @empty
                <div class="px-5 py-8">
                    <x-admin.empty-state title="{{ __('doctor.no_in_progress') }}" icon="stethoscope" tone="slate" />
                </div>
            @endforelse
        </x-admin.panel>

        <x-admin.panel title="Menunggu" subtitle="{{ __('doctor.call_in_order') }}" flush>
            @forelse($waiting as $booking)
                <div class="border-b border-slate-100 px-5 py-4 last:border-0 dark:border-slate-800">
                    <div class="flex items-start gap-4">
                        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-lg font-bold tabular-nums text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                            {{ $booking->queue_number }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                                {{ $booking->pet->name ?? '—' }}
                                <span class="text-xs font-normal text-slate-500">· {{ $booking->pet->species ?? '' }}</span>
                            </p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $booking->user->name ?? '—' }} · {{ $booking->booking_time }}
                            </p>
                            @if($booking->notes)
                                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Keluhan: {{ $booking->notes }}</p>
                            @endif
                            @if($booking->queue_status === QueueService::STATUS_CALLED)
                                <p class="mt-1 text-xs font-semibold text-primary">Sudah dipanggil {{ $booking->called_at?->format('H:i') }}</p>
                            @endif
                        </div>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if($booking->queue_status === QueueService::STATUS_WAITING)
                            <form method="POST" action="{{ route('doctor.queue.call', $booking->id) }}">
                                @csrf
                                <button class="admin-btn-primary !py-2 text-xs">Panggil</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('doctor.queue.recall', $booking->id) }}">
                                @csrf
                                <button class="admin-btn-secondary !py-2 text-xs">{{ __('doctor.recall') }}</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('doctor.queue.start', $booking->id) }}">
                            @csrf
                            <button class="admin-btn-secondary !py-2 text-xs">{{ __('doctor.start_exam') }}</button>
                        </form>
                        <form method="POST" action="{{ route('doctor.queue.skip', $booking->id) }}" class="flex items-center gap-2">
                            @csrf
                            <input type="text" name="reason" placeholder="{{ __('doctor.skip_reason') }}" class="admin-input !w-40 !py-1.5 !text-xs">
                            <button class="admin-btn-ghost !py-2 text-xs"
                                    onclick="return confirm('Tandai pasien tidak merespons panggilan?')">Lewati</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="px-5 py-8">
                    <x-admin.empty-state
                        title="{{ __('doctor.no_waiting') }}"
                        description="Tanggal {{ \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d F Y') }} — pasien muncul setelah check-in. Pastikan Anda login sebagai dokter pemilik booking dan tanggal kunjungannya benar."
                        icon="hourglass_empty"
                        tone="slate" />
                </div>
            @endforelse
        </x-admin.panel>
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-admin.panel title="{{ __('doctor.not_checked_in') }}" subtitle="{{ __('doctor.not_checked_in_hint') }}" flush>
            @forelse($notCheckedIn as $booking)
                <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-800 dark:text-slate-200">
                            {{ $booking->pet->name ?? '—' }} · {{ $booking->booking_time }}
                        </p>
                        <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $booking->user->name ?? '—' }}</p>
                    </div>
                    <span class="text-[11px] uppercase tracking-wider text-slate-500">{{ $booking->status }}</span>
                    @if($booking->status === 'confirmed')
                        <form method="POST" action="{{ route('doctor.queue.check-in', $booking->id) }}">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date }}">
                            <button class="admin-btn-secondary !px-2.5 !py-1.5 text-[11px]">{{ __('doctor.check_in_now') }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="px-5 py-6">
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('doctor.all_checked_in') }}</p>
                </div>
            @endforelse
        </x-admin.panel>

        <x-admin.panel title="{{ __('doctor.finished_and_skipped') }}" flush>
            @forelse($finished as $booking)
                <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800">
                    <span class="w-9 text-sm font-bold tabular-nums text-slate-500">{{ $booking->queue_number }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm text-slate-700 dark:text-slate-300">{{ $booking->pet->name ?? '—' }}</p>
                        <p class="text-[11px] text-slate-500">
                            {{ $booking->queue_finished_at?->format('H:i') }}
                            @if($booking->queue_note) · {{ $booking->queue_note }} @endif
                        </p>
                    </div>
                    <x-admin.badge :label="QueueService::statusLabel($booking->queue_status)"
                                   :tone="$booking->queue_status === QueueService::STATUS_DONE ? 'primary' : 'rose'" dot />
                    @if($booking->queue_status === QueueService::STATUS_NO_SHOW)
                        <form method="POST" action="{{ route('doctor.queue.restore', $booking->id) }}">
                            @csrf
                            <button class="admin-btn-ghost !px-2 !py-1 text-[11px]" title="{{ __('doctor.restore_queue') }}">
                                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">undo</span>
                            </button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="px-5 py-6">
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('doctor.no_finished') }}</p>
                </div>
            @endforelse
        </x-admin.panel>
    </div>
</div>
@endsection
