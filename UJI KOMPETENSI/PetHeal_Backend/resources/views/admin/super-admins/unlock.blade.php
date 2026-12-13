@php
    $locale = str_replace('_', '-', app()->getLocale());
    $maxAttempts = (int) ($maxAttempts ?? config('superadmin.max_unlock_failures', 5));
    $used = min($failures, $maxAttempts);
    $left = max(0, $maxAttempts - $used);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('admin.super_admins.unlock.title') }} · PetHeal</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #10231A;
            --muted: #5D6D63;
            --line: #E2E8E4;
            --green: #16A34A;
            --green-deep: #0B5F2E;
            --green-ink: #07331B;
            --green-wash: #F0FAF4;
            --paper: #F3F1EC;
            --danger: #B42318;
            --danger-wash: #FEF3F2;
            --amber: #B45309;
            --amber-wash: #FFFBEB;
            --mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, monospace;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            color: var(--ink);
            background:
                radial-gradient(1100px 520px at 12% -8%, #E7F5EC 0%, rgba(231, 245, 236, 0) 62%),
                radial-gradient(900px 480px at 105% 105%, #E9EFEA 0%, rgba(233, 239, 234, 0) 60%),
                var(--paper);
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 28px 20px;
            -webkit-font-smoothing: antialiased;
        }

        .shell {
            width: 100%;
            max-width: 940px;
            display: grid;
            grid-template-columns: 1.02fr 1fr;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 26px;
            overflow: hidden;
            box-shadow: 0 40px 90px -50px rgba(9, 45, 26, .55), 0 2px 6px rgba(9, 45, 26, .05);
            animation: rise .5s cubic-bezier(.22, 1, .36, 1) both;
        }

        @keyframes rise {
            from { opacity: 0; transform: translateY(16px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* ── Panel kiri: konteks & alasan ───────────────────────────── */
        .context {
            position: relative;
            padding: 40px 38px;
            color: #EAF6EF;
            background:
                radial-gradient(420px 320px at 18% 6%, rgba(52, 211, 153, .30) 0%, rgba(52, 211, 153, 0) 62%),
                linear-gradient(158deg, #0C3F25 0%, #0A3320 46%, #072716 100%);
            display: flex;
            flex-direction: column;
            gap: 26px;
            overflow: hidden;
        }
        .context::after {
            content: "";
            position: absolute;
            inset: 0;
            background-image:
                linear-gradient(rgba(255, 255, 255, .045) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, .045) 1px, transparent 1px);
            background-size: 44px 44px;
            mask-image: radial-gradient(520px 420px at 20% 4%, #000 0%, transparent 78%);
            pointer-events: none;
        }
        .context > * { position: relative; z-index: 1; }

        .brand { display: flex; align-items: center; gap: 12px; }
        .brand-mark {
            width: 42px; height: 42px;
            border-radius: 13px;
            display: grid; place-items: center;
            background: rgba(255, 255, 255, .10);
            border: 1px solid rgba(255, 255, 255, .18);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .16);
        }
        .brand-mark svg { width: 21px; height: 21px; stroke: #C8F3DA; }
        .brand-name { font-size: 14px; font-weight: 700; letter-spacing: .01em; }
        .brand-sub {
            font-size: 11px; font-weight: 600; letter-spacing: .14em;
            text-transform: uppercase; color: rgba(200, 243, 218, .60);
        }

        .pill {
            align-self: flex-start;
            display: inline-flex; align-items: center; gap: 7px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 11px; font-weight: 700; letter-spacing: .08em;
            text-transform: uppercase;
            color: #C8F3DA;
            background: rgba(22, 163, 74, .16);
            border: 1px solid rgba(134, 239, 172, .26);
        }
        .pill .dot {
            width: 6px; height: 6px; border-radius: 50%;
            background: #4ADE80;
            box-shadow: 0 0 0 3px rgba(74, 222, 128, .22);
        }

        .context h1 {
            font-size: 27px;
            line-height: 1.22;
            letter-spacing: -.025em;
            font-weight: 800;
            color: #F6FCF8;
        }
        .context .lede {
            margin-top: 10px;
            font-size: 14px;
            line-height: 1.66;
            color: rgba(226, 244, 233, .74);
        }

        .reasons { list-style: none; display: grid; gap: 14px; margin-top: 4px; }
        .reasons li { display: flex; gap: 12px; align-items: flex-start; }
        .reasons .icon {
            width: 28px; height: 28px; flex-shrink: 0;
            border-radius: 9px;
            display: grid; place-items: center;
            background: rgba(255, 255, 255, .07);
            border: 1px solid rgba(255, 255, 255, .10);
        }
        .reasons .icon svg { width: 15px; height: 15px; stroke: #9FE9BC; }
        .reasons p { font-size: 13px; line-height: 1.58; color: rgba(226, 244, 233, .86); }
        .reasons strong { color: #fff; font-weight: 600; }

        /* Blok bawah panel kiri: fakta ringkas + identitas sesi. Ditempel ke
           dasar panel supaya tidak menyisakan ruang kosong yang menganga. */
        .context-bottom {
            margin-top: auto;
            display: grid;
            gap: 12px;
        }

        .meta {
            list-style: none;
            display: grid;
            gap: 0;
            padding-top: 14px;
            border-top: 1px solid rgba(255, 255, 255, .10);
        }
        .meta li {
            display: flex; align-items: center; justify-content: space-between;
            gap: 14px;
            padding: 7px 0;
            font-size: 11.5px;
            color: rgba(200, 243, 218, .62);
            border-bottom: 1px solid rgba(255, 255, 255, .06);
        }
        .meta li:last-child { border-bottom: 0; }
        .meta b {
            font-family: var(--mono);
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: .02em;
            color: #DDF7E7;
            text-align: right;
        }

        .context-foot {
            display: flex; align-items: center; justify-content: space-between;
            gap: 12px;
            font-size: 12px;
            color: rgba(200, 243, 218, .66);
        }
        .context-foot .account {
            font-family: var(--mono);
            font-size: 11.5px;
            color: #D8F6E4;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            max-width: 62%;
        }
        .context-foot .clock { font-family: var(--mono); font-size: 11.5px; }

        /* ── Panel kanan: formulir ──────────────────────────────────── */
        .gate { padding: 40px 38px; display: flex; flex-direction: column; }

        .gate-head { display: flex; gap: 14px; align-items: flex-start; }
        .gate-icon {
            width: 44px; height: 44px; flex-shrink: 0;
            border-radius: 14px;
            display: grid; place-items: center;
            background: var(--green-wash);
            border: 1px solid #D5EEDF;
        }
        .gate-icon svg { width: 21px; height: 21px; stroke: var(--green-deep); }
        .gate-head h2 { font-size: 21px; letter-spacing: -.02em; font-weight: 700; }
        .gate-head p { margin-top: 5px; font-size: 13.5px; line-height: 1.6; color: var(--muted); }
        .gate-head p strong { color: var(--ink); font-weight: 600; }

        .alert {
            margin-top: 20px;
            display: flex; gap: 10px; align-items: flex-start;
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--danger-wash);
            border: 1px solid #FBD5CF;
            color: var(--danger);
            font-size: 13px;
            line-height: 1.55;
        }
        .alert svg { width: 16px; height: 16px; flex-shrink: 0; margin-top: 2px; stroke: currentColor; }

        form { margin-top: 22px; }
        .field + .field { margin-top: 18px; }
        .field-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; margin-bottom: 8px; }
        label, .code-label { font-size: 13px; font-weight: 600; color: var(--ink); }
        .step-tag {
            font-size: 10px; font-weight: 700; letter-spacing: .10em; text-transform: uppercase;
            color: var(--green-deep);
            background: var(--green-wash);
            border: 1px solid #D9F0E3;
            padding: 2px 7px; border-radius: 6px;
        }

        .input-wrap { position: relative; display: flex; align-items: center; }
        input[type="password"], input[type="text"], .otp-single {
            width: 100%;
            padding: 13px 15px;
            font: inherit;
            font-size: 15px;
            color: var(--ink);
            background: #FBFCFB;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        }
        input::placeholder { color: #9AA8A0; }
        input:focus {
            border-color: var(--green);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(22, 163, 74, .12);
        }
        input[aria-invalid="true"] { border-color: #E9A19A; background: #FFFBFA; }
        input[aria-invalid="true"]:focus { box-shadow: 0 0 0 4px rgba(180, 35, 24, .10); border-color: var(--danger); }

        #password { padding-right: 92px; }

        .reveal {
            position: absolute; right: 8px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--green-deep);
            font: inherit; font-size: 11.5px; font-weight: 600;
            padding: 6px 10px;
            border-radius: 8px;
            cursor: pointer;
            transition: background .15s ease, border-color .15s ease;
        }
        .reveal:hover { background: var(--green-wash); border-color: #CDE6D8; }
        .reveal:focus-visible { outline: 2px solid var(--green); outline-offset: 2px; }

        /* Kode 2FA: enam kotak terpisah (pola yang dikenal pengguna aplikasi
           authenticator) — satu input per digit, gabungan dikirim sebagai
           satu nilai lewat input tersembunyi yang dibuat JavaScript. */
        .otp {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 8px;
        }
        .otp input {
            width: 100%;
            height: 56px;
            padding: 0;
            text-align: center;
            font-family: var(--mono);
            font-size: 22px;
            font-weight: 600;
            line-height: 56px;
            color: var(--ink);
            background: #FBFCFB;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease, transform .12s ease;
        }
        .otp input::placeholder { color: #C3CEC7; }
        .otp input:focus {
            border-color: var(--green);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(22, 163, 74, .12);
            transform: translateY(-1px);
        }
        .otp input.filled {
            border-color: #BFDCCB;
            background: #F4FBF7;
            color: var(--green-ink);
        }
        .otp input[aria-invalid="true"] { border-color: #E9A19A; background: #FFFBFA; }
        .otp-single { display: none; font-family: var(--mono); text-align: center; letter-spacing: .4em; font-size: 20px; }
        .otp-noscript { display: none; }
        @media (max-width: 420px) {
            .otp { gap: 6px; }
            .otp input { height: 50px; font-size: 19px; line-height: 50px; border-radius: 10px; }
        }

        .hint { margin-top: 8px; font-size: 12px; line-height: 1.55; color: var(--muted); }
        .hint code {
            font-family: var(--mono); font-size: 11.5px;
            background: #F1F5F2; border: 1px solid var(--line);
            padding: 1px 5px; border-radius: 5px;
        }

        .attempts {
            margin-top: 18px;
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding: 10px 12px;
            border-radius: 11px;
            background: #FAFBFA;
            border: 1px solid var(--line);
        }
        .attempts-label { font-size: 11.5px; font-weight: 600; color: var(--muted); }
        .attempts-right { display: flex; align-items: center; gap: 9px; }
        .meters { display: flex; gap: 5px; }
        .meters span {
            width: 16px; height: 5px; border-radius: 3px;
            background: #DCE5DF;
        }
        .meters span.on { background: var(--green); }
        .meters span.warn { background: #F59E0B; }
        .meters span.gone { background: #E6B0AA; }
        .attempts-value { font-family: var(--mono); font-size: 11.5px; font-weight: 600; color: var(--ink); }

        button.submit {
            width: 100%;
            margin-top: 22px;
            padding: 14px 16px;
            border: 0;
            border-radius: 12px;
            background: linear-gradient(180deg, #17A94E 0%, #128C40 100%);
            color: #fff;
            font: inherit; font-size: 15px; font-weight: 700;
            letter-spacing: .01em;
            cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center; gap: 9px;
            box-shadow: 0 10px 22px -12px rgba(11, 95, 46, .85), inset 0 1px 0 rgba(255, 255, 255, .18);
            transition: transform .12s ease, box-shadow .15s ease, filter .15s ease;
        }
        button.submit:hover { filter: brightness(1.03); box-shadow: 0 14px 26px -12px rgba(11, 95, 46, .9), inset 0 1px 0 rgba(255, 255, 255, .18); }
        button.submit:active { transform: scale(.995); }
        button.submit svg { width: 17px; height: 17px; stroke: currentColor; }
        button.submit:focus-visible { outline: 2px solid var(--green-deep); outline-offset: 2px; }

        .gate-foot {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid var(--line);
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            font-size: 12.5px;
        }
        .gate-foot form { display: flex; margin: 0; }
        .gate-foot a, .gate-foot button {
            display: inline-flex; align-items: center;
            color: var(--green-deep);
            font: inherit; font-size: 12.5px; font-weight: 600; line-height: 1.3;
            background: none; border: 0; padding: 0; cursor: pointer;
            text-decoration: none;
        }
        .gate-foot a:hover, .gate-foot button:hover { text-decoration: underline; }
        .gate-foot .back::before {
            content: "←";
            display: inline-block;
            margin-right: 5px;
            color: var(--green);
        }

        .note {
            margin-top: 14px;
            display: flex; gap: 8px; align-items: flex-start;
            font-size: 11.5px; line-height: 1.6; color: var(--muted);
        }
        .note svg { width: 14px; height: 14px; flex-shrink: 0; margin-top: 1px; stroke: #8A9A91; }

        @media (max-width: 880px) {
            .shell { grid-template-columns: 1fr; max-width: 470px; border-radius: 22px; }
            .context { padding: 28px 26px; gap: 18px; }
            .context h1 { font-size: 22px; }
            .reasons { display: none; }
            .context-foot { margin-top: 4px; padding-top: 14px; }
            .gate { padding: 26px; }
            .gate-head h2 { font-size: 19px; }
        }
        @media (max-width: 420px) {
            body { padding: 14px; }
            .context { padding: 22px; }
            .gate { padding: 22px; }
            #code { font-size: 21px; letter-spacing: .34em; }
            .context-foot .account { max-width: 54%; }
        }
        @media (prefers-reduced-motion: reduce) {
            .shell { animation: none; }
            * { transition: none !important; }
        }
    </style>
</head>
<body>
    <div class="shell">
        {{-- Panel kiri: menjelaskan MENGAPA halaman ini terkunci, supaya
             admin tidak mengira ini halaman error atau login ulang biasa. --}}
        <aside class="context">
            <div class="brand">
                <div class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3 5 6v6c0 4.2 2.9 7.8 7 9 4.1-1.2 7-4.8 7-9V6l-7-3Z"></path>
                        <path d="M9.5 12.2l1.8 1.8 3.4-3.6"></path>
                    </svg>
                </div>
                <div>
                    <p class="brand-name">PetHeal</p>
                    <p class="brand-sub">{{ __('admin.super_admins.eyebrow') }}</p>
                </div>
            </div>

            <span class="pill"><span class="dot" aria-hidden="true"></span>{{ __('admin.super_admins.unlock.badge') }}</span>

            <div>
                <h1>{{ __('admin.super_admins.unlock.brand_title') }}</h1>
                <p class="lede">{{ __('admin.super_admins.unlock.brand_lede') }}</p>
            </div>

            <ul class="reasons">
                <li>
                    <span class="icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3 5 6v6c0 4.2 2.9 7.8 7 9 4.1-1.2 7-4.8 7-9V6l-7-3Z"></path>
                        </svg>
                    </span>
                    <p>{!! __('admin.super_admins.unlock.why_1') !!}</p>
                </li>
                <li>
                    <span class="icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="4" y="10" width="16" height="10" rx="2.5"></rect>
                            <path d="M8 10V7.5a4 4 0 0 1 8 0V10"></path>
                        </svg>
                    </span>
                    <p>{!! __('admin.super_admins.unlock.why_2') !!}</p>
                </li>
                <li>
                    <span class="icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="8.5"></circle>
                            <path d="M12 7.5V12l3 1.8"></path>
                        </svg>
                    </span>
                    <p>{!! __('admin.super_admins.unlock.why_3', ['minutes' => $ttlMinutes]) !!}</p>
                </li>
            </ul>

            <div class="context-bottom">
                <ul class="meta">
                    <li>
                        <span>{{ __('admin.super_admins.unlock.meta_method') }}</span>
                        <b>{{ __('admin.super_admins.unlock.meta_method_value') }}</b>
                    </li>
                    <li>
                        <span>{{ __('admin.super_admins.unlock.meta_window') }}</span>
                        <b>{{ __('admin.super_admins.unlock.meta_window_value', ['minutes' => $ttlMinutes]) }}</b>
                    </li>
                    <li>
                        <span>{{ __('admin.super_admins.unlock.meta_audit') }}</span>
                        <b>{{ __('admin.super_admins.unlock.meta_audit_value') }}</b>
                    </li>
                </ul>

                <div class="context-foot">
                    <span class="account" title="{{ $email }}">{{ $email }}</span>
                    <span class="clock" id="clock">{{ now()->format('H:i') }}</span>
                </div>
            </div>
        </aside>

        <main class="gate">
            <div class="gate-head">
                <div class="gate-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="10" width="16" height="10" rx="2.5"></rect>
                        <path d="M8 10V7.5a4 4 0 0 1 8 0V10"></path>
                        <circle cx="12" cy="15" r="1.3" fill="currentColor" stroke="none"></circle>
                    </svg>
                </div>
                <div>
                    <h2>{{ __('admin.super_admins.unlock.form_title') }}</h2>
                    <p>{!! __('admin.super_admins.unlock.description') !!}</p>
                </div>
            </div>

            @if ($errors->any())
                <div class="alert" role="alert">
                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"></circle>
                        <path d="M12 8v4.5M12 16h.01"></path>
                    </svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.super-admins.unlock.post') }}" autocomplete="off" novalidate>
                @csrf

                <div class="field">
                    <div class="field-head">
                        <label for="password">{{ __('admin.super_admins.unlock.password') }}</label>
                        <span class="step-tag">{{ __('admin.super_admins.unlock.step_1') }}</span>
                    </div>
                    <div class="input-wrap">
                        <input id="password" name="password" type="password" required
                               autocomplete="current-password" autofocus
                               placeholder="••••••••••••"
                               aria-describedby="password-hint"
                               aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}">
                        <button type="button" class="reveal" id="reveal-password"
                                aria-controls="password" aria-pressed="false">{{ __('admin.super_admins.unlock.show') }}</button>
                    </div>
                    <p class="hint" id="password-hint">{{ __('admin.super_admins.unlock.password_hint') }}</p>
                </div>

                <div class="field">
                    <div class="field-head">
                        <span id="code-label" class="code-label">{{ __('admin.super_admins.unlock.code') }}</span>
                        <span class="step-tag">{{ __('admin.super_admins.unlock.step_2') }}</span>
                    </div>

                    {{-- Enam kotak digit: pola yang sudah dikenal dari aplikasi
                         authenticator. Nilai gabungan dikirim sebagai `code`
                         lewat input tersembunyi yang dibuat JavaScript. --}}
                    <div class="otp" id="otp" role="group" aria-labelledby="code-label"
                         aria-describedby="code-hint"
                         aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}">
                        @for ($digit = 0; $digit < 6; $digit++)
                            <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1"
                                   autocomplete="{{ $digit === 0 ? 'one-time-code' : 'off' }}"
                                   aria-label="{{ __('admin.super_admins.unlock.digit', ['number' => $digit + 1]) }}"
                                   data-otp-digit="{{ $digit }}">
                        @endfor
                    </div>

                    {{-- Tanpa JavaScript: satu kolom kode biasa, tetap bisa masuk. --}}
                    <noscript>
                        <input id="code" name="code" class="otp-single" required inputmode="numeric"
                               pattern="[0-9]{6}" maxlength="6" minlength="6" autocomplete="one-time-code"
                               aria-label="{{ __('admin.super_admins.unlock.code') }}">
                        <style>.otp { display: none; } .otp-single { display: block; }</style>
                    </noscript>

                    <p class="hint" id="code-hint">{{ __('admin.super_admins.unlock.code_hint') }}</p>
                </div>

                <div class="attempts" role="status">
                    <span class="attempts-label">{{ __('admin.super_admins.unlock.attempts') }}</span>
                    <span class="attempts-right">
                        <span class="meters" aria-hidden="true">
                            @for ($i = 0; $i < $maxAttempts; $i++)
                                <span class="{{ $i < $used ? ($left === 0 ? 'gone' : 'warn') : 'on' }}"></span>
                            @endfor
                        </span>
                        <span class="attempts-value">{{ __('admin.super_admins.unlock.attempts_value', ['left' => $left, 'max' => $maxAttempts]) }}</span>
                    </span>
                </div>

                <button type="submit" class="submit">
                    <svg viewBox="0 0 24 24" fill="none" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="4" y="10" width="16" height="10" rx="2.5"></rect>
                        <path d="M8 10V7.5a4 4 0 0 1 8 0V10"></path>
                    </svg>
                    {{ __('admin.super_admins.unlock.submit') }}
                </button>
            </form>

            <div class="gate-foot">
                <a class="back" href="{{ route('admin.dashboard') }}">{{ __('admin.super_admins.unlock.back') }}</a>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit">{{ __('admin.super_admins.unlock.sign_out') }}</button>
                </form>
            </div>

            <p class="note">
                <svg viewBox="0 0 24 24" fill="none" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"></circle>
                    <path d="M12 11v5M12 8h.01"></path>
                </svg>
                <span>{{ __('admin.super_admins.unlock.audit_note') }}</span>
            </p>
        </main>
    </div>

    <script>
        (function () {
            // Tombol tampil/sembunyi sandi: mengurangi salah ketik tanpa
            // mengubah nilai yang dikirim ke server.
            var password = document.getElementById('password');
            var reveal = document.getElementById('reveal-password');
            if (password && reveal) {
                reveal.addEventListener('click', function () {
                    var shown = password.type === 'text';
                    password.type = shown ? 'password' : 'text';
                    reveal.textContent = shown ? @json(__('admin.super_admins.unlock.show')) : @json(__('admin.super_admins.unlock.hide'));
                    reveal.setAttribute('aria-pressed', shown ? 'false' : 'true');
                    password.focus();
                });
            }

            // Kode 6 digit: enam kotak, satu nilai tersembunyi.
            var group = document.getElementById('otp');
            var form = document.querySelector('form[action$="/unlock"]');

            if (group && form) {
                var boxes = Array.prototype.slice.call(group.querySelectorAll('[data-otp-digit]'));
                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'code';
                form.appendChild(hidden);

                var value = function () {
                    return boxes.map(function (box) { return box.value.replace(/\D/g, ''); }).join('');
                };

                var sync = function () {
                    hidden.value = value();
                    boxes.forEach(function (box) {
                        box.classList.toggle('filled', box.value !== '');
                    });
                };

                var focusAt = function (index) {
                    var box = boxes[Math.max(0, Math.min(boxes.length - 1, index))];
                    if (box) { box.focus(); box.select(); }
                };

                boxes.forEach(function (box, index) {
                    box.addEventListener('input', function () {
                        // Tempel 6 digit ke kotak mana pun.
                        var digits = box.value.replace(/\D/g, '');
                        if (digits.length > 1) {
                            digits.split('').forEach(function (digit, offset) {
                                if (boxes[index + offset]) { boxes[index + offset].value = digit; }
                            });
                            focusAt(index + digits.length);
                        } else {
                            box.value = digits;
                            if (digits) { focusAt(index + 1); }
                        }
                        sync();
                        if (value().length === 6) { form.requestSubmit(); }
                    });

                    box.addEventListener('keydown', function (event) {
                        if (event.key === 'Backspace' && box.value === '') {
                            event.preventDefault();
                            focusAt(index - 1);
                            if (boxes[index - 1]) {
                                boxes[index - 1].value = '';
                                sync();
                            }
                        }
                        if (event.key === 'ArrowLeft') { event.preventDefault(); focusAt(index - 1); }
                        if (event.key === 'ArrowRight') { event.preventDefault(); focusAt(index + 1); }
                    });

                    box.addEventListener('focus', function () { box.select(); });
                });

                boxes[0].focus();
            }

            // Jam kecil di panel kiri: memberi konfirmasi bahwa kode TOTP
            // dihitung dari waktu perangkat yang sama.
            var clock = document.getElementById('clock');
            if (clock) {
                setInterval(function () {
                    var now = new Date();
                    clock.textContent = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
                }, 15000);
            }
        })();
    </script>
</body>
</html>
