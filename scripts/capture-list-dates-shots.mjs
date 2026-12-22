/**
 * Capturas de los listados de partes y sanciones con su filtro por fechas:
 *
 *  · partes/partes-listado.png, sanciones/sanciones-listado.png (filtro oculto, como se abren)
 *  · partes/partes-filtro-fechas.png, sanciones/sanciones-filtro-fechas.png (filtro desplegado con «Última semana»)
 *
 * Necesita un servidor en SHOTS_BASE_URL con fixtures + tmp:seed-shots (ver skills/screenshots.md).
 */
import { chromium } from 'playwright';

const baseUrl = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8745';
const root    = process.env.SHOTS_OUT_ROOT ?? 'docs/manual/img';

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const page    = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'es-ES' })).newPage();

async function settle() {
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; }' });
    await page.mouse.move(700, 80); // sin filas ni botones resaltados
    await page.waitForTimeout(500);
}

await page.goto(`${baseUrl}/login`);
await page.fill('#username', 'admin');
await page.fill('#password', 'admin');
await page.click('button[type="submit"]');
await page.waitForLoadState('networkidle');
if (page.url().includes('/seleccion/centro')) {
    await page.click('button:has-text("IES Ada Lovelace")');
    await page.waitForLoadState('networkidle');
}

for (const list of ['partes', 'sanciones']) {
    await page.goto(`${baseUrl}/${list}`);
    await settle();
    await page.screenshot({ path: `${root}/${list}/${list}-listado.png` });

    await page.click('[data-live-action-param="toggleDates"]');
    await page.click('[data-live-range-param="last_week"]');
    await page.waitForFunction(() => document.querySelector('input[type="date"]')?.value !== '');
    await settle();
    // Solo la barra de filtros y las primeras filas: el resto es el listado de siempre.
    await page.screenshot({ path: `${root}/${list}/${list}-filtro-fechas.png`, clip: { x: 256, y: 176, width: 1024, height: 460 } });
}

await browser.close();
