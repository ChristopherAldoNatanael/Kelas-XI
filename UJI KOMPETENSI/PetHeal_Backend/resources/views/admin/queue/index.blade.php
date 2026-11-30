@extends('layouts.admin')

@section('title', __('admin.queue_title') . ' — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', __('admin.queue_title'))

@php
    use App\Services\QueueService;
@endphp

@section('content')
<div class="space-y-6" data-auto-refresh="30" data-auto-refresh-key="admin-queue">
    <x-admin.page-header
        :title="__('admin.queue_title') . ' · ' . ($clinicName ?? 'Klinik')"
        :eyebrow="__('admin.eyebrow_operations')"
        icon="groups"
        :description="__('admin.queue_desc')">
        <x-slot:actions>
            <form method="GET" action="{{ route('admin.queue.index') }}" class="flex flex-wrap items-center gap-2">
                <label for="queue-date" class="sr-only">Tanggal antrian</label>
                <input id="queue-date" type="date" name="date" value="{{ $date }}" class="admin-input !w-40 !py-2">
                <label for="queue-doctor" class="sr-only">Filter dokter</label>
                <select id="queue-doctor" name="doctor_id" class="admin-input !w-48 !py-2">
                    <option value="">Semua dokter</option>
                    @foreach($doctors as $doctorOption)
                        <option value="{{ $doctorOption->id }}" @selected((int) $doctorId === $doctorOption->id)>
                            {{ $doctorOption->name }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="admin-btn-secondary !py-2">{{ __('admin.show') }}</button>
            </form>
            {{-- Jalan pintas tanggal: presentasi/uji operasional sering perlu
                 berpindah antara hari ini dan besok tanpa membuka date picker. --}}
            <div class="flex items-center gap-1">
                <a href="{{ route('admin.queue.index', ['date' => today()->toDateString(), 'doctor_id' => $doctorId ?: null]) }}"
                   class="admin-btn-ghost !py-2 text-xs @if($date === today()->toDateString()) !bg-primary/10 !text-emerald-800 @endif">Hari ini</a>
                <a href="{{ route('admin.queue.index', ['date' => today()->addDay()->toDateString(), 'doctor_id' => $doctorId ?: null]) }}"
                   class="admin-btn-ghost !py-2 text-xs @if($date === today()->addDay()->toDateString()) !bg-primary/10 !text-emerald-800 @endif">Besok</a>
                {{-- Muat ulang manual: setelah pasien check-in dari aplikasi,
                     papan tidak perlu menunggu auto-refresh 30 detik. --}}
                <a href="{{ route('admin.queue.index', ['date' => $date, 'doctor_id' => $doctorId ?: null]) }}"
                   class="admin-btn-ghost !py-2 text-xs" title="Muat ulang data antrian">
                    <span class="material-symbols-outlined text-[16px]" aria-hidden="true">refresh</span>
                    Muat ulang
                </a>
            </div>
            <form method="POST" action="{{ route('admin.queue.call-next') }}">
                @csrf
                <input type="hidden" name="date" value="{{ $date }}">
                <button type="submit" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">campaign</span>
                    {{ __('admin.queue_call_next') }}
                </button>
            </form>
            <button type="button" id="auto-refresh-toggle"
                    class="admin-filter-chip"
                    data-label-on="Auto 30 detik"
                    data-label-off="Auto dijeda"
                    aria-pressed="true"
                    title="Halaman memperbarui data setiap 30 detik saat tab aktif">
                Auto 30 detik
            </button>
        </x-slot:actions>
    </x-admin.page-header>

    @foreach(['success' => 'emerald', 'error' => 'rose', 'warning' => 'amber'] as $flash => $tone)
        @if(session($flash))
            <div class="flex items-center gap-3 rounded-2xl border border-{{ $tone }}-200 bg-{{ $tone }}-50 px-5 py-3.5 text-sm font-medium text-{{ $tone }}-700 dark:border-{{ $tone }}-900/60 dark:bg-{{ $tone }}-900/20">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">
                    {{ $flash === 'success' ? 'check_circle' : ($flash === 'error' ? 'error' : 'warning') }}
                </span>
                <span>{{ session($flash) }}</span>
            </div>
        @endif
    @endforeach

    {{-- Identitas papan: klinik + tanggal + jumlah menunggu. Tanpa ini staf
         yang memegang lebih dari satu akun klinik mudah mengira check-in
         tidak masuk padahal papan sedang menampilkan klinik lain. --}}
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
        <span class="inline-flex items-center gap-2 font-semibold text-slate-800 dark:text-slate-200">
            <span class="material-symbols-outlined text-[18px] text-primary" aria-hidden="true">local_hospital</span>
            {{ $clinicName ?? 'Klinik' }}
        </span>
        <span class="text-slate-300 dark:text-slate-600">|</span>
        <span class="text-slate-600 dark:text-slate-300">
            Tanggal {{ \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d F Y') }}
        </span>
        <span class="text-slate-300 dark:text-slate-600">|</span>
        <span class="inline-flex items-center gap-1.5 font-semibold text-amber-700 dark:text-amber-300">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">hourglass_top</span>
            {{ $board['stats']['waiting'] }} menunggu
        </span>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
        <x-admin.stat-card :label="__('admin.queue_waiting')" :value="$board['stats']['waiting']" icon="hourglass_top" tone="amber" />
        <x-admin.stat-card :label="__('admin.queue_serving')" :value="$board['stats']['serving']" icon="stethoscope" tone="primary" />
        <x-admin.stat-card :label="__('admin.queue_done')" :value="$board['stats']['done']" icon="task_alt" tone="blue" />
        <x-admin.stat-card :label="__('admin.queue_no_show')" :value="$board['stats']['no_show']" icon="person_off" tone="rose" />
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1.3fr_1fr]">
        <div class="space-y-6">
            {{-- Sedang ditangani --}}
            <x-admin.panel :title="__('admin.queue_serving')" :subtitle="__('admin.queue_serving_desc')" flush>
                @forelse($board['serving'] as $booking)
                    <div class="flex items-center gap-4 border-b border-slate-100 px-5 py-4 last:border-0 dark:border-slate-800">
                        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-2xl bg-primary/10 text-lg font-bold tabular-nums text-primary">
                            {{ $booking->queue_number }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-200">
                                {{ $booking->pet->name ?? '—' }}
                                <span class="text-xs font-normal text-slate-500">· {{ $booking->doctor->name ?? '—' }}</span>
                            </p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ $booking->user->name ?? '—' }} · {{ $booking->booking_time }}
                            </p>
                            @if($booking->notes)
                                <p class="truncate text-xs text-slate-500" title="{{ $booking->notes }}">
                                    Keluhan: {{ \Illuminate\Support\Str::limit($booking->notes, 80) }}
                                </p>
                            @endif
                        </div>
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                                @csrf
                                <input type="hidden" name="queue_status" value="{{ QueueService::STATUS_DONE }}">
                                <button class="admin-btn-secondary !py-2 text-xs">{{ __('admin.queue_mark_done') }}</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-8">
                        <x-admin.empty-state :title="__('admin.queue_empty_serving')" icon="stethoscope" tone="slate" />
                    </div>
                @endforelse
            </x-admin.panel>

            {{-- Menunggu --}}
            <x-admin.panel :title="__('admin.queue_waiting')" :subtitle="__('admin.queue_waiting_desc')" flush>
                @forelse($board['waiting'] as $booking)
                    <div class="flex items-center gap-4 border-b border-slate-100 px-5 py-4 last:border-0 dark:border-slate-800">
                        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-lg font-bold tabular-nums text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                            {{ $booking->queue_number }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-200">
                                {{ $booking->pet->name ?? '—' }}
                                <span class="text-xs font-normal text-slate-500">· {{ $booking->doctor->name ?? '—' }}</span>
                            </p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ $booking->user->name ?? '—' }} · {{ __('admin.queue_booked_at') }} {{ $booking->booking_time }}
                            </p>
                            @if($booking->notes)
                                <p class="truncate text-xs text-slate-500" title="{{ $booking->notes }}">
                                    Keluhan: {{ \Illuminate\Support\Str::limit($booking->notes, 80) }}
                                </p>
                            @endif
                        </div>
                        <div class="flex flex-wrap justify-end gap-2">
                            @if($booking->queue_status === QueueService::STATUS_WAITING)
                                <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                                    @csrf
                                    <input type="hidden" name="queue_status" value="{{ QueueService::STATUS_CALLED }}">
                                    <button class="admin-btn-primary !py-2 text-xs">Panggil</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                                    @csrf
                                    <input type="hidden" name="queue_status" value="{{ QueueService::STATUS_CALLED }}">
                                    <button class="admin-btn-secondary !py-2 text-xs">Panggil ulang</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                                @csrf
                                <input type="hidden" name="queue_status" value="{{ QueueService::STATUS_IN_SERVICE }}">
                                <button class="admin-btn-primary !py-2 text-xs">{{ __('admin.queue_start_service') }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                                @csrf
                                <input type="hidden" name="queue_status" value="{{ QueueService::STATUS_NO_SHOW }}">
                                <button class="admin-btn-ghost !py-2 text-xs"
                                        onclick="return confirm('{{ __('admin.queue_no_show_confirm') }}')">
                                    {{ __('admin.queue_no_show') }}
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-8">
                        <x-admin.empty-state
                            :title="__('admin.queue_empty_waiting')"
                            :description="'Tanggal ' . \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d F Y') . ' — ' . (currentClinic()?->name ?? 'klinik ini') . '. Pasien muncul di sini setelah check-in. Pastikan akun ini login pada klinik dan tanggal kunjungan yang sama.'"
                            icon="hourglass_empty"
                            tone="slate" />
                    </div>
                @endforelse
            </x-admin.panel>
        </div>

        <div class="space-y-6">
            {{-- Belum check-in --}}
            <x-admin.panel :title="__('admin.queue_not_checked_in')" :subtitle="__('admin.queue_not_checked_in_desc')" flush>
                @forelse($notCheckedIn as $booking)
                    <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-800 dark:text-slate-200">
                                {{ $booking->pet->name ?? '—' }} · {{ $booking->booking_time }}
                            </p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ $booking->doctor->name ?? '—' }}
                                @if($booking->status === 'pending')
                                    · {{ __('admin.queue_needs_confirm') }}
                                @endif
                                @if($booking->queue_number)
                                    · punya nomor {{ \App\Services\QueueService::label($booking->queue_number) }}
                                    tanggal {{ $booking->queue_date?->format('d M') }} — check-in ulang untuk tanggal ini
                                @endif
                            </p>
                        </div>
                        @if($booking->status === 'confirmed')
                            <form method="POST" action="{{ route('admin.queue.check-in', $booking->id) }}">
                                @csrf
                                <input type="hidden" name="date" value="{{ $date }}">
                                <button class="admin-btn-secondary !py-2 text-xs">{{ __('admin.queue_check_in') }}</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('admin.bookings.confirm', $booking->id) }}">
                                @csrf
                                <button class="admin-btn-secondary !py-2 text-xs">{{ __('admin.confirm') }}</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="px-5 py-6">
                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('admin.queue_all_checked_in') }}</p>
                    </div>
                @endforelse
            </x-admin.panel>

            {{-- Selesai & tidak datang --}}
            <x-admin.panel :title="__('admin.queue_finished')" :subtitle="__('admin.queue_finished_desc')" flush>
                @forelse($board['finished'] as $booking)
                    <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800">
                        <span class="w-9 text-sm font-bold tabular-nums text-slate-500">{{ $booking->queue_number }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm text-slate-700 dark:text-slate-300">{{ $booking->pet->name ?? '—' }}</p>
                            <p class="text-[11px] text-slate-500">
                                {{ $booking->queue_finished_at?->format('H:i') }}
                                @if($booking->queue_note)
                                    · {{ $booking->queue_note }}
                                @endif
                            </p>
                        </div>
                        <x-admin.badge
                            :label="QueueService::statusLabel($booking->queue_status)"
                            :tone="$booking->queue_status === QueueService::STATUS_DONE ? 'primary' : 'rose'"
                            dot />
                    </div>
                @empty
                    <div class="px-5 py-6">
                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('admin.queue_empty_finished') }}</p>
                    </div>
                @endforelse
            </x-admin.panel>
        </div>
    </div>

    {{-- Riwayat perubahan status hari itu. Dibaca dari audit log yang sudah
         ditulis aksi antrian, jadi tidak ada tabel riwayat kedua. --}}
    <x-admin.panel title="Riwayat Perubahan Antrian" subtitle="Check-in, panggilan, dan perubahan status pada tanggal ini" flush>
        @forelse($history as $entry)
            <div class="flex items-start gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800">
                <span class="material-symbols-outlined mt-0.5 text-[18px] text-slate-500" aria-hidden="true">history</span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm text-slate-700 dark:text-slate-300">{{ $entry->description }}</p>
                    <p class="text-[11px] text-slate-500">
                        {{ $entry->created_at?->format('H:i') }}
                        @if($entry->user)
                            · {{ $entry->user->name }}
                        @endif
                    </p>
                </div>
            </div>
        @empty
            <div class="px-5 py-6">
                <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada perubahan status pada tanggal ini.</p>
            </div>
        @endforelse
    </x-admin.panel>
</div>
@endsection
