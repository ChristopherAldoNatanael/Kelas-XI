@php
    /**
     * Kartu verifikasi manusia (audit A1) — dipakai semua form publik.
     *
     * Data dari HumanVerificationGate::viewData():
     * $captchaMode, $turnstileSiteKey, $captcha, $captchaFallback.
     *
     * Aturan tampilan:
     * - Warna & tipografi mengikuti form admin (label 13px/600, panel #FAFAF9,
     *   garis #D6D3D1, radius 10px) supaya tidak terlihat seperti tempelan.
     * - Semua kelas berprefiks `hv-` agar aman di halaman ber-CSS berbeda.
     * - Tombol submit form ini dikunci sampai verifikasi selesai.
     */
    $hvMode = $captchaMode ?? 'native';
    $hvSiteKey = $turnstileSiteKey ?? null;
    $hvFallback = (bool) ($captchaFallback ?? false);
    $hvAction = $purpose ?? 'form';
@endphp

<div class="hv-card" data-hv-card>
    <div class="hv-head">
        <label class="hv-label">Verifikasi keamanan</label>
        <span class="hv-chip" data-hv-chip>{{ $hvMode === 'turnstile' ? 'Menunggu' : 'Wajib diisi' }}</span>
    </div>

    @if ($hvMode === 'turnstile' && !empty($hvSiteKey))
        <div class="hv-widget">
            <div class="cf-turnstile"
                 data-sitekey="{{ $hvSiteKey }}"
                 data-theme="light"
                 data-language="id"
                 data-size="flexible"
                 data-action="{{ $hvAction }}"
                 data-callback="hvTurnstileOk"
                 data-error-callback="hvTurnstileFail"
                 data-expired-callback="hvTurnstileFail"
                 data-timeout-callback="hvTurnstileFail"></div>

            <div class="hv-loading" data-hv-loading>
                <span class="hv-dot"></span> Memuat verifikasi Cloudflare…
            </div>
        </div>

        <p class="hv-note">Dijalankan Cloudflare. Tidak ada data pribadi yang dikirim.</p>

        @if ($hvFallback)
            <details class="hv-fallback">
                <summary>Verifikasi tidak muncul? Pakai soal alternatif</summary>
                <div class="hv-fallback-body">
                    <input type="hidden" name="captcha_id" value="{{ data_get($captcha, 'captcha_id') }}">
                    <p class="hv-question" aria-live="polite">{{ data_get($captcha, 'prompt', '') }}</p>
                    <input name="captcha_answer" type="text" inputmode="numeric" autocomplete="off"
                           class="hv-input" placeholder="Tulis jawaban" value="{{ old('captcha_answer') }}">
                </div>
            </details>
        @endif
    @elseif (!empty($captcha))
        <div class="hv-native">
            <p class="hv-question" aria-live="polite">{{ $captcha['prompt'] }}</p>
            <input type="hidden" name="captcha_id" value="{{ $captcha['captcha_id'] }}">
            <input id="captcha_answer" name="captcha_answer" type="text" inputmode="numeric"
                   autocomplete="off" required class="hv-input"
                   placeholder="Tulis jawaban" value="{{ old('captcha_answer') }}">
        </div>
        <p class="hv-note">Soal berganti setiap halaman dimuat ulang.</p>
    @endif

    @if (isset($errors) && $errors->has('captcha_answer'))
        <p class="hv-error" role="alert">{{ $errors->first('captcha_answer') }}</p>
    @endif

    <p class="hv-gate" data-hv-gate hidden>Selesaikan verifikasi di atas untuk melanjutkan.</p>
</div>

