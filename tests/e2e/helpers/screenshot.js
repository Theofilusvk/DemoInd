import fs from 'node:fs';
import path from 'node:path';

export const SCREENSHOT_DIR =
  process.env.PLAYWRIGHT_SCREENSHOT_DIR ||
  path.resolve(process.cwd(), '..', '..', 'Dokumentasi', 'Playwright_Screenshots');

export async function captureScreen(page, filename, opts = {}) {
  fs.mkdirSync(SCREENSHOT_DIR, { recursive: true });
  await page.waitForLoadState('load');
  await page.evaluate(() => document.fonts?.ready);

  // Wait briefly for skeleton pulse loaders to clear without hanging on Vite HMR WebSocket
  await page
    .waitForFunction(() => document.querySelectorAll('.animate-pulse').length === 0, {
      timeout: 5000,
    })
    .catch(() => {});

  // Dismiss any visible toast banners so UI screens stay unobstructed
  await page
    .evaluate(() => {
      document.querySelectorAll('[role="status"]').forEach((el) => {
        if (el.closest('.fixed')) el.style.display = 'none';
      });
    })
    .catch(() => {});

  await page.waitForTimeout(350);

  const outPath = path.join(SCREENSHOT_DIR, filename);
  await page.screenshot({
    path: outPath,
    fullPage: opts.fullPage ?? false,
  });
  return outPath;
}
