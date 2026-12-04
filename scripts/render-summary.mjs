import { existsSync } from 'node:fs';
import { pathToFileURL, fileURLToPath } from 'node:url';
if (!process.env.PLAYWRIGHT_BROWSERS_PATH && existsSync(fileURLToPath(new URL('../.playwright',import.meta.url)))) process.env.PLAYWRIGHT_BROWSERS_PATH = fileURLToPath(new URL('../.playwright', import.meta.url));
const { chromium } = await import('playwright');
const [input, output] = process.argv.slice(2);
if (!input || !output) throw new Error('Usage: node scripts/render-summary.mjs input.html output.jpg');
const browser = await chromium.launch({ headless: true });
try {
  const page = await browser.newPage({ viewport: { width: 1200, height: 900 }, deviceScaleFactor: 1 });
  await page.goto(pathToFileURL(input).href);
  await page.evaluate(() => Promise.all(Array.from(document.images).map(img => img.decode())));
  if (output.endsWith('.pdf')) {
    await page.pdf({ path: output, format: 'A4', printBackground: true, preferCSSPageSize: true });
  } else {
    await page.screenshot({ path: output, type: 'jpeg', quality: 68, fullPage: true });
  }
} finally { await browser.close(); }
