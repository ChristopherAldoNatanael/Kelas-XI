@extends('public.layout')

@section('title', $clinic->name . ' — PetHeal')
@section('description', 'Layanan, dokter, jam praktik, dan ulasan ' . $clinic->name . ' di PetHeal.')

@section('content')
    <p class="muted" style="margin-top:1.5rem"><a href="{{ route('public.clinics') }}" style="color:var(--pine);font-weight:600;text-decoration:none">&larr; Semua klinik</a></p>

    <h1>{{ $clinic->name }}</h1>
    <div class="list" style="margin-bottom:.75rem">
        @if($clinic->isOpenNow() === true)
            <span class="badge badge-ok">Buka sekarang</span>
        @elseif($clinic->isOpenNow() === false)
            <span class="badge">Tutup</span>
        @endif
        @if($clinic->city)
            <span class="badge">{{ $clinic->city }}</span>
        @endif
        @if($clinic->license_number)
            <span class="badge">Izin {{ $clinic->license_number }}</span>
        @endif
        @if((int) ($reviewSummary->total ?? 0) > 0)
            <span class="badge">★ {{ number_format((float) $reviewSummary->average, 1) }} · {{ (int) $reviewSummary->total }} ulasan</span>
        @endif
    </div>

    @if($clinic->description)
        <p class="lead">{{ $clinic->description }}</p>
    @endif

    <div class="grid grid-2" style="margin:1.5rem 0">
        <div class="card">
            <h2>Kontak &amp; lokasi</h2>
            <p class="muted">
                {{ $clinic->address ?: 'Alamat belum diisi' }}<br>
                @if($clinic->district) {{ $clinic->district }} · @endif
                @if($clinic->postal_code) {{ $clinic->postal_code }}<br> @endif
                @if($clinic->phone) Telepon: <a href="tel:{{ $clinic->phone }}" style="color:var(--pine);font-weight:600">{{ $clinic->phone }}</a><br> @endif
                @if($clinic->email) Email: <a href="mailto:{{ $clinic->email }}" style="color:var(--pine);font-weight:600">{{ $clinic->email }}</a> @endif
            </p>
        </div>

        <div class="card">
            <h2>Jam operasional</h2>
            @if($clinic->opening_time && $clinic->closing_time)
                <p class="muted">
                    {{ substr($clinic->opening_time, 0, 5) }} &ndash; {{ substr($clinic->closing_time, 0, 5) }}<br>
                    Hari:
                    @php
                        $days = is_array($clinic->operating_days) ? $clinic->operating_days : [];
                        $labels = ['monday' => 'Sen', 'tuesday' => 'Sel', 'wednesday' => 'Rab', 'thursday' => 'Kam', 'friday' => 'Jum', 'saturday' => 'Sab', 'sunday' => 'Min'];
                    @endphp
                    {{ $days === [] ? 'setiap hari' : implode(', ', array_map(fn ($day) => $labels[strtolower($day)] ?? $day, $days)) }}
                </p>
            @else
                <p class="muted">Jam operasional belum diisi. Hubungi klinik untuk memastikan.</p>
            @endif

            @if($closures->isNotEmpty())
                <p class="muted" style="margin-top:.6rem">
                    <strong>Tutup sementara:</strong>
                    @foreach($closures as $closure)
                        {{ $closure->start_date->translatedFormat('d M') }}@if($closure->end_date->ne($closure->start_date))&ndash;{{ $closure->end_date->translatedFormat('d M') }}@endif ({{ $closure->reason }})@if(!$loop->last), @endif
                    @endforeach
                </p>
            @endif
        </div>
    </div>

    <h2 style="margin-top:1.75rem">Layanan</h2>
    @if($services->isEmpty())
        <div class="card empty"><p>Klinik belum menambahkan layanan.</p></div>
    @else
        <div class="card">
            <table>
                <thead>
                    <tr><th scope="col">Layanan</th><th scope="col">Kategori</th><th scope="col">Tarif</th></tr>
                </thead>
                <tbody>
                    @foreach($services as $service)
                        <tr>
                            <td>
                                <strong>{{ $service->name }}</strong>
                                @if($service->description)
                                    <div class="muted">{{ \Illuminate\Support\Str::limit($service->description, 90) }}</div>
                                @endif
                            </td>
                            <td class="muted">{{ $service->category ?: '—' }}</td>
                            <td>Rp {{ number_format((float) $service->price, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 style="margin-top:1.75rem">Dokter</h2>
    @if($doctors->isEmpty())
        <div class="card empty"><p>Belum ada dokter aktif.</p></div>
    @else
        <div class="grid grid-3">
            @foreach($doctors as $doctor)
                <div class="card">
                    <h2>{{ $doctor->name }}</h2>
                    <p class="muted">{{ $doctor->specialization ?: 'Dokter hewan' }}</p>
                    <p class="muted">
                        {{ $doctor->start_time ? substr($doctor->start_time, 0, 5) : '—' }}
                        &ndash;
                        {{ $doctor->end_time ? substr($doctor->end_time, 0, 5) : '—' }}
                    </p>
                </div>
            @endforeach
        </div>
    @endif

    <h2 style="margin-top:1.75rem">Ulasan pasien</h2>
    @if($reviews->isEmpty())
        <div class="card empty"><p>Belum ada ulasan. Ulasan muncul setelah kunjungan selesai.</p></div>
    @else
        <div class="grid" style="gap:.75rem">
            @foreach($reviews as $review)
                <div class="card">
                    <div class="list" style="justify-content:space-between">
                        <strong>{{ $review->user?->name ?? 'Pemilik hewan' }}</strong>
                        <span class="stars">{{ str_repeat('★', (int) $review->rating) }}{{ str_repeat('☆', 5 - (int) $review->rating) }}</span>
                    </div>
                    @if($review->review)
                        <p style="margin:.45rem 0 0">{{ $review->review }}</p>
                    @endif
                    @if($review->reply)
                        <p class="muted" style="margin:.5rem 0 0;padding-left:.75rem;border-left:2px solid #BBF7D0">
                            <strong>Balasan klinik:</strong> {{ $review->reply }}
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="card" style="margin-top:1.75rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between">
        <div>
            <strong>Ingin memesan jadwal?</strong>
            <p class="muted" style="margin:.2rem 0 0">Pemesanan dilakukan dari aplikasi PetHeal agar nomor antrian dan rekam medis hewan Anda tersimpan.</p>
        </div>
        <a href="{{ route('public.queue', $clinic->slug) }}" class="btn btn-ghost">Lihat antrian hari ini</a>
    </div>
@endsection
