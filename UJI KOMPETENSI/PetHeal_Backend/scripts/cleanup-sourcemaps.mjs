import { readdir, rm } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Hapus source map setelah diunggah ke Sentry.
 *
 * `@sentry/vite-plugin` menerima `filesToDeleteAfterUpload`, tetapi glob itu
 * bergantung pada cwd proses build. Skrip ini menghapus `*.map` di
 * `public/build` secara eksplisit sehingga source code tidak pernah bisa
 * diunduh publik walau build dijalankan dengan token yang terpasang.
 */
const buildDir = join(process.cwd(), 'public', 'build');

async function removeMaps(dir) {
    let entries;

    try {
        entries = await readdir(dir, { withFileTypes: true });
    } catch (error) {
        if (error.code === 'ENOENT') return 0;
        throw error;
    }

    let removed = 0;

    for (const entry of entries) {
        const target = join(dir, entry.name);

        if (entry.isDirectory()) {
            removed += await removeMaps(target);
        } else if (entry.isFile() && entry.name.endsWith('.map')) {
            await rm(target, { force: true });
            removed++;
        }
    }

    return removed;
}

const removed = await removeMaps(buildDir);

console.log(`[sourcemaps] ${removed} berkas .map dihapus dari public/build.`);
