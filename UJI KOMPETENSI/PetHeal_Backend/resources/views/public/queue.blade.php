@extends('public.layout')

@section('title', 'Antrian ' . $clinic->name . ' — PetHeal')

@push('head')
    <meta http-equiv="refresh" content="30">
@endpush

@section('content')
    <style>
        .queue-hero { background:#fff; border:1px solid var(--line); border-radius:20px; padding:2rem 1.5rem; text-align:center; margin-top:1.5rem; }
        .queue-label { font-size:.72rem; letter-spacing:.22em; text-transform:uppercase; color:var(--muted); font-weight:700; }
        .queue-number { font-family:'Fraunces',Georgia,serif; font-size:clamp(4rem,18vw,9rem); line-height:1; letter-spacing:-.03em; margin:.5rem 0; color:var(--pine); }
        .queue-meta { display:flex; flex-wrap:wrap; gap:.6rem; justify-content:center; margin-top:.75rem; }
    </style>

    <p class="muted" style="margin-top:1.5rem">
        <a href="{{ route('public.clinic', $clinic->slug) }}" style="color:var(--pine);font-weight:600;text-decoration:none">&larr; {{ $clinic->name }}</a>
    </p>

    <div class="queue-hero">
        <p class="queue-label">Sedang dipanggil</p>
        <p class="queue-number">
            {{ $current && $current->queue_number ? \App\Services\QueueService::label($current->queue_number) : '—' }}
        </p>
        <p class="muted" style="margin:0">
            @if($current && $current->queue_status === 'in_service')
                Sedang dilayani
            @elseif($current)
                Silakan menuju ruang periksa
            @else
                Belum ada nomor yang dipanggil
            @endif
        </p>

        <div class="queue-meta">
            <span class="badge">Menunggu: {{ $waiting }}</span>
            @if($lastDone)
                <span class="badge">Selesai terakhir: {{ \App\Services\QueueService::label($lastDone) }}</span>
            @endif
            <span class="badge">{{ now()->translatedFormat('d M Y · H:i') }}</span>
        </div>
    </div>

    <p class="muted" style="text-align:center;margin-top:1rem">
        Halaman ini memperbarui dirinya setiap 30 detik. Nomor berasal dari check-in di aplikasi atau meja klinik.
    </p>
@endsection
