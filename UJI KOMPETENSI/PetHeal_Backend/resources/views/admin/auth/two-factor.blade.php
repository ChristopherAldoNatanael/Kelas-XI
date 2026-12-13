@php
    $isSetup = ($mode ?? 'challenge') === 'setup';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $isSetup ? 'Aktifkan Dua Faktor' : 'Verifikasi Dua Langkah' }} · PetHeal</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #14201A;
            --muted: #5C6B62;
            --line: #E1E7E3;
            --green: #16A34A;
            --green-deep: #0B5F2E;
            --green-wash: #F1FAF4;
            --paper: #F4F1ED;
            --danger: #B42318;
            --danger-wash: #FEF3F2;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--paper);
            color: var(--ink);
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            -webkit-font-smoothing: antialiased;
        }
        .card {
            width: 100%;
            max-width: 452px;
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 20px;
            padding: 32px;
            box-shadow: 0 24px 60px -32px rgba(15, 40, 26, .35);
            animation: rise .45s cubic-bezier(.22, 1, .36, 1) both;
        }
        @keyframes rise {
            from { opacity: 0; transform: translateY(14px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .badge {
            width: 46px; height: 46px; border-radius: 14px;
            background: var(--green-wash);
            border: 1px solid #D6EEDF;
            display: grid; place-items: center;
            margin-bottom: 20px;
        }
        .badge svg { width: 22px; height: 22px; stroke: var(--green-deep); }
        h1 {
            font-size: 22px;
            line-height: 1.28;
            letter-spacing: -.02em;
            font-weight: 700;
        }
        .lede {
            margin-top: 8px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.6;
        }
        .lede strong { color: var(--ink); font-weight: 600; }
        .step-label {
            margin: 22px 0 10px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: var(--green-deep);
        }
        .qr {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 14px;
            border: 1px solid #D6EEDF;
            border-radius: 14px;
            background: #fff;
        }
        .qr img {
            width: 132px;
            height: 132px;
            flex-shrink: 0;
            border-radius: 8px;
            background: #fff;
        }
        .qr-title { font-size: 14px; font-weight: 700; color: var(--ink); }
        .qr-account {
            margin-top: 2px;
            font-size: 12.5px;
            color: var(--muted);
            word-break: break-all;
        }
        .qr-hint { margin-top: 8px; font-size: 11.5px; line-height: 1.5; color: var(--muted); }
        .inline-link { color: var(--green-deep); font-weight: 600; text-decoration: none; }
        .inline-link:hover { text-decoration: underline; }
        .steps {
            margin: 20px 0 4px;
            padding-left: 18px;
            color: var(--muted);
            font-size: 13.5px;
            line-height: 1.75;
        }
        .steps li::marker { color: var(--green); font-weight: 700; }
        .secret {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 14px;
            padding: 12px 14px;
            border: 1px dashed #BFDCCB;
            border-radius: 12px;
            background: var(--green-wash);
        }
        .secret code {
            font-family: 'JetBrains Mono', ui-monospace, monospace;
            font-size: 13px;
            letter-spacing: .08em;
            color: var(--green-deep);
            word-break: break-all;
            flex: 1;
        }
        .copy {
            border: 1px solid #CDE6D8;
            background: #fff;
            color: var(--green-deep);
            font: inherit;
            font-size: 12px;
            font-weight: 600;
            padding: 6px 10px;
            border-radius: 8px;
            cursor: pointer;
            transition: background .15s ease;
        }
        .copy:hover { background: #EFFAF3; }
        .field { margin-top: 24px; }
        label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        input[type="text"] {
            width: 100%;
            padding: 14px 16px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 22px;
            font-weight: 500;
            letter-spacing: .42em;
            text-align: center;
            color: var(--ink);
            background: #FBFCFB;
            border: 1.5px solid var(--line);
            border-radius: 12px;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        input[type="text"]:focus {
            border-color: var(--green);
            box-shadow: 0 0 0 4px rgba(22, 163, 74, .12);
            background: #fff;
        }
        .hint { margin-top: 8px; font-size: 12px; color: var(--muted); }
        .error {
            margin-top: 14px;
            padding: 10px 12px;
            border-radius: 10px;
            background: var(--danger-wash);
            border: 1px solid #FCD9D4;
            color: var(--danger);
            font-size: 13px;
            line-height: 1.5;
        }
        button.submit {
            width: 100%;
            margin-top: 22px;
            padding: 14px;
            border: 0;
            border-radius: 12px;
            background: var(--green);
            color: #fff;
            font: inherit;
            font-size: 15px;
            font-weight: 700;
            letter-spacing: .01em;
            cursor: pointer;
            transition: background .15s ease, transform .12s ease;
        }
        button.submit:hover { background: #128C40; }
        button.submit:active { transform: scale(.99); }
        .foot {
            margin-top: 18px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
            font-size: 12.5px;
            color: var(--muted);
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }
        .foot a { color: var(--green-deep); font-weight: 600; text-decoration: none; }
        .foot a:hover { text-decoration: underline; }
        .mono { font-family: 'JetBrains Mono', monospace; font-size: 12px; }
        @media (max-width: 420px) {
            .card { padding: 24px; border-radius: 16px; }
            input[type="text"] { font-size: 19px; letter-spacing: .3em; }
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="badge" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="4" y="10" width="16" height="10" rx="2.5"></rect>
                <path d="M8 10V7.5a4 4 0 0 1 8 0V10"></path>
                <circle cx="12" cy="15" r="1.4" fill="currentColor" stroke="none"></circle>
            </svg>
        </div>

        @if ($isSetup)
            <h1>Aktifkan verifikasi dua langkah</h1>
            <p class="lede">
                Akun <strong>{{ $account }}</strong> mengelola data klinik. Mulai sekarang,
                masuk ke panel memerlukan kode dari aplikasi authenticator.
            </p>
            <p class="step-label">1 · Pindai QR (paling mudah)</p>
            @if (! empty($qr))
                <div class="qr">
                    <img src="{{ $qr }}" width="132" height="132"
                         alt="Kode QR untuk didaftarkan di aplikasi authenticator">
                    <div>
                        <p class="qr-title">{{ $issuer }}</p>
                        <p class="qr-account">{{ $account }}</p>
                        <p class="qr-hint">Saat dipindai, nama di atas terisi otomatis — tidak perlu diketik.</p>
                    </div>
                </div>
            @else
                <p class="hint">QR tidak tersedia di server ini. Gunakan kunci manual di bawah.</p>
            @endif

            <p class="step-label">2 · Atau daftarkan manual</p>
            <ol class="steps">
                <li>Buka Google Authenticator, Microsoft Authenticator, atau 1Password.</li>
                <li>Pilih <strong>Enter a setup key</strong> (di aplikasi berbahasa Indonesia: <em>Masukkan kunci penyiapan</em>).</li>
                <li>Nama akun: ketik <strong>{{ $issuer }} ({{ $account }})</strong>.</li>
                <li>Kunci: tempel di bawah, <strong>tanpa spasi</strong>.</li>
            </ol>
            <div class="secret">
                <code id="secret">{{ $secret }}</code>
                <button type="button" class="copy" data-copy-value="{{ $secretRaw ?? '' }}">Salin kunci</button>
            </div>
            <p class="hint">
                Tipe: berbasis waktu (TOTP) · 6 digit · periode 30 detik.
                @if (! empty($otpauth))
                    · <a class="inline-link" href="{{ $otpauth }}">Buka langsung di authenticator (ponsel)</a>
                @endif
            </p>

            <p class="step-label">3 · Masukkan kode 6 digit</p>
        @else
            <h1>Verifikasi dua langkah</h1>
            <p class="lede">
                Masukkan kode 6 digit dari aplikasi authenticator untuk
                <strong>{{ $account }}</strong>.
            </p>
        @endif

        @if ($errors->any())
            <div class="error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ $isSetup ? route('admin.2fa.setup.confirm') : route('admin.2fa.challenge.confirm') }}">
            @csrf
            <div class="field">
                <label for="code">Kode verifikasi</label>
                <input
                    id="code"
                    name="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    pattern="[0-9]*"
                    maxlength="6"
                    placeholder="••••••"
                    value="{{ old('code') }}"
                    required
                    autofocus>
                <p class="hint">Kode berganti setiap 30 detik. Jangan bagikan kode ini ke siapa pun.</p>
            </div>
            <button type="submit" class="submit">{{ $isSetup ? 'Aktifkan & masuk' : 'Verifikasi & masuk' }}</button>
        </form>

        <div class="foot">
            <span>Bukan Anda? <a href="{{ route('admin.login') }}">Kembali ke login</a></span>
            <span class="mono">{{ now()->format('H:i') }}</span>
        </div>
    </main>

    <script>
        document.querySelectorAll('[data-copy], [data-copy-value]').forEach(function (button) {
            button.addEventListener('click', function () {
                // `data-copy-value` dipakai untuk kunci TOTP: yang disalin adalah
                // kunci tanpa spasi, bukan teks yang tampil (dikelompokkan 4 huruf).
                var literal = button.getAttribute('data-copy-value');
                var target = button.getAttribute('data-copy')
                    ? document.querySelector(button.getAttribute('data-copy'))
                    : null;
                var text = literal !== null ? literal.trim() : (target ? target.textContent.trim() : '');
                if (!text) return;
                var done = function () {
                    var label = button.textContent;
                    button.textContent = 'Tersalin';
                    setTimeout(function () { button.textContent = label; }, 1600);
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done).catch(fallback);
                } else {
                    fallback();
                }

                // Cadangan untuk peramban tanpa Clipboard API (mis. panel dibuka
                // lewat http di alamat IP LAN): salin lewat textarea sementara.
                function fallback() {
                    var area = document.createElement('textarea');
                    area.value = text;
                    area.setAttribute('readonly', '');
                    area.style.position = 'fixed';
                    area.style.top = '-1000px';
                    area.style.opacity = '0';
                    document.body.appendChild(area);
                    area.select();
                    try { document.execCommand('copy'); } catch (error) {}
                    document.body.removeChild(area);
                    done();
                }
            });
        });
    </script>
</body>
</html>
