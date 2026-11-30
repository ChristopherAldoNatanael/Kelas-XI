/**
 * Halaman jadwal dokter: kartu mode "cuti / jam khusus" + kunci tombol simpan.
 *
 * Dipisah dari Blade (dulu <script> inline) supaya konsisten dengan modul
 * admin lain dan siap untuk CSP tanpa 'unsafe-inline'. Tidak melakukan apa pun
 * bila form tidak ada di halaman.
 */
export function initDoctorSchedule() {
    const form = document.getElementById('scheduleForm');

    if (!form) {
        return;
    }

    const timeGroup = form.querySelector('.time-group');
    const timeHint = form.querySelector('.time-hint');
    const start = form.querySelector('#start_time');
    const end = form.querySelector('#end_time');
    const cards = Array.from(form.querySelectorAll('.mode-card'));
    const modes = Array.from(form.querySelectorAll('input[name="mode"]'));

    function paintCards() {
        cards.forEach((card) => {
            const input = card.querySelector('input');
            if (!input) return;

            card.classList.toggle('border-emerald-600', input.checked);
            card.classList.toggle('bg-emerald-50/70', input.checked);
            card.classList.toggle('dark:border-emerald-500', input.checked);
            card.classList.toggle('dark:bg-emerald-900/20', input.checked);
        });
    }

    function syncTimeFields() {
        const custom = modes.some((radio) => radio.checked && radio.value === 'custom');

        if (timeGroup) timeGroup.style.opacity = custom ? '1' : '0.6';
        if (start) start.disabled = !custom;
        if (end) end.disabled = !custom;
        if (timeHint) timeHint.classList.toggle('hidden', custom);
    }

    modes.forEach((radio) => radio.addEventListener('change', () => {
        paintCards();
        syncTimeFields();
    }));

    paintCards();
    syncTimeFields();

    const submit = document.getElementById('scheduleSubmit');

    if (submit) {
        form.addEventListener('submit', () => {
            submit.disabled = true;
            submit.style.opacity = '0.8';
            submit.style.pointerEvents = 'none';
        });
    }
}
