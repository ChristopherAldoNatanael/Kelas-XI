const fs = require("fs");
const path = require("path");

/**
 * Kredensial uji dibaca dari storage/app/e2e/credentials.json.
 *
 * Berkas itu dibuat oleh `php artisan petheal:e2e-provision` (hanya boleh
 * jalan di APP_ENV=local/testing). Tidak ada kredensial produksi di repo.
 */
const CREDENTIALS_PATH = path.resolve(
  __dirname,
  "..",
  "..",
  "storage",
  "app",
  "e2e",
  "credentials.json"
);

function loadCredentials() {
  if (!fs.existsSync(CREDENTIALS_PATH)) {
    throw new Error(
      "Kredensial E2E tidak ditemukan. Jalankan dulu:\n" +
        "  cd PetHeal_Backend\n" +
        "  APP_ENV=local php artisan petheal:e2e-provision"
    );
  }

  return JSON.parse(fs.readFileSync(CREDENTIALS_PATH, "utf8"));
}

/** Membaca nilai dari env dengan fallback; dipakai untuk data opsional. */
function env(name, fallback) {
  return process.env[name] && process.env[name].length > 0 ? process.env[name] : fallback;
}

module.exports = { loadCredentials, env, CREDENTIALS_PATH };
