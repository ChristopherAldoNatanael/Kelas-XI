/**
 * Lonceng notifikasi staf klinik.
 *
 * Notifikasi ditulis server (AdminNotificationService) saat ada booking,
 * pembayaran, permintaan layanan, permintaan PDP, atau pesanan Pet Shop baru.
 * Modul ini hanya mengambil feed belum-dibaca lewat JSON dan menggambar ulang
 * daftar. Tidak ada WebSocket: polling 30 detik cukup untuk pekerjaan klinik
 * dan jauh lebih murah daripada koneksi persisten per tab.
 *
 * Semua teks dimasukkan lewat textContent, bukan innerHTML, karena isinya
 * berasal dari nama pasien/hewan yang diketik pengguna.
 */

const POLL_INTERVAL_MS = 30000;

const TYPE_ICONS = {
    booking: 'event_available',
    payment: 'payments',
    service_request: 'support_agent',
    privacy: 'shield_person',
    pet_shop: 'shopping_bag',
    staff: 'badge',
    system: 'notifications',
};

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
}

function renderEmpty(list) {
    list.replaceChildren();

    const empty = el('div', 'px-4 py-10 text-center');
    const icon = el('span', 'material-symbols-outlined text-[28px] text-slate-300', 'notifications_off');
    icon.setAttribute('aria-hidden', 'true');
    empty.append(icon);
    empty.append(el('p', 'mt-2 text-sm font-semibold text-slate-600 dark:text-slate-300', 'Tidak ada notifikasi baru'));
    empty.append(el('p', 'mt-1 text-[11px] text-slate-400', 'Booking dan pembayaran baru akan muncul di sini.'));
    list.append(empty);
}

function renderItems(list, items, onOpen) {
    list.replaceChildren();

    if (!items.length) {
        renderEmpty(list);
        return;
    }

    items.forEach((item) => {
        const button = el(
            'button',
            'flex w-full items-start gap-3 rounded-xl px-3 py-2.5 text-left transition hover:bg-slate-50 dark:hover:bg-slate-800/60',
        );
        button.type = 'button';

        const iconWrap = el(
            'span',
            'mt-0.5 flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300',
        );
        const icon = el('span', 'material-symbols-outlined text-[18px]', TYPE_ICONS[item.type] || 'notifications');
        icon.setAttribute('aria-hidden', 'true');
        iconWrap.append(icon);

        const body = el('span', 'min-w-0 flex-1');
        body.append(el('span', 'block text-xs font-semibold text-slate-800 dark:text-slate-100', item.title));
        body.append(el('span', 'mt-0.5 block text-[11px] leading-5 text-slate-500 dark:text-slate-400', item.body));
        if (item.time) {
            body.append(el('span', 'mt-1 block text-[10px] font-medium uppercase tracking-wide text-slate-400', item.time));
        }

        button.append(iconWrap, body);
        button.addEventListener('click', () => onOpen(item));
        list.append(button);
    });
}

export function initAdminNotifications() {
    const bell = document.getElementById('notification-bell');

    if (!bell) {
        return;
    }

    const panel = document.getElementById('notification-panel');
    const badge = document.getElementById('notification-badge');
    const list = document.getElementById('notification-list');
    const markAllButton = document.getElementById('notification-mark-all');
    const feedUrl = bell.dataset.feedUrl;
    const readUrlTemplate = bell.dataset.readUrl || '';
    const markAllUrl = bell.dataset.markAllUrl || '';
    const allUrl = bell.dataset.allUrl || '';

    if (!panel || !list || !feedUrl) {
        return;
    }

    let lastPayload = null;

    const setBadge = (count) => {
        if (!badge) return;
        if (count > 0) {
            badge.textContent = count > 9 ? '9+' : String(count);
            badge.classList.remove('hidden');
        } else {
            badge.classList.add('hidden');
        }
    };

    const openItem = (item) => {
        const readUrl = readUrlTemplate.replace('__ID__', String(item.id));

        fetch(readUrl, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json' },
        }).finally(() => {
            if (item.url) {
                window.location.href = item.url;
            } else {
                refresh();
            }
        });
    };

    const refresh = async () => {
        try {
            const response = await fetch(feedUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) return;

            lastPayload = await response.json();
            setBadge(Number(lastPayload.unread || 0));
            renderItems(list, lastPayload.items || [], openItem);

            if (allUrl) {
                const allLink = document.getElementById('notification-view-all');
                if (allLink) allLink.href = lastPayload.all_url || allUrl;
            }
        } catch (error) {
            // Gangguan jaringan tidak boleh memunculkan error di UI; polling
            // berikutnya akan mencoba lagi.
        }
    };

    const closePanel = () => {
        panel.classList.add('hidden');
        bell.setAttribute('aria-expanded', 'false');
    };

    const openPanel = () => {
        panel.classList.remove('hidden');
        bell.setAttribute('aria-expanded', 'true');
        refresh();
    };

    bell.addEventListener('click', (event) => {
        event.stopPropagation();
        if (panel.classList.contains('hidden')) {
            openPanel();
        } else {
            closePanel();
        }
    });

    panel.addEventListener('click', (event) => event.stopPropagation());

    document.addEventListener('click', () => {
        if (!panel.classList.contains('hidden')) {
            closePanel();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.classList.contains('hidden')) {
            closePanel();
            bell.focus();
        }
    });

    if (markAllButton && markAllUrl) {
        markAllButton.addEventListener('click', async () => {
            markAllButton.disabled = true;

            try {
                await fetch(markAllUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json' },
                });
                await refresh();
            } finally {
                markAllButton.disabled = false;
            }
        });
    }

    refresh();

    window.setInterval(() => {
        if (document.visibilityState === 'visible') {
            refresh();
        }
    }, POLL_INTERVAL_MS);

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            refresh();
        }
    });
}
