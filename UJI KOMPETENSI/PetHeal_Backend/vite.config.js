import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { sentryVitePlugin } from '@sentry/vite-plugin';

// Upload source map hanya berjalan bila token tersedia (CI/produksi).
// Token TIDAK PERNAH ditulis ke bundle, hanya dipakai proses build.
const sentryAuthToken = process.env.SENTRY_AUTH_TOKEN;

const sentryPlugin = sentryVitePlugin({
    org: process.env.SENTRY_ORG,
    project: process.env.SENTRY_PROJECT,
    authToken: sentryAuthToken,
    release: process.env.SENTRY_RELEASE ? { name: process.env.SENTRY_RELEASE } : undefined,
    sourcemaps: {
        // Hapus .map setelah diunggah agar tidak bisa diunduh publik.
        filesToDeleteAfterUpload: ['./public/build/**/*.map'],
    },
    telemetry: false,
    disable: !sentryAuthToken,
});

export default defineConfig({
    build: {
        // `hidden`: map dibuat untuk diunggah, tetapi tidak dirujuk bundle.
        // Tanpa token, map tidak dibuat sama sekali.
        sourcemap: sentryAuthToken ? 'hidden' : false,
    },
    plugins: [
        laravel({
            // pin-location: pemilih titik lokasi klinik, dimuat hanya di form
            // klinik (create/edit/profil) lewat @vite/@push('scripts').
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/pin-location.js',
                'resources/js/dashboard.js',
                // Halaman Super Admin → System Monitoring (Chart.js per halaman).
                'resources/js/system-monitoring.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
        sentryPlugin,
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
