@extends('admin.auth.layout')

@section('title', 'Akun aktif')

@section('aside_title', 'Akun siap dipakai.')
@section('aside_desc', 'Gunakan email dan kata sandi yang baru Anda buat untuk masuk ke aplikasi PetHeal. Riwayat kunjungan, vaksinasi, dan resep hewan Anda sudah menempel pada akun ini.')

@section('aside_steps')
    <li><span class="num">1</span> Buka aplikasi PetHeal di ponsel.</li>
    <li><span class="num">2</span> Masuk dengan email <strong>{{ $email }}</strong>.</li>
    <li><span class="num">3</span> Buka menu Riwayat untuk melihat pemeriksaan sebelumnya.</li>
@endsection

@section('auth_content')
    <span class="eyebrow">Aktivasi berhasil</span>

    <h1>Akun Anda sudah aktif</h1>
    <p class="lead">
        Email <strong>{{ $email }}</strong> sekarang terhubung ke riwayat kunjungan Anda.
        Bila Anda lupa kata sandi di kemudian hari, gunakan menu "Lupa kata sandi" di aplikasi.
    </p>

    <div class="note success" role="status">
        Tidak ada langkah tambahan yang diperlukan.
    </div>

    <div class="foot-links">
        <a class="btn-link" href="{{ url('/') }}">&larr; Kembali ke beranda</a>
        <a class="btn-link" href="{{ route('privacy.public') }}">Kebijakan privasi</a>
    </div>
@endsection
