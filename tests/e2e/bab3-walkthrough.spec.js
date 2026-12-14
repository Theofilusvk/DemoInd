import { expect, test } from '@playwright/test';
import { cleanupE2EUser, E2E_EMAIL, prepareE2EUser } from './helpers/artisan.js';
import { captureScreen } from './helpers/screenshot.js';
import { ensureStaticHtmlZipFixture } from './helpers/zipFixture.js';

async function loginAsUser(page, email, password) {
  await page.goto('/login');
  await expect(page.getByRole('heading', { name: 'Masuk ke akun Anda' })).toBeVisible();
  await page.locator('input[name="email"]').fill(email);
  await page.locator('input[name="password"]').fill(password);
  await page.locator('form button[type="submit"]').click();
  await expect(page).toHaveURL(/\/app/);
}

test.describe.serial('Alur Bab 3 DemoInd — Halaman Publik & Autentikasi', () => {
  test('01-04: Capture Landing Page, Panduan Stack, Login, dan Register', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('h1').first()).toBeVisible();
    await expect(page.getByText('Laravel').first()).toBeVisible();
    await captureScreen(page, '01_landing_page.png');

    await page.goto('/panduan');
    await expect(page.getByRole('heading', { name: 'Pusat Panduan DemoInd' })).toBeVisible();
    await captureScreen(page, '02_panduan_stack.png');

    await page.goto('/login');
    await expect(page.getByRole('heading', { name: 'Masuk ke akun Anda' })).toBeVisible();
    await captureScreen(page, '03_login_page.png');

    await page.goto('/register');
    await expect(page.getByRole('heading', { name: 'Buat akun DemoInd' })).toBeVisible();
    await captureScreen(page, '04_register_page.png');
  });
});

test.describe.serial('Alur Bab 3 DemoInd — Dashboard, Detail Aplikasi & Submission Wizard 5 Langkah', () => {
  let zipFixturePath;

  test.beforeAll(() => {
    zipFixturePath = ensureStaticHtmlZipFixture();
    prepareE2EUser();
  });

  test.afterAll(() => {
    cleanupE2EUser();
  });

  test('05 & 11: Capture Dashboard Deployment & Halaman Detail Aplikasi (Read-Only Akun Theo)', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'id-ID' });
    const page = await context.newPage();

    try {
      await loginAsUser(page, 'theo@demoind.test', 'password123');
      await expect(page.getByText('tes laravel-react', { exact: false }).first()).toBeVisible();
      await captureScreen(page, '05_dashboard_deployments.png');

      await page.goto('/app/applications/65');
      await expect(page.getByText('tes laravel-react', { exact: false }).first()).toBeVisible();
      await expect(page.getByText('Memuat daftar environment variables...')).toBeHidden();
      await expect(page.getByText('Memeriksa status runtime Docker server...')).toBeHidden();
      await captureScreen(page, '11_application_detail.png', { fullPage: true });
    } finally {
      await context.close();
    }
  });

  test('06-10: Jalankan Submission Wizard 5 Langkah (Info -> Stack -> Panduan -> Upload ZIP -> Env & Deploy)', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'id-ID' });
    const page = await context.newPage();

    try {
      await loginAsUser(page, E2E_EMAIL, 'password123');
      await page.goto('/app?tab=submission');

      // Langkah 1: Data Aplikasi
      await expect(page.getByRole('heading', { name: /Langkah 1: Data aplikasi/i })).toBeVisible();
      await page.locator('input[name="app_name"]').fill('Portal Katalog UMKM');
      await page
        .locator('#submission-app-description')
        .fill('Aplikasi etalase produk lokal UMKM berbasis web dengan panduan deployment DemoInd.');
      await expect(page.getByText('https://portal-katalog-umkm.domain.com')).toBeVisible();
      await expect(page.getByText('Tersedia', { exact: true })).toBeVisible();
      await captureScreen(page, '06_wizard_step1_info.png');
      await page.getByRole('button', { name: /Lanjut pilih stack/i }).click();

      // Langkah 2: Pilih Stack & View Laravel (capture Laravel + View Blade/Vue/React terlebih dahulu)
      await expect(page.getByRole('heading', { name: /Langkah 2: Pilih stack teknologi/i })).toBeVisible();
      await expect(page.getByText('Pilih View / Frontend Laravel')).toBeVisible();
      await captureScreen(page, '07_wizard_step2_stack.png', { fullPage: true });

      // Pilih Static HTML lalu lanjut ke Langkah 3
      await page.getByRole('radio', { name: /Static HTML/i }).click();
      await page.getByRole('button', { name: /Lanjut ke susunan folder/i }).click();

      // Langkah 3: Panduan Susunan Folder & Aturan Stack (tunggu data Static HTML selesai dimuat)
      await expect(page.getByRole('heading', { name: /Langkah 3: Aturan susunan arsip Static HTML/i })).toBeVisible();
      await expect(page.getByText('Struktur direktori acuan')).toBeVisible();
      await expect(page.getByText('*.html').first()).toBeVisible();
      await captureScreen(page, '08_wizard_step3_folder_guide.png', { fullPage: true });
      await page.getByRole('button', { name: /Lanjut ke upload & validasi/i }).click();

      // Langkah 4: Upload & Validasi Arsip ZIP (real backend extraction & rule validation)
      await expect(page.getByRole('heading', { name: /Langkah 4: Upload dan validasi arsip \.zip/i })).toBeVisible();
      await page.locator('input[type="file"]').setInputFiles(zipFixturePath);
      await expect(page.getByText('Validasi struktur lulus')).toBeVisible({ timeout: 25_000 });
      await captureScreen(page, '09_wizard_step4_upload_validate.png');
      await page.getByRole('button', { name: /^Lanjut$/i }).click();

      // Langkah 5: Konfigurasi Environment Variables & Docker Engine Deploy Panel
      await expect(page.getByText('Runtime: Docker Engine Server DemoInd')).toBeVisible();
      await captureScreen(page, '10_wizard_step5_env_deploy.png');
    } finally {
      await context.close();
    }
  });
});

test.describe.serial('Alur Bab 3 DemoInd — Portal Administrator', () => {
  test('12-14: Capture Admin Login, Dashboard Analitik & Kelola Akun', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'id-ID' });
    const page = await context.newPage();

    try {
      await page.goto('/admin/login');
      await expect(page.getByRole('heading', { name: 'Masuk Administrator' })).toBeVisible();
      await captureScreen(page, '12_admin_login.png');

      await page.locator('input[name="email"]').fill('admin@demoind.test');
      await page.locator('input[name="password"]').fill('admin123');
      await page.locator('form button[type="submit"]').click();

      await expect(page).toHaveURL(/\/admin$/);
      await expect(page.getByRole('heading', { name: 'Panel Administrator' })).toBeVisible();
      await expect(page.getByText('Total Pengguna')).toBeVisible();
      await captureScreen(page, '13_admin_dashboard.png');

      await page.goto('/admin/users');
      await expect(page.getByText('theo@demoind.test')).toBeVisible();
      await captureScreen(page, '14_admin_users.png');
    } finally {
      await context.close();
    }
  });
});
