import './bootstrap';
import { initPickupScanner } from './pickup-scanner';
import { initAdminUI } from './admin/ui';
import { initAdminLayout } from './admin/layout';
import { initCommandPalette } from './admin/command-palette';
import { initAdminNotifications } from './admin/notifications';
import { initDoctorChatBadge } from './admin/chat-badge';
import { initAutoRefresh } from './admin/auto-refresh';
import { initDoctorSchedule } from './admin/doctor-schedule';
import { initDoctorProfile } from './admin/doctor-profile';
import { initSentryFrontend } from './sentry';

// Sentry browser hanya aktif bila `#sentry-frontend-config` ada (DSN terisi).
// Dynamic import di dalam modul membuat SDK tidak masuk bundle utama.
initSentryFrontend();

// Halaman pengambilan Pet Shop memakai pemindai QR berbasis kamera. Modulnya
// hanya melakukan apa-apa kalau elemen pemindai benar-benar ada di halaman.
initPickupScanner();

// Perilaku bersama konsol admin: Escape/fokus pada modal dan satu jalur
// konfirmasi untuk tindakan destruktif (docs/AUDIT_FIXES_REPORT.md UIX-08).
initAdminUI();

// Kerangka konsol admin (laci sidebar, tema, toast) dan command palette kini
// berupa modul, bukan <script> inline per halaman (UIX-19).
initAdminLayout();
initCommandPalette();

// Lonceng notifikasi staf: polling 30 detik, hanya bila elemennya ada.
initAdminNotifications();

// Lencana "Pesan Pemilik" pada sidebar dokter: satu endpoint agregat,
// disegarkan saat tab kembali aktif / tab lain membaca percakapan.
initDoctorChatBadge();

// Papan antrian bisa memperbarui dirinya tanpa WebSocket.
initAutoRefresh();

// Portal dokter: modul khusus halaman yang menggantikan <script> inline.
initDoctorSchedule();
initDoctorProfile();
