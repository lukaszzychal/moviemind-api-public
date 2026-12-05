// Admin panel walkthrough with a visible cursor, click markers, captions and real actions.
// Secrets are blurred from the first frame. Usage:
//   ADMIN_EMAIL=... ADMIN_PASSWORD=... [CAPTIONS=en|pl] node walkthrough.mjs <output dir>
import { chromium } from 'playwright';
import fs from 'node:fs';

const BASE = process.env.BASE_URL ?? 'http://localhost:8000';
const OUT = process.argv[2];
const LANG = process.env.CAPTIONS === 'pl' ? 'pl' : 'en';
fs.mkdirSync(OUT, { recursive: true });

const T = {
  login: ['Logowanie do panelu administracyjnego (Laravel + Filament)', 'Signing in to the admin panel (Laravel + Filament)'],
  dashboard: ['Pulpit: stan systemu, liczba treści, zgłoszenia i zadania AI', 'Dashboard: system status, content counts, reports and AI jobs'],
  movies: ['Katalog filmów: wyszukiwanie, edycja, generowanie opisów AI', 'Movie catalogue: search, edit and generate AI descriptions'],
  generate: ['Generowanie opisu AI: wybór języka i stylu', 'Generating an AI description: language and style'],
  queued: ['Zadanie trafia do kolejki i jest przetwarzane w tle (Redis + Horizon)', 'The job is queued and processed in the background (Redis + Horizon)'],
  jobs: ['Jobs Dashboard: status każdego zadania AI na żywo', 'Jobs Dashboard: live status of every AI job'],
  result: ['Gotowy opis zapisany przy filmie (język, styl, model)', 'The finished description is stored with the movie (language, style, model)'],
  reports: ['Moderacja: zgłoszenie błędu w opisie i ponowne wygenerowanie', 'Moderation: a reported description is verified and regenerated'],
  feedback: ['Opinie użytkowników: przegląd i zmiana statusu', 'User feedback: review and change the status'],
  flags: ['Feature flags: włączanie funkcji bez wdrożenia', 'Feature flags: switch features on without a deploy'],
  keys: ['Klucze API z planami i limitami (Free, Pro, Enterprise)', 'API keys with plans and limits (Free, Pro, Enterprise)'],
  newKey: ['Nowy klucz jest pokazywany tylko raz (tu zamazany)', 'A new key is shown only once (blurred here)'],
  docs: ['Publiczna dokumentacja OpenAPI (Swagger UI)', 'Public OpenAPI documentation (Swagger UI)'],
};
const t = key => T[key][LANG === 'en' ? 1 : 0];

