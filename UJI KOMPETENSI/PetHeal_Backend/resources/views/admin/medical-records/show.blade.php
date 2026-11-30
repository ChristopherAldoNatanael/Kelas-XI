@php
    $extraStatus = $record->extra_payment_status ?? 'not_required';
    $currency = static fn ($amount) => format_rupiah($amount);
    $owner = $record->booking?->user;
@endphp

@extends('layouts.admin')

@section('title', __('admin.records_title') . ' #' . $record->id . ' — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', __('admin.records_title'))

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        :title="__('admin.records_title') . ' #' . $record->id"
        :eyebrow="__('admin.documentation_clinical')"
        icon="clinical_notes"
        :description="__('admin.records_desc')">
        <x-slot:actions>
            <a href="{{ route('admin.medical-records.resume', $record->id) }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">picture_as_pdf</span>
                Resume medis
            </a>
            @unless($record->isVoided())
                <a href="{{ route('admin.medical-records.edit', $record->id) }}" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">edit</span>
                    {{ __('admin.edit_record_short') }}
                </a>
            @endunless
            <a href="{{ route('admin.medical-records.index') }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                {{ __('admin.back_to_records') }}
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    @if($record->hasVoidRequest())
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200">
            <p class="font-semibold">Dokter mengajukan pembatalan rekam medis ini</p>
            <p class="mt-1 text-xs leading-5">
                Dikirim {{ optional($record->void_requested_at)->translatedFormat('d M Y, H:i') }}.
                Alasan: {{ $record->void_request_reason ?: '—' }}.
                Tinjau isi rekam medis sebelum memutuskan.
            </p>
            @unless($record->legal_hold)
                <form method="POST" action="{{ route('admin.medical-records.destroy', $record->id) }}"
                      class="mt-3"
                      onsubmit="return confirm('Batalkan rekam medis ini? Tindakan tercatat di audit.')">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="void_reason" value="{{ $record->void_request_reason }}">
                    <button type="submit" class="admin-btn-primary !py-2 text-xs">
                        Setujui pembatalan
                    </button>
                </form>
            @else
                <p class="mt-2 text-xs font-semibold">Rekam medis dalam legal hold. Lepaskan hold sebelum membatalkan.</p>
            @endunless
        </div>
    @endif

    @if($record->isVoided())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-900/20 dark:text-rose-300">
            <strong>Rekam medis dibatalkan</strong>
            {{ optional($record->voided_at)->format('d/m/Y H:i') }}.
            Alasan: {{ $record->void_reason ?: '—' }}.
            Isi tetap disimpan untuk retensi dan audit; rekam medis tidak dapat diubah lagi.
        </div>
    @endif

    @include('medical-records.partials.emergency-panel', ['routeBase' => 'admin.medical-records'])

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1.6fr_0.95fr]">
        <div class="space-y-6">
            <x-admin.panel :title="__('admin.col_clinical_summary')" :subtitle="__('admin.documentation_clinical')">
                <div class="space-y-4">
                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.diagnosis') }}</p>
                        <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->diagnosis }}</p>
                    </div>

                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.treatment') }}</p>
                        <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->treatment }}</p>
                    </div>

                    {{-- SOAP hanya dirender bila diisi; rekam medis lama tetap
                         tampil seperti sebelumnya tanpa blok kosong. --}}
                    @foreach([
                        'subjective' => 'S — Subjective',
                        'objective' => 'O — Objective',
                        'assessment' => 'A — Assessment',
                        'plan' => 'P — Plan',
                    ] as $soapKey => $soapLabel)
                        @if(filled($record->{$soapKey}))
                            <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ $soapLabel }}</p>
                                <p class="mt-2 text-sm leading-6 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $record->{$soapKey} }}</p>
                            </div>
                        @endif
                    @endforeach

                    @if($record->attachments->isNotEmpty())
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Lampiran pemeriksaan</p>
                            <ul class="mt-2 space-y-1.5">
                                @foreach($record->attachments as $attachment)
                                    <li class="flex items-center gap-2 text-sm">
                                        <span class="material-symbols-outlined text-[16px] text-slate-500" aria-hidden="true">
                                            {{ $attachment->isImage() ? 'image' : 'picture_as_pdf' }}
                                        </span>
                                        @if($attachment->url)
                                            <a href="{{ $attachment->url }}" target="_blank" rel="noopener"
                                               class="truncate text-slate-700 underline-offset-2 hover:underline dark:text-slate-300">
                                                {{ $attachment->caption ?: $attachment->original_name }}
                                            </a>
                                        @else
                                            <span class="truncate text-rose-600 dark:text-rose-400">
                                                {{ $attachment->original_name }} — berkas hilang
                                            </span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if($record->prescriptionItems->isNotEmpty())
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Resep obat</p>
                            <ul class="mt-2 space-y-1.5">
                                @foreach($record->prescriptionItems as $item)
                                    <li class="flex items-baseline justify-between gap-3 text-sm">
                                        <span class="text-slate-700 dark:text-slate-300">
                                            {{ $item->medicine_name }}
                                            @if($item->dose)
                                                <span class="text-xs text-slate-500">({{ $item->dose }})</span>
                                            @endif
                                        </span>
                                        <span class="whitespace-nowrap tabular-nums text-slate-500 dark:text-slate-400">
                                            {{ format_qty((float) $item->quantity) }}
                                            {{ $item->unit }}
                                            · {{ format_rupiah($item->subtotal) }}
                                        </span>
                                    </li>
                                    <li class="text-[11px] text-slate-500 dark:text-slate-400" style="margin-left:0;">
                                        @if($item->route) {{ $item->route }} @endif
                                        @if($item->frequency) · {{ $item->frequency }} @endif
                                        @if($item->duration_days) · {{ $item->duration_days }} hari @endif
                                        @if($item->batch_number) · batch {{ $item->batch_number }} @endif
                                        @if($item->expiry_date) · ED {{ $item->expiry_date->format('m/Y') }} @endif
                                        @if($item->is_antibiotic) · antibiotik @endif
                                        @if($item->instruction) · {{ $item->instruction }} @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if($record->medicine)
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.medicine') }}</p>
                            <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->medicine }}</p>
                        </div>
                    @endif

                    @if($record->notes)
                        <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.additional_notes') }}</p>
                            <p class="mt-2 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $record->notes }}</p>
                        </div>
                    @endif
                </div>
            </x-admin.panel>

            @if($record->vitals)
                <x-admin.panel title="Tanda vital" subtitle="Hasil pemeriksaan fisik yang tercatat">
                    <div class="grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
                        @foreach([
                            'Suhu' => $record->vitals->temperature_c ? $record->vitals->temperature_c . ' °C' : '—',
                            'Jantung' => $record->vitals->heart_rate ? $record->vitals->heart_rate . '/mnt' : '—',
                            'Napas' => $record->vitals->respiratory_rate ? $record->vitals->respiratory_rate . '/mnt' : '—',
                            'CRT' => $record->vitals->crt_seconds ? $record->vitals->crt_seconds . ' dtk' : '—',
                            'Mukosa' => $record->vitals->mucosa ?: '—',
                            'Hidrasi' => $record->vitals->hydration ?: '—',
                            'BCS' => $record->vitals->bcs ?: '—',
                            'Skor nyeri' => $record->vitals->pain_score !== null ? $record->vitals->pain_score : '—',
                            'Berat' => $record->vitals->weight_kg ? $record->vitals->weight_kg . ' kg' : '—',
                        ] as $label => $value)
                            <div class="rounded-xl border border-slate-200/70 p-3 dark:border-slate-700">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ $label }}</p>
                                <p class="mt-1 font-semibold text-slate-900 dark:text-white">{{ $value }}</p>
                            </div>
                        @endforeach
                    </div>
                </x-admin.panel>
            @endif

            <x-admin.panel :title="__('admin.billing_breakdown')" :subtitle="__('admin.cost_composition')">                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <x-admin.stat-card :label="__('admin.consultation')" :value="$currency($record->cost ?? 0)" icon="stethoscope" tone="blue" />
                    <x-admin.stat-card :label="__('admin.treatment')" :value="$currency($record->treatment_cost ?? 0)" icon="medical_services" tone="violet" />
                    <x-admin.stat-card :label="__('admin.medicine')" :value="$currency($record->medicine_cost ?? 0)" icon="medication" tone="amber" />
                </div>

                <div class="mt-5 rounded-2xl border border-emerald-200/70 bg-emerald-50/60 p-5 dark:border-emerald-900/60 dark:bg-emerald-900/20">
                    <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-400">
                                {{ __('admin.financial_result') }}
                            </p>
                            <p class="mt-2 text-3xl font-bold tabular-nums tracking-tight text-slate-900 dark:text-white">
                                {{ $currency($record->total_medical_cost ?? 0) }}
                            </p>
                            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ __('admin.financial_result_desc') }}</p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="rounded-xl border border-white/80 bg-white/80 px-4 py-3 dark:border-slate-700 dark:bg-slate-900">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.extra_payment_required') }}</p>
                                <p class="mt-1 text-lg font-bold tabular-nums text-slate-900 dark:text-white">
                                    {{ $currency($record->extra_payment_amount ?? 0) }}
                                </p>
                            </div>
                            <div class="rounded-xl border border-white/80 bg-white/80 px-4 py-3 dark:border-slate-700 dark:bg-slate-900">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.extra_paid') }}</p>
                                <p class="mt-1 text-lg font-bold tabular-nums text-slate-900 dark:text-white">
                                    {{ $currency($record->extra_payment_paid_amount ?? 0) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </x-admin.panel>
        </div>

        <div class="space-y-6">
            <x-admin.panel :title="__('admin.case_participants')" :subtitle="__('admin.people_pet_involved')">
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
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.pet') }}</p>
                            <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $record->pet->name ?? __('admin.pet_placeholder') }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                {{ $record->pet->species ?? __('admin.pet_placeholder') }}{{ $record->pet->breed ? ' · ' . $record->pet->breed : '' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 rounded-xl border border-slate-200/70 p-3 dark:border-slate-700">
                        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-900/30">
                            <span class="material-symbols-outlined text-[22px]" aria-hidden="true">person</span>
                        </span>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.owner') }}</p>
                            <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $owner->name ?? __('admin.unknown_owner') }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $owner->email ?? '—' }}</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 rounded-xl border border-slate-200/70 p-3 dark:border-slate-700">
                        @if($record->doctor?->photo_url)
                            <img alt="" class="h-12 w-12 rounded-xl object-cover ring-1 ring-slate-200" src="{{ \App\Support\ImageVariant::url($record->doctor->photo, 96) }}" width="48" height="48" decoding="async" alt="{{ $record->doctor->name }}">
                        @else
                            <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl bg-violet-50 text-violet-600 dark:bg-violet-900/30">
                                <span class="material-symbols-outlined text-[22px]" aria-hidden="true">stethoscope</span>
                            </span>
                        @endif
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.doctor') }}</p>
                            <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $record->doctor->name ?? '—' }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $record->doctor->specialization ?? __('admin.veterinarian') }}</p>
                            @if($record->doctor->str_number || $record->doctor->sip_number)
                                <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                                    @if($record->doctor->str_number) STR {{ $record->doctor->str_number }} @endif
                                    @if($record->doctor->sip_number) · SIP {{ $record->doctor->sip_number }} @endif
                                </p>
                            @endif
                        </div>
                    </div>
                </div>
            </x-admin.panel>

            <x-admin.panel :title="__('admin.visit_timeline')" :subtitle="__('admin.appointment_and_followup')">
                <div class="space-y-3">
                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.booking_date') }}</p>
                        <p class="mt-1 text-sm font-bold text-slate-900 dark:text-white">
                            {{ \Carbon\Carbon::parse($record->booking?->booking_date)->locale(app()->getLocale())->translatedFormat('d M Y') }}
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ __('admin.at_time', ['time' => \Carbon\Carbon::parse($record->booking?->booking_time)->format('H:i')]) }}
                        </p>
                    </div>

                    @if($record->next_visit_date)
                        <div class="rounded-xl border border-amber-200/70 bg-amber-50/70 p-4 dark:border-amber-900/60 dark:bg-amber-900/20">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">{{ __('admin.follow_up') }}</p>
                            <p class="mt-1 text-sm font-bold text-slate-900 dark:text-white">
                                {{ \Carbon\Carbon::parse($record->next_visit_date)->locale(app()->getLocale())->translatedFormat('d M Y') }}
                            </p>
                            <p class="text-xs text-amber-700/80 dark:text-amber-300/80">
                                @if($record->next_visit_time)
                                    {{ __('admin.at_time', ['time' => \Carbon\Carbon::parse($record->next_visit_time)->format('H:i')]) }}
                                @else
                                    {{ __('admin.schedule_pending_time') }}
                                @endif
                            </p>
                        </div>
                    @endif

                    <div class="rounded-xl border border-slate-200/70 p-4 dark:border-slate-700">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.audit_trail') }}</p>
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">
                            {{ __('common.created_at') }}: {{ optional($record->created_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                        </p>
                        <p class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">
                            {{ __('common.updated_at') }}: {{ optional($record->updated_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                        </p>
                    </div>
                </div>
            </x-admin.panel>

            <x-admin.panel :title="__('admin.extra_payment')">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm text-slate-600 dark:text-slate-300">{{ __('admin.col_financials') }}</span>
                    <x-admin.badge
                        :label="\App\Support\AdminStatus::extraPaymentLabel($extraStatus)"
                        :tone="\App\Support\AdminStatus::extraPaymentTone($extraStatus)"
                        dot />
                </div>
            </x-admin.panel>

            <x-admin.panel title="Alergi hewan" subtitle="Peringatan yang muncul saat dokter meresepkan obat">
                @php($allergies = $record->pet?->allergies?->where('is_active', true) ?? collect())

                @if($allergies->isEmpty())
                    <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada alergi tercatat.</p>
                @else
                    <ul class="space-y-2">
                        @foreach($allergies as $allergy)
                            <li class="flex items-start justify-between gap-3 rounded-xl border border-amber-200/70 bg-amber-50/60 p-3 dark:border-amber-900/60 dark:bg-amber-900/20">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $allergy->allergen }}</p>
                                    <p class="text-xs text-slate-600 dark:text-slate-300">
                                        {{ $allergy->reaction ?: 'Reaksi tidak dicatat' }} · {{ ucfirst($allergy->severity) }}
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('admin.medical-records.allergies.destroy', [$record->id, $allergy->id]) }}"
                                      onsubmit="return confirm('Nonaktifkan alergi ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="admin-icon-btn hover:!text-rose-600" title="Nonaktifkan alergi">
                                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">delete</span>
                                    </button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <form method="POST" action="{{ route('admin.medical-records.allergies.store', $record->id) }}" class="mt-4 space-y-2">
                    @csrf
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <input type="text" name="allergen" required maxlength="100" class="admin-input" placeholder="Alergen, mis. amoksisilin">
                        <input type="text" name="reaction" maxlength="255" class="admin-input" placeholder="Reaksi, mis. gatal dan bengkak">
                    </div>
                    <div class="flex items-center gap-2">
                        <select name="severity" class="admin-input">
                            <option value="ringan">Ringan</option>
                            <option value="sedang">Sedang</option>
                            <option value="berat">Berat</option>
                        </select>
                        <button type="submit" class="admin-btn-secondary whitespace-nowrap">Catat alergi</button>
                    </div>
                </form>
            </x-admin.panel>

            @if($record->revisions->isNotEmpty())
                <x-admin.panel title="Riwayat perubahan" subtitle="Siapa mengubah apa dan kapan">
                    <ol class="space-y-3">
                        @foreach($record->revisions as $revision)
                            <li class="rounded-xl border border-slate-200/70 p-3 dark:border-slate-700">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                                        {{ ucfirst($revision->action) }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ optional($revision->created_at)->format('d/m/Y H:i') }}
                                        · {{ $revision->changedBy?->name ?? 'sistem' }}
                                    </p>
                                </div>
                                @if($revision->reason)
                                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">Alasan: {{ $revision->reason }}</p>
                                @endif
                                @if($revision->after)
                                    <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                                        Field berubah: {{ implode(', ', array_keys($revision->after)) }}
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </x-admin.panel>
            @endif
        </div>
    </div>
</div>
@endsection
