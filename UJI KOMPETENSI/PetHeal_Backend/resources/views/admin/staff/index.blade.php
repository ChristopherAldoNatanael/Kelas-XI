@extends('layouts.admin')

@section('title', 'Staf & Akses — ' . ($clinic->name ?? 'PetHeal') . ' Admin')
@section('header', 'Staf & Akses')

@section('content')
@php
    $roleLabels = \App\Models\StaffInvitation::ASSIGNABLE_ROLES;
@endphp

<div class="space-y-6">

    <x-admin.page-header
        title="Staf & Akses"
        eyebrow="Keamanan klinik"
        icon="manage_accounts"
        description="Satu tempat untuk melihat siapa yang bisa membuka data klinik, mengundang staf baru, dan menghentikan akses orang yang sudah tidak bertugas.">
        <x-slot:actions>
            <button type="button" onclick="document.getElementById('invite-staff-form').scrollIntoView({behavior:'smooth',block:'center'});document.getElementById('invite-name').focus({preventScroll:true})"
                    class="admin-btn-primary">
                <span class="material-symbols-outlined text-[18px]" aria-hidden="true">person_add</span>
                Undang staf
            </button>
        </x-slot:actions>
    </x-admin.page-header>

    {{-- Ringkasan akses --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <x-admin.stat-card
            label="Staf klinik"
            :value="$staff->count()"
            icon="badge"
            hint="Admin & staf operasional yang terhubung ke klinik ini" />
        <x-admin.stat-card
            label="Admin aktif"
            :value="$activeAdminCount"
            icon="verified_user"
            tone="blue"
            :hint="$activeAdminCount <= 1 ? 'Disarankan minimal dua admin agar klinik tidak terkunci.' : 'Klinik punya lebih dari satu admin aktif.'" />
        <x-admin.stat-card
            label="Undangan menunggu"
            :value="$invitations->count()"
            icon="mail"
            tone="amber"
            hint="Tautan undangan berlaku 60 menit sejak dikirim" />
    </div>

    {{-- Permintaan gabung klinik: orang luar meminta akses ke DATA klinik ini.
         Pemilik yang memutuskan, bukan super admin (audit P0-3). --}}
    @if(($pendingJoinRequests ?? collect())->isNotEmpty())
        <x-admin.panel title="Permintaan gabung klinik" subtitle="Setiap permintaan memberi akses ke data pasien. Setujui hanya untuk orang yang benar-benar Anda kenal." flush>
            <ul class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                @foreach($pendingJoinRequests as $joinRequest)
                    <li class="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $joinRequest->name }}</p>
                            <p class="text-[11px] text-slate-500">
                                {{ $joinRequest->email }}
                                @if($joinRequest->phone) · {{ $joinRequest->phone }} @endif
                                · diajukan {{ $joinRequest->created_at->diffForHumans() }}
                            </p>
                        </div>
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <form method="POST" action="{{ route('admin.staff.join-requests.reject', $joinRequest->id) }}"
                                  class="flex items-center gap-2">
                                @csrf
                                <label class="sr-only" for="owner-note-{{ $joinRequest->id }}">Alasan penolakan</label>
                                <input id="owner-note-{{ $joinRequest->id }}" type="text" name="owner_note" maxlength="500"
                                       class="admin-input !w-52 !py-1.5 !text-[11px]" placeholder="Alasan (opsional)">
                                <button type="submit" class="admin-btn-danger !px-3 !py-1.5 !text-[11px]">Tolak</button>
                            </form>
                            <form method="POST" action="{{ route('admin.staff.join-requests.approve', $joinRequest->id) }}">
                                @csrf
                                <button type="submit" class="admin-btn-primary !px-3 !py-1.5 !text-[11px]"
                                        onclick="return confirm('Setujui permintaan ini? Orang ini akan bisa membuka data klinik Anda sebagai staf operasional.')">
                                    <span class="material-symbols-outlined text-[15px]" aria-hidden="true">how_to_reg</span>
                                    Setujui
                                </button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-admin.panel>
    @endif

    {{-- Daftar staf --}}
    <x-admin.panel title="Akses staf" subtitle="Nonaktifkan akses tanpa menghapus riwayat audit klinik." flush>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="admin-table-head">
                    <tr>
                        <th scope="col" class="px-5 py-3">Nama</th>
                        <th scope="col" class="px-5 py-3">Peran</th>
                        <th scope="col" class="px-5 py-3">Status</th>
                        <th scope="col" class="px-5 py-3">Login terakhir</th>
                        <th scope="col" class="px-5 py-3 text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                    @foreach($staff as $member)
                        @php($isSelf = $member->id === auth()->id())
                        <tr class="admin-table-row align-top">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($member->name ?? 'S', 0, 1)) }}
                                    </span>
                                    <div class="min-w-0">
                                        <p class="flex flex-wrap items-center gap-1.5 text-sm font-semibold text-slate-800 dark:text-slate-100">
                                            {{ $member->name }}
                                            @if($isSelf)
                                                <x-admin.badge label="Anda" tone="primary" />
                                            @endif
                                        </p>
                                        <p class="truncate text-[11px] text-slate-500">{{ $member->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                @if($isSelf || $member->disabled_at !== null)
                                    <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                                        {{ $roleLabels[$member->role] ?? $member->role }}
                                    </span>
                                @else
                                    <form method="POST" action="{{ route('admin.staff.role', $member->id) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PUT')
                                        <label class="sr-only" for="role-{{ $member->id }}">Peran {{ $member->name }}</label>
                                        <select id="role-{{ $member->id }}" name="role" onchange="this.form.submit()"
                                                class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-600 outline-none focus:border-primary dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300">
                                            @foreach($roleLabels as $value => $label)
                                                <option value="{{ $value }}" @selected($member->role === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                @if($member->disabled_at !== null)
                                    <x-admin.badge label="Nonaktif" tone="rose" dot />
                                @else
                                    <x-admin.badge label="Aktif" tone="primary" dot />
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-xs text-slate-500">
                                @if($member->last_login_at)
                                    {{ $member->last_login_at->translatedFormat('d M Y · H:i') }}
                                @else
                                    Belum pernah masuk
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center justify-end gap-1.5">
                                    <form method="POST" action="{{ route('admin.staff.sessions.revoke', $member->id) }}">
                                        @csrf
                                        <button type="submit" class="admin-btn-ghost !px-2.5 !py-1.5 !text-[11px]" title="Cabut semua sesi login">
                                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">devices</span>
                                            Cabut sesi
                                        </button>
                                    </form>

                                    @unless($isSelf)
                                        <form method="POST" action="{{ route('admin.staff.toggle', $member->id) }}">
                                            @csrf
                                            <button type="submit"
                                                    class="{{ $member->disabled_at !== null ? 'admin-btn-secondary' : 'admin-btn-danger' }} !px-2.5 !py-1.5 !text-[11px]"
                                                    onclick="return confirm('{{ $member->disabled_at !== null ? 'Aktifkan kembali akses staf ini?' : 'Nonaktifkan akses staf ini? Semua sesinya akan dicabut.' }}')">
                                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">{{ $member->disabled_at !== null ? 'lock_open' : 'block' }}</span>
                                                {{ $member->disabled_at !== null ? 'Aktifkan' : 'Nonaktifkan' }}
                                            </button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-admin.panel>

    {{-- Undangan aktif --}}
    @if($invitations->isNotEmpty())
        <x-admin.panel title="Undangan menunggu" subtitle="Tautan yang belum dipakai. Kirim ulang membuat tautan lama tidak berlaku." flush>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="admin-table-head">
                        <tr>
                            <th scope="col" class="px-5 py-3">Email</th>
                            <th scope="col" class="px-5 py-3">Peran</th>
                            <th scope="col" class="px-5 py-3">Berlaku sampai</th>
                            <th scope="col" class="px-5 py-3 text-right">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                        @foreach($invitations as $invitation)
                            <tr class="admin-table-row">
                                <td class="px-5 py-3">
                                    <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $invitation->name }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $invitation->email }}</p>
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-600 dark:text-slate-300">
                                    {{ $roleLabels[$invitation->role] ?? $invitation->role }}
                                </td>
                                <td class="px-5 py-3 text-xs text-slate-500">
                                    {{ $invitation->expires_at->translatedFormat('d M Y · H:i') }}
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <form method="POST" action="{{ route('admin.staff.resend', $invitation->id) }}">
                                            @csrf
                                            <button type="submit" class="admin-btn-ghost !px-2.5 !py-1.5 !text-[11px]">
                                                <span class="material-symbols-outlined text-[15px]" aria-hidden="true">forward_to_inbox</span>
                                                Kirim ulang
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.staff.cancel', $invitation->id) }}">
                                            @csrf
                                            <button type="submit" class="admin-btn-danger !px-2.5 !py-1.5 !text-[11px]"
                                                    onclick="return confirm('Batalkan undangan ini? Tautan di email tidak bisa dipakai lagi.')">
                                                Batalkan
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.panel>
    @endif

    {{-- Form undangan + penjelasan --}}
    <div class="grid gap-5 lg:grid-cols-5">
        <x-admin.panel class="lg:col-span-3" title="Undang staf baru" subtitle="Staf menerima email berisi tautan untuk membuat kata sandinya sendiri.">
            <form id="invite-staff-form" method="POST" action="{{ route('admin.staff.store') }}" class="space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="invite-name" class="admin-label">Nama lengkap</label>
                        <input id="invite-name" name="name" type="text" required maxlength="120"
                               value="{{ old('name') }}" class="admin-input @error('name') admin-input-error @enderror"
                               placeholder="Nama staf">
                        @error('name')<p class="admin-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="invite-email" class="admin-label">Email</label>
                        <input id="invite-email" name="email" type="email" required maxlength="180"
                               value="{{ old('email') }}" class="admin-input @error('email') admin-input-error @enderror"
                               placeholder="nama@klinik.com">
                        @error('email')<p class="admin-error">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="invite-role" class="admin-label">Peran</label>
                    <select id="invite-role" name="role" required class="admin-input @error('role') admin-input-error @enderror">
                        @foreach($roleLabels as $value => $label)
                            <option value="{{ $value }}" @selected(old('role', 'admin') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="admin-hint">Admin klinik bisa mengubah pengaturan dan mengelola staf. Staf operasional mengurus antrian, booking, dan pembayaran harian.</p>
                    @error('role')<p class="admin-error">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="admin-btn-primary">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">send</span>
                        Kirim undangan
                    </button>
                    <p class="text-[11px] text-slate-500">Tautan berlaku 60 menit dan hanya sekali pakai.</p>
                </div>
            </form>
        </x-admin.panel>

        <x-admin.panel class="lg:col-span-2" title="Yang perlu diketahui">
            <ul class="space-y-3 text-xs leading-5 text-slate-600 dark:text-slate-300">
                <li class="flex gap-2.5">
                    <span class="material-symbols-outlined mt-0.5 text-[18px] text-emerald-600" aria-hidden="true">check_circle</span>
                    <span>Menonaktifkan staf <strong>tidak menghapus</strong> riwayat audit, rekam medis, atau booking. Aksesnya langsung berhenti.</span>
                </li>
                <li class="flex gap-2.5">
                    <span class="material-symbols-outlined mt-0.5 text-[18px] text-emerald-600" aria-hidden="true">check_circle</span>
                    <span>Klinik harus selalu punya minimal satu admin aktif agar tidak ada yang terkunci dari pengaturan.</span>
                </li>
                <li class="flex gap-2.5">
                    <span class="material-symbols-outlined mt-0.5 text-[18px] text-emerald-600" aria-hidden="true">check_circle</span>
                    <span>Cabut sesi memaksa staf login ulang di semua perangkat, misalnya setelah ponselnya hilang.</span>
                </li>
                <li class="flex gap-2.5">
                    <span class="material-symbols-outlined mt-0.5 text-[18px] text-slate-400" aria-hidden="true">info</span>
                    <span>Akun dokter diundang dari menu <a class="font-semibold text-primary hover:underline" href="{{ route('admin.doctors.index') }}">Dokter</a>, karena aksesnya hanya ke praktik dokter tersebut.</span>
                </li>
            </ul>
        </x-admin.panel>
    </div>

    {{-- Akses dokter (konteks) --}}
    <x-admin.panel title="Akun dokter dengan akses portal" subtitle="Dokter hanya melihat pasien miliknya. Kelola undangan dari menu Dokter." flush>
        @if($doctors->isEmpty())
            <x-admin.empty-state
                title="Belum ada dokter dengan akun portal"
                description="Buka menu Dokter, lalu kirim undangan portal dari halaman detail dokter."
                icon="medical_services"
                tone="slate">
                <x-slot:actions>
                    <a href="{{ route('admin.doctors.index') }}" class="admin-btn-secondary !px-3 !py-1.5 !text-[11px]">Buka menu Dokter</a>
                </x-slot:actions>
            </x-admin.empty-state>
        @else
            <div class="divide-y divide-slate-100/60 dark:divide-slate-800/60">
                @foreach($doctors as $doctor)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $doctor->name }}</p>
                            <p class="text-[11px] text-slate-500">{{ $doctor->user?->email }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="text-[11px] text-slate-500">
                                {{ $doctor->user?->last_login_at ? 'Masuk ' . $doctor->user->last_login_at->diffForHumans() : 'Belum pernah masuk' }}
                            </span>
                            <a href="{{ route('admin.doctors.show', $doctor->id) }}" class="admin-btn-secondary !px-3 !py-1.5 !text-[11px]">Detail</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-admin.panel>
</div>
@endsection
