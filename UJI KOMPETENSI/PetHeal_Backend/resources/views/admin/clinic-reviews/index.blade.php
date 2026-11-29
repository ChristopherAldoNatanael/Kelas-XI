@extends('layouts.admin')

@section('title', 'Ulasan Pasien — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', 'Ulasan Pasien')

@section('content')
<div class="space-y-6">

    <x-admin.page-header
        title="Ulasan pasien"
        eyebrow="Reputasi klinik"
        icon="reviews"
        description="Penilaian pengalaman berobat: kebersihan, waktu tunggu, dan pelayanan. Balasan yang Anda tulis akan terlihat oleh pasien." />

    {{-- Ringkasan rating --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <x-admin.stat-card
            label="Rating rata-rata"
            :value="number_format($average, 2)"
            icon="star"
            tone="amber"
            :hint="$total . ' ulasan terkumpul'" />

        <x-admin.stat-card
            label="Belum dibalas"
            :value="$unanswered"
            icon="mark_unread_chat_alt"
            :tone="$unanswered > 0 ? 'rose' : 'primary'"
            :hint="$unanswered > 0 ? 'Balasan menunjukkan klinik menanggapi keluhan.' : 'Semua ulasan sudah ditanggapi.'" />

        <div class="rounded-2xl border border-slate-200/70 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">Sebaran bintang</p>
            <div class="mt-3 space-y-1.5">
                @for($star = 5; $star >= 1; $star--)
                    @php
                        $count = (int) ($distribution[$star] ?? 0);
                        $percent = $total > 0 ? (int) round($count / $total * 100) : 0;
                    @endphp
                    <div class="flex items-center gap-2 text-[11px]">
                        <span class="w-8 font-semibold text-slate-600 dark:text-slate-300">{{ $star }}★</span>
                        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                            <div class="h-full rounded-full bg-amber-400" style="width: {{ $percent }}%"></div>
                        </div>
                        <span class="w-8 text-right tabular-nums text-slate-500">{{ $count }}</span>
                    </div>
                @endfor
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('admin.clinic-reviews.index') }}"
          class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200/70 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <label for="review-rating" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Bintang</label>
            <select id="review-rating" name="rating" class="admin-input !py-2">
                <option value="">Semua</option>
                @for($star = 5; $star >= 1; $star--)
                    <option value="{{ $star }}" @selected((string) request('rating') === (string) $star)>{{ $star }} bintang</option>
                @endfor
            </select>
        </div>
        <div>
            <label for="review-filter" class="admin-label !mb-1 text-[10px] uppercase tracking-[0.14em] text-slate-500">Status balasan</label>
            <select id="review-filter" name="filter" class="admin-input !py-2">
                <option value="">Semua ulasan</option>
                <option value="unanswered" @selected(request('filter') === 'unanswered')>Belum dibalas</option>
            </select>
        </div>
        <button type="submit" class="admin-btn-primary !px-3 !py-2 !text-[11px]">Terapkan</button>
        @if(request()->hasAny(['rating', 'filter']))
            <a href="{{ route('admin.clinic-reviews.index') }}" class="admin-btn-ghost !px-3 !py-2 !text-[11px]">Reset</a>
        @endif
    </form>

    {{-- Daftar ulasan --}}
    <div class="space-y-4">
        @forelse($reviews as $review)
            <x-admin.panel>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                                <span class="material-symbols-outlined text-[14px]" aria-hidden="true">star</span>
                                {{ $review->rating }}/5
                            </span>
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $review->user?->name ?? 'Pemilik hewan' }}</p>
                            <span class="text-[11px] text-slate-400">
                                {{ $review->created_at?->translatedFormat('d M Y · H:i') }}
                            </span>
                        </div>
                        <p class="mt-1 text-[11px] text-slate-500">
                            @if($review->booking)
                                Booking #{{ $review->booking->id }}
                                @if($review->booking->pet)
                                    · {{ $review->booking->pet->name }}
                                @endif
                                @if($review->booking->booking_date)
                                    · {{ \Carbon\Carbon::parse($review->booking->booking_date)->translatedFormat('d M Y') }}
                                @endif
                            @else
                                Ulasan tanpa tautan booking
                            @endif
                        </p>
                    </div>

                    @if($review->reply)
                        <x-admin.badge label="Sudah dibalas" tone="primary" dot />
                    @else
                        <x-admin.badge label="Belum dibalas" tone="slate" />
                    @endif
                </div>

                <p class="mt-3 whitespace-pre-line rounded-xl bg-slate-50 px-3.5 py-3 text-sm leading-6 text-slate-700 dark:bg-slate-800/60 dark:text-slate-200">
                    {{ $review->review ?: 'Pasien hanya memberi rating tanpa komentar.' }}
                </p>

                @if($review->reply)
                    <div class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50/60 p-3.5 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                        <p class="flex flex-wrap items-center gap-2 text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-700 dark:text-emerald-400">
                            Balasan klinik
                            <span class="font-medium normal-case tracking-normal text-slate-500">
                                {{ $review->replier?->name }} · {{ $review->replied_at?->translatedFormat('d M Y') }}
                            </span>
                        </p>
                        <p class="mt-1.5 whitespace-pre-line text-sm leading-6 text-slate-700 dark:text-slate-200">{{ $review->reply }}</p>
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.clinic-reviews.reply', $review->id) }}" class="mt-3 space-y-2">
                        @csrf
                        <label for="reply-{{ $review->id }}" class="admin-label text-[11px]">Balasan untuk pasien</label>
                        <textarea id="reply-{{ $review->id }}" name="reply" rows="2" required maxlength="1000"
                                  class="admin-input text-sm"
                                  placeholder="Contoh: Terima kasih atas masukannya. Kami sudah menambah petugas pada jam sibuk."></textarea>
                        <button type="submit" class="admin-btn-primary !px-3 !py-1.5 !text-[11px]">
                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">send</span>
                            Kirim balasan
                        </button>
                    </form>
                @endif
            </x-admin.panel>
        @empty
            <x-admin.panel>
                <x-admin.empty-state
                    title="Belum ada ulasan"
                    description="Ulasan muncul setelah pasien menyelesaikan kunjungan dan mengisi penilaian di aplikasi."
                    icon="reviews"
                    tone="slate" />
            </x-admin.panel>
        @endforelse
    </div>

    {{ $reviews->links() }}
</div>
@endsection
