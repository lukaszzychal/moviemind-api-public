// Public site walkthrough (Vue SPA) with a visible cursor, click markers, English captions
// and a real AI generation through the public demo key. The demo key and job IDs are blurred.
// Usage: [SITE_URL=http://localhost:5173] node site-walkthrough.mjs <output dir>
import { chromium } from 'playwright';
import fs from 'node:fs';
import { INIT } from './overlay.mjs';

const BASE = process.env.SITE_URL ?? 'http://localhost:5173';
const OUT = process.argv[2];
fs.mkdirSync(OUT, { recursive: true });

const CAPTIONS = {
  home: 'MovieMind: AI-written descriptions of movies, people and TV',
  search: 'Search checks the local catalogue first, then TMDb',
  movie: 'Movie page: AI description, cast and collection',
  person: 'Person page: an AI-written biography and filmography',
  generate: 'Request a new description: language and style',
  demoKey: 'A public, rate-limited demo API key (blurred here)',
  queued: 'The request is queued and handled in the background (Redis + Horizon)',
  job: 'The job status updates live until the text is ready',
  result: 'The new Polish description sits next to the English one',
  compare: 'Compare two titles side by side',
  tv: 'TV series and shows work the same way',
  i18n: 'The interface is available in English, Polish and German',
};

const browser = await chromium.launch();
const context = await browser.newContext({
  viewport: { width: 1440, height: 900 },
  recordVideo: { dir: OUT, size: { width: 1440, height: 900 } },
  locale: 'en-US',
});
await context.addInitScript(INIT);
await context.addInitScript(() => { if (!localStorage.getItem('locale')) localStorage.setItem('locale', 'en'); });
const page = await context.newPage();
const pause = ms => page.waitForTimeout(ms);
const caption = async key => {
  for (let i = 0; i < 10; i++) {
    try { await page.waitForLoadState('networkidle'); await page.evaluate(text => window.__pfCaption(text), CAPTIONS[key]); break; }
    catch { await pause(400); }
  }
  await pause(600);
};
const scroll = async (y, ms = 1800) => { for (let i = 0; i < 10; i++) { await page.mouse.wheel(0, y / 10); await pause(60); } await pause(ms); };
async function moveTo(locator) {
  await locator.scrollIntoViewIfNeeded();
  const b = await locator.boundingBox();
  await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 30 });
  await pause(450);
}
async function click(locator, after = 1500) {
  await moveTo(locator);
  await page.mouse.down(); await pause(120); await page.mouse.up();
  await pause(after);
}
async function type(locator, text) {
  await click(locator, 300);
  await locator.pressSequentially(text, { delay: 90 });
  await pause(700);
}
async function choose(locator, option) {
  await click(locator, 500);
  await locator.selectOption(option);
  await pause(900);
}

// 1. Home and search
await page.goto(BASE, { waitUntil: 'networkidle' }); await pause(800);
await caption('home'); await pause(2500);
await type(page.getByPlaceholder(/Search movies/), 'dark knight');
await click(page.getByRole('button', { name: 'Search' }).last(), 0);
await page.waitForURL(/\/search/); await caption('search'); await pause(2500);
await scroll(600, 1500); await scroll(-600, 800);

// 2. Movie and person pages
await click(page.getByText('The Dark Knight', { exact: true }).first(), 0);
await page.waitForURL(/\/movies\//); await caption('movie'); await pause(4000);
await click(page.getByRole('link', { name: /Christopher Nolan/ }).first(), 0);
await page.waitForURL(/\/people\//); await caption('person'); await pause(3000);
await scroll(500, 2500); await scroll(-500, 600);
await page.goBack({ waitUntil: 'networkidle' }); await pause(1200);

// 3. Generate a Polish description with the demo key
await click(page.getByRole('button', { name: 'Generate description' }), 0);
await page.waitForURL(/\/generate/); await caption('generate'); await pause(1500);
const form = page.locator('form');
await choose(form.locator('select').nth(1), 'pl-PL');
await choose(form.locator('select').nth(2), 'modern');
await caption('demoKey');
await click(form.getByRole('checkbox'), 800);
await click(form.getByRole('button', { name: 'Get Demo Key' }), 2500);
await click(form.getByRole('button', { name: /Queue generation/ }), 0);

// 4. The app opens the job page; its status updates until DONE, then open the movie
await page.waitForURL(/\/jobs\//); await caption('queued'); await pause(2500);
await caption('job');
const view = page.getByRole('button', { name: /^View/ });
await view.waitFor({ timeout: 120000 }); await pause(2500);
await click(view, 0);
await page.waitForURL(/\/movies\//); await caption('result'); await pause(1500);
const version = page.getByLabel('Description version');
const polish = await version.locator('option', { hasText: 'pl-PL' }).first().getAttribute('value');
await choose(version, polish); await pause(4500);

// 5. Compare two movies
await click(page.getByRole('link', { name: 'Compare' }).first(), 0);
await page.waitForURL(/\/compare/); await caption('compare'); await pause(1200);
const cmp = page.locator('form');
await type(cmp.getByPlaceholder('First slug'), 'inception-2010');
await type(cmp.getByPlaceholder('Second slug'), 'interstellar-2014');
await click(cmp.getByRole('button', { name: 'Compare' }), 2500);
await scroll(700, 3500); await scroll(-700, 800);

// 6. A TV series and the language switch
await page.goto(`${BASE}/tv-series/breaking-bad-2008`, { waitUntil: 'networkidle' }); await pause(800);
await caption('tv'); await pause(3500);
await caption('i18n');
await choose(page.locator('nav select').first(), 'pl'); await pause(4000);
await choose(page.locator('nav select').first(), 'en'); await pause(1500);

await context.close();
await browser.close();
const video = fs.readdirSync(OUT).filter(f => f.endsWith('.webm')).map(f => `${OUT}/${f}`).sort((a, b) => fs.statSync(b).mtimeMs - fs.statSync(a).mtimeMs)[0];
fs.renameSync(video, `${OUT}/site-walkthrough.webm`);
console.log(`${OUT}/site-walkthrough.webm`);