// Installed in every page: blurs secrets, draws a cursor and click markers.
const INIT = () => {
  const re = /[\w.+-]+@[\w-]+\.[\w.-]+|\b(?:sk|mm|pk|key)[-_][A-Za-z0-9_-]{6,}|\b[A-Za-z0-9_-]{32,}\b/;
  const blur = 'blur(6px)';
  const columns = /^(prefix|key|api key|token|secret|email|e-mail|ip|ip address)$/i;
  // Only write when needed, so observing style changes does not loop.
  const set = el => { if (el.style.filter !== blur) el.style.filter = blur; };
  const apply = () => {
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const el = walker.currentNode.parentElement;
      if (el && !el.closest('#pf-caption') && re.test(walker.currentNode.nodeValue)) set(el);
    }
    document.querySelectorAll('input, textarea').forEach(el => {
      if (el.type === 'email' || el.type === 'password' || /key|token|secret|email|password/i.test(el.name + el.id) || re.test(el.value)) set(el);
    });
    document.querySelectorAll('table').forEach(table => {
      [...table.querySelectorAll('thead th')].forEach((th, i) => {
        if (columns.test(th.innerText.trim())) table.querySelectorAll('tbody tr').forEach(tr => { if (tr.children[i]) set(tr.children[i]); });
      });
    });
  };
  const start = () => {
    const css = document.createElement('style');
    css.textContent = `
      #pf-cursor{position:fixed;z-index:2147483647;width:22px;height:22px;margin:-3px 0 0 -3px;pointer-events:none;
        background:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><path d='M3 2l7 19 2.5-7.5L20 11z' fill='black' stroke='white' stroke-width='1.5'/></svg>") no-repeat;}
      .pf-click{position:fixed;z-index:2147483646;width:44px;height:44px;margin:-22px 0 0 -22px;border-radius:50%;
        border:3px solid rgba(245,158,11,.95);background:rgba(245,158,11,.25);pointer-events:none;animation:pf 700ms ease-out forwards}
      @keyframes pf{from{transform:scale(.3);opacity:1}to{transform:scale(1.5);opacity:0}}
      #pf-caption{position:fixed;z-index:2147483645;left:50%;bottom:28px;transform:translateX(-50%);max-width:80%;
        padding:12px 22px;border-radius:12px;background:rgba(17,24,39,.88);color:#fff;font:600 20px/1.35 system-ui,sans-serif;
        box-shadow:0 8px 24px rgba(0,0,0,.25);pointer-events:none}`;
    document.head.appendChild(css);
    const cursor = document.createElement('div');
    cursor.id = 'pf-cursor';
    const pos = JSON.parse(sessionStorage.getItem('pf-pos') || '[720,450]');
    cursor.style.left = pos[0] + 'px'; cursor.style.top = pos[1] + 'px';
    document.body.appendChild(cursor);
    document.addEventListener('mousemove', e => {
      cursor.style.left = e.clientX + 'px'; cursor.style.top = e.clientY + 'px';
      sessionStorage.setItem('pf-pos', JSON.stringify([e.clientX, e.clientY]));
    }, true);
    document.addEventListener('mousedown', e => {
      const ring = document.createElement('div'); ring.className = 'pf-click';
      ring.style.left = e.clientX + 'px'; ring.style.top = e.clientY + 'px';
      document.body.appendChild(ring); setTimeout(() => ring.remove(), 800);
    }, true);
    const text = sessionStorage.getItem('pf-caption');
    if (text) window.__pfCaption(text);
    apply();
    new MutationObserver(apply).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['style', 'class', 'value'] });
  };
  window.__pfCaption = text => {
    sessionStorage.setItem('pf-caption', text);
    let box = document.getElementById('pf-caption');
    if (!box) { box = document.createElement('div'); box.id = 'pf-caption'; document.body.appendChild(box); }
    box.textContent = text;
  };
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
};

