@extends('layouts.admin')

@section('title', 'Laporan Bulanan — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', 'Laporan Bulanan')

@section('content')
@php
    $formatRp = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
    $maxServiceAmount = collect($services)->max('amount') ?: 1;
@endphp

<div class="space-y-6">

    <x-admin.page-header
        title="Laporan bulanan"
        eyebrow="Analitik klinik"
        icon="summarize"
        :description="'Kunjungan, pendapatan, retensi pasien, dan no-show untuk periode ' . $start->translatedFormat('F Y') . '. Angka memakai definisi yang sama dengan dashboard.'">
        <x-slot:actions>
            <a href="{{ route('admin.reports.monthly.export', ['month' => $month]) }}" class="admin-btn-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">download</span>
                Unduh CSV
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.reports.monthly') }}"
          class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200/70 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <label for="report-month" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Bulan</label>
            <input id="report-month" type="month" name="month" value="{{ $month }}" class="admin-input">
        </div>
        <button type="submit" class="admin-btn-primary !px-3 !py-2 !text-[12px]">Tampilkan</button>
        <p class="text-[11px] text-slate-500">
            {{ $start->translatedFormat('d M Y') }} &ndash; {{ $end->translatedFormat('d M Y') }}
        </p>
    </form>

    {{-- Kartu ringkasan --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat-card label="Total kunjungan" :value="$visits['total']" icon="event_available"
                           :hint="$visits['completed'] . ' selesai · ' . $visits['cancelled'] . ' dibatalkan'" />
        <x-admin.stat-card label="Pendapatan diterima" :value="$formatRp($revenue['total'])" icon="payments" tone="blue"
                           :hint="$revenue['refunds'] > 0 ? 'Refund ' . $formatRp($revenue['refunds']) . ' sudah dikurangkan' : 'Tanpa refund pada periode ini'" />
        <x-admin.stat-card label="Pasien unik" :value="$patients['total']" icon="groups" tone="violet"
                           :hint="$patients['new'] . ' baru · ' . $patients['returning'] . ' kembali'" />
        <x-admin.stat-card label="No-show" :value="$visits['no_show'] . ' (' . $visits['no_show_rate'] . '%)'" icon="person_off"
                           :tone="$visits['no_show_rate'] > 10 ? 'rose' : 'amber'"
                           hint="Pasien yang tidak hadir pada jadwalnya" />
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- Pendapatan --}}
        <x-admin.panel title="Rincian pendapatan" subtitle="Uang yang benar-benar diterima klinik pada periode ini.">
            <ul class="space-y-3">
                @foreach($revenue['lines'] as $line)
                    <li class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3 last:border-0 last:pb-0 dark:border-slate-800">
                        <span class="text-xs text-slate-600 dark:text-slate-300">{{ $line['label'] }}</span>
                        <span class="text-sm font-semibold tabular-nums text-slate-800 dark:text-slate-100">{{ $formatRp($line['amount']) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4 flex items-center justify-between rounded-xl bg-emerald-50 px-4 py-3 dark:bg-emerald-950/30">
                <span class="text-xs font-bold uppercase tracking-[0.12em] text-emerald-700 dark:text-emerald-400">Total diterima</span>
                <span class="text-base font-bold tabular-nums text-emerald-800 dark:text-emerald-300">{{ $formatRp($revenue['total']) }}</span>
            </div>
        </x-admin.panel>

        {{-- Pasien --}}
        <x-admin.panel title="Pasien baru vs kembali" subtitle="Dasar untuk menilai apakah pengingat kontrol berhasil.">
            @php($patientTotal = max($patients['total'], 1))
            <div class="space-y-4">
                <div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">Pasien baru</span>
                        <span class="tabular-nums text-slate-500">{{ $patients['new'] }}</span>
                    </div>
                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ (int) round($patients['new'] / $patientTotal * 100) }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">Pasien kembali</span>
                        <span class="tabular-nums text-slate-500">{{ $patients['returning'] }}</span>
                    </div>
                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                        <div class="h-full rounded-full bg-sky-500" style="width: {{ (int) round($patients['returning'] / $patientTotal * 100) }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">No-show</span>
                        <span class="tabular-nums text-slate-500">{{ $visits['no_show'] }} dari {{ max($visits['total'], 1) }} booking</span>
                    </div>
                    <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                        <div class="h-full rounded-full bg-rose-500" style="width: {{ (int) round($visits['no_show'] / max($visits['total'], 1) * 100) }}%"></div>
                    </div>
                </div>
            </div>

            <p class="mt-4 rounded-xl bg-slate-50 px-3 py-2 text-[11px] leading-5 text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                Pasien dihitung sekali walau ia datang beberapa kali. "Baru" berarti kunjungan pertamanya di klinik ini jatuh pada periode laporan.
            </p>
        </x-admin.panel>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- Per dokter --}}
        <x-admin.panel title="Kunjungan per dokter" :subtitle="'Total ' . $visits['total'] . ' kunjungan pada periode ini.'" flush>
            @if($doctors === [])
                <x-admin.empty-state title="Belum ada kunjungan" description="Belum ada booking pada periode ini." icon="medical_services" tone="slate" />
            @else
                <ul class="divide-y divide-slate-100/70 dark:divide-slate-800/70">
                    @foreach($doctors as $row)
                        <li class="px-5 py-3.5">
                            <div class="flex items-center justify-between gap-3">
                                <p class="truncate text-xs font-semibold text-slate-700 dark:text-slate-200">{{ $row['name'] }}</p>
                                <p class="flex-shrink-0 text-[11px] tabular-nums text-slate-500">{{ $row['visits'] }} kunjungan · {{ $row['completed'] }} selesai</p>
                            </div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div class="h-full rounded-full bg-primary" style="width: {{ (int) round($row['visits'] / max($maxDoctorVisits, 1) * 100) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.panel>

        {{-- Per layanan --}}
        <x-admin.panel title="Pendapatan per layanan" subtitle="Sepuluh layanan teratas pada periode ini." flush>
            @if($services === [])
                <x-admin.empty-state title="Belum ada layanan" description="Tambahkan layanan agar pendapatan bisa dianalisis per jenis." icon="price_change" tone="slate" />
            @else
                <ul class="divide-y divide-slate-100/70 dark:divide-slate-800/70">
                    @foreach($services as $row)
                        <li class="px-5 py-3.5">
                            <div class="flex items-center justify-between gap-3">
                                <p class="truncate text-xs font-semibold text-slate-700 dark:text-slate-200">{{ $row['name'] }}</p>
                                <p class="flex-shrink-0 text-[11px] tabular-nums text-slate-500">{{ $row['bookings'] }} booking · {{ $formatRp($row['amount']) }}</p>
                            </div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div class="h-full rounded-full bg-sky-500" style="width: {{ (int) round($row['amount'] / max($maxServiceAmount, 1) * 100) }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-admin.panel>
    </div>
</div>
@endsection
