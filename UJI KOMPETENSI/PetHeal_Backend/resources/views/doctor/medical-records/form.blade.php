@extends('layouts.admin')

@php
    $isEdit = $record !== null;
    $pageTitle = $isEdit ? 'Perbarui Rekam Medis' : 'Rekam Medis Baru';
@endphp

@section('title', $pageTitle . ' — ' . ($doctor->clinic?->name ?? 'PetHeal'))
@section('header', $pageTitle)

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        :title="$isEdit ? $pageTitle . ' #' . $record->id : $pageTitle"
        eyebrow="Dokumentasi Klinis"
        icon="clinical_notes"
        :description="$isEdit
            ? 'Perubahan tersimpan di riwayat rekam medis beserta alasannya.'
            : 'Isi hasil pemeriksaan dengan lengkap. Menyimpan rekam medis baru akan menandai booking sebagai selesai.'">
        <x-slot:actions>
            @if($isEdit)
                <a href="{{ route('doctor.medical-records.show', $record->id) }}" class="admin-btn-secondary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">visibility</span>
                    Lihat Detail
                </a>
                <a href="{{ route('doctor.medical-records.index') }}" class="admin-btn-ghost">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                    Daftar Rekam Medis
                </a>
            @else
                <a href="{{ route('doctor.bookings.show', $booking->id) }}" class="admin-btn-secondary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                    Kembali ke Booking
                </a>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.panel :title="__('doctor.booking_info')">
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Pasien</p>
                <p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-200">{{ $booking->pet->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Pemilik</p>
                <p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-200">{{ $booking->user->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('doctor.species_breed') }}</p>
                <p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-200">
                    {{ ucfirst($booking->pet->species ?? '—') }}{{ $booking->pet->breed ? ' · ' . $booking->pet->breed : '' }}
                </p>
            </div>
            <div>
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Layanan</p>
                <p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-200">{{ $booking->service->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tanggal</p>
                <p class="mt-1 text-sm font-medium text-slate-800 dark:text-slate-200">
                    {{ \Carbon\Carbon::parse($booking->booking_date)->locale(app()->getLocale())->translatedFormat('d M Y') }}
                </p>
            </div>
            <div>
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Jam</p>
                <p class="mt-1 text-sm font-medium tabular-nums text-slate-800 dark:text-slate-200">
                    {{ substr((string) $booking->booking_time, 0, 5) }} WIB
                </p>
            </div>
        </div>

        @if($booking->notes)
            <div class="mt-5 border-t border-slate-100 pt-4 dark:border-slate-800">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('doctor.owner_notes') }}</p>
                <p class="mt-1 whitespace-pre-line rounded-xl bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-700 dark:bg-slate-800/60 dark:text-slate-300">{{ $booking->notes }}</p>
            </div>
        @endif
    </x-admin.panel>

    {{-- Riwayat hewan: dokter perlu membandingkan diagnosis/tindakan
         sebelumnya sebelum menulis rekam medis baru. Data hanya dari klinik
         ini (sesuai izin akses); rekam medis klinik lain hanya dihitung. --}}
    <x-admin.panel
        :title="'Riwayat Rekam Medis — ' . ($booking->pet->name ?? 'Hewan')"
        subtitle="Bahan analisa sebelum membuat rekam medis baru — SOAP, resep, tanda vital, dan lampiran dari kunjungan sebelumnya.">
        @if($allergies->isNotEmpty())
            <div class="mb-4 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 dark:border-rose-900/60 dark:bg-rose-900/20">
                <span class="material-symbols-outlined text-[18px] text-rose-500" aria-hidden="true">warning</span>
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-rose-600">Alergi aktif</p>
                    <p class="text-sm font-semibold text-rose-800 dark:text-rose-200">
                        {{ $allergies->pluck('allergen')->filter()->implode(', ') }}
                    </p>
                </div>
            </div>
        @endif

        @forelse($history as $previous)
            <details class="group border-b border-slate-100 py-4 first:pt-0 last:border-0 last:pb-0 dark:border-slate-800" @if($loop->first) open @endif>
                <summary class="flex cursor-pointer flex-wrap items-center gap-x-2 gap-y-1 list-none">
                    <span class="material-symbols-outlined text-[18px] text-slate-400 transition group-open:rotate-90" aria-hidden="true">chevron_right</span>
                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                        {{ $previous->created_at?->locale('id')->translatedFormat('d M Y') }}
                    </p>
                    @if($previous->booking?->service?->name)
                        <span class="text-xs text-slate-500">· {{ $previous->booking->service->name }}</span>
                    @endif
                    @if($previous->doctor?->name)
                        <span class="text-xs text-slate-500">· {{ $previous->doctor->name }}</span>
                    @endif
                    @if($previous->booking?->booking_date)
                        <span class="text-xs text-slate-400">· kunjungan {{ \Carbon\Carbon::parse($previous->booking->booking_date)->locale('id')->translatedFormat('d M Y') }}</span>
                    @endif
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide
                        {{ $previous->status === \App\Models\MedicalRecord::STATUS_FINAL ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' }}">
                        {{ $previous->status === \App\Models\MedicalRecord::STATUS_FINAL ? 'Final' : ucfirst((string) $previous->status) }}
                    </span>
                    @if((int) $previous->doctor_id === (int) $doctor->id)
                        <a href="{{ route('doctor.medical-records.show', $previous->id) }}"
                           class="ml-auto text-xs font-semibold text-primary hover:underline">Detail lengkap</a>
                    @else
                        <span class="ml-auto rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500 dark:bg-slate-800">Dokter lain</span>
                    @endif
                </summary>

                <div class="mt-3 space-y-3 pl-6">
                    {{-- SOAP lengkap, persis seperti saat diinput dokter. --}}
                    @if($previous->subjective || $previous->objective || $previous->assessment || $previous->plan)
                        <div class="grid grid-cols-1 gap-2 text-xs md:grid-cols-2">
                            @foreach([
                                'S — Subjective' => $previous->subjective,
                                'O — Objective' => $previous->objective,
                                'A — Assessment' => $previous->assessment,
                                'P — Plan' => $previous->plan,
                            ] as $label => $value)
                                @if($value)
                                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/40">
                                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ $label }}</p>
                                        <p class="mt-1 whitespace-pre-line leading-5 text-slate-700 dark:text-slate-300">{{ $value }}</p>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif

                    <dl class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
                        <div>
                            <dt class="font-semibold text-slate-500">Diagnosis</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $previous->diagnosis ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-slate-500">Tindakan / terapi</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $previous->treatment ?: '—' }}</dd>
                        </div>
                        @if($previous->medicine)
                            <div class="sm:col-span-2">
                                <dt class="font-semibold text-slate-500">Resep (catatan bebas)</dt>
                                <dd class="mt-0.5 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $previous->medicine }}</dd>
                            </div>
                        @endif
                        @if($previous->notes)
                            <div class="sm:col-span-2">
                                <dt class="font-semibold text-slate-500">Catatan tambahan</dt>
                                <dd class="mt-0.5 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ $previous->notes }}</dd>
                            </div>
                        @endif
                    </dl>

                    @php
                        $pv = $previous->vitals;
                        $vitalRows = $pv ? collect([
                            'Suhu' => $pv->temperature_c !== null ? $pv->temperature_c . ' °C' : null,
                            'Detak jantung' => $pv->heart_rate !== null ? $pv->heart_rate . ' kali/menit' : null,
                            'Laju napas' => $pv->respiratory_rate !== null ? $pv->respiratory_rate . ' kali/menit' : null,
                            'CRT' => $pv->crt_seconds !== null ? $pv->crt_seconds . ' detik' : null,
                            'Mukosa' => $pv->mucosa,
                            'Hidrasi' => $pv->hydration,
                            'BCS' => $pv->bcs !== null ? 'Skor ' . $pv->bcs : null,
                            'Skor nyeri' => $pv->pain_score !== null ? 'Skor ' . $pv->pain_score : null,
                            'Berat badan' => $pv->weight_kg !== null ? $pv->weight_kg . ' kg' : null,
                            'Catatan vital' => $pv->notes,
                        ])->filter() : collect();
                    @endphp
                    @if($vitalRows->isNotEmpty())
                        <div class="rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Tanda vital (SOAP)</p>
                            <div class="mt-1.5 grid grid-cols-2 gap-x-4 gap-y-1 text-xs sm:grid-cols-4">
                                @foreach($vitalRows as $vLabel => $vValue)
                                    <div>
                                        <span class="text-slate-500">{{ $vLabel }}:</span>
                                        <span class="font-medium text-slate-700 dark:text-slate-300">{{ $vValue }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($previous->prescriptionItems->isNotEmpty())
                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                            <p class="border-b border-slate-100 px-3 py-2 text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:border-slate-700">Resep terstruktur</p>
                            <table class="min-w-full text-xs">
                                <thead class="bg-slate-50 text-left text-slate-500 dark:bg-slate-800/60">
                                    <tr>
                                        <th class="px-3 py-1.5 font-semibold">Obat</th>
                                        <th class="px-3 py-1.5 font-semibold">Dosis</th>
                                        <th class="px-3 py-1.5 font-semibold">Frekuensi</th>
                                        <th class="px-3 py-1.5 font-semibold">Durasi</th>
                                        <th class="px-3 py-1.5 font-semibold">Jumlah</th>
                                        <th class="px-3 py-1.5 font-semibold">Instruksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach($previous->prescriptionItems as $item)
                                        <tr>
                                            <td class="px-3 py-1.5 font-medium text-slate-700 dark:text-slate-300">{{ $item->medicine_name ?: '—' }}</td>
                                            <td class="px-3 py-1.5 text-slate-600 dark:text-slate-400">
                                                {{ $item->dose ?: (trim((string) ($item->dose_value ?? '') . ' ' . (string) ($item->dose_unit ?? '')) ?: '—') }}
                                            </td>
                                            <td class="px-3 py-1.5 text-slate-600 dark:text-slate-400">{{ $item->frequency ?: '—' }}</td>
                                            <td class="px-3 py-1.5 text-slate-600 dark:text-slate-400">{{ $item->duration_days ? $item->duration_days . ' hari' : '—' }}</td>
                                            <td class="px-3 py-1.5 text-slate-600 dark:text-slate-400">{{ $item->quantity ?: '—' }}</td>
                                            <td class="px-3 py-1.5 text-slate-600 dark:text-slate-400">{{ $item->instruction ?: '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if($previous->attachments->isNotEmpty())
                        <div class="rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Lampiran dokter sebelumnya</p>
                            <ul class="mt-1.5 space-y-1">
                                @foreach($previous->attachments as $attachment)
                                    <li class="flex items-center gap-2 text-xs">
                                        <span class="material-symbols-outlined text-[16px] text-slate-400" aria-hidden="true">{{ $attachment->isImage() ? 'image' : 'picture_as_pdf' }}</span>
                                        @if($attachment->url)
                                            <a href="{{ $attachment->url }}" target="_blank" rel="noopener"
                                               class="truncate font-medium text-primary hover:underline">
                                                {{ $attachment->caption ?: $attachment->original_name }}
                                            </a>
                                        @else
                                            <span class="truncate text-rose-600 dark:text-rose-400">{{ $attachment->original_name }} — berkas tidak ditemukan</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-500">
                        @if($previous->next_visit_date)
                            <span class="font-medium text-primary">
                                Kontrol berikutnya: {{ \Carbon\Carbon::parse($previous->next_visit_date)->locale('id')->translatedFormat('d M Y') }}
                                @if($previous->next_visit_time) · {{ substr((string) $previous->next_visit_time, 0, 5) }} @endif
                            </span>
                        @endif
                        @if((float) $previous->total_medical_cost > 0)
                            <span>Total biaya: {{ format_rupiah((float) $previous->total_medical_cost) }}</span>
                        @endif
                    </div>
                </div>
            </details>
        @empty
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Belum ada rekam medis sebelumnya untuk hewan ini di klinik ini. Riwayat akan otomatis muncul di sini pada kunjungan berikutnya.
            </p>
        @endforelse

        @if($historyTotal > $history->count())
            <p class="mt-3 text-[11px] text-slate-500">
                Menampilkan {{ $history->count() }} dari {{ $historyTotal }} rekam medis terakhir.
            </p>
        @endif
        @if($historyOtherClinicCount > 0)
            <p class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-[11px] leading-5 text-slate-500 dark:bg-slate-800/60">
                Ada {{ $historyOtherClinicCount }} rekam medis hewan ini di klinik lain. Rekam medis tersebut tidak ditampilkan karena akses rekam medis dibatasi per klinik.
            </p>
        @endif
    </x-admin.panel>

    <x-admin.panel :title="__('admin.documentation_clinical')">
        <form method="POST" enctype="multipart/form-data"
              action="{{ $isEdit ? route('doctor.medical-records.update', $record->id) : route('doctor.medical-records.store') }}"
              class="space-y-6">
            @csrf
            @if($isEdit)
                @method('PUT')
            @else
                <input type="hidden" name="booking_id" value="{{ $booking->id }}">
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div>
                    <label for="diagnosis" class="admin-label">
                        {{ __('doctor.diagnosis') }} <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="diagnosis" id="diagnosis" required rows="3" class="admin-input"
                              placeholder="{{ __('doctor.diagnosis_placeholder') }}">{{ old('diagnosis', $record?->diagnosis) }}</textarea>
                    @error('diagnosis') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="treatment" class="admin-label">
                        {{ __('doctor.treatment') }} <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="treatment" id="treatment" required rows="3" class="admin-input"
                              placeholder="{{ __('doctor.treatment_placeholder') }}">{{ old('treatment', $record?->treatment) }}</textarea>
                    @error('treatment') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="border-t border-slate-100 pt-6 dark:border-slate-800">
                @include('admin.medical-records.partials.soap-fields', ['record' => $record])
            </div>

            <div>
                <label for="medicine" class="admin-label">{{ __('doctor.prescription') }}</label>
                <textarea name="medicine" id="medicine" rows="2" class="admin-input"
                          placeholder="{{ __('doctor.prescription_placeholder') }}">{{ old('medicine', $record?->medicine) }}</textarea>
                @error('medicine') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div class="border-t border-slate-100 pt-6 dark:border-slate-800">
                @include('admin.medical-records.partials.prescription-fields', [
                    'record' => $record,
                    'medicines' => $medicines ?? collect(),
                    'allergies' => $allergies ?? collect(),
                ])
            </div>

            <div class="border-t border-slate-100 pt-6 dark:border-slate-800">
                @include('admin.medical-records.partials.attachments-fields', ['record' => $record])
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
                <div>
                    <label for="cost" class="admin-label">{{ __('doctor.consultation_fee') }}</label>
                    <input type="number" name="cost" id="cost" min="0" step="0.01"
                           value="{{ old('cost', $record?->cost ?? $booking->total_amount ?? 0) }}" class="admin-input">
                    @error('cost') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="treatment_cost" class="admin-label">{{ __('doctor.treatment_fee') }}</label>
                    <input type="number" name="treatment_cost" id="treatment_cost" min="0" step="0.01"
                           value="{{ old('treatment_cost', $record?->treatment_cost ?? 0) }}" class="admin-input">
                    @error('treatment_cost') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="medicine_cost" class="admin-label">{{ __('doctor.medicine_fee') }}</label>
                    <input type="number" name="medicine_cost" id="medicine_cost" min="0" step="0.01"
                           value="{{ old('medicine_cost', $record?->medicine_cost ?? 0) }}" class="admin-input">
                    @error('medicine_cost') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="notes" class="admin-label">{{ __('doctor.additional_notes') }}</label>
                <textarea name="notes" id="notes" rows="2" class="admin-input"
                          placeholder="{{ __('doctor.additional_notes_placeholder') }}">{{ old('notes', $record?->notes) }}</textarea>
                @error('notes') <p class="admin-error">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <div>
                    <label for="next_visit_date" class="admin-label">{{ __('admin.next_visit_date') }}</label>
                    <input type="date" name="next_visit_date" id="next_visit_date" class="admin-input"
                           min="{{ $isEdit ? now()->toDateString() : now()->addDay()->format('Y-m-d') }}"
                           value="{{ old('next_visit_date', optional($record?->next_visit_date)->format('Y-m-d')) }}">
                    @error('next_visit_date') <p class="admin-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="next_visit_time" class="admin-label">{{ __('admin.next_visit_time') }}</label>
                    <input type="time" name="next_visit_time" id="next_visit_time" class="admin-input"
                           value="{{ old('next_visit_time', $record?->next_visit_time ? substr((string) $record->next_visit_time, 0, 5) : '') }}">
                    @error('next_visit_time') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="admin-hint">Jika diisi, pemilik hewan menerima pengingat kunjungan berikutnya lewat aplikasi.</p>

            @if($isEdit)
                <div class="border-t border-slate-100 pt-6 dark:border-slate-800">
                    <label for="change_reason" class="admin-label">Alasan koreksi <span class="font-normal text-slate-500">(opsional)</span></label>
                    <input type="text" name="change_reason" id="change_reason" maxlength="255"
                           value="{{ old('change_reason') }}" class="admin-input"
                           placeholder="Contoh: koreksi dosis setelah konsultasi lanjutan">
                    <p class="admin-hint">Tersimpan di riwayat perubahan rekam medis.</p>
                    @error('change_reason') <p class="admin-error">{{ $message }}</p> @enderror
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-6 dark:border-slate-800">
                <a href="{{ $isEdit ? route('doctor.medical-records.show', $record->id) : route('doctor.bookings.show', $booking->id) }}"
                   class="admin-btn-ghost">{{ __('common.cancel') }}</a>
                <button type="submit" class="admin-btn-primary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">save</span>
                    {{ $isEdit ? 'Simpan Perubahan' : 'Simpan & Selesaikan Booking' }}
                </button>
            </div>
        </form>
    </x-admin.panel>
</div>
@endsection
