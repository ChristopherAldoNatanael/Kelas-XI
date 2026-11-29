@extends('admin.auth.layout')

@section('title', 'Tautan aktivasi tidak berlaku')

@section('aside_title', 'Tautan sekali pakai.')
@section('aside_desc', 'Tautan aktivasi hanya bisa dipakai satu kali dan memiliki masa berlaku. Bila sudah kedaluwarsa, klinik dapat menerbitkan tautan baru untuk Anda.')

@section('aside_steps')
    <li><span class="num">1</span> Hubungi klinik tempat Anda berobat.</li>
    <li><span class="num">2</span> Minta tautan aktivasi baru.</li>
    <li><span class="num">3</span> Buka tautan terbaru dari pesan yang dikirim klinik.</li>
@endsection

@section('auth_content')
    <span class="eyebrow">Aktivasi akun</span>

    <h1>Tautan tidak berlaku</h1>
    <p class="lead">
        Tautan aktivasi ini sudah dipakai, dibatalkan, atau sudah melewati masa berlaku.
        Hubungi klinik untuk mendapatkan tautan baru — data kunjungan Anda tetap tersimpan.
    </p>

    <a class="btn" href="{{ route('privacy.public') }}" style="display:block;text-align:center;text-decoration:none;">
        Baca kebijakan privasi
    </a>

    <div class="foot-links">
        <a class="btn-link" href="{{ url('/') }}">&larr; Kembali ke beranda PetHeal</a>
    </div>
@endsection
