@extends('layouts.admin')

@section('title', 'Pesan Pemilik — ' . ($clinicName ?? 'PetHeal'))
@section('header', 'Pesan Pemilik')

@section('content')
<div class="space-y-6">
    <x-admin.page-header
        title="Pesan Pemilik"
        eyebrow="{{ __('doctor.portal_eyebrow') }}"
        icon="forum"
        description="Percakapan dengan pemilik hewan. Balasan dikirim langsung ke aplikasi pemilik.">
        <x-slot:actions>
            <form method="GET" action="{{ route('doctor.chats.index') }}" class="flex items-center gap-2">
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama pemilik atau hewan"
                       class="admin-input !w-64 !py-2" aria-label="Cari percakapan">
                <button class="admin-btn-secondary !py-2">Cari</button>
            </form>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.panel flush>
        @forelse($conversations as $conversation)
            <a href="{{ route('doctor.chats.show', $conversation->id) }}"
               class="flex items-start gap-4 border-b border-slate-100 px-5 py-4 transition hover:bg-slate-50/80 last:border-0 dark:border-slate-800 dark:hover:bg-slate-800/40">
                <div class="relative flex h-12 w-12 flex-shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-primary/10 text-sm font-bold text-primary">
                    @if($conversation->owner?->photo_url)
                        <img alt="" src="{{ $conversation->owner->photo_url }}" alt="" class="h-full w-full object-cover" loading="lazy">
                    @else
                        {{ mb_strtoupper(mb_substr($conversation->owner?->name ?? 'P', 0, 1)) }}
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">
                            {{ $conversation->owner?->name ?? 'Pemilik' }}
                            <span class="font-normal text-slate-400">·</span>
                            <span class="font-medium text-slate-600 dark:text-slate-300">{{ $conversation->pet?->name ?? 'Hewan' }}</span>
                        </p>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400">
                            {{ $conversation->last_message_at?->translatedFormat('d M · H:i') ?? '' }}
                        </span>
                    </div>
                    <p class="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">
                        {{ $conversation->last_message_preview ?: 'Belum ada pesan.' }}
                    </p>
                    @if($conversation->lastMessage?->sender_role === 'doctor')
                        @php $read = $conversation->read_state_for_doctor ?? null; @endphp
                        <p class="mt-1 flex items-center gap-1 text-[10px] font-semibold {{ ($read['read'] ?? false) ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                            <span class="material-symbols-outlined text-[13px]" aria-hidden="true">{{ ($read['read'] ?? false) ? 'done_all' : 'done' }}</span>
                            @if($read['read'] ?? false)
                                Dibaca
                                @if(!empty($read['peer_read_at']))
                                    · {{ \Carbon\Carbon::parse($read['peer_read_at'])->translatedFormat('H:i') }}
                                @endif
                            @else
                                Terkirim
                            @endif
                        </p>
                    @endif
                </div>
                @if(($conversation->unread_for_doctor ?? 0) > 0)
                    <span class="mt-1 inline-flex min-w-6 items-center justify-center rounded-full bg-primary px-2 py-0.5 text-[10px] font-bold text-white">
                        {{ $conversation->unread_for_doctor > 99 ? '99+' : $conversation->unread_for_doctor }}
                    </span>
                @endif
            </a>
        @empty
            <div class="px-6 py-16 text-center">
                <span class="material-symbols-outlined text-4xl text-slate-300 dark:text-slate-600" aria-hidden="true">forum</span>
                <p class="mt-3 text-sm font-semibold text-slate-700 dark:text-slate-200">
                    {{ $search !== '' ? 'Tidak ada percakapan yang cocok.' : 'Belum ada pesan dari pemilik.' }}
                </p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    {{ $search !== '' ? 'Coba kata kunci lain.' : 'Pemilik dapat memulai percakapan dari detail booking di aplikasi.' }}
                </p>
            </div>
        @endforelse
    </x-admin.panel>

    @if($conversations->hasPages())
        <div>{{ $conversations->links() }}</div>
    @endif
</div>
@endsection