<style>
    .hv-card {
        position: relative;
        margin: 0 0 1.05rem;
        padding: .75rem .85rem .8rem;
        background: #FAFAF9;
        border: 1px solid #D6D3D1;
        border-radius: 10px;
        transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
    }
    .hv-card:focus-within { border-color: #A8A29E; }
    .hv-card.is-ok { background: #F7FDF9; border-color: #BBF7D0; }
    .hv-card.is-error { border-color: #FCA5A5; background: #FFFBFB; }

    .hv-head { display: flex; align-items: center; gap: .5rem; margin-bottom: .55rem; }
    .hv-label {
        flex: 1; font-size: .8125rem; font-weight: 600; color: #374151;
        margin: 0; letter-spacing: 0;
    }
    .hv-chip {
        font-size: .6875rem; font-weight: 700; letter-spacing: .04em;
        text-transform: uppercase; color: #57534E; background: #F5F5F4;
        border: 1px solid #D6D3D1; border-radius: 999px; padding: .12rem .45rem;
    }
    .hv-card.is-ok .hv-chip { color: #15803D; background: #DCFCE7; border-color: #BBF7D0; }
    .hv-card.is-error .hv-chip { color: #B91C1C; background: #FEE2E2; border-color: #FECACA; }

    .hv-widget { position: relative; min-height: 0; }
    .hv-widget > .cf-turnstile { width: 100%; }
    /* Placeholder menutup area widget selama Cloudflare belum menggambar
       apa pun, sehingga tidak ada ruang kosong menganga. */
    .hv-loading {
        position: absolute; inset: 0; margin: 0;
        display: flex; align-items: center; gap: .5rem;
        padding: .55rem .7rem; background: #FFF;
        border: 1px dashed #D6D3D1; border-radius: 8px;
        font-size: .75rem; color: #78716C;
    }
    .hv-loading[hidden] { display: none; }
    .hv-card.is-ok .hv-loading,
    .hv-card.is-error .hv-loading { display: none; }
    .hv-dot {
        width: 7px; height: 7px; border-radius: 50%;
        background: #A8A29E; animation: hv-pulse 1.1s ease-in-out infinite;
    }
    @keyframes hv-pulse { 0%, 100% { opacity: .35; } 50% { opacity: 1; } }

    .hv-note { margin: .4rem 0 0; font-size: .72rem; line-height: 1.45; color: #78716C; }

    .hv-fallback { margin-top: .5rem; }
    .hv-fallback > summary {
        cursor: pointer; list-style: none; font-size: .75rem; font-weight: 600;
        color: #57534E; outline: none;
    }
    .hv-fallback > summary::-webkit-details-marker { display: none; }
    .hv-fallback > summary::before { content: "▸"; margin-right: .3rem; color: #A8A29E; }
    .hv-fallback[open] > summary::before { content: "▾"; }
    .hv-fallback > summary:hover { color: #1B2A1E; }
    .hv-fallback-body { padding-top: .45rem; }

    .hv-native { display: flex; flex-direction: column; gap: .4rem; }
    .hv-question {
        margin: 0; font-size: 1rem; font-weight: 700; color: #111827;
        letter-spacing: .02em; font-variant-numeric: tabular-nums;
    }
    .hv-input {
        width: 100%; padding: .7rem .9rem; font-size: .9rem; font-family: inherit;
        color: #111; background: #FFF; border: 1px solid #D6D3D1;
        border-radius: 8px; outline: none;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .hv-input::placeholder { color: #A8A29E; }
    .hv-input:focus { border-color: #1B2A1E; box-shadow: 0 0 0 3px rgba(27,42,30,.08); }

    .hv-error { margin: .45rem 0 0; font-size: .75rem; font-weight: 600; color: #B42318; }
    .hv-gate { margin: .45rem 0 0; font-size: .75rem; font-weight: 600; color: #B45309; }
    .hv-disabled { opacity: .55; cursor: not-allowed; }

    @media (prefers-reduced-motion: reduce) {
        .hv-card, .hv-input { transition: none; }
        .hv-dot { animation: none; }
    }
</style>

<script>
    // Status kartu + kunci tombol kirim sampai verifikasi selesai.
    (function () {
        var script = document.currentScript;
        var card = script && script.closest('.hv-card');
        var form = script && script.closest('form');

        function mark(ok) {
            document.querySelectorAll('.hv-card').forEach(function (el) {
                el.classList.toggle('is-ok', ok);
                el.classList.toggle('is-error', !ok);
                var chip = el.querySelector('[data-hv-chip]');
                if (chip) chip.textContent = ok ? 'Selesai' : 'Gagal';
            });
            document.dispatchEvent(new CustomEvent(ok ? 'hv:verified' : 'hv:failed'));
        }

        window.hvTurnstileOk = function () { mark(true); };
        window.hvTurnstileFail = function () { mark(false); };

        if (!card || !form) return;

        var submit = form.querySelector('button[type="submit"], input[type="submit"]');
        var gate = card.querySelector('[data-hv-gate]');
        var isTurnstile = !!card.querySelector('.cf-turnstile');

        function lock(on) {
            if (submit) {
                if (on) {
                    if (!submit.dataset.hvOriginalDisabled) {
                        submit.dataset.hvOriginalDisabled = submit.disabled ? '1' : '0';
                    }
                    submit.disabled = true;
                    submit.setAttribute('aria-disabled', 'true');
                    submit.classList.add('hv-disabled');
                } else {
                    submit.disabled = submit.dataset.hvOriginalDisabled === '1';
                    submit.removeAttribute('aria-disabled');
                    submit.classList.remove('hv-disabled');
                }
            }
            if (gate) gate.hidden = !on;
        }

        if (isTurnstile) {
            lock(true);

            // Placeholder dilepas hanya setelah iframe Cloudflare benar-benar
            // punya tinggi (artinya widget terlihat dan bisa diklik).
            var widgetNode = card.querySelector('.cf-turnstile');
            var loadingNode = card.querySelector('[data-hv-loading]');
            if (widgetNode && loadingNode) {
                var tries = 0;
                var watch = setInterval(function () {
                    var frame = widgetNode.querySelector('iframe');
                    if ((frame && frame.offsetHeight > 12) || ++tries > 40) {
                        if (frame && frame.offsetHeight > 12) loadingNode.hidden = true;
                        clearInterval(watch);
                    }
                }, 300);
            }

            // Jalur cadangan: begitu soal alternatif diisi, tombol dibuka.
            var fallbackInput = card.querySelector('.hv-fallback .hv-input');
            if (fallbackInput) {
                fallbackInput.addEventListener('input', function () {
                    lock(this.value.trim() === '');
                });
            }

            document.addEventListener('hv:verified', function () { lock(false); });
            document.addEventListener('hv:failed', function () { lock(true); });
        } else {
            var nativeInput = card.querySelector('.hv-input[name="captcha_answer"]');
            var refreshState = function () {
                lock(!nativeInput || nativeInput.value.trim() === '');
            };
            if (nativeInput) nativeInput.addEventListener('input', refreshState);
            refreshState();
        }
    })();
</script>

@if ($hvMode === 'turnstile' && !empty($hvSiteKey))
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