const browser = await chromium.launch();
const context = await browser.newContext({
  viewport: { width: 1440, height: 900 },
  recordVideo: { dir: OUT, size: { width: 1440, height: 900 } },
  locale: 'en-US',
});
await context.addInitScript(INIT);
const page = await context.newPage();
const pause = ms => page.waitForTimeout(ms);
// Navigation may still be settling: retry until the page's script context is stable.
const caption = async key => {
  for (let i = 0; i < 10; i++) {
    try { await page.waitForLoadState('networkidle'); await page.evaluate(text => window.__pfCaption(text), t(key)); break; }
    catch { await pause(400); }
  }
  await pause(600);
};
const visit = async path => { await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle' }); await pause(1200); };
const scroll = async (y, ms = 1800) => { for (let i = 0; i < 10; i++) { await page.mouse.wheel(0, y / 10); await pause(60); } await pause(ms); };

let mouse = [720, 450];
async function moveTo(locator) {
  await locator.scrollIntoViewIfNeeded();
  const b = await locator.boundingBox();
  const x = b.x + b.width / 2, y = b.y + b.height / 2;
  await page.mouse.move(x, y, { steps: 30 });
  mouse = [x, y];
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

// 1. Login
await visit('/admin/login');
await caption('login');
await pause(1200);
await type(page.locator('input[type=email]'), process.env.ADMIN_EMAIL);
await type(page.locator('input[type=password]'), process.env.ADMIN_PASSWORD);
await click(page.locator('button[type=submit]'), 0);
await page.waitForURL(`${BASE}/admin`); await page.waitForLoadState('networkidle');

// 2. Dashboard
await caption('dashboard');
await pause(3500); await scroll(650, 2800); await scroll(-650, 1000);

// 3. Generate an AI description for a movie without one
await click(page.getByRole('link', { name: 'Movies' }).first(), 0);
await page.waitForLoadState('networkidle'); await caption('movies'); await pause(2500);
await type(page.getByPlaceholder('Search').first(), 'Reloaded');
await pause(1800);
await caption('generate');
await click(page.getByRole('button', { name: 'Generate AI' }).first(), 1800);
const dialog = page.getByRole('dialog').last();
await click(dialog.locator('select').first(), 600);
await dialog.locator('select').first().selectOption('pl-PL'); await pause(900);
await click(dialog.locator('select').nth(1), 600);
await dialog.locator('select').nth(1).selectOption('modern'); await pause(900);
await click(dialog.getByRole('button', { name: 'Submit' }), 1500);
await caption('queued'); await pause(3500);

// 4. Jobs dashboard until the job is done
await click(page.getByRole('link', { name: 'Jobs Dashboard' }).first(), 0);
await page.waitForLoadState('networkidle'); await caption('jobs'); await pause(2000);
await scroll(900, 3500);
await page.reload({ waitUntil: 'networkidle' }); await pause(1000); await scroll(900, 3500);

// 5. The new description on the movie page
await visit('/admin/movies');
await type(page.getByPlaceholder('Search').first(), 'Reloaded');
await click(page.getByRole('link', { name: 'Edit' }).first(), 0);
await page.waitForLoadState('networkidle'); await caption('result'); await pause(1500);
await scroll(650, 4500); await scroll(-650, 800);

// 6. Moderation: verify a reported description
await click(page.getByRole('link', { name: 'Reports' }).first(), 0);
await page.waitForLoadState('networkidle'); await caption('reports'); await pause(2500);
await click(page.getByRole('button', { name: 'Verify & Regenerate' }).first(), 1800);
await click(page.getByRole('dialog').last().getByRole('button', { name: 'Confirm' }), 3500);

// 7. Feedback: mark as read
await click(page.getByRole('link', { name: 'Application feedback' }).first(), 0);
await page.waitForLoadState('networkidle'); await caption('feedback'); await pause(2500);
await click(page.getByRole('link', { name: 'Edit' }).first(), 0);
await page.waitForLoadState('networkidle'); await pause(1500);
await click(page.locator('select').first(), 600);
await page.locator('select').first().selectOption({ label: 'Read' }); await pause(1000);
await click(page.getByRole('button', { name: 'Save changes' }), 3000);

// 8. Feature flags: switch one on
await click(page.getByRole('link', { name: 'Feature Flags' }).first(), 0);
await page.waitForLoadState('networkidle'); await caption('flags'); await pause(2500);
await click(page.getByRole('switch').nth(1), 3000);

// 9. API keys: create a key
await click(page.getByRole('link', { name: /^api keys$/i }).first(), 0);
await page.waitForLoadState('networkidle'); await caption('keys'); await pause(3000);
await click(page.getByRole('link', { name: /New api key/i }), 0);
await page.waitForLoadState('networkidle'); await pause(1200);
await type(page.getByLabel('Name').first(), 'Portfolio demo');
await click(page.locator('select').first(), 600);
await page.locator('select').first().selectOption({ label: 'Pro' }).catch(() => {}); await pause(1000);
await click(page.getByRole('button', { name: /^Create$/ }), 1500);
await caption('newKey'); await pause(4500);

// 10. API docs
await visit('/api/doc');
await caption('docs'); await pause(2500); await scroll(900, 3000);

const video = page.video();
await context.close();
await browser.close();
fs.renameSync(await video.path(), `${OUT}/admin-walkthrough-${LANG}.webm`);
console.log(`${OUT}/admin-walkthrough-${LANG}.webm`);
