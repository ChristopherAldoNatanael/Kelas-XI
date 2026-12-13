/**
 * Lencana "belum dibaca" pada menu sidebar dokter → "Pesan Pemilik".
 *
 * Kenapa polling, bukan WebSocket: proyek ini tidak memakai Laravel
 * Broadcasting/Reverb/Pusher (lihat docs/CHAT_REALTIME.md). Pesan memang sudah
 * punya long-poll per percakapan, tetapi lencana harus tetap terlihat dari
 * halaman mana pun. Satu request agregat tiap 15 detik jauh lebih murah
 * daripada menambah layanan realtime berbayar, dan angka yang ditampilkan
 * selalu berasal dari server — tidak pernah dinaikkan sendiri oleh klien.
 *
 * Yang dijaga modul ini:
 * 1. Angka = hasil `GET doctor.chats.unread` (dibatasi dokter + klinik login).
 * 2. Tidak ada penumpukan request: satu request berjalan pada satu waktu.
 * 3. Rekoneksi / kembali dari background / tab lain membaca percakapan →
 *    ambil ulang angka otoritatif, bukan menebak dengan +/-1.
 * 4. Bila server tidak bisa dihubungi, angka terakhir dipertahankan (tidak
 *    diubah menjadi 0) dan status offline tidak menampilkan error.
 */

const POLL_INTERVAL_MS = 15000;

const CHANNEL_NAME = 'petheal-doctor-chat';

function formatBadge(count) {
    return count > 99 ? '99+' : String(count);
}

export function initDoctorChatBadge() {
    const nav = document.querySelector('[data-chat-nav]');

    if (!nav) {
        return;
    }

    const badge = nav.querySelector('[data-chat-badge]');
    const url = nav.dataset.chatUnreadUrl;

    if (!badge || !url) {
        return;
    }

    const template = badge.dataset.unreadLabelMany || badge.dataset.unreadLabel || '';
    const labelFor = (count) => template.replace('__COUNT__', String(count));

    let lastCount = null;
    let inFlight = false;
    let timer = null;

    const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel(CHANNEL_NAME) : null;

    const render = (count) => {
        const normalised = Number.isFinite(count) ? Math.max(0, Math.trunc(count)) : 0;

        lastCount = normalised;
        badge.textContent = formatBadge(normalised);
        badge.hidden = normalised === 0;
        badge.setAttribute('aria-label', labelFor(normalised));
        nav.classList.toggle('has-unread', normalised > 0);
    };

    /**
     * Ambil angka otoritatif. `broadcast` dipakai saat angka berubah karena
     * aksi tab ini (mis. membuka percakapan), supaya tab lain segera ikut
     * menyegarkan diri — bukan menebak dari selisih.
     */
    const refresh = async (options = {}) => {
        if (inFlight) return;

        inFlight = true;

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });

            if (!response.ok) return;

            const payload = await response.json();
            const count = Number(payload?.unread ?? 0);

            if (count !== lastCount) {
                render(count);

                if (options.broadcast && channel) {
                    channel.postMessage({ type: 'unread', count });
                }
            }
        } catch (error) {
            // Jaringan bermasalah: angka terakhir tetap tampil. Percobaan
            // berikutnya (interval/online/pageshow) akan menyegarkan.
        } finally {
            inFlight = false;
        }
    };

    const startPolling = () => {
        if (timer !== null) return;
        timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') refresh();
        }, POLL_INTERVAL_MS);
    };

    const stopPolling = () => {
        if (timer === null) return;
        window.clearInterval(timer);
        timer = null;
    };

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            refresh({ broadcast: true });
            startPolling();
        } else {
            stopPolling();
        }
    });

    // Kembali dari halaman lain (termasuk bfcache) atau koneksi pulih:
    // server adalah sumber kebenaran, jadi minta angka baru.
    window.addEventListener('pageshow', () => refresh({ broadcast: true }));
    window.addEventListener('focus', () => refresh());
    window.addEventListener('online', () => refresh({ broadcast: true }));

    // Halaman percakapan mengirim sinyal setelah pesan baru ditampilkan
    // (dan sudah ditandai dibaca di server), sehingga lencana ikut turun
    // tanpa menunggu interval.
    window.addEventListener('petheal:chat-sync', () => refresh({ broadcast: true }));

    if (channel) {
        channel.addEventListener('message', (event) => {
            if (event.data?.type !== 'unread') return;
            // Tab lain sudah tahu angka terbaru; cukup sinkronkan tampilan
            // lalu verifikasi sekali ke server.
            refresh();
        });
    }

    render(0);
    refresh();
    startPolling();
}
