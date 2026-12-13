@extends('admin.auth.layout')

@section('title', 'Aktivasi akun pasien')

@section('aside_title', 'Riwayat medis hewan Anda, dalam satu akun.')
@section('aside_desc', 'Akun ini dibuat saat kunjungan Anda di klinik. Dengan mengaktifkannya, seluruh riwayat pemeriksaan, vaksinasi, dan resep tetap tersimpan di satu tempat.')

@section('aside_steps')
    <li><span class="num">1</span> Isi email yang benar-benar Anda pakai.</li>
    <li><span class="num">2</span> Buat kata sandi minimal 8 karakter.</li>
    <li><span class="num">3</span> Masuk ke aplikasi PetHeal dengan email tersebut.</li>
@endsection

@section('auth_content')
    <span class="eyebrow">Aktivasi akun</span>

    <h1>Aktifkan akun PetHeal Anda</h1>
    <p class="lead">
        Kunjungan atas nama <strong>{{ $activation->user->name }}</strong>
        @if($activation->clinic)
            di <strong>{{ $activation->clinic->name }}</strong>
        @endif
        sudah tercatat. Lengkapi data di bawah agar Anda bisa membuka riwayatnya dari aplikasi.
    </p>

    @if($errors->any())
        <div class="note error" role="alert">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('patient.activate', ['token' => $token]) }}" novalidate>
        @csrf

        <div class="field">
            <label for="email">Email aktif Anda</label>
            <input id="email" type="email" name="email" required autofocus autocomplete="email"
                   value="{{ old('email') }}" placeholder="nama@email.com">
            <p class="hint">Email ini menjadi identitas login Anda di aplikasi PetHeal.</p>
        </div>

        <div class="field">
            <label for="password">Kata sandi</label>
            <input id="password" type="password" name="password" required minlength="8"
                   autocomplete="new-password"
                   aria-describedby="pws-status-password pws-rules-password"
                   placeholder="Minimal 8 karakter, ada huruf besar, huruf kecil, dan angka">
            <x-password-strength for="password" />
        </div>

        <div class="field">
            <label for="password_confirmation">Ulangi kata sandi</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required
                   minlength="8" autocomplete="new-password" placeholder="Ketik ulang kata sandi">
        </div>

        @include('partials.human-verification', ['purpose' => 'patient_activate'])

        <button type="submit" class="btn" disabled data-hv-locked>Aktifkan akun saya</button>
    </form>

    <div class="foot-links">
        <a class="btn-link" href="{{ route('privacy.public') }}">Kebijakan privasi</a>
        <span class="hint" style="margin:0">Tautan berlaku sampai {{ $activation->expires_at->translatedFormat('d M Y') }}</span>
    </div>
@endsection
