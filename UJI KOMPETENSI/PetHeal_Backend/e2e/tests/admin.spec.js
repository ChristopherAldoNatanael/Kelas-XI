const { test, expect } = require("@playwright/test");
const { loadCredentials } = require("../helpers/credentials");
const { completeTwoFactor } = require("../helpers/login");

/**
 * Alur panel klinik: penjaga akses, login dua langkah, dan data operasional.
 *
 * Login staf memakai 2FA (audit A7). Test ini menyelesaikan langkah TOTP
 * dengan rahasia dari data uji, sehingga yang diuji adalah alur sungguhan —
 * bukan jalan pintas yang mematikan keamanan.
 */

test.describe("Panel klinik", () => {
  test("halaman admin tanpa sesi dialihkan ke login", async ({ page }) => {
    await page.goto("/admin");

    await expect(page).toHaveURL(/\/admin\/login/);
    await expect(page.locator("#email")).toBeVisible();
  });

  test("kata sandi salah ditolak tanpa membuka sesi", async ({ page }) => {
    const credentials = loadCredentials();

    await page.goto("/admin/login");
    await page.fill("#email", credentials.admin.email);
    await page.fill("#password", "SandiYangSalah2026");
    await page.click("#submitBtn");

    // Tetap di halaman login dan pesan kesalahan terlihat.
    await expect(page.locator("#email")).toBeVisible();
    await expect(page.locator("body")).toContainText(/salah|tidak cocok|gagal/i);
  });

  test("login admin (sandi + 2FA) membuka dashboard dan daftar booking", async ({ page }) => {
    const credentials = loadCredentials();

    await page.goto("/admin/login");
    await page.fill("#email", credentials.admin.email);
    await page.fill("#password", credentials.admin.password);
    await page.click("#submitBtn");

    // Langkah kedua: halaman challenge/setup 2FA.
    await completeTwoFactor(page, credentials.admin.totp_secret);

    // Sesi terbuka; dashboard memuat nama klinik.
    await expect(page.locator("body")).toContainText("Klinik E2E PetHeal");

    // Data operasional: booking tetap dari data uji muncul di daftar.
    await page.goto("/admin/bookings");
    await expect(page.locator("body")).toContainText(credentials.pet_name);
  });

  test("keluar mengakhiri sesi panel", async ({ page }) => {
    const credentials = loadCredentials();

    await page.goto("/admin/login");
    await page.fill("#email", credentials.admin.email);
    await page.fill("#password", credentials.admin.password);
    await page.click("#submitBtn");

    await completeTwoFactor(page, credentials.admin.totp_secret);

    // Form logout ada di sidebar layout admin.
    await page.locator('form[action$="/admin/logout"] button[type="submit"]').first().click();

    await page.goto("/admin");
    await expect(page).toHaveURL(/\/admin\/login/);
  });
});
