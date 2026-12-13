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

    // Callback Turnstile bersifat GLOBAL per nama, jadi setiap kartu memakai
    // nama unik. Tanpa ini, dua form ber-Turnstile di satu halaman saling
    // menimpa dan tombol form yang salah bisa terbuka.
    $hvUid = 'hv'.substr(md5($hvAction.'|'.($hvSiteKey ?? '').'|'.uniqid('', true)), 0, 8);
@endphp

<div class="hv-card" data-hv-card data-hv-uid="{{ $hvUid }}">
    <div class="hv-head">
        <label class="hv-label">Verifikasi keamanan</label>
        <span class="hv-chip" data-hv-chip aria-live="polite">{{ $hvMode === 'turnstile' ? 'Menunggu' : 'Wajib diisi' }}</span>
    </div>

    @if ($hvMode === 'turnstile' && !empty($hvSiteKey))
        <div class="hv-widget">
            <div class="cf-turnstile"
                 data-sitekey="{{ $hvSiteKey }}"
                 data-theme="light"
                 data-language="id"
                 data-size="flexible"
                 data-action="{{ $hvAction }}"
                 data-callback="hvOk{{ $hvUid }}"
                 data-error-callback="hvFail{{ $hvUid }}"
                 data-expired-callback="hvExpired{{ $hvUid }}"
                 data-timeout-callback="hvExpired{{ $hvUid }}"></div>

            <div class="hv-loading" data-hv-loading>
                <span class="hv-dot"></span> Memuat verifikasi Cloudflare…
            </div>
        </div>

        <p class="hv-note">Dijalankan Cloudflare. Tidak ada data pribadi yang dikirim.</p>

        @if ($hvFallback)
            <details class="hv-fallback" data-hv-fallback>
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

    {{-- Pesan status: kedaluwarsa / gagal dimuat / belum selesai. Dibacakan
         pembaca layar karena tombol kirim dalam keadaan nonaktif. --}}
    <p class="hv-error" data-hv-error hidden role="alert"></p>

    <p class="hv-gate" data-hv-gate hidden>Selesaikan verifikasi di atas untuk melanjutkan.</p>

    {{-- Tanpa JavaScript verifikasi tidak bisa diselesaikan, dan tombol kirim
         sengaja dibiarkan mati oleh server. Pengguna harus tahu alasannya. --}}
    <noscript>
        <p class="hv-error">Aktifkan JavaScript di peramban untuk menyelesaikan verifikasi keamanan. Tombol kirim dinonaktifkan sampai verifikasi selesai.</p>
    </noscript>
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
    // Mengunci tombol kirim sampai verifikasi selesai (UX, bukan keamanan —
    // server tetap memverifikasi token lewat HumanVerificationGate).
    //
    // Perilaku yang dijaga:
    // - keadaan awal: tombol mati;
    // - sesudah Cloudflare sukses: tombol terbuka;
    // - token kedaluwarsa / widget gagal / timeout: tombol mati lagi dan
    //   pengguna melihat alasan yang bisa ditindaklanjuti;
    // - Enter di kolom teks tidak bisa melewati tombol yang mati (implicit
    //   submission tetap memicu `submit`, jadi dicegat);
    // - setiap kartu hanya mengurus form-nya sendiri (satu halaman boleh
    //   punya lebih dari satu form ber-Turnstile).
    (function () {
        var script = document.currentScript;
        var form = script && script.closest('form');

        // Kartu dan blok <script> ini adalah SAUDARA, bukan induk-anak: partial
        // menaruh <style> + <script> setelah </div> kartu. Karena itu
        // `script.closest('.hv-card')` SELALU null dan dulu seluruh penguncian
        // tombol tidak pernah berjalan (tombol bisa diklik tanpa verifikasi).
        // Cari kartu terdekat dengan menelusuri elemen sebelumnya.
        function nearestCard(node, fallbackForm) {
            var el = node ? node.previousElementSibling : null;

            while (el) {
                if (el.matches('[data-hv-card]')) return el;
                el = el.previousElementSibling;
            }

            // Cadangan: satu kartu di dalam form yang sama.
            var scope = fallbackForm || document;
            var cards = scope.querySelectorAll('[data-hv-card]');

            return cards.length === 1 ? cards[0] : null;
        }

        var card = nearestCard(script, form);
        if (!card || !form) return;

        var uid = card.getAttribute('data-hv-uid') || '';
        var chip = card.querySelector('[data-hv-chip]');
        var gate = card.querySelector('[data-hv-gate]');
        var errorNode = card.querySelector('[data-hv-error]');
        var widget = card.querySelector('.cf-turnstile');
        var loading = card.querySelector('[data-hv-loading]');
        var fallbackDetails = card.querySelector('[data-hv-fallback]');
        var fallbackInput = fallbackDetails ? fallbackDetails.querySelector('.hv-input') : null;

        // Tombol submit TIDAK boleh di-cache saat skrip berjalan: partial ini
        // disisipkan SEBELUM tombol di dalam <form>, jadi query saat itu selalu
        // kosong dan tombol tidak pernah terkunci. Ambil ulang tiap kali.
        function submitButtons() {
            return Array.prototype.slice.call(
                form.querySelectorAll('button[type="submit"], input[type="submit"]')
            );
        }

        var verified = false;
        var locked = true;
        // true = pengguna sedang memakai soal alternatif. Error Turnstile yang
        // datang belakangan tidak boleh mengunci ulang tombolnya.
        var fallbackActive = false;

        function setMessage(text) {
            if (!errorNode) return;
            errorNode.textContent = text || '';
            errorNode.hidden = !text;
        }

        function setChip(text, tone) {
            if (!chip) return;
            chip.textContent = text;
            if (tone) {
                chip.setAttribute('data-hv-tone', tone);
            } else {
                chip.removeAttribute('data-hv-tone');
            }
        }

        /**
         * Kunci/buka tombol kirim.
         *
         * Tombol sudah DIRENDER `disabled data-hv-locked` oleh server, jadi
         * keadaan awal selalu "tidak bisa diklik" walau skrip ini gagal jalan
         * atau halaman dimuat lambat. Skrip hanya boleh membuka tombol yang
         * memang dikunci oleh gerbang ini (punya atribut `data-hv-locked`),
         * supaya tidak mengaktifkan tombol yang sengaja dimatikan kode lain.
         */
        function lock(on, message) {
            locked = on;

            submitButtons().forEach(function (submit) {
                if (on) {
                    submit.disabled = true;
                    submit.setAttribute('data-hv-locked', '1');
                    submit.setAttribute('aria-disabled', 'true');
                    submit.classList.add('hv-disabled');
                } else if (submit.hasAttribute('data-hv-locked')) {
                    submit.disabled = false;
                    submit.removeAttribute('data-hv-locked');
                    submit.removeAttribute('aria-disabled');
                    submit.classList.remove('hv-disabled');
                }
            });

            if (gate) gate.hidden = !on;
            setMessage(message || '');
        }

        function markOk() {
            verified = true;
            card.classList.add('is-ok');
            card.classList.remove('is-error');
            setChip('Terverifikasi');
            lock(false);
        }

        /**
         * @param {string} reason 'expired' | 'error' | 'unavailable'
         */
        function markFail(reason) {
            verified = false;
            card.classList.remove('is-ok');
            card.classList.add('is-error');

            // Placeholder "Memuat verifikasi…" tidak boleh menutupi pesan.
            if (loading) loading.hidden = true;
            if (reason !== 'expired' && fallbackDetails) fallbackDetails.open = true;

            if (reason === 'expired') {
                setChip('Kedaluwarsa');
                lock(true, 'Verifikasi kedaluwarsa. Selesaikan ulang verifikasi di atas sebelum mengirim.');
            } else if (reason === 'unavailable') {
                setChip('Gagal dimuat');
                lock(true, 'Verifikasi Cloudflare tidak dapat dimuat. Muat ulang halaman, atau jawab soal alternatif di bawah.');
            } else {
                setChip('Gagal');
                lock(true, 'Verifikasi gagal. Coba lagi, atau jawab soal alternatif di bawah.');
            }
        }

        // Callback Turnstile memakai nama global unik per kartu.
        //
        // Callback GAGAL bisa datang berkali-kali (mis. error 110200 diulang
        // setiap widget mencoba menggambar ulang). Tanpa penjaga, callback itu
        // mengunci ulang tombol SETELAH pengguna menjawab soal alternatif —
        // pengguna terjebak dengan tombol mati padahal verifikasi sudah selesai.
        window['hvOk' + uid] = function () { markOk(); };
        window['hvFail' + uid] = function () {
            if (!verified && !fallbackActive) markFail('error');
        };
        window['hvExpired' + uid] = function () {
            if (!fallbackActive) markFail('expired');
        };

        // Jalur cadangan: soal alternatif. Server tetap yang memutuskan
        // (captcha mandiri diverifikasi ulang lewat HumanVerificationGate).
        if (fallbackInput) {
            fallbackInput.addEventListener('input', function () {
                if (this.value.trim() === '') {
                    verified = false;
                    fallbackActive = false;
                    card.classList.remove('is-ok');
                    card.classList.remove('is-error');
                    setChip('Menunggu');
                    lock(true, '');
                } else {
                    verified = true;
                    fallbackActive = true;
                    card.classList.add('is-ok');
                    card.classList.remove('is-error');
                    setChip('Terverifikasi');
                    lock(false);
                }
            });
        }

        // Skrip lain (mis. hitungan kunci perangkat setelah salah sandi) boleh
        // membuka semua tombol; kartu ini mengunci ulang tombolnya sendiri
        // selama verifikasi belum selesai.
        document.addEventListener('petheal:hv-relock', function () {
            if (!verified) lock(true);
        });

        // Implicit submission (Enter) tidak melewati tombol yang mati.
        form.addEventListener('submit', function (event) {
            if (locked || !verified) {
                event.preventDefault();
                if (gate) gate.hidden = false;
                if (!errorNode || errorNode.hidden) {
                    setMessage('Selesaikan verifikasi keamanan terlebih dahulu.');
                }
            }
        });

        if (widget) {
            lock(true);

            // Placeholder hanya dilepas setelah iframe Cloudflare benar-benar
            // punya tinggi (widget terlihat dan bisa diklik). Bila skrip tidak
            // pernah datang, jalur alternatif dibuka otomatis supaya tidak ada
            // jalan buntu.
            var tries = 0;
            var watch = window.setInterval(function () {
                var frame = widget.querySelector('iframe');
                tries += 1;

                if (frame && frame.offsetHeight > 12) {
                    if (loading) loading.hidden = true;
                    window.clearInterval(watch);
                    return;
                }

                // ~8 detik tanpa iframe: widget tidak akan datang (hostname
                // tidak terdaftar / skrip diblokir). Jalur alternatif dibuka
                // supaya pengguna tidak terkunci di layar ini.
                if (tries > 26) {
                    window.clearInterval(watch);
                    if (!verified) markFail('unavailable');
                }
            }, 300);

            // Turnstile melempar TurnstileError (mis. 110200 = domain tidak
            // terdaftar) sebagai error global, bukan lewat error-callback.
            // Tangkap supaya pesan muncul seketika, bukan menunggu watchdog.
            window.addEventListener('error', function (event) {
                var message = (event && event.message) || '';

                if (message.indexOf('Turnstile') !== -1 && !verified && !fallbackActive) {
                    markFail('unavailable');
                }
            }, true);
        } else {
            // Provider captcha mandiri: tombol hidup setelah jawaban diisi.
            var nativeInput = card.querySelector('.hv-input[name="captcha_answer"]');
            var refreshNative = function () {
                var answered = !!nativeInput && nativeInput.value.trim() !== '';
                verified = answered;
                lock(!answered);
                setChip(answered ? 'Terverifikasi' : 'Wajib diisi');
            };

            if (nativeInput) {
                nativeInput.addEventListener('input', refreshNative);
                refreshNative();
            } else {
                // Tidak ada widget dan tidak ada soal: jangan pernah membiarkan
                // tombol mati tanpa jalan keluar (tidak ada yang bisa dijawab).
                lock(false);
            }
        }
    })();
</script>

@if ($hvMode === 'turnstile' && !empty($hvSiteKey))
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
