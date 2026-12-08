const crypto = require("crypto");

/**
 * TOTP (RFC 6238) tanpa dependency eksternal.
 *
 * Dipakai untuk menyelesaikan langkah 2FA admin di test E2E. Rahasia TOTP
 * berasal dari `storage/app/e2e/credentials.json` yang dibuat oleh
 * `php artisan petheal:e2e-provision` — bukan dari akun produksi.
 */

const ALPHABET = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";

/** @param {string} input base32 tanpa padding */
function base32Decode(input) {
  const clean = input.replace(/=+$/, "").toUpperCase().replace(/\s+/g, "");
  let bits = 0;
  let value = 0;
  const bytes = [];

  for (const char of clean) {
    const index = ALPHABET.indexOf(char);
    if (index === -1) {
      throw new Error(`Karakter base32 tidak valid: ${char}`);
    }
    value = (value << 5) | index;
    bits += 5;

    if (bits >= 8) {
      bytes.push((value >>> (bits - 8)) & 0xff);
      bits -= 8;
    }
  }

  return Buffer.from(bytes);
}

/**
 * @param {string} secret rahasia base32
 * @param {{ digits?: number, step?: number, timestamp?: number }} [options]
 * @returns {string} kode 6 digit
 */
function generateTotp(secret, options = {}) {
  const digits = options.digits ?? 6;
  const step = options.step ?? 30;
  const timestamp = options.timestamp ?? Date.now();

  const counter = Math.floor(timestamp / 1000 / step);
  const buffer = Buffer.alloc(8);
  buffer.writeUInt32BE(Math.floor(counter / 2 ** 32), 0);
  buffer.writeUInt32BE(counter >>> 0, 4);

  const digest = crypto.createHmac("sha1", base32Decode(secret)).update(buffer).digest();
  const offset = digest[digest.length - 1] & 0x0f;
  const binary =
    ((digest[offset] & 0x7f) << 24) |
    (digest[offset + 1] << 16) |
    (digest[offset + 2] << 8) |
    digest[offset + 3];

  return String(binary % 10 ** digits).padStart(digits, "0");
}

module.exports = { generateTotp, base32Decode };
