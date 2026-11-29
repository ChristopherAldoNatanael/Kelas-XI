<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'PetHeal') · PetHeal</title>
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #16201A;
            --muted: #5B665F;
            --line: #E3DCCD;
            --paper: #F6F2E9;
            --forest: #123524;
            --forest-2: #0C2418;
            --accent: #1E6B45;
            --danger: #B42318;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { min-height: 100%; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--paper);
            color: var(--ink);
            -webkit-font-smoothing: antialiased;
            display: flex;
            min-height: 100vh;
        }
        .side {
            width: 42%;
            max-width: 520px;
            background: var(--forest);
            color: #E9F2EC;
            padding: 2.75rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            overflow: hidden;
        }
        .side::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(255,255,255,.07) 1px, transparent 1px);
            background-size: 24px 24px;
            opacity: .55;
            pointer-events: none;
        }
        .side > * { position: relative; z-index: 1; }
        .brand { display: flex; align-items: center; gap: .75rem; }
        .brand img { height: 34px; width: auto; background: #fff; border-radius: 10px; padding: 4px 8px; }
        .brand small { display: block; font-size: .62rem; letter-spacing: .16em; text-transform: uppercase; color: #9CC9AE; font-weight: 600; }
        .brand strong { font-size: 1rem; letter-spacing: -.01em; }
        .aside-copy h2 { font-size: 2rem; line-height: 1.15; letter-spacing: -.03em; margin-bottom: .9rem; font-weight: 700; }
        .aside-copy p { color: #B9CFC1; font-size: .9rem; line-height: 1.65; max-width: 34ch; }
        .steps { list-style: none; margin-top: 1.6rem; display: grid; gap: .65rem; }
        .steps li { display: flex; gap: .7rem; font-size: .82rem; color: #CFE1D6; line-height: 1.5; }
        .steps span {
            flex-shrink: 0; width: 22px; height: 22px; border-radius: 7px;
            background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.14);
            display: grid; place-items: center; font-size: .68rem; font-weight: 700; color: #BFE3CD;
        }
        .foot { font-size: .72rem; color: #8FB3A0; }

        .main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 2.25rem 1.25rem; }
        .card {
            width: 100%; max-width: 430px; background: #fff; border: 1px solid var(--line);
            border-radius: 18px; padding: 2rem; box-shadow: 0 24px 50px -34px rgba(22,32,26,.45);
        }
        .eyebrow {
            display: inline-flex; align-items: center; gap: .4rem;
            font-size: .64rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase;
            color: var(--accent); background: #EEF6F1; border: 1px solid #D5E8DC;
            border-radius: 999px; padding: .3rem .6rem;
        }
        h1 { font-size: 1.45rem; letter-spacing: -.02em; margin: 1rem 0 .45rem; font-weight: 700; }
        .lead { color: var(--muted); font-size: .86rem; line-height: 1.6; margin-bottom: 1.5rem; }
        .mobile-brand { display: none; margin-bottom: 1.2rem; }
        .mobile-brand img { height: 32px; width: auto; }

        label { display: block; font-size: .76rem; font-weight: 600; margin-bottom: .4rem; color: #35443B; }
        .field { margin-bottom: 1rem; }
        input[type=email], input[type=password], input[type=text] {
            width: 100%; border: 1px solid #D8D2C4; background: #FCFBF7; border-radius: 10px;
            padding: .72rem .8rem; font-size: .88rem; color: var(--ink); outline: none;
            transition: border-color .15s, box-shadow .15s;
        }
        input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(30,107,69,.14); background: #fff; }
        input[readonly] { background: #F1EEE6; color: #6B756E; }
        .hint { font-size: .72rem; color: var(--muted); margin-top: .35rem; line-height: 1.5; }

        .btn {
            width: 100%; border: 0; border-radius: 10px; padding: .78rem 1rem;
            background: var(--forest); color: #fff; font-size: .88rem; font-weight: 600;
            cursor: pointer; transition: background .15s, transform .1s;
        }
        .btn:hover { background: var(--accent); }
        .btn:active { transform: translateY(1px); }
        .btn[disabled] { opacity: .6; cursor: wait; }
        .btn-link { display: inline-flex; color: var(--accent); font-weight: 600; text-decoration: none; font-size: .8rem; }
        .btn-link:hover { text-decoration: underline; }

        .code-grid { display: grid; grid-template-columns: repeat(6, 1fr); gap: .45rem; }
        .code-grid input {
            text-align: center; font-size: 1.1rem; font-weight: 700; padding: .6rem 0;
            font-variant-numeric: tabular-nums; letter-spacing: .02em;
        }

        .note { border-radius: 10px; padding: .75rem .85rem; font-size: .78rem; line-height: 1.55; margin-bottom: 1rem; }
        .note.success { background: #EEF8F1; border: 1px solid #CBE7D6; color: #1B5B3A; }
        .note.warning { background: #FEF7E7; border: 1px solid #F2DCA6; color: #7A5410; }
        .note.error { background: #FDF0EF; border: 1px solid #F3C9C4; color: var(--danger); }
        .note ul { margin: .35rem 0 0 1.1rem; }
        .note code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .78rem; }

        .meta-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-top: 1.15rem; font-size: .78rem; color: var(--muted); }
        .resend { background: none; border: 0; color: var(--accent); font-weight: 600; cursor: pointer; font-size: .78rem; padding: 0; }
        .resend[disabled] { color: #97A29B; cursor: default; }
        .foot-links { margin-top: 1.5rem; padding-top: 1.1rem; border-top: 1px solid #EFEBE1; display: flex; flex-wrap: wrap; gap: .9rem; justify-content: space-between; }

        @media (max-width: 860px) {
            body { display: block; }
            .side { display: none; }
            .main { min-height: 100vh; padding: 1.5rem 1rem; align-items: flex-start; }
            .card { margin: 1.5rem auto; padding: 1.5rem; border-radius: 16px; }
            .mobile-brand { display: block; }
        }
    </style>
</head>
<body>
    <aside class="side">
        <div class="brand">
            <img src="/logo-320.png" alt="PetHeal">
            <div>
                <strong>PetHeal</strong>
                <small>Veterinary Clinic System</small>
            </div>
        </div>

        <div class="aside-copy">
            <h2>@yield('aside_title', 'Akses panel klinik, tanpa jalan buntu.')</h2>
            <p>@yield('aside_desc', 'Pemulihan akun staf memakai kode yang dikirim ke email terdaftar. Tidak ada kata sandi sementara yang dikirim lewat chat.')</p>
            @hasSection('aside_steps')
                <ul class="steps">@yield('aside_steps')</ul>
            @else
                <ul class="steps">
                    <li><span>1</span>Masukkan email akun staf klinik Anda.</li>
                    <li><span>2</span>Buka email dan salin kode 6 digit.</li>
                    <li><span>3</span>Buat kata sandi baru, lalu masuk seperti biasa.</li>
                </ul>
            @endif
        </div>

        <p class="foot">Data terisolasi per klinik · Koneksi terenkripsi</p>
    </aside>

    <main class="main">
        <div class="card">
            <div class="mobile-brand">
                <img src="/logo-320.png" alt="PetHeal">
            </div>

            @yield('auth_content')
        </div>
    </main>
</body>
</html>
