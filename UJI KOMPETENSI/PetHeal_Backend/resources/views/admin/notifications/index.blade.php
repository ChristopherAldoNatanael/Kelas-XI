@extends('layouts.admin')

@section('title', 'Notifikasi — ' . ($clinicName ?? 'PetHeal') . ' Admin')
@section('header', 'Notifikasi')

@section('content')
@php
    $typeLabels = [
        'booking' => ['label' => 'Booking', 'icon' => 'event_available', 'tone' => 'primary'],
        'payment' => ['label' => 'Pembayaran', 'icon' => 'payments', 'tone' => 'blue'],
        'service_request' => ['label' => 'Permintaan layanan', 'icon' => 'support_agent', 'tone' => 'violet'],
        'privacy' => ['label' => 'Privasi', 'icon' => 'shield_person', 'tone' => 'rose'],
        'pet_shop' => ['label' => 'Pet Shop', 'icon' => 'shopping_bag', 'tone' => 'amber'],
        'staff' => ['label' => 'Staf', 'icon' => 'badge', 'tone' => 'slate'],
        'system' => ['label' => 'Sistem', 'icon' => 'notifications', 'tone' => 'slate'],
    ];
@endphp

<div class="space-y-6">
    <x-admin.page-header
        title="Notifikasi"
        eyebrow="Kotak masuk staf"
        icon="notifications"
        description="Booking, pembayaran, permintaan layanan, dan permintaan privasi yang masuk ke klinik ini. Tidak perlu memuat ulang halaman untuk melihat yang baru.">
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.notifications.read-all') }}">
                @csrf
                <button type="submit" class="admin-btn-secondary" @disabled($unread === 0)>
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">done_all</span>
                    Tandai semua dibaca
                </button>
            </form>
        </x-slot:actions>
    </x-admin.page-header>

    <x-admin.panel flush>
        <x-slot:title>Riwayat notifikasi</x-slot:title>
        <x-slot:subtitle>{{ $notifications->total() }} notifikasi · {{ $unread }} belum dibaca</x-slot:subtitle>
        <x-slot:footer>
            @if($notifications->isNotEmpty())
                {{ $notifications->links() }}
            @endif
        </x-slot:footer>

        @if($notifications->isEmpty())
            <x-admin.empty-state
                title="Belum ada notifikasi"
                description="Begitu ada booking atau pembayaran baru, ringkasannya muncul di sini dan pada lonceng di atas."
                icon="notifications_none"
                tone="slate" />
        @else
            <ul class="divide-y divide-slate-100/70 dark:divide-slate-800/70">
                @foreach($notifications as $notification)
                    @php
                        $meta = $typeLabels[$notification->type] ?? $typeLabels['system'];
                        $url = $notification->data['url'] ?? null;
                        $isUnread = $notification->read_at === null;
                    @endphp
                    <li class="flex items-start gap-3 px-5 py-4 {{ $isUnread ? 'bg-emerald-50/40 dark:bg-emerald-950/10' : '' }}">
                        <span class="mt-0.5 flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">{{ $meta['icon'] }}</span>
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $notification->title }}</p>
                                <x-admin.badge :label="$meta['label']" :tone="$meta['tone']" />
                                @if($isUnread)
                                    <x-admin.badge label="Baru" tone="primary" dot />
                                @endif
                            </div>
                            <p class="mt-1 text-xs leading-5 text-slate-600 dark:text-slate-300">{{ $notification->body }}</p>
                            <p class="mt-1.5 text-[11px] text-slate-400">
                                {{ $notification->created_at?->translatedFormat('d M Y · H:i') }}
                                @if($notification->read_at)
                                    · dibaca {{ $notification->read_at->diffForHumans() }}
                                @endif
                            </p>
                        </div>

                        @if($url)
                            <a href="{{ $url }}" class="admin-btn-secondary flex-shrink-0 !px-3 !py-1.5 !text-[11px]">
                                Buka
                                <span class="material-symbols-outlined text-[14px]" aria-hidden="true">arrow_outward</span>
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.panel>
</div>
@endsection
