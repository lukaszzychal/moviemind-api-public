// Screenshots of the public site (desktop 1440x900 @2x and phone 390x844 @3x), secrets blurred.
// Run after site-walkthrough.mjs, which creates the Polish description shown on the movie page.
// Usage: [SITE_URL=http://localhost:5173] node site-screenshots.mjs <output dir>
import { chromium } from 'playwright';
import fs from 'node:fs';
import { INIT } from './overlay.mjs';

const BASE = process.env.SITE_URL ?? 'http://localhost:5173';
const OUT = process.argv[2];
fs.mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch();
const errors = [];

async function session(options) {
  const context = await browser.newContext({ locale: 'en-US', ...options });
  await context.addInitScript(INIT);
  await context.addInitScript(() => localStorage.setItem('locale', 'en'));
  // The overlay's cursor is for the video only.
  await context.addInitScript(() => document.addEventListener('DOMContentLoaded', () => {
    const style = document.createElement('style');
    style.textContent = '#pf-cursor{display:none!important}';
    document.head.appendChild(style);
  }));
  const page = await context.newPage();
  page.on('pageerror', e => errors.push(e.message));
  // A movie outside any collection answers 404 on /collection; the page handles it.
  page.on('response', r => { if (r.status() >= 400 && r.url().includes('/api/') && !(r.status() === 404 && r.url().endsWith('/collection'))) errors.push(`${r.status()} ${r.url()}`); });
  return { context, page };
}

async function shot(page, name, path, prepare) {
  await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' });
  if (prepare) await prepare(page);
  await page.waitForTimeout(800);
  await page.screenshot({ path: `${OUT}/${name}.png` });
  console.log(name);
}

const desktop = await session({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
const d = desktop.page;
await shot(d, 'moviemind-app-01-home', '/');
await shot(d, 'moviemind-app-02-search', '/search?q=dark%20knight&type=movies');
await shot(d, 'moviemind-app-03-movie', '/movies/the-dark-knight-2008');
await shot(d, 'moviemind-app-04-movie-polish', '/movies/the-dark-knight-2008', async p => {
  const version = p.getByLabel('Description version');
  await version.selectOption(await version.locator('option', { hasText: 'pl-PL' }).first().getAttribute('value'));
});
await shot(d, 'moviemind-app-05-person', '/people/christopher-nolan');
await shot(d, 'moviemind-app-06-tv-series', '/tv-series/breaking-bad-2008');
await shot(d, 'moviemind-app-07-tv-show', '/tv-shows/top-gear-2002');
await shot(d, 'moviemind-app-08-compare', '/compare', async p => {
  const form = p.locator('form');
  await form.getByPlaceholder('First slug').fill('inception-2010');
  await form.getByPlaceholder('Second slug').fill('interstellar-2014');
  await form.getByRole('button', { name: 'Compare' }).click();
  await p.waitForLoadState('networkidle');
});
await shot(d, 'moviemind-app-09-generate', '/generate?entity_type=MOVIE&slug=the-dark-knight-2008', async p => {
  const form = p.locator('form');
  await form.locator('select').nth(1).selectOption('pl-PL');
  await form.getByRole('checkbox').check();
  await form.getByRole('button', { name: 'Get Demo Key' }).click();
  await p.waitForLoadState('networkidle');
});
await shot(d, 'moviemind-app-10-feedback', '/feedback');
await desktop.context.close();

const phone = await session({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, isMobile: true, hasTouch: true });
await shot(phone.page, 'moviemind-app-11-mobile-home', '/');
await shot(phone.page, 'moviemind-app-12-mobile-movie', '/movies/the-dark-knight-2008');
await phone.context.close();

await browser.close();
if (errors.length) { console.error('Errors:', errors); process.exit(1); }
