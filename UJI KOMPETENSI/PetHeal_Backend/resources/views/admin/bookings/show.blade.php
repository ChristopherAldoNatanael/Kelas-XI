@php
    /** @var \App\Models\Booking $booking */
    $hasPayment = (bool) ($booking->payment_type || $booking->total_amount > 0);
    $progress = $booking->total_amount > 0 ? min(100, round(($booking->paid_amount / $booking->total_amount) * 100)) : 0;
    $canFinish = in_array($booking->status, ['pending', 'confirmed'], true);
    $currency = static fn ($amount) => format_rupiah($amount);
    $date = \Carbon\Carbon::parse($booking->booking_date);
@endphp

@extends('layouts.admin')

@section('title', __('admin.booking_detail_title') . ' #' . $booking->id . ' — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', __('admin.booking_detail_title'))

@section('content')
<div class="space-y-6">

    <x-admin.page-header
        :title="__('admin.booking_detail_title') . ' #' . $booking->id"
        :eyebrow="__('admin.eyebrow_operations')"
        icon="event"
        :description="__('admin.booking_detail_desc')">
        <x-slot:actions>
            <a href="{{ route('admin.bookings.index') }}" class="admin-btn-secondary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                {{ __('admin.back') }}
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Aksi status booking --}}
    <x-admin.panel>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <x-admin.badge :label="\App\Support\AdminStatus::bookingLabel($booking->status)" :tone="\App\Support\AdminStatus::bookingTone($booking->status)" dot />
                <x-admin.badge :label="\App\Support\AdminStatus::paymentLabel($booking->payment_status)" :tone="\App\Support\AdminStatus::paymentTone($booking->payment_status)" />
                @if($booking->service?->name)
                    <span class="text-sm text-slate-500 dark:text-slate-400">· {{ $booking->service->name }}</span>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if($booking->status === 'pending')
                    <form method="POST" action="{{ route('admin.bookings.confirm', $booking->id) }}">
                        @csrf
                        <button type="submit" class="admin-btn-primary">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">check_circle</span>
                            {{ __('admin.confirm_booking_action') }}
                        </button>
                    </form>
                @endif

                @if($canFinish)
                    <button type="button" onclick="document.getElementById('reminder-modal').style.display='flex'"
                            class="admin-btn-secondary">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">notifications</span>
                        {{ __('admin.remind_action') }}
                    </button>

                    @if(!$booking->medicalRecord)
                        <a href="{{ route('admin.medical-records.create', $booking->id) }}" class="admin-btn-secondary">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">clinical_notes</span>
                            {{ __('admin.create_medical_record') }}
                        </a>
                    @endif

                    <form method="POST" action="{{ route('admin.bookings.complete', $booking->id) }}" class="space-y-2">
                        @csrf
                        @unless($settled ?? false)
                            {{-- Booking boleh diselesaikan tanpa pelunasan, tetapi harus
                                 disengaja: checkbox ini yang membedakan klik tidak sengaja
                                 dari keputusan klinik (aturan sama dengan Pet Shop). --}}
                            <label class="flex max-w-xs cursor-pointer items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] font-medium leading-relaxed text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200">
                                <input type="checkbox" name="confirm_unpaid" value="1" required
                                       class="mt-0.5 h-3.5 w-3.5 rounded border-amber-300 text-amber-600 focus:ring-amber-400">
                                <span>{{ __('admin.complete_unpaid_confirm', [
                                    'id' => $booking->id,
                                    'amount' => format_rupiah((float) $booking->remaining_amount),
                                ]) }}</span>
                            </label>
                        @endunless

                        @unless($booking->medicalRecord)
                            {{-- Kunjungan tanpa rekam medis kehilangan data klinis yang
                                 menjadi alasan sistem ini dipakai. Selesaikan tetap boleh,
                                 tetapi harus disengaja dan tercatat di audit log (P1-9). --}}
                            <label class="flex max-w-xs cursor-pointer items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium leading-relaxed text-rose-800 dark:border-rose-900/60 dark:bg-rose-900/20 dark:text-rose-200">
                                <input type="checkbox" name="confirm_no_record" value="1" required
                                       class="mt-0.5 h-3.5 w-3.5 rounded border-rose-300 text-rose-600 focus:ring-rose-400">
                                <span>Kunjungan ini belum punya rekam medis. Saya tetap menyelesaikan tanpa catatan klinis.</span>
                            </label>
                        @endunless
                        <button type="submit" class="admin-btn-primary">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">task_alt</span>
                            {{ __('admin.finish_booking') }}
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </x-admin.panel>

    {{-- Antrian: tombol panggil juga tersedia di detail booking supaya staf
         tidak perlu berpindah ke papan antrian setelah check-in. Nomor hanya
         dianggap aktif bila `queue_date` sama dengan tanggal kunjungan. --}}
    @php
        $queueToday = substr((string) $booking->booking_date, 0, 10) === today()->toDateString();
        $queueNumber = $booking->queue_number;
        $queueStatus = $booking->queue_status;
        $queueActive = $queueNumber !== null
            && $booking->queue_date?->toDateString() === today()->toDateString();
        $canCheckInNow = $queueNumber === null
            && $booking->status === 'confirmed'
            && $queueToday;
        $queueTone = match ($queueStatus) {
            \App\Services\QueueService::STATUS_DONE => 'primary',
            \App\Services\QueueService::STATUS_NO_SHOW => 'rose',
            \App\Services\QueueService::STATUS_IN_SERVICE => 'blue',
            default => 'amber',
        };
    @endphp
    @if($queueNumber !== null || $canCheckInNow)
        <x-admin.panel title="Antrian Pasien" subtitle="Panggil pasien setelah check-in. Nomor antrian hanya berlaku pada tanggal kunjungan.">
            <div class="flex flex-wrap items-center gap-3">
                @if($queueNumber !== null)
                    <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-lg font-bold tabular-nums text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                        {{ $queueNumber }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                            Nomor {{ \App\Services\QueueService::label($queueNumber) }}
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            {{ \App\Services\QueueService::statusLabel($queueStatus) }}
                            @if($booking->checked_in_at) · check-in {{ $booking->checked_in_at->format('H:i') }} @endif
                            @if(!$queueActive) · nomor dari {{ $booking->queue_date?->format('d M Y') }} @endif
                        </p>
                    </div>
                    <x-admin.badge :label="\App\Services\QueueService::statusLabel($queueStatus)" :tone="$queueTone" dot />
                @else
                    <p class="min-w-0 flex-1 text-sm text-slate-600 dark:text-slate-300">
                        Pasien belum check-in. Beri nomor antrian untuk memanggilnya.
                    </p>
                @endif
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                @if($canCheckInNow)
                    <form method="POST" action="{{ route('admin.queue.check-in', $booking->id) }}">
                        @csrf
                        <input type="hidden" name="date" value="{{ today()->toDateString() }}">
                        <button class="admin-btn-primary !py-2 text-xs">
                            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">how_to_reg</span>
                            Check-in &amp; beri nomor
                        </button>
                    </form>
                @endif

                @if($queueActive)
                    @if($queueStatus === \App\Services\QueueService::STATUS_WAITING)
                        <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                            @csrf
                            <input type="hidden" name="queue_status" value="{{ \App\Services\QueueService::STATUS_CALLED }}">
                            <button class="admin-btn-primary !py-2 text-xs">
                                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">campaign</span>
                                Panggil
                            </button>
                        </form>
                    @elseif($queueStatus === \App\Services\QueueService::STATUS_CALLED)
                        <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                            @csrf
                            <input type="hidden" name="queue_status" value="{{ \App\Services\QueueService::STATUS_CALLED }}">
                            <button class="admin-btn-secondary !py-2 text-xs">
                                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">campaign</span>
                                Panggil ulang
                            </button>
                        </form>
                    @endif

                    @if(in_array($queueStatus, [\App\Services\QueueService::STATUS_WAITING, \App\Services\QueueService::STATUS_CALLED], true))
                        <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                            @csrf
                            <input type="hidden" name="queue_status" value="{{ \App\Services\QueueService::STATUS_IN_SERVICE }}">
                            <button class="admin-btn-secondary !py-2 text-xs">Mulai periksa</button>
                        </form>
                        <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                            @csrf
                            <input type="hidden" name="queue_status" value="{{ \App\Services\QueueService::STATUS_NO_SHOW }}">
                            <button class="admin-btn-ghost !py-2 text-xs"
                                    onclick="return confirm('Tandai pasien tidak datang?')">Tidak datang</button>
                        </form>
                    @endif

                    @if($queueStatus === \App\Services\QueueService::STATUS_IN_SERVICE)
                        <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                            @csrf
                            <input type="hidden" name="queue_status" value="{{ \App\Services\QueueService::STATUS_DONE }}">
                            <button class="admin-btn-primary !py-2 text-xs">Tandai selesai</button>
                        </form>
                    @endif

                    @if($queueStatus === \App\Services\QueueService::STATUS_NO_SHOW)
                        <form method="POST" action="{{ route('admin.queue.status', $booking->id) }}">
                            @csrf
                            <input type="hidden" name="queue_status" value="{{ \App\Services\QueueService::STATUS_WAITING }}">
                            <button class="admin-btn-secondary !py-2 text-xs">Kembalikan ke antrian</button>
                        </form>
                    @endif
                @endif

                <a href="{{ route('admin.queue.index', ['date' => today()->toDateString()]) }}" class="admin-btn-ghost !py-2 text-xs">
                    Buka papan antrian
                </a>
            </div>
        </x-admin.panel>
    @endif

    {{-- Pindahkan jadwal: satu aksi yang mempertahankan nomor booking dan
         riwayat kunjungan, bukan batal lalu buat ulang (audit P1-8). --}}
    @if(in_array($booking->status, ['pending', 'confirmed'], true))
        <x-admin.panel title="Pindahkan jadwal" subtitle="Slot tujuan divalidasi terhadap jadwal dokter dan hari libur klinik.">
            <form method="POST" action="{{ route('admin.bookings.reschedule', $booking->id) }}"
                  class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end" id="reschedule-form">
                @csrf
                <div>
                    <label for="reschedule-date" class="admin-label">Tanggal baru</label>
                    <input id="reschedule-date" type="date" name="booking_date" required
                           min="{{ now()->toDateString() }}"
                           value="{{ old('booking_date', $booking->booking_date) }}" class="admin-input">
                </div>
                <div>
                    <label for="reschedule-time" class="admin-label">Jam baru</label>
                    <select id="reschedule-time" name="booking_time" required class="admin-input">
                        <option value="{{ $booking->booking_time }}">{{ $booking->booking_time }} (sekarang)</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="reschedule-reason" class="admin-label">Alasan (opsional)</label>
                    <input id="reschedule-reason" type="text" name="reason" maxlength="255" class="admin-input"
                           placeholder="Permintaan pasien, dokter berhalangan, dll.">
                </div>
                <button type="submit" class="admin-btn-secondary justify-center"
                        onclick="return confirm('Pindahkan jadwal booking ini? Pasien akan menerima pemberitahuan.')">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">event_repeat</span>
                    Pindahkan
                </button>
                <p id="reschedule-status" class="text-[11px] text-slate-500 sm:col-span-2 lg:col-span-5">
                    Pilih tanggal untuk memuat jam yang masih tersedia.
                </p>
            </form>
        </x-admin.panel>

        <script>
            (function () {
                const dateInput = document.getElementById('reschedule-date');
                const timeSelect = document.getElementById('reschedule-time');
                const status = document.getElementById('reschedule-status');
                const url = @json(route('admin.bookings.slots'));
                const doctorId = @json($booking->doctor_id);
                const currentTime = @json($booking->booking_time);

                async function load() {
                    if (!doctorId || !dateInput.value) return;

                    status.textContent = 'Memuat jam tersedia…';

                    try {
                        const response = await fetch(url + '?doctor_id=' + encodeURIComponent(doctorId) + '&date=' + encodeURIComponent(dateInput.value), { headers: { Accept: 'application/json' } });
                        const payload = await response.json();
                        const slots = payload.slots || [];

                        timeSelect.replaceChildren();
                        const placeholder = document.createElement('option');
                        placeholder.value = '';
                        placeholder.textContent = slots.length ? 'Pilih jam baru' : 'Tidak ada slot';
                        timeSelect.append(placeholder);

                        slots.forEach((slot) => {
                            const option = document.createElement('option');
                            option.value = slot.time;
                            option.textContent = slot.time + (slot.available ? '' : ' — sudah terisi');
                            option.disabled = !slot.available;
                            if (slot.time === currentTime && dateInput.value === @json($booking->booking_date)) {
                                option.selected = true;
                            }
                            timeSelect.append(option);
                        });

                        const schedule = payload.schedule || {};
                        status.textContent = slots.length
                            ? 'Jam layanan ' + (schedule.start_time || '—') + ' – ' + (schedule.end_time || '—') + '.'
                            : (schedule.reason || 'Dokter tidak praktik pada tanggal tersebut.');
                    } catch (error) {
                        status.textContent = 'Gagal memuat slot. Coba lagi.';
                    }
                }

                dateInput.addEventListener('change', load);
            })();
        </script>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[1.6fr_0.95fr]">
        <div class="space-y-6">

            {{-- Ringkasan kunjungan --}}
            <x-admin.panel :title="__('admin.visit_summary')">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.pet') }}</p>
                        <div class="mt-2 flex items-center gap-3">
                            @if($booking->pet?->photo_url)
                                <img alt="" src="{{ \App\Support\ImageVariant::url($booking->pet->photo, 96) }}" width="48" height="48" decoding="async" alt="" class="h-12 w-12 rounded-full object-cover">
                            @else
                                <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-900/30">
                                    <span class="material-symbols-outlined text-[22px]" aria-hidden="true">pets</span>
                                </span>
                            @endif
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ $booking->pet->name ?? __('admin.pet_placeholder') }}</p>
                                <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                    {{ $booking->pet->species ?? '—' }}{{ $booking->pet?->breed ? ' · ' . $booking->pet->breed : '' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.owner') }}</p>
                        <div class="mt-2 flex items-center gap-3">
                            <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-slate-100 text-sm font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                                {{ mb_substr($booking->user->name ?? 'P', 0, 1) }}
                            </span>
                            <div class="min-w-0">
                                <a href="{{ route('admin.users.show', $booking->user_id) }}"
                                   class="block truncate text-sm font-bold text-slate-900 transition hover:text-primary dark:text-white">
                                    {{ $booking->user->name ?? __('admin.owner_placeholder') }}
                                </a>
                                <p class="truncate text-xs text-slate-500 dark:text-slate-400">
                                    {{ $booking->user->phone ?? $booking->user->email }}
                                </p>
                                @if($booking->createdBy)
                                    <p class="mt-1 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                                        Dibuat oleh pengasuh · {{ $booking->createdBy->name }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.doctor') }}</p>
                        <p class="mt-2 text-sm font-bold text-slate-900 dark:text-white">{{ $booking->doctor->name ?? '—' }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $booking->doctor->specialization ?? __('admin.veterinarian') }}</p>
                    </div>

                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.booking_date_time') }}</p>
                        <p class="mt-2 text-sm font-bold text-slate-900 dark:text-white">
                            {{ $date->locale(app()->getLocale())->translatedFormat('l, d F Y') }}
                        </p>
                        <p class="text-xs tabular-nums text-slate-500 dark:text-slate-400">
                            {{ __('admin.at_time', ['time' => \Carbon\Carbon::parse($booking->booking_time)->format('H:i')]) }}
                        </p>
                    </div>

                    <div class="sm:col-span-2">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.service_label') }}</p>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-800/50">
                            <span class="text-sm font-medium text-slate-800 dark:text-slate-200">
                                {{ $booking->service?->name ?? __('admin.service_not_selected') }}
                            </span>
                            @if($booking->service?->price)
                                <span class="text-sm font-bold tabular-nums text-slate-900 dark:text-white">{{ $currency($booking->service->price) }}</span>
                            @endif
                        </div>
                    </div>

                    @if($booking->notes)
                        <div class="sm:col-span-2">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.owner_notes') }}</p>
                            <p class="mt-2 rounded-xl bg-slate-50 px-4 py-3 text-sm leading-6 text-slate-700 dark:bg-slate-800/50 dark:text-slate-300">{{ $booking->notes }}</p>
                        </div>
                    @endif

                    @if($booking->cancellation_reason)
                        <div class="sm:col-span-2">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-rose-500">{{ __('admin.cancellation_reason') }}</p>
                            <p class="mt-2 rounded-xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-900/40 dark:bg-rose-900/20 dark:text-rose-300">
                                {{ $booking->cancellation_reason }}
                            </p>
                        </div>
                    @endif
                </div>
            </x-admin.panel>

            {{-- Pembayaran --}}
            <x-admin.panel id="pembayaran" :title="__('admin.payment_section')">
                <x-slot:actions>
                    <x-admin.badge
                        :label="\App\Support\AdminStatus::paymentLabel($booking->payment_status)"
                        :tone="\App\Support\AdminStatus::paymentTone($booking->payment_status)" />
                </x-slot:actions>

                @if($hasPayment)
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <x-admin.stat-card :label="__('admin.total_bill')" :value="$currency($booking->total_amount)" icon="receipt_long" tone="slate" />
                        <x-admin.stat-card :label="__('admin.col_paid')" :value="$currency($booking->paid_amount)" icon="paid" tone="primary" />
                        <x-admin.stat-card :label="__('admin.remaining_label')" :value="$currency($booking->remaining_amount)" icon="hourglass_top" tone="amber" />
                        <x-admin.stat-card
                            :label="__('admin.col_type')"
                            :value="$booking->payment_type === 'dp' ? __('admin.type_dp') : ($booking->payment_type ? __('admin.type_full') : '—')"
                            icon="category"
                            tone="blue" />
                    </div>

                    <div class="mt-5">
                        <div class="mb-1.5 flex items-center justify-between text-[11px]">
                            <span class="font-semibold text-slate-500 dark:text-slate-400">{{ __('admin.payment_progress') }}</span>
                            <span class="font-bold tabular-nums text-primary">{{ $progress }}%</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                            <div class="h-full rounded-full bg-primary transition-all" style="width: {{ $progress }}%"></div>
                        </div>
                    </div>

                    <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 text-xs dark:border-slate-800">
                        <div>
                            <dt class="text-slate-500">{{ __('admin.col_method') }}</dt>
                            <dd class="mt-0.5 font-semibold capitalize text-slate-700 dark:text-slate-300">
                                {{ \App\Support\AdminStatus::paymentMethodLabel($booking->payment_method) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">{{ __('admin.payment_date_label') }}</dt>
                            <dd class="mt-0.5 font-semibold text-slate-700 dark:text-slate-300">
                                {{ $booking->payment_date ? \Carbon\Carbon::parse($booking->payment_date)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') : '—' }}
                            </dd>
                        </div>
                        @if($booking->payment_type === 'dp' && $booking->dp_amount > 0)
                            <div>
                                <dt class="text-slate-500">{{ __('admin.dp_required') }}</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums text-slate-700 dark:text-slate-300">{{ $currency($booking->dp_amount) }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-slate-500">{{ __('admin.invoice_number') }}</dt>
                            <dd class="mt-0.5 font-mono font-semibold text-slate-700 dark:text-slate-300">
                                INV-{{ str_pad((string) $booking->id, 5, '0', STR_PAD_LEFT) }}
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-5 dark:border-slate-800">
                        <a href="{{ route('admin.payments.receipt', $booking->id) }}" class="admin-btn-secondary">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">download</span>
                            {{ __('admin.download_invoice_btn') }}
                        </a>

                        @if($booking->payment_status !== 'paid' && $booking->remaining_amount > 0)
                            <form method="POST" action="{{ route('admin.payments.send-reminder', $booking->id) }}">
                                @csrf
                                <button type="submit" class="admin-btn-secondary">
                                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">send</span>
                                    {{ __('admin.send_invoice_btn') }}
                                </button>
                            </form>
                        @endif

                        <a href="{{ route('admin.payments.index', ['search' => $booking->id]) }}"
                           class="ml-auto text-xs font-semibold text-slate-500 transition hover:text-primary dark:text-slate-400">
                            {{ __('admin.view_in_payment_list') }}
                        </a>
                    </div>

                    @if($refundable > 0 || $refundedTotal > 0)
                        <div class="mt-4 rounded-xl border border-slate-200 px-4 py-3 dark:border-slate-700">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-bold text-slate-600 dark:text-slate-300">{{ __('admin.refund_section') }}</p>
                                <p class="text-xs tabular-nums text-slate-500 dark:text-slate-400">
                                    {{ __('admin.refund_refunded') }}:
                                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $currency($refundedTotal) }}</span>
                                </p>
                            </div>

                            {{-- Riwayat refund: bukti keuangan, tidak bisa diedit. --}}
                            @if($refunds->isNotEmpty())
                                <ul class="mt-3 space-y-2">
                                    @foreach($refunds as $refund)
                                        <li class="flex items-start justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/50">
                                            <div class="min-w-0">
                                                <p class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                                                    {{ $currency($refund->amount) }} · {{ $refund->method_label }}
                                                </p>
                                                <p class="truncate text-[11px] text-slate-500 dark:text-slate-400">
                                                    {{ $refund->reason }}
                                                    @if($refund->reference)
                                                        · ref {{ $refund->reference }}
                                                    @endif
                                                    @if($refund->provider_refund_id)
                                                        · provider {{ $refund->provider_refund_id }}
                                                    @endif
                                                </p>
                                                @if($refund->proof_url)
                                                    <a href="{{ $refund->proof_url }}" target="_blank" rel="noopener"
                                                       class="mt-1 inline-flex items-center gap-1 text-[11px] font-semibold text-primary hover:underline">
                                                        <span class="material-symbols-outlined text-[14px]" aria-hidden="true">attach_file</span>
                                                        {{ __('admin.refund_proof_view') }}
                                                    </a>
                                                @endif
                                            </div>
                                            <span class="whitespace-nowrap text-[11px] text-slate-500">
                                                {{ $refund->created_at?->format('d/m/Y H:i') }}
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if($refundable > 0)
                                {{-- Kontak pasien: pembatalan sering terjadi sebelum pasien
                                     pernah datang, jadi klinik belum punya nomor rekening. --}}
                                @php
                                    // Kode status dari model; label web mengikuti katalog
                                    // bahasa, fallback ke konstanta model untuk kode baru.
                                    $refundStatusLabel = fn (string $code, string $fallback): string => trans()->has("admin.refund_accounts.statuses.{$code}")
                                        ? __("admin.refund_accounts.statuses.{$code}")
                                        : $fallback;
                                    $refundAccount = $refundDestination['account'];
                                @endphp
                                @if($refundAccount)
                                    {{-- Nomor hanya tersamar di sini. Nomor utuh dikirim
                                         lewat tombol di bawah dan setiap pembukaan
                                         tercatat di audit log. --}}
                                    <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50/70 px-4 py-3 dark:border-emerald-900/60 dark:bg-emerald-900/20"
                                         data-refund-account-box>
                                        <p class="text-xs font-bold text-emerald-900 dark:text-emerald-200">{{ __('admin.refund_account_box_title') }}</p>
                                        <p class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
                                            {{ $refundAccount->bank?->name ?? __('admin.refund_accounts.unknown_bank') }} ·
                                            <span class="font-mono tabular-nums" data-refund-account-number>{{ $refundAccount->maskedNumber() }}</span>
                                        </p>
                                        <p class="text-[11px] text-slate-600 dark:text-slate-300">
                                            {{ __('admin.refund_account_box_holder', ['name' => $refundAccount->account_holder_name]) }}
                                        </p>
                                        <p class="mt-1 text-[10px] text-emerald-800/80 dark:text-emerald-200/70">
                                            {{ $refundStatusLabel($refundAccount->verification_status, $refundAccount->statusLabel()) }}. {{ __('admin.refund_account_box_hint') }}
                                        </p>
                                        <div class="mt-2 flex flex-wrap items-center gap-2">
                                            <button type="button"
                                                    class="admin-btn-secondary"
                                                    data-refund-reveal="{{ route('admin.bookings.refund-account.reveal', $booking->id) }}">
                                                <span class="material-symbols-outlined text-[16px]" aria-hidden="true">visibility</span>
                                                {{ __('admin.refund_account_reveal_button') }}
                                            </button>
                                            <span class="text-[10px] leading-4 text-emerald-800/80 dark:text-emerald-200/70">
                                                {{ __('admin.refund_account_reveal_hint') }}
                                            </span>
                                        </div>
                                        <p class="mt-1 hidden text-[11px] font-semibold text-rose-600" data-refund-reveal-error role="alert"></p>
                                    </div>
                                @elseif($refundDestination['has_blocked_only'])
                                    {{-- Rekening yang ditolak/dinonaktifkan tidak boleh dipakai
                                         sebagai tujuan transfer, jadi klinik diminta meminta
                                         rekening baru sebelum mengirim uang. --}}
                                    <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50/70 px-4 py-3 dark:border-amber-900/60 dark:bg-amber-900/20">
                                        <p class="text-xs font-bold text-amber-900 dark:text-amber-200">{{ __('admin.refund_account_blocked_title') }}</p>
                                        <p class="mt-1 text-[11px] leading-5 text-amber-900/80 dark:text-amber-200/80">{{ __('admin.refund_account_blocked_body') }}</p>
                                    </div>
                                @endif
                                <div class="mt-3 rounded-lg border border-sky-200 bg-sky-50/60 px-4 py-3 dark:border-sky-900/60 dark:bg-sky-900/20">
                                    <p class="text-xs font-bold text-sky-900 dark:text-sky-200">{{ __('admin.refund_contact_title') }}</p>
                                    <p class="mt-1 text-[11px] leading-5 text-sky-900/80 dark:text-sky-200/80">{{ __('admin.refund_contact_help') }}</p>
                                    <p class="mt-2 rounded-md bg-white/70 px-3 py-2 text-[11px] leading-5 text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">{{ $refundWaMessage }}</p>

                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        @if($refundWaLink)
                                            <a href="{{ $refundWaLink }}" target="_blank" rel="noopener"
                                               class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-emerald-700">
                                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">chat</span>
                                                {{ __('admin.refund_wa_button') }}
                                            </a>
                                        @else
                                            <p class="text-[11px] text-slate-600 dark:text-slate-300">
                                                {{ __('admin.refund_no_phone') }}
                                                @if($booking->user?->email)
                                                    <a href="mailto:{{ $booking->user->email }}" class="font-semibold text-primary hover:underline">{{ $booking->user->email }}</a>
                                                @endif
                                            </p>
                                        @endif
                                        <button type="button" class="admin-btn-secondary"
                                                data-copy-refund-message="{{ $refundWaMessage }}">
                                            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">content_copy</span>
                                            {{ __('admin.refund_wa_copy') }}
                                        </button>
                                    </div>
                                </div>

                                <details class="mt-3 rounded-lg border border-amber-200 bg-amber-50/60 px-4 py-3 dark:border-amber-900/60 dark:bg-amber-900/20">
                                    <summary class="cursor-pointer text-xs font-bold text-amber-800 dark:text-amber-300">
                                        {{ __('admin.refund_record') }} ({{ $currency($refundable) }} {{ __('admin.refund_available') }})
                                    </summary>
                                    <p class="mt-2 text-[11px] leading-5 text-amber-800/80 dark:text-amber-200/80">
                                        {{ __('admin.refund_help') }}
                                    </p>
                                    <form method="POST" action="{{ route('admin.payments.refund', $booking->id) }}"
                                          enctype="multipart/form-data" class="mt-3 space-y-3"
                                          data-refund-form>
                                        @csrf
                                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <div>
                                                <label for="refund-amount" class="admin-label">{{ __('admin.refund_amount') }}</label>
                                                <input id="refund-amount" type="number" name="amount" step="0.01"
                                                       min="1" max="{{ (int) $refundable }}" value="{{ (int) $refundable }}" required
                                                       class="admin-input tabular-nums">
                                            </div>
                                            <div>
                                                <label for="refund-method" class="admin-label">{{ __('admin.refund_method') }}</label>
                                                <select id="refund-method" name="method" class="admin-input" data-refund-method>
                                                    @if($canRefundViaMidtrans)
                                                        <option value="midtrans">{{ __('admin.refund_midtrans_option') }}</option>
                                                    @endif
                                                    @foreach(\App\Models\BookingRefund::METHODS as $value => $label)
                                                        @continue($value === 'midtrans')
                                                        <option value="{{ $value }}">{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                @if($canRefundViaMidtrans)
                                                    <p class="mt-1 text-[11px] leading-4 text-slate-500 dark:text-slate-400" data-refund-hint="midtrans">
                                                        {{ __('admin.refund_midtrans_hint') }}
                                                    </p>
                                                @endif
                                                <p class="mt-1 text-[11px] leading-4 text-slate-500 dark:text-slate-400" data-refund-hint="manual">
                                                    {{ __('admin.refund_method_hint_manual') }}
                                                </p>
                                            </div>
                                            <div>
                                                <label for="refund-reference" class="admin-label">{{ __('admin.refund_reference') }}</label>
                                                <input id="refund-reference" type="text" name="reference" maxlength="100"
                                                       class="admin-input" placeholder="{{ __('admin.refund_reference_placeholder') }}">
                                            </div>
                                            <div>
                                                <label for="refund-reason" class="admin-label">{{ __('admin.refund_reason') }} <span class="text-rose-500">*</span></label>
                                                <input id="refund-reason" type="text" name="reason" maxlength="500" required
                                                       class="admin-input" placeholder="{{ __('admin.refund_reason_placeholder') }}">
                                            </div>
                                            <div class="sm:col-span-2" data-refund-proof>
                                                <label for="refund-proof" class="admin-label">{{ __('admin.refund_proof') }}</label>
                                                <input id="refund-proof" type="file" name="proof"
                                                       accept="image/jpeg,image/png,image/webp,application/pdf"
                                                       class="admin-input">
                                                <p class="mt-1 text-[11px] leading-4 text-slate-500 dark:text-slate-400">{{ __('admin.refund_proof_hint') }}</p>
                                            </div>
                                        </div>
                                        <button type="submit" class="admin-btn-secondary" data-refund-submit>
                                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">undo</span>
                                            {{ __('admin.refund_save') }}
                                        </button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @endif

                    @if($booking->payment_status !== 'paid' && $booking->remaining_amount > 0)
                        <details class="mt-4 rounded-xl border border-slate-200 bg-slate-50/60 px-4 py-3 dark:border-slate-700 dark:bg-slate-800/40">
                            <summary class="cursor-pointer text-xs font-bold text-slate-600 dark:text-slate-300">
                                {{ __('admin.record_payment_manual') }}
                            </summary>
                            <form method="POST" action="{{ route('admin.payments.confirm', $booking->id) }}" class="mt-4 space-y-3">
                                @csrf
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label for="payment-amount" class="admin-label">{{ __('admin.amount_paid_label') }}</label>
                                        <input id="payment-amount" type="number" name="amount"
                                               value="{{ (int) $booking->remaining_amount }}" min="0" max="{{ (int) $booking->remaining_amount }}" required
                                               class="admin-input tabular-nums">
                                    </div>
                                    <div>
                                        <label for="payment-notes" class="admin-label">{{ __('admin.payment_notes_optional') }}</label>
                                        <input id="payment-notes" type="text" name="notes" maxlength="500"
                                               placeholder="{{ __('admin.payment_notes_placeholder') }}" class="admin-input">
                                    </div>
                                </div>
                                <button type="submit" class="admin-btn-primary">
                                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">check_circle</span>
                                    {{ __('admin.save_payment') }}
                                </button>
                            </form>
                        </details>
                    @endif
                @else
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('admin.no_bill_yet') }}</p>
                @endif
            </x-admin.panel>

            {{-- Rekam medis --}}
            @if($booking->medicalRecord)
                <x-admin.panel :title="__('admin.medical_record_section')">
                    <x-slot:actions>
                        <a href="{{ route('admin.medical-records.show', $booking->medicalRecord->id) }}"
                           class="text-xs font-semibold text-primary hover:underline">{{ __('admin.open_full_record') }}</a>
                    </x-slot:actions>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.diagnosis') }}</p>
                            <p class="mt-1.5 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $booking->medicalRecord->diagnosis }}</p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.treatment') }}</p>
                            <p class="mt-1.5 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $booking->medicalRecord->treatment }}</p>
                        </div>
                        @if($booking->medicalRecord->medicine)
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.medicine') }}</p>
                                <p class="mt-1.5 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $booking->medicalRecord->medicine }}</p>
                            </div>
                        @endif
                        @if($booking->medicalRecord->next_visit_date)
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.follow_up') }}</p>
                                <p class="mt-1.5 text-sm leading-6 text-slate-700 dark:text-slate-300">
                                    {{ \Carbon\Carbon::parse($booking->medicalRecord->next_visit_date)->locale(app()->getLocale())->translatedFormat('d M Y') }}
                                    @if($booking->medicalRecord->next_visit_time)
                                        · {{ __('admin.at_time', ['time' => \Carbon\Carbon::parse($booking->medicalRecord->next_visit_time)->format('H:i')]) }}
                                    @endif
                                </p>
                            </div>
                        @endif
                        @if($booking->medicalRecord->notes)
                            <div class="sm:col-span-2">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.booking_notes') }}</p>
                                <p class="mt-1.5 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $booking->medicalRecord->notes }}</p>
                            </div>
                        @endif
                    </div>
                </x-admin.panel>
            @endif
        </div>

        {{-- Sisi kanan --}}
        <aside class="space-y-6">
            <x-admin.panel :title="__('admin.status_history')">
                <ol class="space-y-4">
                    <li class="flex gap-3">
                        <span class="mt-1 h-2 w-2 flex-shrink-0 rounded-full bg-slate-300" aria-hidden="true"></span>
                        <div>
                            <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">{{ __('admin.status_created') }}</p>
                            <p class="text-[11px] text-slate-500">{{ $booking->created_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</p>
                        </div>
                    </li>
                    @if($booking->confirmed_at)
                        <li class="flex gap-3">
                            <span class="mt-1 h-2 w-2 flex-shrink-0 rounded-full bg-sky-400" aria-hidden="true"></span>
                            <div>
                                <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">{{ __('admin.status_confirmed') }}</p>
                                <p class="text-[11px] text-slate-500">{{ \Carbon\Carbon::parse($booking->confirmed_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</p>
                            </div>
                        </li>
                    @endif
                    @if($booking->completed_at)
                        <li class="flex gap-3">
                            <span class="mt-1 h-2 w-2 flex-shrink-0 rounded-full bg-emerald-400" aria-hidden="true"></span>
                            <div>
                                <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">{{ __('admin.status_completed') }}</p>
                                <p class="text-[11px] text-slate-500">{{ \Carbon\Carbon::parse($booking->completed_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</p>
                            </div>
                        </li>
                    @endif
                    <li class="flex gap-3">
                        <span class="mt-1 h-2 w-2 flex-shrink-0 rounded-full bg-amber-300" aria-hidden="true"></span>
                        <div>
                            <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">{{ __('admin.last_reminded') }}</p>
                            <p class="text-[11px] text-slate-500">
                                {{ $booking->last_reminder_at?->locale(app()->getLocale())->translatedFormat('d M Y, H:i') ?? __('admin.not_reminded_yet') }}
                            </p>
                        </div>
                    </li>
                </ol>
            </x-admin.panel>

            @if($canFinish)
                <x-admin.panel :title="__('admin.cancel_booking_title')">
                    <p class="text-[11px] leading-5 text-slate-500 dark:text-slate-400">{{ __('admin.cancel_booking_notice') }}</p>
                    <details class="mt-3">
                        <summary class="cursor-pointer text-xs font-bold text-rose-600 dark:text-rose-400">
                            {{ __('admin.cancel_booking_fill_reason') }}
                        </summary>
                        <form method="POST" action="{{ route('admin.bookings.cancel', $booking->id) }}" class="mt-3 space-y-2">
                            @csrf
                            <textarea name="reason" rows="3" required
                                      placeholder="{{ __('admin.cancel_reason_placeholder') }}"
                                      class="admin-input resize-none focus:border-rose-400 focus:ring-rose-500/20"></textarea>
                            <button type="submit" class="admin-btn-danger w-full justify-center">
                                {{ __('admin.cancel_booking_action') }}
                            </button>
                        </form>
                    </details>
                </x-admin.panel>
            @endif
        </aside>
    </div>
</div>

{{-- Modal pengingat --}}
<div id="reminder-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/40 px-4 backdrop-blur-sm" style="display:none" role="dialog" aria-modal="true" aria-labelledby="reminder-modal-title">
    <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200/60 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
        <div class="flex items-center justify-between border-b border-slate-100 p-5 dark:border-slate-800">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-amber-500" aria-hidden="true">notifications</span>
                <div>
                    <h3 id="reminder-modal-title" class="text-sm font-bold text-slate-900 dark:text-white">{{ __('admin.reminder_modal_title') }}</h3>
                    <p class="text-[11px] text-slate-500">{{ __('admin.reminder_to', ['name' => $booking->user->name ?? __('admin.owner_placeholder')]) }}</p>
                    <p class="mt-1 max-w-md text-[11px] leading-5 text-slate-500 dark:text-slate-400">{{ __('admin.reminder_modal_desc') }}</p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('reminder-modal').style.display='none'"
                    class="text-slate-500 transition hover:text-slate-600" aria-label="{{ __('common.close') }}">
                <span class="material-symbols-outlined text-xl" aria-hidden="true">close</span>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.bookings.send-reminder', $booking->id) }}" class="p-5">
            @csrf
            <div class="mb-4 flex items-center gap-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-900/30">
                    <span class="material-symbols-outlined" aria-hidden="true">pets</span>
                </span>
                <div class="min-w-0 text-xs">
                    <p class="truncate font-semibold text-slate-800 dark:text-slate-200">{{ $booking->pet->name ?? __('admin.pet_placeholder') }}</p>
                    <p class="text-slate-500 dark:text-slate-400">
                        {{ $date->locale(app()->getLocale())->translatedFormat('d M Y') }} · {{ $booking->booking_time }} WIB
                    </p>
                </div>
            </div>

            <p class="mb-2 text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('admin.reminder_type') }}</p>
            <div class="space-y-2">
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-amber-400 dark:border-slate-700">
                    <input type="radio" name="reminder_type" value="1_hour" class="accent-amber-500" onchange="toggleCustomMsg(this)">
                    <span>
                        <span class="block text-sm font-medium text-slate-800 dark:text-slate-200">{{ __('admin.reminder_1_hour') }}</span>
                        <span class="block text-[11px] text-slate-500">{{ __('admin.reminder_1_hour_desc') }}</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-amber-400 dark:border-slate-700">
                    <input type="radio" name="reminder_type" value="tomorrow" checked class="accent-amber-500" onchange="toggleCustomMsg(this)">
                    <span>
                        <span class="block text-sm font-medium text-slate-800 dark:text-slate-200">{{ __('admin.reminder_tomorrow') }}</span>
                        <span class="block text-[11px] text-slate-500">{{ __('admin.reminder_tomorrow_desc') }}</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-amber-400 dark:border-slate-700">
                    <input type="radio" name="reminder_type" value="custom" class="accent-amber-500" onchange="toggleCustomMsg(this)">
                    <span>
                        <span class="block text-sm font-medium text-slate-800 dark:text-slate-200">{{ __('admin.reminder_custom') }}</span>
                        <span class="block text-[11px] text-slate-500">{{ __('admin.reminder_custom_desc') }}</span>
                    </span>
                </label>
            </div>

            <div id="custom-msg-wrap" class="mt-3" style="display:none">
                <label for="custom_message" class="admin-label">{{ __('admin.custom_message') }}</label>
                <textarea id="custom_message" name="custom_message" rows="3"
                          placeholder="{{ __('admin.custom_message_placeholder') }}"
                          class="admin-input resize-none"></textarea>
            </div>

            <div class="mt-4 flex gap-2">
                <button type="button" onclick="document.getElementById('reminder-modal').style.display='none'"
                        class="admin-btn-ghost flex-1 justify-center">
                    {{ __('common.cancel') }}
                </button>
                <button type="submit" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-600">
                    {{ __('admin.send_now') }}
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleCustomMsg(radio) {
        document.getElementById('custom-msg-wrap').style.display = radio.value === 'custom' ? 'block' : 'none';
    }
    document.getElementById('reminder-modal').addEventListener('click', function (event) {
        if (event.target === this) this.style.display = 'none';
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') document.getElementById('reminder-modal').style.display = 'none';
    });

    // ── Panel refund ──────────────────────────────────────────────────────
    // Salin pesan WhatsApp (untuk dikirim lewat SMS/telepon bila pasien tidak
    // memakai WhatsApp).
    document.querySelectorAll('[data-copy-refund-message]').forEach(function (button) {
        button.addEventListener('click', function () {
            const message = button.getAttribute('data-copy-refund-message') || '';
            const done = function () {
                const original = button.innerHTML;
                button.textContent = @json(__('admin.refund_wa_copied'));
                setTimeout(function () { button.innerHTML = original; }, 1800);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(message).then(done).catch(done);
            } else {
                const area = document.createElement('textarea');
                area.value = message;
                document.body.appendChild(area);
                area.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(area);
                done();
            }
        });
    });

    // ── Nomor rekening tujuan refund ──────────────────────────────────────
    // Nomor utuh tidak pernah ikut di HTML. Admin memintanya lewat tombol dan
    // server mencatat permintaan itu di audit log.
    document.querySelectorAll('[data-refund-reveal]').forEach(function (button) {
        button.addEventListener('click', function () {
            const box = button.closest('[data-refund-account-box]');
            if (!box) return;

            const numberEl = box.querySelector('[data-refund-account-number]');
            const errorEl = box.querySelector('[data-refund-reveal-error]');
            const csrf = document.querySelector('meta[name="csrf-token"]');
            const failedText = @json(__('admin.refund_account_reveal_failed'));

            const showError = function (message) {
                if (errorEl) {
                    errorEl.textContent = message;
                    errorEl.classList.remove('hidden');
                }
                button.disabled = false;
            };

            button.disabled = true;
            if (errorEl) errorEl.classList.add('hidden');

            fetch(button.getAttribute('data-refund-reveal'), {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                credentials: 'same-origin'
            })
                .then(function (response) {
                    return response.json().catch(function () { return {}; })
                        .then(function (body) { return { ok: response.ok, status: response.status, body: body }; });
                })
                .then(function (result) {
                    const data = result.body && result.body.data;

                    if (!result.ok || !data || !data.account_number) {
                        const message = (result.body && result.body.message)
                            || (result.status === 429 ? @json(__('admin.refund_account_reveal_throttled')) : failedText);
                        showError(message);
                        return;
                    }

                    if (numberEl) numberEl.textContent = data.account_number;
                    button.remove();
                })
                .catch(function () { showError(failedText); });
        });
    });

    // Bukti transfer hanya relevan untuk pengembalian manual; Midtrans
    // mengembalikan dana otomatis sehingga tidak ada berkas dari klinik.
    (function () {
        const form = document.querySelector('[data-refund-form]');
        const select = form ? form.querySelector('[data-refund-method]') : null;
        if (!form || !select) return;

        const proof = form.querySelector('[data-refund-proof]');
        const midtransHint = form.querySelector('[data-refund-hint="midtrans"]');
        const manualHint = form.querySelector('[data-refund-hint="manual"]');
        const confirmText = @json(__('admin.refund_confirm'));
        const midtransConfirm = @json(__('admin.refund_confirm_midtrans'));

        const sync = function () {
            const isMidtrans = select.value === 'midtrans';
            if (proof) proof.style.display = isMidtrans ? 'none' : '';
            if (midtransHint) midtransHint.style.display = isMidtrans ? '' : 'none';
            if (manualHint) manualHint.style.display = isMidtrans ? 'none' : '';
            form.dataset.confirm = isMidtrans ? midtransConfirm : confirmText;
        };

        select.addEventListener('change', sync);
        sync();

        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm || confirmText)) {
                event.preventDefault();
            }
        });
    })();
</script>
@endsection
