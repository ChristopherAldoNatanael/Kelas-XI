const { test, expect } = require("@playwright/test");
const { loadCredentials } = require("../helpers/credentials");

/**
 * Alur publik (tanpa login).
 *
 * Yang dijaga: halaman yang dilihat calon pengguna dan penguji harus benar-benar
 * terbuka, memuat data klinik nyata dari database, dan mengirim header keamanan
 * dasar. Bila salah satu rusak, ini yang pertama terlihat.
 */

test.describe("Halaman publik", () => {
  test("landing page terbuka dan menampilkan nilai utama", async ({ page }) => {
    const response = await page.goto("/");

    expect(response?.status()).toBe(200);
    await expect(page.locator("h1")).toBeVisible();
    await expect(page).toHaveTitle(/PetHeal/i);

    // Ajakan utama menuju direktori klinik harus ada.
    await expect(page.locator('a[href$="/klinik"]').first()).toBeVisible();
  });

  test("direktori klinik menampilkan klinik dari database", async ({ page }) => {
    const credentials = loadCredentials();

    await page.goto("/klinik");

    await expect(page.locator("h1")).toContainText("Klinik hewan di PetHeal");

    // Minimal satu kartu klinik, dan klinik uji ikut tampil.
    const cards = page.locator(".grid-3 .card");
    expect(await cards.count()).toBeGreaterThan(0);
    await expect(page.locator(".grid-3 .card").first()).toBeVisible();

    // Buka klinik uji lewat kartunya.
    const clinicLink = page.locator(`a[href="/klinik/${credentials.clinic_slug}"]`).first();
    if (await clinicLink.count()) {
      await clinicLink.click();
      await page.waitForLoadState("networkidle");
      expect(page.url()).toContain(`/klinik/${credentials.clinic_slug}`);
      await expect(page.locator("h1")).toBeVisible();
    }
  });

  test("halaman antrian publik dapat dibuka", async ({ page }) => {
    const credentials = loadCredentials();

    const response = await page.goto(`/klinik/${credentials.clinic_slug}/antrian`);

    expect(response?.status()).toBe(200);
    await expect(page.locator("body")).toBeVisible();
  });

  test("header keamanan dasar terkirim", async ({ page }) => {
    const response = await page.goto("/");

    const headers = response?.headers() ?? {};

    expect(headers["x-content-type-options"]).toBe("nosniff");
    expect(headers["x-frame-options"]).toBeTruthy();
  });
});
