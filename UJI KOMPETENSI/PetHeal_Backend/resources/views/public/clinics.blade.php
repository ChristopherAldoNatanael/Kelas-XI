@extends('public.layout')

@section('title', 'Direktori Klinik — PetHeal')
@section('description', 'Daftar klinik hewan yang sudah tayang di PetHeal beserta layanan dan jam praktiknya.')

@section('content')
    <h1>Klinik hewan di PetHeal</h1>
    <p class="lead">
        Hanya klinik yang sudah menyatakan siap melayani yang tampil di sini. Pilih klinik untuk melihat layanan,
        dokter, dan jam praktik sebelum memesan lewat aplikasi PetHeal.
    </p>

    <form method="GET" action="{{ route('public.clinics') }}" class="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama klinik atau alamat" aria-label="Cari klinik">
        <select name="city" aria-label="Filter kota">
            <option value="">Semua kota</option>
            @foreach($cities as $cityOption)
                <option value="{{ $cityOption }}" @selected($city === $cityOption)>{{ $cityOption }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn">Cari</button>
        @if($search !== '' || $city !== '')
            <a href="{{ route('public.clinics') }}" class="btn btn-ghost">Reset</a>
        @endif
    </form>

    @if($clinics->isEmpty())
        <div class="card empty">
            <p><strong>Belum ada klinik yang cocok.</strong></p>
            <p class="muted">Coba kata kunci lain, atau minta klinik Anda untuk mendaftar di PetHeal.</p>
            <a href="/admin/register" class="btn">Daftarkan klinik</a>
        </div>
    @else
        <div class="grid grid-3">
            @foreach($clinics as $clinic)
                <div class="card">
                    <div class="list" style="justify-content:space-between">
                        <h2>{{ $clinic->name }}</h2>
                        @if($clinic->isOpenNow() === true)
                            <span class="badge badge-ok">Buka sekarang</span>
                        @elseif($clinic->isOpenNow() === false)
                            <span class="badge">Tutup</span>
                        @endif
                    </div>
                    <p class="muted" style="margin:.35rem 0 .6rem">
                        {{ $clinic->city ?: 'Kota belum diisi' }}
                        @if($clinic->address) · {{ \Illuminate\Support\Str::limit($clinic->address, 60) }} @endif
                    </p>
                    <div class="list">
                        <span class="badge">{{ $clinic->doctors_count }} dokter</span>
                        <span class="badge">{{ $clinic->services_count }} layanan</span>
                        @if($clinic->pickup_enabled)
                            <span class="badge">Pickup produk</span>
                        @endif
                    </div>
                    <div style="margin-top:.9rem">
                        <a href="{{ route('public.clinic', $clinic->slug) }}" class="btn btn-ghost">Lihat klinik →</a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="list" style="margin-top:1.5rem;justify-content:space-between">
            @if($clinics->onFirstPage())
                <span></span>
            @else
                <a class="btn btn-ghost" href="{{ $clinics->previousPageUrl() }}">&larr; Sebelumnya</a>
            @endif

            <span class="muted">Halaman {{ $clinics->currentPage() }} dari {{ $clinics->lastPage() }}</span>

            @if($clinics->hasMorePages())
                <a class="btn btn-ghost" href="{{ $clinics->nextPageUrl() }}">Berikutnya &rarr;</a>
            @else
                <span></span>
            @endif
        </div>
    @endif
@endsection
