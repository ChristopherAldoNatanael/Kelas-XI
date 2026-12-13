@props([
    'for',
    'guard' => true,
])

@php
    // Satu sumber aturan: App\Rules\StrongPassword. Jangan menyalin daftar
    // syarat ke halaman lain.
    $passwordRules = \App\Rules\StrongPassword::uiRules();
    $commonPasswords = \App\Rules\StrongPassword::commonPasswords();
@endphp

{{--
    Indikator kekuatan kata sandi.

    Dipakai di semua formulir yang membuat/mengganti sandi (panel admin, portal
    dokter, aktivasi staf/pasien). Penilaian di peramban hanya umpan balik
    cepat; server tetap memakai App\Rules\StrongPassword sebagai penentu akhir.

    Gaya ditulis scoped (.pws-*) supaya tampil sama di halaman ber-Tailwind
    maupun halaman auth mandiri, tanpa bergantung pada build CSS.
--}}
<div class="pws" data-pws data-pws-for="{{ $for }}"
     data-pws-guard="{{ $guard ? '1' : '0' }}"
     data-pws-min="{{ \App\Rules\StrongPassword::MIN_LENGTH }}">
    <div class="pws-head">
        <div class="pws-bars" aria-hidden="true">
            <span data-pws-bar></span>
            <span data-pws-bar></span>
            <span data-pws-bar></span>
        </div>
        <span class="pws-status" id="pws-status-{{ $for }}" data-pws-status aria-live="polite">Belum diisi</span>
    </div>

    <ul class="pws-rules" id="pws-rules-{{ $for }}">
        @foreach ($passwordRules as $key => $label)
            <li data-pws-rule="{{ $key }}">
                <span class="pws-dot" aria-hidden="true"></span>
                <span>{{ $label }}</span>
            </li>
        @endforeach
    </ul>

    <script type="application/json" data-pws-common>{!! json_encode($commonPasswords, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
</div>

@once
    <style>
        .pws {
            --pws-track: #E2E8F0;
            --pws-muted: #94A3B8;
            --pws-faint: #CBD5E1;
            --pws-ok: #047857;
            --pws-ok-dot: #16A34A;
            --pws-weak: #B42318;
            --pws-mid: #B45309;
            margin-top: .65rem;
            font-size: .72rem;
            line-height: 1.35;
        }
        .pws-head { display: flex; align-items: center; gap: .6rem; }
        .pws-bars { display: flex; flex: 1 1 auto; gap: .28rem; }
        .pws-bars span {
            height: 6px;
            flex: 1 1 0;
            border-radius: 999px;
            background: var(--pws-track);
            transition: background-color .25s ease;
        }
        .pws-status {
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            font-size: .66rem;
            color: var(--pws-muted);
            white-space: nowrap;
        }
        .pws-rules {
            list-style: none;
            margin: .5rem 0 0;
            padding: 0;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(158px, 1fr));
            gap: .15rem .9rem;
            color: var(--pws-muted);
        }
        .pws-rules li { display: flex; align-items: center; gap: .35rem; }
        .pws-dot {
            width: .62rem;
            height: .62rem;
            flex: 0 0 auto;
            border-radius: 999px;
            border: 1.5px solid var(--pws-faint);
            transition: background-color .2s ease, border-color .2s ease;
        }
        .pws-rules li[data-ok="1"] { color: var(--pws-ok); }
        .pws-rules li[data-ok="1"] .pws-dot { background: var(--pws-ok-dot); border-color: var(--pws-ok-dot); }
        .pws-error { margin-top: .4rem; font-size: .74rem; color: var(--pws-weak); }

        /* Hanya ikut mode gelap panel admin (class `dark`), bukan preferensi OS:
           halaman auth mandiri memakai kartu putih dan tidak punya mode gelap. */
        .dark .pws { --pws-track: #334155; --pws-faint: #475569; --pws-ok: #6EE7B7; }
    </style>

    <script>
        /* Inisialisasi semua indikator kekuatan sandi di halaman ini. */
        (function () {
            if (window.__pethealPasswordStrength) return;
            window.__pethealPasswordStrength = true;

            var LEVELS = [
                { color: '', label: 'Belum diisi', text: '' },
                { color: '#DC2626', label: 'Lemah', text: '#B42318' },
                { color: '#D97706', label: 'Sedang', text: '#B45309' },
                { color: '#16A34A', label: 'Aman', text: '#047857' }
            ];

            function setup(meter) {
                var input = document.getElementById(meter.getAttribute('data-pws-for'));
                if (!input) return;

                var bars = meter.querySelectorAll('[data-pws-bar]');
                var status = meter.querySelector('[data-pws-status]');
                var items = meter.querySelectorAll('[data-pws-rule]');
                var commonNode = meter.querySelector('[data-pws-common]');
                var common = [];
                var minLength = parseInt(meter.getAttribute('data-pws-min'), 10) || 8;

                try { common = JSON.parse(commonNode ? commonNode.textContent : '[]'); } catch (error) { common = []; }

                var checks = {
                    length: function (value) { return value.length >= minLength; },
                    upper: function (value) { return /[A-Z]/.test(value); },
                    lower: function (value) { return /[a-z]/.test(value); },
                    digit: function (value) { return /[0-9]/.test(value); },
                    common: function (value) {
                        if (value.length === 0) return false;
                        var lower = value.toLowerCase();
                        return !common.some(function (word) { return lower.indexOf(word) !== -1; });
                    }
                };

                function evaluate(value) {
                    var state = {};
                    var passed = 0;

                    Object.keys(checks).forEach(function (key) {
                        state[key] = checks[key](value);
                        if (state[key]) passed += 1;
                    });

                    return {
                        state: state,
                        passed: passed,
                        valid: state.length && state.upper && state.lower && state.digit && state.common
                    };
                }

                function paint() {
                    var value = input.value;
                    var result = evaluate(value);

                    items.forEach(function (item) {
                        item.setAttribute('data-ok', result.state[item.getAttribute('data-pws-rule')] ? '1' : '0');
                    });

                    var level = 0;
                    if (value.length > 0) {
                        if (result.passed <= 3) level = 1;
                        else if (result.passed === 4) level = 2;
                        else level = value.length >= 14 ? 3 : 2;
                    }

                    var meta = LEVELS[level];
                    status.textContent = meta.label;
                    status.style.color = meta.text;

                    bars.forEach(function (bar, index) {
                        bar.style.backgroundColor = index < level ? meta.color : '';
                    });

                    var form = input.form;
                    if (!form) return;
                    var error = form.querySelector('[data-pws-form-error]');

                    if (error) {
                        if (result.valid || value.length === 0) {
                            error.textContent = '';
                            error.hidden = true;
                        }
                    }
                }

                input.addEventListener('input', paint);
                paint();

                if (meter.getAttribute('data-pws-guard') !== '1') return;

                var form = input.form;
                if (!form) return;

                form.addEventListener('submit', function (event) {
                    var result = evaluate(input.value);
                    if (result.valid) return;

                    event.preventDefault();
                    input.focus();

                    var error = form.querySelector('[data-pws-form-error]');
                    if (!error) {
                        error = document.createElement('p');
                        error.className = 'pws-error';
                        error.setAttribute('data-pws-form-error', '');
                        error.setAttribute('role', 'alert');
                        input.insertAdjacentElement('afterend', error);
                    }

                    error.hidden = false;
                    error.textContent = result.state.length
                        ? 'Kata sandi belum memenuhi semua syarat di atas.'
                        : 'Kata sandi minimal ' + minLength + ' karakter.';
                });
            }

            function boot() {
                document.querySelectorAll('[data-pws]').forEach(setup);
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', boot);
            } else {
                boot();
            }
        })();
    </script>
@endonce
