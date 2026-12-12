/**
 * Capturas de la alerta de reincidencia de partes y de las herramientas de protección de datos (RGPD) del manual:
 *
 *  · centro/centro-ajustes-reincidencia.png — los dos ajustes de la alerta en Ajustes del centro (Notificaciones a familias)
 *  · alumnado/alumnado-exportar-datos.png   — la cabecera de la ficha de un estudiante con el botón «Exportar sus datos» (administración)
 *  · centro/centro-anonimizar.png           — la pantalla de anonimizar el alumnado de un curso ya terminado
 *
 * Necesita un servidor arrancado en SHOTS_BASE_URL con una BD DESECHABLE con fixtures (usuario `admin`/`admin`), el reloj de la demo
 * fijado en octubre de 2026 (scripts/seed/README.md) y un curso terminado que no sea el activo, llamado «2023-2024» y con
 * alumnado en un grupo (se crea aparte: la siembra de las capturas no lo incluye). Solo mira: no anonimiza ni descarga nada.
 */
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const baseUrl = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8744';
const root    = process.env.SHOTS_OUT_ROOT ?? 'docs/manual/img';
const oldYear = process.env.SHOTS_OLD_YEAR ?? '2023-2024';
for (const dir of ['centro', 'alumnado']) {
    mkdirSync(`${root}/${dir}`, { recursive: true });
}

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const page    = await (await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'es-ES' })).newPage();
const hide    = () => page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; }' });

async function open(path) {
    await page.goto(`${baseUrl}${path}`);
    await page.waitForLoadState('networkidle');
    await hide();
}

await open('/login');
await page.fill('#username', 'admin');
await page.fill('#password', 'admin');
await page.click('button[type="submit"]');
await page.waitForLoadState('networkidle');
if (page.url().includes('/seleccion/centro')) {
    await page.click('button:has-text("IES Ada Lovelace")');
    await page.waitForLoadState('networkidle');
}

const panel  = await page.$$eval('a', (as) => as.map((a) => a.getAttribute('href')).find((h) => /^\/centro\/[^/]+$/.test(h ?? '')));
const centre = panel.split('/')[2];

// Ajustes de la alerta de reincidencia (la tarjeta de la categoría «Notificaciones a familias»).
await open(`/centro/${centre}/ajustes`);
// Cada ajuste es una fila (li) de la lista de su categoría: se recortan las dos filas seguidas, la del número de partes y la de los días.
const rows = page.locator('li', { has: page.getByText('Partes que indican reincidencia', { exact: true }) });
const days = page.locator('li', { has: page.getByText('Días de la alerta de reincidencia', { exact: true }) });
await rows.scrollIntoViewIfNeeded();
const first  = await rows.boundingBox();
const second = await days.boundingBox();
const scrollY = await page.evaluate(() => window.scrollY);
await page.screenshot({
    path: `${root}/centro/centro-ajustes-reincidencia.png`,
    clip: { x: first.x, y: first.y + scrollY, width: first.width, height: second.y + second.height - first.y },
    fullPage: true,
});

// Ficha de un estudiante (la cabecera con los botones de acciones): se llega desde el listado de partes.
await open('/partes');
const student = await page.$$eval('a', (as) => as.map((a) => a.getAttribute('href')).find((h) => /^\/alumnado\/[0-9a-f-]{36}$/.test(h ?? '')));
await open(student);
await page.screenshot({ path: `${root}/alumnado/alumnado-exportar-datos.png`, clip: { x: 256, y: 100, width: 1024, height: 250 } });

// Anonimizar: el curso terminado de la lista de cursos académicos.
await open(`/centro/${centre}/cursos`);
await page.locator('li', { hasText: oldYear }).getByRole('link', { name: 'Anonimizar' }).click();
await page.waitForLoadState('networkidle');
await hide();
await page.screenshot({ path: `${root}/centro/centro-anonimizar.png`, fullPage: true });

await browser.close();
console.log('Listo.');
