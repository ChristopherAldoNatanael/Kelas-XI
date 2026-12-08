const { expect } = require("@playwright/test");
const { generateTotp } = require("./totp");

/**
 * Menyelesaikan langkah 2FA dan menunggu panel terbuka.
 *
 * Server menolak kode TOTP yang sudah dipakai (anti-replay), dan kode hanya
 * berganti setiap 30 detik. Karena test berjalan berurutan dengan akun yang
 * sama, percobaan kedua bisa memakai kode yang baru saja dipakai test
 * sebelumnya. Karena itu: coba, dan bila masih di halaman 2FA, tunggu jendela
 * 30 detik berikutnya lalu coba lagi.
 */
async function completeTwoFactor(page, secret, attempts = 3) {
  await expect(page.locator("#code")).toBeVisible();

  for (let attempt = 1; attempt <= attempts; attempt++) {
    if (attempt > 1) {
      // Lewati batas jendela supaya kode berikutnya berbeda.
      await page.waitForTimeout(31_000);
    }

    await page.fill("#code", generateTotp(secret));
    await page.click('form button[type="submit"]');

    try {
      await page.waitForURL(/\/admin(\/)?$/, { timeout: 8_000 });
      return;
    } catch {
      // Masih di halaman verifikasi — ulangi dengan kode berikutnya.
      await expect(page.locator("#code")).toBeVisible();
    }
  }

  throw new Error("Login 2FA gagal setelah " + attempts + " percobaan.");
}

module.exports = { completeTwoFactor };
