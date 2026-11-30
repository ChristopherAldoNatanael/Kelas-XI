/**
 * Halaman profil dokter: pratinjau foto, anti klik-ganda, input OTP 6 digit,
 * dan hitung mundur "kirim ulang kode".
 *
 * Dipindahkan dari <script> inline di Blade agar sesuai pola modul lain dan
 * siap CSP. Semua bagian memeriksa keberadaan elemen terlebih dahulu, jadi
 * modul ini aman dimuat di semua halaman admin/dokter.
 */
export function initDoctorProfile() {
    // Pratinjau foto langsung setelah file dipilih.
    const photoInput = document.getElementById('photo');
    const preview = document.getElementById('photoPreview');

    if (photoInput && preview) {
        photoInput.addEventListener('change', () => {
            const file = photoInput.files && photoInput.files[0];
            if (!file) return;

            const reader = new FileReader();
            reader.onload = (event) => {
                const img = document.getElementById('photoPreview');
                if (!img) return;

                if (img.tagName === 'IMG') {
                    img.src = event.target.result;
                    return;
                }

                const repl = img.cloneNode(false);
                repl.removeAttribute('class');
                repl.id = 'photoPreview';
                repl.className = 'h-16 w-16 rounded-xl object-cover ring-1 ring-slate-200 dark:ring-slate-700';
                repl.src = event.target.result;
                img.replaceWith(repl);
            };
            reader.readAsDataURL(file);
        });
    }

    // Tombol simpan tidak dobel-klik.
    [['profileForm', 'profileSubmit'], ['passwordForm', 'passwordSubmit']].forEach(([formId, btnId]) => {
        const form = document.getElementById(formId);
        const btn = document.getElementById(btnId);

        if (form && btn) {
            form.addEventListener('submit', () => {
                btn.disabled = true;
                btn.style.opacity = '0.8';
                btn.style.pointerEvents = 'none';
            });
        }
    });

    // Enam kotak kode verifikasi: auto-pindah, backspace, dan tempel.
    const otpRow = document.querySelector('[data-doctor-otp]');

    if (otpRow) {
        const digits = Array.from(otpRow.querySelectorAll('input'));

        digits.forEach((input, index) => {
            input.addEventListener('input', () => {
                const value = input.value.replace(/\D/g, '').slice(-1);
                input.value = value;

                if (value && index < digits.length - 1) {
                    digits[index + 1].focus();
                    digits[index + 1].select();
                }
            });

            input.addEventListener('keydown', (event) => {
                if (event.key === 'Backspace' && input.value === '' && index > 0) {
                    event.preventDefault();
                    digits[index - 1].focus();
                    digits[index - 1].value = '';
                } else if (event.key === 'ArrowLeft' && index > 0) {
                    event.preventDefault();
                    digits[index - 1].focus();
                } else if (event.key === 'ArrowRight' && index < digits.length - 1) {
                    event.preventDefault();
                    digits[index + 1].focus();
                }
            });

            input.addEventListener('paste', (event) => {
                event.preventDefault();
                const text = (event.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
                if (!text) return;

                digits.forEach((box, i) => {
                    if (i >= index && i < index + text.length) {
                        box.value = text.charAt(i - index);
                    }
                });

                digits[Math.min(index + text.length, digits.length - 1)].focus();
            });
        });
    }

    // Hitung mundur tombol kirim ulang kode.
    const resend = document.getElementById('passwordResend');

    if (resend) {
        let wait = parseInt(resend.dataset.wait || '0', 10);

        const tick = () => {
            if (wait <= 0) {
                resend.disabled = false;
                resend.textContent = 'Kirim ulang kode';
                return;
            }

            resend.disabled = true;
            resend.textContent = 'Kirim ulang dalam ' + wait + ' detik';
            wait -= 1;
            setTimeout(tick, 1000);
        };

        tick();
    }
}
