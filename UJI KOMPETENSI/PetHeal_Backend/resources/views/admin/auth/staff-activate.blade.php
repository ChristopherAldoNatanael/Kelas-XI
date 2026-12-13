@extends('admin.auth.layout')

@section('title', 'Aktivasi akun staf')

@section('aside_title', 'Satu tautan, akses yang jelas.')
@section('aside_desc', 'Undangan ini dibuat oleh pemilik klinik. Anda membuat sendiri kata sandi Anda — tidak ada kata sandi sementara yang dikirim lewat chat atau email lain.')

@section('aside_steps')
    <li><span class="num">1</span> Buka tautan undangan dari email.</li>
    <li><span class="num">2</span> Buat kata sandi minimal 8 karakter.</li>
    <li><span class="num">3</span> Masuk ke panel klinik dengan email Anda.</li>
@endsection

@section('auth_content')
    <span class="eyebrow">Undangan staf</span>

    <h1>Buat kata sandi akun</h1>
    <p class="lead">
        Anda diundang bergabung ke <strong>{{ $invitation->clinic?->name ?? 'klinik' }}</strong>
        sebagai <strong>{{ \App\Models\StaffInvitation::ASSIGNABLE_ROLES[$invitation->role] ?? 'Staf klinik' }}</strong>.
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

    <div class="note success" role="status">
        Email: <strong>{{ $invitation->email }}</strong>
    </div>

    <form method="POST" action="{{ route('admin.staff.activate', ['token' => $token]) }}" novalidate>
        @csrf

        <div class="field">
            <label for="password">Kata sandi baru</label>
            <input id="password" type="password" name="password" required autofocus
                   autocomplete="new-password" minlength="8"
                   aria-describedby="pws-status-password pws-rules-password"
                   placeholder="Minimal 8 karakter, ada huruf besar, huruf kecil, dan angka">
            <x-password-strength for="password" />
            <p class="hint">Gunakan kombinasi yang tidak dipakai di layanan lain.</p>
        </div>

        <div class="field">
            <label for="password_confirmation">Ulangi kata sandi</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required
                   autocomplete="new-password" minlength="8" placeholder="Ketik ulang kata sandi">
        </div>

        @include('partials.human-verification', ['purpose' => 'staff_activate'])

        <button type="submit" class="btn" disabled data-hv-locked>Aktifkan akun saya</button>
    </form>

    <div class="foot-links">
        <a class="btn-link" href="{{ route('admin.login') }}">&larr; Kembali ke halaman masuk</a>
        <span class="hint" style="margin:0">Tautan berlaku {{ (int) now()->diffInMinutes($invitation->expires_at, false) }} menit lagi</span>
    </div>
@endsection
