// Renders favicon.svg to the PNG sizes in frontend/public. Usage: node favicon-png.mjs <svg> <out dir>
import { chromium } from 'playwright';
import fs from 'node:fs';
const [svgPath, out] = process.argv.slice(2);
const svg = fs.readFileSync(svgPath, 'utf8');
const browser = await chromium.launch();
const page = await browser.newPage();
const render = async (size, file, bg) => {
  await page.setViewportSize({ width: size, height: size });
  await page.setContent(`<html><body style="margin:0;background:${bg}">${(page.svgOverride ? svg.replace(/rx="14"/, "rx=\"0\"") : svg).replace('<svg ', `<svg width="${size}" height="${size}" `)}</body></html>`);
  await page.screenshot({ path: `${out}/${file}`, omitBackground: bg === 'transparent' });
};
await render(32, 'icon-32.png', 'transparent');
await render(16, 'icon-16.png', 'transparent');
await render(512, 'preview-512.png', 'transparent');
// iOS draws its own rounded corners and dislikes transparency.
page.svgOverride = true; await render(180, 'apple-touch-icon.png', '#3730a3');
await browser.close();
