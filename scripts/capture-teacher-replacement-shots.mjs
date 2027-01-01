/**
 * Captura la sustitución de un docente por otro (manual, capítulo «Preparar el curso académico»): el formulario «Sustituir», las
 * filas del listado que señalan quién sustituye a quién, la pantalla «Gestionar sustitución» y la confirmación al terminarla.
 *
 * Necesita un servidor ya arrancado en SHOTS_BASE_URL con los fixtures y `tmp:seed-shots` (ver skills/screenshots.md) y el id del
 * centro en SHOTS_CENTRE_ID. Añade a Alfonso Serrano al curso y registra la sustitución: ejecutar sobre una BD recién sembrada.
 */
import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const baseUrl  = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8744';
const centreId = process.env.SHOTS_CENTRE_ID;
const root     = `${process.env.SHOTS_OUT_ROOT ?? 'docs/manual/img'}/centro`;
const listUrl  = `${baseUrl}/centro/${centreId}/docentes-curso`;
// El listado pagina: esta búsqueda deja juntas las filas de Beatriz Alonso Serrano y de Alfonso Serrano, que la sustituye.
const bothUrl  = `${listUrl}?search=Serrano`;

mkdirSync(root, { recursive: true });

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const page    = await browser.newPage({ viewport: { width: 1280, height: 900 }, locale: 'es-ES' });
page.on('pageerror', (e) => console.log('PAGEERROR', e.message));

async function open(url) {
    await page.goto(url);
    await settle();
}

async function settle() {
    await page.waitForLoadState('networkidle');
    await page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; }' });
}

// Necesita las mismas variables de entorno que el servidor (DATABASE_URL…).
const seed = (step) => execFileSync('php', ['scripts/seed/seed-teacher-replacement.php', step], { stdio: 'inherit' });
seed('antes');

await page.goto(`${baseUrl}/login`);
await page.fill('#username', 'carmen.diaz');
await page.fill('#password', 'ejemplo');
await page.click('button[type="submit"]');
await page.waitForLoadState('networkidle');
if (page.url().includes('/seleccion/centro')) {
    await page.click('button:has-text("IES Ada Lovelace")');
    await page.waitForLoadState('networkidle');
}

await open(listUrl);
await page.fill('#teacher-username', 'alfonso.serrano');
await page.click('form:has(#teacher-username) button[type="submit"]');
await settle();

// El formulario, con la docente elegida en el buscador.
await open(bothUrl);
await page.locator('tr', { hasText: 'alfonso.serrano' }).getByRole('link', { name: 'Sustituir' }).click();
await settle();
const formUrl = page.url();
await page.click('.ts-control');
await page.keyboard.type('Alonso', { delay: 40 });
await page.locator('.ts-dropdown .option', { hasText: 'Alonso Serrano' }).first().click();
await page.fill('#replacement-starts-on', '2026-10-01');
await page.evaluate(() => document.activeElement.blur());
await page.screenshot({ path: `${root}/centro-docentes-sustituir.png` });

await page.click('main button[type="submit"]:has-text("Empezar la sustitución")');
await settle();
console.log('Aviso:', (await page.locator('body').innerText()).match(/Sustituye a .*acumulado\./)?.[0]);

// El listado: las filas de los dos.
await open(bothUrl);
await page.locator('[data-testid="replaced-by"]').scrollIntoViewIfNeeded();
await page.screenshot({ path: `${root}/centro-docentes-sustituciones.png` });

// La pantalla de la sustitución, con algo que ya no tiene y algo que se le asignó mientras tanto, y la confirmación al terminarla.
seed('despues');
await page.getByRole('link', { name: 'Gestionar sustitución' }).click();
await settle();
const manageUrl = page.url();
await page.screenshot({ path: `${root}/centro-docentes-gestionar-sustitucion.png`, fullPage: true });
await page.getByRole('button', { name: 'Terminar sustitución' }).click();
await page.waitForSelector('[role="dialog"]');
await page.waitForTimeout(300);
await page.screenshot({ path: `${root}/centro-docentes-terminar-sustitucion.png` });

// Comprobaciones: no se desborda en móvil y, al confirmar, deja de aparecer.
for (const width of [320, 390, 768]) {
    const mobile = await browser.newPage({ viewport: { width, height: 900 }, locale: 'es-ES', storageState: await page.context().storageState() });
    for (const url of [formUrl, manageUrl, bothUrl]) {
        await mobile.goto(url);
        await mobile.waitForLoadState('networkidle');
        if (process.env.SHOTS_CHECK_ROOT && url === manageUrl) {
            await mobile.screenshot({ path: `${process.env.SHOTS_CHECK_ROOT}/gestionar-${width}.png`, fullPage: true });
        }
        console.log(width, await mobile.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'px de desborde');
    }
    if (process.env.SHOTS_CHECK_ROOT) {
        await mobile.locator('[data-testid="replaced-by"]').scrollIntoViewIfNeeded();
        await mobile.screenshot({ path: `${process.env.SHOTS_CHECK_ROOT}/lista-${width}.png` });
    }
    await mobile.close();
}
await page.locator('[role="dialog"] button').last().click();
await settle();
console.log('Aviso:', (await page.locator('body').innerText()).match(/Sustitución terminada.*/)?.[0]);
console.log('Filas marcadas al terminar:', await page.locator('[data-testid="replaced-by"]').count());

await browser.close();
