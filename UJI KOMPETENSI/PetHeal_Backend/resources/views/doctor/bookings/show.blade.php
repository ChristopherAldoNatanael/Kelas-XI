@extends('layouts.admin')

@section('title', 'Booking #' . $booking->id . ' — ' . ($doctor->clinic?->name ?? 'PetHeal'))
@section('header', 'Detail Booking')

@section('content')
<div class="space-y-6">

    <x-admin.page-header
        :title="($booking->pet->name ?? __('doctor.patient')) . ' · #' . $booking->id"
        eyebrow="Detail Booking"
        icon="event_note"
        :description="'Booking untuk layanan ' . ($booking->service->name ?? '—') . ' pada ' . \Carbon\Carbon::parse($booking->booking_date)->locale(app()->getLocale())->translatedFormat('l, d F Y') . '.'">
        <x-slot:actions>
            <form method="POST" action="{{ route('doctor.bookings.chat', $booking->id) }}">
                @csrf
                <button type="submit" class="admin-btn-secondary">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">forum</span>
                    Pesan pemilik
                </button>
            </form>
            <a href="{{ route('doctor.bookings.index') }}" class="admin-btn-ghost">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">arrow_back</span>
                Kembali
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.panel title="{{ __('doctor.patient_info') }}">
                <div class="grid grid-cols-2 gap-4 md:grid-cols-3">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Hewan</p>
                        <p class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $booking->pet->name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Spesies</p>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ ucfirst($booking->pet->species ?? '—') }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Ras</p>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ $booking->pet->breed ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Pemilik</p>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ $booking->user->name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Telepon</p>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ $booking->user->phone ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Layanan</p>
                        <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">{{ $booking->service->name ?? '—' }}</p>
                    </div>
                </div>

                @if($booking->notes)
                    <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-800/50">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ __('doctor.owner_notes') }}</p>
                        <p class="mt-1.5 text-sm leading-6 text-slate-700 dark:text-slate-300">{{ $booking->notes }}</p>
                    </div>
                @endif

                @if($booking->status === 'cancelled' && $booking->cancellation_reason)
                    <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-900/20 dark:text-rose-200">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-rose-500">{{ __('doctor.cancellation_reason') }}</p>
                        <p class="mt-1 leading-6">{{ $booking->cancellation_reason }}</p>
                    </div>
                @endif
            </x-admin.panel>

            <x-admin.panel title="{{ __('doctor.medical_record') }}">
                @if($booking->medicalRecord)
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                                Rekam medis #{{ $booking->medicalRecord->id }}
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Dibuat {{ optional($booking->medicalRecord->created_at)->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('doctor.medical-records.show', $booking->medicalRecord->id) }}" class="admin-btn-secondary">
                                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">visibility</span>
                                Lihat
                            </a>
                            <a href="{{ route('doctor.medical-records.edit', $booking->medicalRecord->id) }}" class="admin-btn-primary">
                                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">edit</span>
                                Perbarui
                            </a>
                        </div>
                    </div>
                @elseif($booking->status !== 'cancelled')
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('doctor.no_medical_record') }}</p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Menyimpan rekam medis akan menandai booking ini sebagai selesai.
                            </p>
                        </div>
                        <a href="{{ route('doctor.medical-records.create', $booking->id) }}" class="admin-btn-primary">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">add_notes</span>
                            Isi Rekam Medis
                        </a>
                    </div>
                @else
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('doctor.cancelled_no_record') }}</p>
                @endif
            </x-admin.panel>
        </div>

        <div class="space-y-6">
            <x-admin.panel title="Jadwal">
                <dl class="space-y-4 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 dark:text-slate-400">Tanggal</dt>
                        <dd class="font-semibold text-slate-800 dark:text-slate-200">
                            {{ \Carbon\Carbon::parse($booking->booking_date)->locale(app()->getLocale())->translatedFormat('d M Y') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 dark:text-slate-400">Jam</dt>
                        <dd class="font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                            {{ substr((string) $booking->booking_time, 0, 5) }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 dark:text-slate-400">Status</dt>
                        <dd>
                            <x-admin.badge
                                :label="\App\Support\AdminStatus::bookingLabel($booking->status)"
                                :tone="\App\Support\AdminStatus::bookingTone($booking->status)" />
                        </dd>
                    </div>
                </dl>
            </x-admin.panel>

            {{-- Antrian: dokter bisa langsung memanggil pasien yang sudah
                 check-in tanpa berpindah ke halaman antrian. --}}
            @php
                $dqToday = substr((string) $booking->booking_date, 0, 10) === today()->toDateString();
                $dqNumber = $booking->queue_number;
                $dqStatus = $booking->queue_status;
                $dqActive = $dqNumber !== null
                    && $booking->queue_date?->toDateString() === today()->toDateString();
                $dqCanCheckIn = $dqNumber === null
                    && $booking->status === 'confirmed'
                    && $dqToday;
                $dqTone = match ($dqStatus) {
                    \App\Services\QueueService::STATUS_DONE => 'primary',
                    \App\Services\QueueService::STATUS_NO_SHOW => 'rose',
                    \App\Services\QueueService::STATUS_IN_SERVICE => 'blue',
                    default => 'amber',
                };
            @endphp
            @if($dqNumber !== null || $dqCanCheckIn)
                <x-admin.panel title="Antrian" subtitle="Panggil pasien yang sudah check-in pada tanggal kunjungan.">
                    <div class="flex flex-wrap items-center gap-3">
                        @if($dqNumber !== null)
                            <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-lg font-bold tabular-nums text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                                {{ $dqNumber }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                                    Nomor {{ \App\Services\QueueService::label($dqNumber) }}
                                </p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ \App\Services\QueueService::statusLabel($dqStatus) }}
                                    @if($booking->checked_in_at) · check-in {{ $booking->checked_in_at->format('H:i') }} @endif
                                </p>
                            </div>
                            <x-admin.badge :label="\App\Services\QueueService::statusLabel($dqStatus)" :tone="$dqTone" dot />
                        @else
                            <p class="min-w-0 flex-1 text-sm text-slate-600 dark:text-slate-300">
                                Pasien belum check-in. Daftarkan ke antrian untuk memanggilnya.
                            </p>
                        @endif
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        @if($dqCanCheckIn)
                            <form method="POST" action="{{ route('doctor.queue.check-in', $booking->id) }}">
                                @csrf
                                <input type="hidden" name="date" value="{{ today()->toDateString() }}">
                                <button class="admin-btn-primary !py-2 text-xs">Check-in &amp; beri nomor</button>
                            </form>
                        @endif

                        @if($dqActive)
                            @if($dqStatus === \App\Services\QueueService::STATUS_WAITING)
                                <form method="POST" action="{{ route('doctor.queue.call', $booking->id) }}">
                                    @csrf
                                    <button class="admin-btn-primary !py-2 text-xs">Panggil</button>
                                </form>
                            @elseif($dqStatus === \App\Services\QueueService::STATUS_CALLED)
                                <form method="POST" action="{{ route('doctor.queue.recall', $booking->id) }}">
                                    @csrf
                                    <button class="admin-btn-secondary !py-2 text-xs">Panggil ulang</button>
                                </form>
                            @endif

                            @if(in_array($dqStatus, [\App\Services\QueueService::STATUS_WAITING, \App\Services\QueueService::STATUS_CALLED], true))
                                <form method="POST" action="{{ route('doctor.queue.start', $booking->id) }}">
                                    @csrf
                                    <button class="admin-btn-secondary !py-2 text-xs">Mulai periksa</button>
                                </form>
                                <form method="POST" action="{{ route('doctor.queue.skip', $booking->id) }}">
                                    @csrf
                                    <input type="hidden" name="reason" value="Tidak merespons panggilan">
                                    <button class="admin-btn-ghost !py-2 text-xs"
                                            onclick="return confirm('Tandai pasien tidak merespons panggilan?')">Lewati</button>
                                </form>
                            @endif

                            @if($dqStatus === \App\Services\QueueService::STATUS_NO_SHOW)
                                <form method="POST" action="{{ route('doctor.queue.restore', $booking->id) }}">
                                    @csrf
                                    <button class="admin-btn-secondary !py-2 text-xs">Kembalikan ke antrian</button>
                                </form>
                            @endif
                        @endif

                        <a href="{{ route('doctor.queue.index', ['date' => today()->toDateString()]) }}" class="admin-btn-ghost !py-2 text-xs">
                            Buka papan antrian
                        </a>
                    </div>
                </x-admin.panel>
            @endif

            {{-- Ringkasan pembayaran: dokter perlu tahu apakah pasien sudah
                 membayar sebelum membatalkan atau menutup kunjungan. --}}
            <x-admin.panel title="Pembayaran">
                <dl class="space-y-4 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 dark:text-slate-400">Status</dt>
                        <dd>
                            <x-admin.badge
                                :label="\App\Support\AdminStatus::paymentLabel($booking->payment_status)"
                                :tone="\App\Support\AdminStatus::paymentTone($booking->payment_status)" />
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 dark:text-slate-400">Total tagihan</dt>
                        <dd class="font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                            Rp{{ number_format((float) $booking->total_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 dark:text-slate-400">Sudah dibayar</dt>
                        <dd class="font-semibold tabular-nums text-emerald-700 dark:text-emerald-300">
                            Rp{{ number_format((float) $booking->paid_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-slate-500 dark:text-slate-400">Sisa</dt>
                        <dd class="font-semibold tabular-nums {{ (float) $booking->remaining_amount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-800 dark:text-slate-200' }}">
                            Rp{{ number_format((float) $booking->remaining_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>
                @if((float) $booking->remaining_amount > 0)
                    <p class="mt-3 text-[11px] leading-5 text-slate-500 dark:text-slate-400">
                        Pelunasan dan refund dicatat admin melalui menu Pembayaran.
                    </p>
                @endif
            </x-admin.panel>

            @if(in_array($booking->status, ['pending', 'confirmed'], true))
                <x-admin.panel title="Tindakan">
                    <div class="space-y-2">
                        @if($booking->status === 'pending')
                            <form method="POST" action="{{ route('doctor.bookings.confirm', $booking->id) }}">
                                @csrf
                                <button type="submit" class="w-full rounded-xl bg-sky-600 px-3 py-2.5 text-sm font-bold text-white transition hover:bg-sky-700">
                                    Konfirmasi Booking
                                </button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('doctor.bookings.complete', $booking->id) }}" class="space-y-2"
                              onsubmit="return confirm('Tandai booking ini selesai? Tindakan ini tidak bisa dibatalkan.')">
                            @csrf

                            @if(!$booking->medicalRecord)
                                <label class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-[11px] leading-5 text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200">
                                    <input type="checkbox" name="confirm_no_record" value="1" required class="mt-0.5">
                                    <span>Belum ada rekam medis. Saya tetap menyelesaikan kunjungan ini tanpa rekam medis.</span>
                                </label>
                            @endif

                            @php
                                $settled = $booking->payment_status === 'paid' || (float) $booking->remaining_amount <= 0;
                            @endphp
                            @if(!$settled)
                                <label class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-[11px] leading-5 text-amber-800 dark:border-amber-900/60 dark:bg-amber-900/20 dark:text-amber-200">
                                    <input type="checkbox" name="confirm_unpaid" value="1" required class="mt-0.5">
                                    <span>Tagihan belum lunas. Saya tetap menandai kunjungan selesai (pembayaran di kasir).</span>
                                </label>
                            @endif

                            <button type="submit" class="w-full rounded-xl bg-emerald-600 px-3 py-2.5 text-sm font-bold text-white transition hover:bg-emerald-700">
                                Tandai Selesai
                            </button>
                        </form>

                        <details class="group rounded-xl border border-rose-200 dark:border-rose-900/60">
                            <summary class="cursor-pointer list-none px-3 py-2.5 text-center text-sm font-bold text-rose-700 marker:content-none dark:text-rose-300">
                                Batalkan Booking
                            </summary>
                            <form method="POST" action="{{ route('doctor.bookings.cancel', $booking->id) }}" class="space-y-2 border-t border-rose-100 p-3 dark:border-rose-900/60">
                                @csrf
                                <label for="reason" class="block text-[10px] font-bold uppercase tracking-wider text-rose-500">{{ __('doctor.cancellation_reason') }}</label>
                                <textarea id="reason" name="reason" rows="3" required maxlength="500"
                                          class="admin-input" placeholder="{{ __('doctor.cancel_reason_placeholder') }}"></textarea>
                                <button type="submit" class="w-full rounded-lg bg-rose-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-rose-700">
                                    Kirim Pembatalan
                                </button>
                            </form>
                        </details>
                    </div>
                </x-admin.panel>
            @endif

            <x-admin.panel title="{{ __('doctor.data_security') }}">
                <p class="text-xs leading-6 text-slate-500 dark:text-slate-400">
                    Anda hanya dapat melihat dan mengubah booking atas nama Anda sendiri.
                    Perubahan jadwal di luar kewenangan dokter dilakukan oleh admin klinik.
                </p>
            </x-admin.panel>
        </div>
    </div>
</div>
@endsection
