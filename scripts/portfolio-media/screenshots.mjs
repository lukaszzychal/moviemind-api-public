// Checks every admin page and saves screenshots with sensitive values blurred.
// Usage: ADMIN_EMAIL=... ADMIN_PASSWORD=... node screenshots.mjs <output dir>
import { chromium } from 'playwright';
import fs from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://localhost:8000';
const OUT = process.argv[2];
fs.mkdirSync(OUT, { recursive: true });

const PAGES = [
  ['01-dashboard', '/admin'],
  ['02-jobs-dashboard', '/admin/jobs-dashboard'],
  ['03-movies', '/admin/movies'],
  ['04-movie-edit', 'FIRST_MOVIE_EDIT'],
  ['05-people', '/admin/people'],
  ['06-tv-series', '/admin/tv-series'],
  ['07-tv-shows', '/admin/tv-shows'],
  ['08-reports', '/admin/reports'],
  ['09-api-keys', '/admin/api-keys'],
  ['10-subscription-plans', '/admin/subscription-plans'],
  ['11-feature-flags', '/admin/features'],
  ['12-users', '/admin/users'],
  ['13-feedback', '/admin/application-feedback'],
  ['14-outgoing-webhooks', '/admin/outgoing-webhooks'],
  ['15-registered-webhooks', '/admin/registered-webhooks'],
  ['16-api-docs', '/api/doc'],
];

// Emails, API keys/tokens and long hex or base64-like secrets.
const SECRET = /[\w.+-]+@[\w-]+\.[\w.-]+|\b(?:sk|mm|pk|key)[-_][A-Za-z0-9_-]{6,}|\b[A-Za-z0-9_-]{32,}\b/g;

async function blurSecrets(page, extraSelectors = []) {
  await page.evaluate(({ source, extra }) => {
    const re = new RegExp(source, 'g');
    const style = 'filter: blur(6px); user-select: none;';
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const hits = [];
    while (walker.nextNode()) {
      const n = walker.currentNode;
      if (n.parentElement && !['SCRIPT', 'STYLE'].includes(n.parentElement.tagName) && re.test(n.nodeValue)) hits.push(n);
      re.lastIndex = 0;
    }
    for (const n of hits) {
      const span = document.createElement('span');
      span.innerHTML = n.nodeValue.replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]))
        .replace(re, m => `<span style="${style}">${m}</span>`);
      n.replaceWith(span);
    }
    for (const el of document.querySelectorAll('input, textarea')) {
      if (el.type === 'email' || el.type === 'password' || /key|token|secret|email|password/i.test(el.name + el.id) || re.test(el.value)) {
        el.style.cssText += style;
      }
      re.lastIndex = 0;
    }
    for (const sel of extra) document.querySelectorAll(sel).forEach(el => { el.style.cssText += style; });
    // Whole table columns whose header names a secret or personal value.
    for (const table of document.querySelectorAll('table')) {
      const heads = [...table.querySelectorAll('thead th')];
      heads.forEach((th, i) => {
        if (!/^(prefix|key|api key|token|secret|email|e-mail|ip|ip address)$/i.test(th.innerText.trim())) return;
        table.querySelectorAll('tbody tr').forEach(tr => { const td = tr.children[i]; if (td) td.style.cssText += style; });
      });
    }
  }, { source: SECRET.source, extra: extraSelectors });
}

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, locale: 'en-US' });
const page = await context.newPage();
const problems = [];
page.on('console', m => { if (m.type() === 'error') problems.push(`console on ${page.url()}: ${m.text().slice(0, 160)}`); });
page.on('pageerror', e => problems.push(`js error on ${page.url()}: ${e.message.slice(0, 160)}`));

await page.goto(`${BASE}/admin/login`);
await page.fill('input[type=email]', process.env.ADMIN_EMAIL);
await page.fill('input[type=password]', process.env.ADMIN_PASSWORD);
await page.click('button[type=submit]');
await page.waitForURL(`${BASE}/admin`, { timeout: 15000 });

const report = [];
for (const [name, path0] of PAGES) {
  let path = path0;
  if (path === 'FIRST_MOVIE_EDIT') {
    await page.goto(`${BASE}/admin/movies?tableSearch=Reloaded`, { waitUntil: "networkidle" });
    const href = await page.locator('a[href*="/admin/movies/"][href$="/edit"]').first().getAttribute('href');
    path = new URL(href, BASE).pathname;
  }
  const res = await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' });
  await page.waitForTimeout(1200);
  const status = res?.status();
  const bodyText = await page.locator('body').innerText();
  const broken = /Internal Server Error|Whoops, looks like|Server Error|404 \| Not Found|NOT FOUND/i.test(bodyText);
  report.push(`${status === 200 && !broken ? 'OK  ' : 'FAIL'} ${status} ${path}`);
  await blurSecrets(page, name === '09-api-keys' ? ['td:has(code)', '[class*="fi-ta-text"] code'] : []);
  await page.screenshot({ path: `${OUT}/${name}.png`, fullPage: false });
}
fs.writeFileSync(`${OUT}/check-report.txt`, [...report, '', ...problems].join('\n') + '\n');
console.log(report.join('\n'));
console.log(problems.length ? `\n${problems.length} browser errors:\n${problems.join('\n')}` : '\nno browser errors');
await browser.close();
