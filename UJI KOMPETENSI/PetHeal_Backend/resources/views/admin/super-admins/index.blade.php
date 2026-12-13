@extends('layouts.admin')

@section('title', __('admin.super_admins.title'))
@section('header', __('admin.super_admins.eyebrow'))

{{--
    Pengelolaan akun super admin (super_admin saja).

    Otorisasi TIDAK ada di view ini. Tiga lapisan server yang menjaganya:
      - RequireSuperAdminManagementAccess : 404 untuk non-super_admin, 2FA wajib,
        sandi + TOTP ulang, batas waktu sesi sensitif, allowlist IP opsional,
      - SuperAdminManagementService      : sandi acak dari server, selalu tersisa
        satu akun aktif, sesi target dicabut, audit log + kanal security,
      - throttle:superadmin-management / superadmin-unlock : batas laju.

    Desain: satu hero (status + kunci), kartu sandi sementara (bila ada), empat
    kartu metrik, lalu dua kolom — daftar akun (kiri, 2/3) dan form tambah +
    ringkasan proteksi (kanan, 1/3) — supaya alur "lihat → kelola → tambah"
    terbaca dari atas ke bawah tanpa menu tersembunyi.
--}}
@section('content')
<div class="space-y-6">

    {{-- ── Hero: identitas halaman, sisa waktu sesi, aksi utama ─────────── --}}
    <section class="relative overflow-hidden rounded-3xl border border-emerald-950/40 bg-slate-950 px-6 py-6 text-white shadow-[0_24px_60px_-40px_rgba(2,44,25,.9)] sm:px-7">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true"
             style="background:
                radial-gradient(520px 260px at 8% 0%, rgba(16,185,129,.28) 0%, rgba(16,185,129,0) 62%),
                radial-gradient(460px 260px at 96% 110%, rgba(59,130,246,.18) 0%, rgba(59,130,246,0) 60%);"></div>
        <div class="pointer-events-none absolute inset-0 opacity-[0.16]" aria-hidden="true"
             style="background-image:linear-gradient(rgba(255,255,255,.5) 1px, transparent 1px),linear-gradient(90deg, rgba(255,255,255,.5) 1px, transparent 1px);background-size:46px 46px;mask-image:radial-gradient(620px 340px at 12% 0%, #000 0%, transparent 74%);"></div>

        <div class="relative flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0 max-w-2xl">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/30 bg-emerald-400/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-200">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 shadow-[0_0_0_3px_rgba(52,211,153,.25)]" aria-hidden="true"></span>
                        {{ __('admin.super_admins.eyebrow') }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-2.5 py-1 text-[10px] font-semibold text-slate-200">
                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">verified_user</span>
                        {{ __('admin.super_admins.hero.chip_2fa') }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-2.5 py-1 text-[10px] font-semibold text-slate-200">
                        <span class="material-symbols-outlined text-[13px]" aria-hidden="true">history</span>
                        {{ __('admin.super_admins.hero.chip_audit') }}
                    </span>
                </div>

                <h2 class="mt-3.5 flex items-center gap-2.5 text-2xl font-bold tracking-tight text-white sm:text-[26px]">
                    <span class="grid h-10 w-10 flex-shrink-0 place-items-center rounded-xl border border-white/15 bg-white/10" aria-hidden="true">
                        <span class="material-symbols-outlined text-[22px] text-emerald-200">shield_person</span>
                    </span>
                    {{ __('admin.super_admins.title') }}
                </h2>
                <p class="mt-2 max-w-xl text-[13.5px] leading-6 text-slate-300">{{ __('admin.super_admins.description') }}</p>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-400/25 bg-emerald-400/10 px-2.5 py-1.5 text-[11px] font-semibold text-emerald-200"
                          title="{{ __('admin.super_admins.session.expire_hint') }}">
                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">timer</span>
                        {{ __('admin.super_admins.session_active', ['minutes' => max(1, (int) ceil($secondsLeft / 60))]) }}
                    </span>
                    @if($ipRestricted)
                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-amber-400/25 bg-amber-400/10 px-2.5 py-1.5 text-[11px] font-semibold text-amber-200">
                            <span class="material-symbols-outlined text-[15px]" aria-hidden="true">lan</span>
                            {{ __('admin.super_admins.ip_restricted') }}
                        </span>
                    @endif
                </div>
            </div>

            <div class="flex flex-shrink-0 flex-col gap-2 sm:flex-row lg:flex-col">
                <a href="#tambah-super-admin"
                   class="inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-500 px-4 py-2.5 text-[13px] font-bold text-emerald-950 shadow-lg shadow-emerald-900/40 transition hover:bg-emerald-400 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-300">
                    <span class="material-symbols-outlined text-[18px]" aria-hidden="true">person_add</span>
                    {{ __('admin.super_admins.hero.add') }}
                </a>
                <form method="POST" action="{{ route('admin.super-admins.lock') }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/5 px-4 py-2.5 text-[13px] font-semibold text-white transition hover:border-white/35 hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white/60">
                        <span class="material-symbols-outlined text-[18px]" aria-hidden="true">lock</span>
                        {{ __('admin.super_admins.lock_now') }}
                    </button>
                </form>
            </div>
        </div>
    </section>

    {{-- ── Sandi sementara: hanya ada di flash satu kali ─────────────────── --}}
    @if(session('generated_password'))
        <section class="overflow-hidden rounded-2xl border border-emerald-300 bg-emerald-50/70 dark:border-emerald-800/70 dark:bg-emerald-950/30">
            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-start">
                <span class="grid h-11 w-11 flex-shrink-0 place-items-center rounded-xl bg-emerald-500/15 text-emerald-700 dark:text-emerald-300" aria-hidden="true">
                    <span class="material-symbols-outlined text-[22px]">key</span>
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-bold text-emerald-900 dark:text-emerald-100">{{ __('admin.super_admins.generated_title') }}</h3>
                        <span class="rounded-full border border-emerald-300 bg-white px-2 py-0.5 text-[10px] font-bold uppercase tracking-widest text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">1×</span>
                    </div>
                    <p class="mt-0.5 text-[12px] text-emerald-800 dark:text-emerald-200">
                        {{ __('admin.super_admins.generated_for', ['email' => session('generated_for')]) }}
                    </p>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <code id="generated-password"
                              class="select-all rounded-xl border border-emerald-300 bg-white px-3.5 py-2.5 font-mono text-[13.5px] leading-none tracking-wide text-slate-900 shadow-sm dark:border-emerald-800 dark:bg-slate-900 dark:text-emerald-100">{{ session('generated_password') }}</code>
                        <button type="button" data-copy-target="generated-password"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-300 bg-white px-3 py-2.5 text-[12px] font-semibold text-emerald-800 transition hover:bg-emerald-50 dark:border-emerald-800 dark:bg-slate-900 dark:text-emerald-200 dark:hover:bg-emerald-900/40">
                            <span class="material-symbols-outlined text-[16px]" aria-hidden="true">content_copy</span>
                            <span data-copy-label>{{ __('admin.super_admins.generated_copy') }}</span>
                        </button>
                    </div>

                    <ol class="mt-3 grid gap-1.5 text-[11.5px] leading-5 text-emerald-800 dark:text-emerald-200 sm:grid-cols-3">
                        <li class="flex gap-1.5"><span class="font-bold">1.</span>{{ __('admin.super_admins.generated.step_1') }}</li>
                        <li class="flex gap-1.5"><span class="font-bold">2.</span>{{ __('admin.super_admins.generated.step_2') }}</li>
                        <li class="flex gap-1.5"><span class="font-bold">3.</span>{{ __('admin.super_admins.generated.step_3') }}</li>
                    </ol>
                    <p class="mt-2 text-[11px] leading-5 text-emerald-700/90 dark:text-emerald-300/80">{{ __('admin.super_admins.generated_hint') }}</p>
                </div>
            </div>
        </section>
    @endif

    {{-- ── Metrik singkat ───────────────────────────────────────────────── --}}
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            ['key' => 'total', 'value' => $stats['total'], 'icon' => 'groups', 'tone' => 'slate'],
            ['key' => 'active', 'value' => $stats['active'], 'icon' => 'verified_user', 'tone' => 'emerald'],
            ['key' => 'needs_2fa', 'value' => $stats['needs_2fa'], 'icon' => 'phonelink_erase', 'tone' => 'amber'],
            ['key' => 'disabled', 'value' => $stats['disabled'], 'icon' => 'block', 'tone' => 'rose'],
        ] as $stat)
            @php
                $tone = [
                    'slate' => ['ring' => 'border-slate-200 dark:border-slate-800', 'icon' => 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300'],
                    'emerald' => ['ring' => 'border-emerald-200 dark:border-emerald-900/60', 'icon' => 'bg-emerald-50 text-emerald-600 dark:bg-emerald-900/30 dark:text-emerald-300'],
                    'amber' => ['ring' => 'border-amber-200 dark:border-amber-900/60', 'icon' => 'bg-amber-50 text-amber-600 dark:bg-amber-900/30 dark:text-amber-300'],
                    'rose' => ['ring' => 'border-rose-200 dark:border-rose-900/60', 'icon' => 'bg-rose-50 text-rose-600 dark:bg-rose-900/30 dark:text-rose-300'],
                ][$stat['tone']];
            @endphp
            <div class="flex items-center gap-3 rounded-2xl border {{ $tone['ring'] }} bg-white p-4 dark:bg-slate-900">
                <span class="grid h-10 w-10 flex-shrink-0 place-items-center rounded-xl {{ $tone['icon'] }}" aria-hidden="true">
                    <span class="material-symbols-outlined text-[20px]">{{ $stat['icon'] }}</span>
                </span>
                <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">{{ __('admin.super_admins.stats.'.$stat['key']) }}</p>
                    <p class="text-xl font-bold leading-tight text-slate-900 dark:text-white">{{ $stat['value'] }}</p>
                    <p class="truncate text-[11px] text-slate-400">{{ __('admin.super_admins.stats_hint.'.$stat['key']) }}</p>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ── Dua kolom: daftar akun + form tambah ─────────────────────────── --}}
    <div class="grid gap-6 xl:grid-cols-3">

        {{-- Daftar akun ─────────────────────────────────────────────────── --}}
        <section class="xl:col-span-2">
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <header class="flex flex-col gap-2 border-b border-slate-100 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold tracking-tight text-slate-900 dark:text-white">{{ __('admin.super_admins.list_title') }}</h3>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ __('admin.super_admins.list_subtitle') }}</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 self-start rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-semibold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                        <span class="material-symbols-outlined text-[14px]" aria-hidden="true">badge</span>
                        {{ __('admin.super_admins.list.count', ['count' => $accounts->count()]) }}
                    </span>
                </header>

                <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($accounts as $account)
                        @php
                            $isSelf = (int) $account->id === $currentUserId;
                            $initials = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($account->name ?: $account->email, 0, 1));
                        @endphp
                        <li class="px-5 py-4 transition-colors hover:bg-slate-50/60 dark:hover:bg-slate-800/30">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="grid h-10 w-10 flex-shrink-0 place-items-center rounded-xl bg-gradient-to-br from-emerald-500 to-emerald-700 text-[13px] font-bold text-white shadow-sm" aria-hidden="true">{{ $initials }}</span>
                                    <div class="min-w-0">
                                        <p class="flex flex-wrap items-center gap-1.5 text-sm font-semibold text-slate-900 dark:text-white">
                                            <span class="truncate">{{ $account->name }}</span>
                                            @if($isSelf)
                                                <span class="rounded-md border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-widest text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-900/30 dark:text-emerald-300">{{ __('admin.super_admins.you') }}</span>
                                            @endif
                                        </p>
                                        <p class="truncate text-[12px] text-slate-500 dark:text-slate-400">{{ $account->email }}</p>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400">
                                            <span class="inline-flex items-center gap-1">
                                                <span class="material-symbols-outlined text-[13px]" aria-hidden="true">timer</span>
                                                @if($account->last_login_at)
                                                    {{ $account->last_login_at->translatedFormat('d M Y H:i') }}
                                                    <span class="text-slate-300 dark:text-slate-600">·</span>
                                                    <span class="font-mono text-[10.5px]">{{ $account->last_login_ip }}</span>
                                                @else
                                                    {{ __('admin.super_admins.never_logged_in') }}
                                                @endif
                                            </span>
                                            @if($account->phone)
                                                <span class="inline-flex items-center gap-1">
                                                    <span class="material-symbols-outlined text-[13px]" aria-hidden="true">call</span>
                                                    {{ $account->phone }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                <div class="flex flex-shrink-0 flex-wrap items-center gap-1.5 sm:justify-end">
                                    @if($account->two_factor_confirmed_at)
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-1 text-[10.5px] font-semibold text-emerald-700 dark:border-emerald-900/60 dark:bg-emerald-900/30 dark:text-emerald-300">
                                            <span class="material-symbols-outlined text-[13px]" aria-hidden="true">verified_user</span>
                                            {{ __('admin.super_admins.row.two_factor_on') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-amber-200 bg-amber-50 px-2 py-1 text-[10.5px] font-semibold text-amber-700 dark:border-amber-900/60 dark:bg-amber-900/30 dark:text-amber-300">
                                            <span class="material-symbols-outlined text-[13px]" aria-hidden="true">phonelink_erase</span>
                                            {{ __('admin.super_admins.row.two_factor_off') }}
                                        </span>
                                    @endif

                                    @if($account->disabled_at)
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2 py-1 text-[10.5px] font-semibold text-rose-700 dark:border-rose-900/60 dark:bg-rose-900/30 dark:text-rose-300">
                                            <span class="h-1.5 w-1.5 rounded-full bg-rose-500" aria-hidden="true"></span>
                                            {{ __('admin.super_admins.row.status_off') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[10.5px] font-semibold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                                            {{ __('admin.super_admins.row.status_on') }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            {{-- Aksi per akun. Akun sendiri tidak punya form apa pun:
                                 sandi & 2FA sendiri lewat Pengaturan → Keamanan. --}}
                            @if($isSelf)
                                <p class="mt-2.5 flex items-start gap-1.5 rounded-xl bg-slate-50 px-3 py-2 text-[11px] leading-5 text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                                    <span class="material-symbols-outlined text-[14px] flex-shrink-0" aria-hidden="true">info</span>
                                    {{ __('admin.super_admins.actions.self_hint') }}
                                </p>
                            @else
                                <details class="group mt-2.5">
                                    <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-[11.5px] font-semibold text-slate-700 transition hover:border-slate-300 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 [&::-webkit-details-marker]:hidden">
                                        <span class="material-symbols-outlined text-[15px]" aria-hidden="true">tune</span>
                                        <span class="group-open:hidden">{{ __('admin.super_admins.list.manage') }}</span>
                                        <span class="hidden group-open:inline">{{ __('admin.super_admins.list.close') }}</span>
                                    </summary>

                                    <div class="mt-3 grid gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-800/40 md:grid-cols-3">
                                        @foreach([
                                            ['route' => 'admin.super-admins.reset-password', 'icon' => 'key', 'title' => __('admin.super_admins.actions.reset_password'), 'body' => __('admin.super_admins.row.password_consequence'), 'tone' => 'slate'],
                                            ['route' => 'admin.super-admins.reset-2fa', 'icon' => 'phonelink_erase', 'title' => __('admin.super_admins.actions.reset_2fa'), 'body' => __('admin.super_admins.row.two_factor_consequence'), 'tone' => 'slate'],
                                            ['route' => 'admin.super-admins.toggle-disabled', 'icon' => $account->disabled_at ? 'how_to_reg' : 'block', 'title' => $account->disabled_at ? __('admin.super_admins.actions.enable') : __('admin.super_admins.actions.disable'), 'body' => $account->disabled_at ? __('admin.super_admins.row.enable_consequence') : __('admin.super_admins.row.disable_consequence'), 'tone' => $account->disabled_at ? 'emerald' : 'rose'],
                                        ] as $action)
                                            <form method="POST" action="{{ route($action['route'], $account) }}"
                                                  class="flex flex-col gap-2 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                                                @csrf
                                                <p class="flex items-center gap-1.5 text-[11.5px] font-bold text-slate-800 dark:text-slate-100">
                                                    <span class="material-symbols-outlined text-[15px] text-slate-400" aria-hidden="true">{{ $action['icon'] }}</span>
                                                    {{ $action['title'] }}
                                                </p>
                                                <p class="text-[10.5px] leading-4 text-slate-500 dark:text-slate-400">{{ $action['body'] }}</p>

                                                <label class="mt-1 block text-[10.5px] font-semibold text-slate-500 dark:text-slate-400" for="confirm-{{ $account->id }}-{{ $loop->index }}">
                                                    {{ __('admin.super_admins.actions.confirm_email', ['email' => $account->email]) }}
                                                </label>
                                                <input id="confirm-{{ $account->id }}-{{ $loop->index }}" name="confirm_email" type="email" required
                                                       autocomplete="off" class="admin-input w-full text-[12px]" placeholder="nama@domain.com">

                                                <label class="flex items-start gap-1.5 text-[10.5px] leading-4 text-slate-500 dark:text-slate-400">
                                                    <input type="checkbox" name="acknowledge" value="1" required class="admin-checkbox mt-0.5">
                                                    <span>{{ __('admin.super_admins.actions.confirm_acknowledge') }}</span>
                                                </label>

                                                <button type="submit"
                                                        class="mt-auto inline-flex w-full items-center justify-center gap-1.5 rounded-lg border px-2.5 py-2 text-[11.5px] font-bold transition
                                                            {{ $action['tone'] === 'rose'
                                                                ? 'border-rose-300 bg-rose-50 text-rose-700 hover:bg-rose-100 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300'
                                                                : ($action['tone'] === 'emerald'
                                                                    ? 'border-emerald-300 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300'
                                                                    : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100') }}">
                                                    <span class="material-symbols-outlined text-[14px]" aria-hidden="true">{{ $action['icon'] }}</span>
                                                    {{ __('admin.super_admins.actions.execute') }}
                                                </button>
                                            </form>
                                        @endforeach
                                    </div>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- Kolom kanan: tambah akun + ringkasan proteksi ─────────────── --}}
        <div class="space-y-4">
            <section id="tambah-super-admin" class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <header class="border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                    <h3 class="flex items-center gap-2 text-sm font-bold tracking-tight text-slate-900 dark:text-white">
                        <span class="material-symbols-outlined text-[18px] text-emerald-600 dark:text-emerald-400" aria-hidden="true">person_add</span>
                        {{ __('admin.super_admins.create_title') }}
                    </h3>
                    <p class="mt-1 text-[11.5px] leading-5 text-slate-500 dark:text-slate-400">{{ __('admin.super_admins.create_subtitle') }}</p>
                </header>

                @if($stats['total'] >= $maxAccounts)
                    <div class="m-5 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-[12px] leading-5 text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                        <span class="material-symbols-outlined text-[16px] flex-shrink-0" aria-hidden="true">info</span>
                        <span>{{ __('admin.super_admins.limit_reached', ['max' => $maxAccounts]) }}</span>
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.super-admins.store') }}" class="space-y-3.5 p-5" autocomplete="off" novalidate>
                        @csrf

                        <div>
                            <label for="new-name" class="mb-1 block text-[11px] font-semibold text-slate-500">{{ __('admin.super_admins.form.name') }}</label>
                            <input id="new-name" name="name" type="text" required maxlength="100"
                                   value="{{ old('name') }}" placeholder="{{ __('admin.super_admins.form.name_placeholder') }}"
                                   class="admin-input w-full">
                        </div>

                        <div>
                            <label for="new-email" class="mb-1 block text-[11px] font-semibold text-slate-500">{{ __('admin.super_admins.form.email') }}</label>
                            <input id="new-email" name="email" type="email" required maxlength="254"
                                   value="{{ old('email') }}" placeholder="{{ __('admin.super_admins.form.email_placeholder') }}"
                                   class="admin-input w-full">
                        </div>

                        <div>
                            <label for="new-phone" class="mb-1 block text-[11px] font-semibold text-slate-500">{{ __('admin.super_admins.form.phone') }}</label>
                            <input id="new-phone" name="phone" type="tel" maxlength="20"
                                   value="{{ old('phone') }}" class="admin-input w-full">
                        </div>

                        <label class="flex items-start gap-2 rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-[11px] leading-5 text-slate-600 dark:border-slate-700 dark:bg-slate-800/40 dark:text-slate-300">
                            <input type="checkbox" name="acknowledge" value="1" required class="admin-checkbox mt-0.5">
                            <span>{{ __('admin.super_admins.form.acknowledge') }}</span>
                        </label>

                        <button type="submit"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-[13px] font-bold text-white shadow-sm transition hover:bg-emerald-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-500">
                            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">person_add</span>
                            {{ __('admin.super_admins.form.submit') }}
                        </button>
                    </form>
                @endif
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <h3 class="flex items-center gap-2 text-[12.5px] font-bold uppercase tracking-[0.12em] text-slate-500 dark:text-slate-400">
                    <span class="material-symbols-outlined text-[17px]" aria-hidden="true">policy</span>
                    {{ __('admin.super_admins.security.title') }}
                </h3>

                <ul class="mt-3.5 space-y-3">
                    @foreach([
                        ['icon' => 'password', 'title' => 'security.step_up_title', 'body' => 'security.step_up_body'],
                        ['icon' => 'key', 'title' => 'security.password_title', 'body' => 'security.password_body'],
                        ['icon' => 'logout', 'title' => 'security.session_title', 'body' => 'security.session_body'],
                        ['icon' => 'history', 'title' => 'security.audit_title', 'body' => 'security.audit_body'],
                    ] as $item)
                        <li class="flex gap-2.5">
                            <span class="grid h-7 w-7 flex-shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                                <span class="material-symbols-outlined text-[15px]">{{ $item['icon'] }}</span>
                            </span>
                            <div class="min-w-0">
                                <p class="text-[12px] font-semibold text-slate-800 dark:text-slate-100">{{ __("admin.super_admins.{$item['title']}", ['minutes' => $ttlMinutes]) }}</p>
                                <p class="text-[11px] leading-5 text-slate-500 dark:text-slate-400">{{ __("admin.super_admins.{$item['body']}", ['minutes' => $ttlMinutes]) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <a href="{{ route('admin.audit-logs') }}"
                   class="mt-4 inline-flex items-center gap-1.5 text-[11.5px] font-semibold text-emerald-700 hover:underline dark:text-emerald-400">
                    {{ __('admin.super_admins.security.audit_link') }}
                    <span class="material-symbols-outlined text-[14px]" aria-hidden="true">arrow_forward</span>
                </a>
            </section>
        </div>
    </div>
</div>

<script>
    (function () {
        // Salin sandi sementara. Sengaja tidak menyimpan apa pun ke storage.
        var buttons = document.querySelectorAll('[data-copy-target]');
        Array.prototype.forEach.call(buttons, function (button) {
            button.addEventListener('click', function () {
                var target = document.getElementById(button.getAttribute('data-copy-target'));
                if (!target) { return; }

                var text = target.textContent.trim();
                var label = button.querySelector('[data-copy-label]');
                var done = function () {
                    if (!label) { return; }
                    var original = label.textContent;
                    label.textContent = @json(__('admin.super_admins.generated_copied'));
                    setTimeout(function () { label.textContent = original; }, 2000);
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(fallback);
                } else {
                    fallback();
                }

                // Cadangan untuk panel yang dibuka lewat http/IP LAN (tanpa Clipboard API).
                function fallback() {
                    var area = document.createElement('textarea');
                    area.value = text;
                    area.setAttribute('readonly', '');
                    area.style.position = 'fixed';
                    area.style.top = '-1000px';
                    document.body.appendChild(area);
                    area.select();
                    try { document.execCommand('copy'); } catch (error) {}
                    document.body.removeChild(area);
                    done();
                }
            });
        });
    })();
</script>
@endsection
