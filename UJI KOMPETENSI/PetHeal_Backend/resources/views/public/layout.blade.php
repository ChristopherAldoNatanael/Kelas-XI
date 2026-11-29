<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Klinik mitra PetHeal')</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
    @endif
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @stack('head')
    <style>
        :root { --paper:#FAF6EF; --ink:#1C1917; --line:#E7DFCF; --pine:#14532D; --muted:#57534E; --accent:#15803D; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--paper); color:var(--ink); font-family:'Inter',system-ui,sans-serif; line-height:1.6; }
        a { color:inherit; }
        .wrap { max-width:960px; margin:0 auto; padding:1.75rem 1.25rem 4rem; }
        .top { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding-bottom:1rem; border-bottom:1px solid var(--line); }
        .top img { height:36px; width:auto; background:#fff; border:1px solid var(--line); border-radius:10px; padding:4px 8px; }
        .top nav { display:flex; gap:1rem; font-size:.82rem; font-weight:600; color:var(--pine); }
        .top nav a { text-decoration:none; }
        .top nav a:hover { text-decoration:underline; }
        h1 { font-family:'Fraunces',Georgia,serif; font-size:clamp(1.7rem,4vw,2.4rem); line-height:1.15; letter-spacing:-.02em; margin:1.75rem 0 .5rem; }
        h2 { font-size:1.02rem; margin:0 0 .35rem; }
        p { color:#292524; }
        .lead { color:var(--muted); max-width:65ch; }
        .muted { color:var(--muted); font-size:.85rem; }
        .card { background:#fff; border:1px solid var(--line); border-radius:16px; padding:1.1rem 1.2rem; }
        .grid { display:grid; gap:.9rem; }
        .grid-3 { grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); }
        .grid-2 { grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); }
        .badge { display:inline-flex; align-items:center; gap:.35rem; border:1px solid var(--line); background:#fff; border-radius:999px; padding:.2rem .6rem; font-size:.72rem; font-weight:600; color:#44403C; }
        .badge-ok { border-color:#BBF7D0; background:#F0FDF4; color:#166534; }
        .btn { display:inline-flex; align-items:center; gap:.4rem; background:var(--pine); color:#fff; text-decoration:none; border-radius:12px; padding:.65rem 1rem; font-size:.86rem; font-weight:600; }
        .btn:hover { background:#0f3d22; }
        .btn-ghost { background:#fff; color:var(--ink); border:1px solid var(--line); }
        .btn-ghost:hover { background:#F5F5F4; }
        .list { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; }
        .search { display:flex; gap:.5rem; flex-wrap:wrap; margin:1.25rem 0; }
        .search input, .search select { border:1px solid var(--line); background:#fff; border-radius:12px; padding:.6rem .8rem; font-size:.86rem; font-family:inherit; }
        .stars { color:#B45309; font-weight:700; font-size:.82rem; letter-spacing:.05em; }
        table { width:100%; border-collapse:collapse; font-size:.86rem; }
        th, td { text-align:left; padding:.55rem .3rem; border-bottom:1px solid #F1EDE3; vertical-align:top; }
        th { font-size:.7rem; text-transform:uppercase; letter-spacing:.12em; color:var(--muted); }
        footer { margin-top:2.5rem; padding-top:1.25rem; border-top:1px solid var(--line); font-size:.8rem; color:#78716C; display:flex; flex-wrap:wrap; gap:.75rem 1.5rem; }
        footer a { color:var(--pine); text-decoration:none; font-weight:600; }
        footer a:hover { text-decoration:underline; }
        .empty { padding:2.5rem 1rem; text-align:center; color:var(--muted); }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="top">
            <a href="/"><img src="/logo-320.png" alt="PetHeal"></a>
            <nav>
                <a href="{{ route('public.clinics') }}">Direktori klinik</a>
                <a href="/admin/login">Masuk admin</a>
            </nav>
        </div>

        @yield('content')

        <footer>
            <span>&copy; {{ now()->year }} PetHeal</span>
            <a href="{{ route('privacy.public') }}">Kebijakan privasi</a>
            <a href="{{ route('public.clinics') }}">Direktori klinik</a>
            <a href="/">Beranda</a>
        </footer>
    </div>
</body>
</html>
