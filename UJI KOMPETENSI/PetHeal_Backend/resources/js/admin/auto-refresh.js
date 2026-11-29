/**
 * Auto-refresh ringan untuk papan operasional (antrian).
 *
 * Bukan WebSocket: halaman dimuat ulang pada interval yang sudah ditentukan
 * hanya ketika tab terlihat, tidak ada kolom yang sedang diisi, dan tidak ada
 * dialog terbuka. Pemilik klinik bisa menjeda lewat tombol di header.
 *
 * Posisi gulir disimpan & dipulihkan supaya layar di ruang tunggu tidak
 * melompat ke atas setiap kali data diperbarui.
 */
const SCROLL_KEY = 'petheal:auto-refresh-scroll';

function isTyping() {
    const active = document.activeElement;

    return !!active && (
        active.tagName === 'INPUT'
        || active.tagName === 'TEXTAREA'
        || active.tagName === 'SELECT'
        || active.isContentEditable
    );
}

export function initAutoRefresh() {
    const root = document.querySelector('[data-auto-refresh]');

    if (!root) {
        return;
    }

    const seconds = Math.max(10, parseInt(root.dataset.autoRefresh, 10) || 30);
    const key = root.dataset.autoRefreshKey || 'default';
    const storageKey = `petheal:auto-refresh:${key}`;
    const toggle = document.getElementById('auto-refresh-toggle');
    const labelOn = toggle?.dataset.labelOn || `Auto ${seconds} detik`;
    const labelOff = toggle?.dataset.labelOff || 'Auto dijeda';

    // Kembalikan posisi gulir setelah reload.
    try {
        const saved = sessionStorage.getItem(SCROLL_KEY);
        if (saved !== null) {
            window.scrollTo(0, parseInt(saved, 10) || 0);
            sessionStorage.removeItem(SCROLL_KEY);
        }
    } catch (error) { /* private mode */ }

    const isPaused = () => {
        try {
            return localStorage.getItem(storageKey) === 'off';
        } catch (error) {
            return false;
        }
    };

    const paintToggle = () => {
        if (!toggle) return;
        const paused = isPaused();
        toggle.textContent = paused ? labelOff : labelOn;
        toggle.setAttribute('aria-pressed', paused ? 'false' : 'true');
        toggle.classList.toggle('admin-filter-chip--active', !paused);
    };

    if (toggle) {
        paintToggle();
        toggle.addEventListener('click', () => {
            try {
                localStorage.setItem(storageKey, isPaused() ? 'on' : 'off');
            } catch (error) { /* ignore */ }
            paintToggle();
        });
    }

    let remaining = seconds;

    window.setInterval(() => {
        // Dialog dihitung ulang setiap tick: command palette/modal bisa dibuka
        // setelah modul ini dijalankan.
        const dialogOpen = !!document.querySelector('[role="dialog"]:not([aria-hidden="true"]):not(.hidden)');

        if (isPaused() || document.visibilityState !== 'visible' || isTyping() || dialogOpen) {
            return;
        }

        remaining -= 1;

        if (remaining > 0) {
            return;
        }

        remaining = seconds;

        try {
            sessionStorage.setItem(SCROLL_KEY, String(window.scrollY));
        } catch (error) { /* ignore */ }

        window.location.replace(window.location.href);
    }, 1000);
}
