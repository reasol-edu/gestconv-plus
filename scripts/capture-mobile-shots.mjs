/**
 * Capturas de la aplicación en el móvil para el manual (capítulo «Usar la aplicación», sección «Cómo se ve en el móvil»),
 * a 390 px de ancho, el de un móvil corriente: la pantalla de inicio, el listado de partes, el nuevo parte (con la barra de
 * envío fija abajo) y «Quién está fuera». Se combinan en una sola imagen apaisada, movil/movil-pantallas.png: cuatro
 * capturas verticales sueltas serían demasiado altas para el PDF del manual (ver skills/screenshots.md).
 *
 * Necesita un servidor arrancado en SHOTS_BASE_URL (con el reloj fijado al lunes de la demo, ver scripts/seed/README.md) y
 * una BD DESECHABLE con fixtures, `tmp:seed-shots` y `tmp:seed-exits`. Solo lee datos. Falla si alguna de las pantallas se
 * sale por la derecha (desborde horizontal).
 */
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const baseUrl = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8745';
const outDir  = `${process.env.SHOTS_OUT_ROOT ?? 'docs/manual/img'}/movil`;
mkdirSync(outDir, { recursive: true });

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const context = await browser.newContext({
    viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'es-ES',
});
const page = await context.newPage();

async function open(path) {
    await page.goto(`${baseUrl}${path}`);
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; }' });
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    if (overflow > 0) {
        throw new Error(`${path} se sale ${overflow} px por la derecha a 390 px`);
    }
}

await page.goto(`${baseUrl}/login`);
await page.fill('#username', 'beatriz.alonso');
await page.fill('#password', 'ejemplo');
await page.click('button[type="submit"]');
await page.waitForLoadState('networkidle');
if (page.url().includes('/seleccion/centro')) {
    await page.click('button:has-text("IES Ada Lovelace")');
    await page.waitForLoadState('networkidle');
}

const shots = [];

await open('/');
shots.push(await page.screenshot());

await open('/partes');
shots.push(await page.screenshot());

// El nuevo parte desplazado a mitad del formulario: la barra de envío queda fija abajo.
await open('/partes/nuevo');
await page.locator('text=Conductas').first().scrollIntoViewIfNeeded();
await page.evaluate(() => window.scrollBy(0, 160));
shots.push(await page.screenshot());

await open('/salidas');
shots.push(await page.screenshot());

// Las cuatro, una al lado de otra, en una sola imagen de 1280 px de ancho.
const sheet = await browser.newPage({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1 });
const images = shots.map((png) => `<img src="data:image/png;base64,${png.toString('base64')}">`).join('');
await sheet.setContent(`<!doctype html><style>
    body { margin: 0; background: #fff; }
    #sheet { display: flex; gap: 24px; justify-content: center; padding: 24px; }
    img { width: 284px; border: 1px solid #d1d5db; border-radius: 22px; box-shadow: 0 4px 14px rgb(0 0 0 / .08); }
</style><div id="sheet">${images}</div>`);
await sheet.waitForLoadState('load');
await sheet.locator('#sheet').screenshot({ path: `${outDir}/movil-pantallas.png` });

await browser.close();
console.log('Captura de móvil guardada en', `${outDir}/movil-pantallas.png`);
