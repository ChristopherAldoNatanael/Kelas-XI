@extends('layouts.admin')

@php
    $currency = static fn ($amount) => format_rupiah($amount);
    $owner = $record->booking?->user;
    $extraStatus = $record->extra_payment_status ?? 'not_required';
@endphp

@section('title', __('doctor.record_number') . $record->id . ' — ' . ($doctor->clinic?->name ?? 'PetHeal'))
@section('header', 'Rekam Medis')

@section('content')
<div class="space-y-6">

    <x-admin.page-header
        :title="__('doctor.record_number') . $record->id"
        eyebrow="Dokumentasi Klinis"
        icon="clinical_notes"
        :description="'Hasil pemeriksaan ' . ($record->pet->name ?? 'pasien') . ' pada ' . \Carbon\Carbon::parse($record->booking?->booking_date)->locale(app()->getLocale())->translatedFormat('d F Y') . '.'">
        <x-slot:actions>
            @unless($record->isVoided())
                <a href="{{ route('doctor.medical-records.edit', $record->id) }}" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">edit</span>
                    Perbarui
                </a>
            @endunless
            <a href="{{ route('doctor.medical-records.resume', $record->id) }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">picture_as_pdf</span>
                Resume medis
            </a>
            <a href="{{ route('doctor.bookings.show', $record->booking_id) }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">event_note</span>
                Lihat Booking
            </a>
            <a href="{{ route('doctor.medical-records.index') }}" class="admin-btn-ghost">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                Daftar
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @if($record->isVoided())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-900/20 dark:text-rose-300">
            <strong>Rekam medis dibatalkan</strong>
            {{ optional($record->voided_at)->format('d/m/Y H:i') }}.
            Alasan: {{ $record->void_reason ?: '—' }}.
        </div>
    @endif

    @if($record->hasVoidRequest())
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200">
            <p class="font-semibold">Permintaan pembatalan sedang ditinjau admin</p>
            <p class="mt-1 text-xs leading-5">
                Dikirim {{ optional($record->void_requested_at)->translatedFormat('d M Y, H:i') }}.
                Alasan: {{ $record->void_request_reason ?: '—' }}.
                Rekam medis tetap berlaku sampai admin menyetujui.
            </p>
        </div>
    @elseif(! $record->isVoided())
        <details class="group rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-3.5">
                <span class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300">
                    <span class="material-symbols-outlined text-[18px] text-rose-500" aria-hidden="true">report</span>
                    Ajukan pembatalan rekam medis
                </span>
                <span class="material-symbols-outlined text-slate-400 transition-transform group-open:rotate-180" aria-hidden="true">expand_more</span>
            </summary>
            <form method="POST" action="{{ route('doctor.medical-records.void-request', $record->id) }}"
                  class="space-y-3 border-t border-slate-100 px-5 py-4 dark:border-slate-800"
                  onsubmit="return confirm('Kirim permintaan pembatalan? Admin klinik akan meninjau.')">
                @csrf
                <label for="void-request-reason" class="admin-label">Alasan pembatalan</label>
                <textarea id="void-request-reason" name="reason" rows="3" required minlength="10" maxlength="500"
                          class="admin-input"
                          placeholder="Contoh: salah memilih pasien saat mengisi rekam medis."></textarea>
                <p class="text-[11px] leading-5 text-slate-500 dark:text-slate-400">
                    Rekam medis tidak langsung hilang. Admin memutuskan, dan seluruh riwayat tetap tercatat.
                </p>
                <button type="submit" class="admin-btn-secondary !py-2 text-xs">
                    Kirim permintaan
                </button>
            </form>
        </details>
    @endif

    @include('medical-records.partials.emergency-panel', ['routeBase' => 'doctor.medical-records'])

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1.6fr_0.95fr]">
        <div class="space-y-6">
            <x-admin.panel title="{{ __('doctor.clinical_summary') }}" subtitle="{{ __('doctor.clinical_summary_hint') }}">
                <div class="space-y-4">
                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Diagnosis</p>
                        <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->diagnosis ?: '—' }}</p>
                    </div>

                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('doctor.treatment') }}</p>
                        <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->treatment ?: '—' }}</p>
                    </div>

                    @if($record->medicine)
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('doctor.prescription') }}</p>
                            <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->medicine }}</p>
                        </div>
                    @endif

                    @if($record->notes)
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('doctor.additional_notes') }}</p>
                            <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->notes }}</p>
                        </div>
                    @endif

                    @if($record->vitals)
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tanda vital</p>
                            <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">
                                Suhu {{ $record->vitals->temperature_c ?: '—' }} °C ·
                                Jantung {{ $record->vitals->heart_rate ?: '—' }}/mnt ·
                                Napas {{ $record->vitals->respiratory_rate ?: '—' }}/mnt ·
                                BCS {{ $record->vitals->bcs ?: '—' }} ·
                                Berat {{ $record->vitals->weight_kg ?: '—' }} kg
                            </p>
                        </div>
                    @endif

                    @if($record->prescriptionItems->isNotEmpty())
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Resep terstruktur</p>
                            <ul class="mt-2 space-y-2">
                                @foreach($record->prescriptionItems as $item)
                                    <li class="text-sm text-slate-700 dark:text-slate-300">
                                        <span class="font-semibold">{{ $item->medicine_name }}</span>
                                        — {{ format_qty((float) $item->quantity) }} {{ $item->unit }}
                                        @if($item->dose) · {{ $item->dose }} @endif
                                        @if($item->frequency) · {{ $item->frequency }} @endif
                                        @if($item->batch_number) · batch {{ $item->batch_number }} @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </x-admin.panel>

            <x-admin.panel title="{{ __('doctor.cost_breakdown') }}" subtitle="{{ __('doctor.cost_breakdown_hint') }}">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <x-admin.stat-card label="Konsultasi" :value="$currency($record->cost ?? 0)" icon="stethoscope" tone="blue" />
                    <x-admin.stat-card label="Tindakan" :value="$currency($record->treatment_cost ?? 0)" icon="medical_services" tone="violet" />
                    <x-admin.stat-card label="Obat" :value="$currency($record->medicine_cost ?? 0)" icon="medication" tone="amber" />
                </div>

                <div class="mt-5 flex flex-col gap-4 rounded-2xl border border-emerald-200/70 bg-emerald-50/60 p-5 sm:flex-row sm:items-center sm:justify-between dark:border-emerald-900/60 dark:bg-emerald-900/20">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-400">{{ __('doctor.total_medical_cost') }}</p>
                        <p class="mt-1.5 text-3xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white">
                            {{ $currency($record->total_medical_cost ?? 0) }}
                        </p>
                    </div>
                    <div class="flex flex-col items-start gap-2 sm:items-end">
                        <x-admin.badge
                            :label="\App\Support\AdminStatus::extraPaymentLabel($extraStatus)"
                            :tone="\App\Support\AdminStatus::extraPaymentTone($extraStatus)"
                            dot />
                        <p class="max-w-[15rem] text-[11px] leading-5 text-slate-500 sm:text-right dark:text-slate-400">
                            Pelunasan dan verifikasi pembayaran ditangani admin klinik.
                        </p>
                    </div>
                </div>
            </x-admin.panel>
        </div>

        <div class="space-y-6">
            <x-admin.panel title="{{ __('doctor.patient_and_owner') }}">
                <div class="space-y-3">
                    <div class="flex items-center gap-3 rounded-xl border border-slate-200/70 p-3 dark:border-slate-700">
                        @if($record->pet?->photo_url)
                            <img alt="" class="h-12 w-12 rounded-xl object-cover ring-1 ring-slate-200" src="{{ \App\Support\ImageVariant::url($record->pet->photo, 96) }}" width="48" height="48" decoding="async" alt="{{ $record->pet->name }}">
                        @else
                            <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-900/30">
                                <span class="material-symbols-outlined text-[22px]" aria-hidden="true">pets</span>
                            </span>
                        @endif
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Hewan</p>
                            <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $record->pet->name ?? '—' }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ ucfirst($record->pet->species ?? '—') }}{{ $record->pet->breed ? ' · ' . $record->pet->breed : '' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 rounded-xl border border-slate-200/70 p-3 dark:border-slate-700">
                        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-900/30">
                            <span class="material-symbols-outlined text-[22px]" aria-hidden="true">person</span>
                        </span>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Pemilik</p>
                            <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $owner->name ?? '—' }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $owner->phone ?: ($owner->email ?? '—') }}</p>
                        </div>
                    </div>
                </div>
            </x-admin.panel>

            <x-admin.panel title="{{ __('doctor.visit_follow_up') }}">
                <div class="space-y-3">
                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Kunjungan</p>
                        <p class="mt-1 text-sm font-bold text-slate-900 dark:text-white">
                            {{ \Carbon\Carbon::parse($record->booking?->booking_date)->locale(app()->getLocale())->translatedFormat('d M Y') }}
                        </p>
                        <p class="text-xs tabular-nums text-slate-500 dark:text-slate-400">
                            {{ substr((string) $record->booking?->booking_time, 0, 5) }} · {{ $record->booking?->service->name ?? '—' }}
                        </p>
                    </div>

                    @if($record->next_visit_date)
                        <div class="rounded-xl border border-amber-200/70 bg-amber-50/70 p-4 dark:border-amber-900/60 dark:bg-amber-900/20">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">{{ __('doctor.next_visit') }}</p>
                            <p class="mt-1 text-sm font-bold text-slate-900 dark:text-white">
                                {{ \Carbon\Carbon::parse($record->next_visit_date)->locale(app()->getLocale())->translatedFormat('d M Y') }}
                            </p>
                            <p class="text-xs tabular-nums text-amber-700/80 dark:text-amber-300/80">
                                {{ $record->next_visit_time ? substr((string) $record->next_visit_time, 0, 5) : 'Jam belum ditentukan' }}
                            </p>
                            <p class="mt-1 text-[11px] text-amber-700/80 dark:text-amber-300/80">
                                {{ $record->reminder_sent ? 'Pengingat sudah dikirim ke aplikasi pemilik.' : 'Pengingat akan dikirim otomatis ke aplikasi pemilik.' }}
                            </p>
                        </div>
                    @endif

                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('doctor.note_history') }}</p>
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">
                            Dibuat: {{ optional($record->created_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
                            Diperbarui: {{ optional($record->updated_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
                            Dokter: {{ $record->doctor->name ?? '—' }}
                        </p>
                    </div>
                </div>
            </x-admin.panel>

            <x-admin.panel title="{{ __('doctor.doctor_authority') }}">
                <p class="text-xs leading-6 text-slate-500 dark:text-slate-400">
                    Dokter dapat memperbarui isi klinis dan biaya medis pada rekam medis miliknya.
                    Penagihan, verifikasi pembayaran, dan perubahan jadwal di luar praktik sendiri tetap dikelola admin klinik.
                </p>
            </x-admin.panel>
        </div>
    </div>
</div>
@endsection
