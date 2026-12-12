/**
 * Capturas del reparto del profesorado de guardia (Mis guardias › puestos y coberturas): las de la ficha de referencia rápida
 * (`mobile`, viewport de iPhone 13, en docs/cheatsheets/img/repartir-guardias-N.png) y las del manual (`desktop`, 1280×900, en
 * docs/manual/img/guardias/).
 *
 * Uso: `node scripts/capture-guard-roster-shots.mjs mobile|desktop|admin` (`admin`: solo las de administración, que no tocan datos).
 *
 * Necesita un servidor arrancado en SHOTS_BASE_URL (reloj de la demo fijado en un lunes, ver scripts/seed/README.md) con una BD
 * DESECHABLE con fixtures y `tmp:seed-shots` (los puestos habilitados y el histórico de la 2ª hora salen de esa siembra). El
 * recorrido **escribe** asignaciones, un aula sobrevenida y su historial: entre las dos pasadas hay que restaurar la BD (o borrar
 * guard_shift, guard_log_entry y guard_coverage). La pasada `desktop` deja hechas las asignaciones que enseñan las capturas de
 * administración (ficha de la ausencia con «Cubierta por», informe de guardias).
 */
import { chromium, devices } from 'playwright';
import { mkdirSync } from 'node:fs';

const mode    = process.argv[2] ?? 'mobile';
const baseUrl = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8744';
const mobile  = mode === 'mobile';
const teacherPart = mode !== 'admin';          // `admin`: solo las capturas de administración (repetirlas sin tocar los datos)
const outDir  = mobile ? 'docs/cheatsheets/img' : 'docs/manual/img/guardias';
mkdirSync(outDir, { recursive: true });

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const contextOptions = mobile
    ? { ...devices['iPhone 13'], locale: 'es-ES' }
    : { viewport: { width: 1280, height: 900 }, locale: 'es-ES' };

async function login(username, password) {
    const context = await browser.newContext(contextOptions);
    const page = await context.newPage();
    await page.goto(`${baseUrl}/login`);
    await page.fill('#username', username);
    await page.fill('#password', password);
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    if (page.url().includes('/seleccion/centro')) {
        await page.click('button:has-text("IES Ada Lovelace")');
        await page.waitForLoadState('networkidle');
    }
    return page;
}

// Sin la barra de depuración y, al recortar un bloque, sin la cabecera fija (si no, tapa la parte que queda bajo ella).
const hide = (page) => page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; } header.sticky { visibility: hidden !important; }' });
const settle = (page) => page.waitForTimeout(900);

// ── Profesorado con guardia: el reparto de la 2ª hora ────────────────────────────────────────────────────
if (teacherPart) {
    const page = await login('roberto.guerrero', 'ejemplo');
    await page.goto(`${baseUrl}/guardias`);
    await page.waitForLoadState('networkidle');
    await hide(page);

    const slot = (name) => page.locator('section', { hasText: name }).first().locator('[data-live-name-value="GuardSlotComponent"]').first();
    const comp = slot('2ª hora');
    const library = comp.locator('article', { hasText: 'Biblioteca' });
    // La ficha tiene 4 pasos (asignar, minutos, clase sobrevenida, historial); el manual, además, el estado inicial y los turnos.
    const sheetStep = { asignar: 1, minutos: 2, clase: 3, historial: 4 };
    const shot = async (key, locator = comp) => {
        if (mobile && !(key in sheetStep)) {
            return;
        }
        await hide(page);
        await locator.screenshot({ path: mobile ? `${outDir}/repartir-guardias-${sheetStep[key]}.png` : `${outDir}/guardias-reparto-${key}.png` });
    };

    // En el móvil cada paso recorta solo el bloque que explica (la tarjeta del puesto, el formulario, el historial); en el manual,
    // todo el reparto del tramo.
    const card    = mobile ? library : comp;
    const form    = mobile ? comp.locator('form').first() : comp;
    const history = mobile ? comp.locator('div.pt-1').last() : comp;

    await shot('tarjetas', card);

    // Asignar: el profesorado de guardia, de menos a más tiempo acumulado, con el recomendado primero.
    await library.getByRole('button', { name: /Asignar/ }).click();
    await settle(page);
    await shot('asignar', card);

    // Un toque asigna al recomendado (lo que falta: todo el tramo); después se ajustan los minutos.
    await library.locator('button:has-text("Recomendado")').first().click();
    await settle(page);
    await library.locator('ul button').first().click();
    await settle(page);
    await shot('minutos', card);

    // Turnos: 30 minutos para la primera persona y el resto para otra.
    await library.getByRole('button', { name: '30', exact: true }).click();
    await settle(page);
    await library.getByRole('button', { name: /Listo/ }).click();
    await settle(page);
    await library.getByRole('button', { name: /Añadir otra persona/ }).click();
    await settle(page);
    await library.locator('ul').last().locator('button:not([disabled])').first().click();
    await settle(page);
    await shot('turnos', card);

    // Una clase sobrevenida, sin ausencia registrada.
    await comp.getByRole('button', { name: /Cubrir una clase/ }).click();
    await settle(page);
    await comp.locator('input[data-model="classGroups"]').fill('1ºA, 1ºB');
    await comp.locator('input[data-model="classRoom"]').fill('A-3');
    await comp.locator('input[data-model="classNote"]').fill('Se ha ido a urgencias');
    await page.evaluate(() => document.activeElement?.blur());   // sin el anillo de foco del último campo
    await shot('clase', form);
    await comp.getByRole('button', { name: 'Añadir clase' }).click();
    await settle(page);

    // Historial.
    await comp.getByRole('button', { name: /Historial/ }).click();
    await settle(page);
    await shot('historial', history);

    if (!mobile) {
        // La clase de la actividad que dejó Pedro (1ª hora), para que la ficha de la ausencia enseñe quién la cubrió.
        const first = slot('1ª hora');
        await first.locator('article').first().getByRole('button', { name: /Asignar/ }).click();
        await settle(page);
        await first.locator('button:has-text("Recomendado")').first().click();
        await settle(page);
    }
    await page.context().close();
}

// ── Administración: catálogo, tramos, informe y ficha de la ausencia (solo en el manual) ─────────────────
if (!mobile) {   // (el modo `admin` usa la carpeta del manual, como `desktop`)
    const page = await login('admin', 'admin');
    await page.goto(`${baseUrl}/`);
    const reports = await page.$$eval('a[href*="/informes"]', (as) => as.map((a) => a.getAttribute('href')).find((h) => /\/centro\/[^/]+\/informes$/.test(h ?? '')));
    const centre = reports.split('/')[2];

    const full = async (path, file, wait = 'networkidle') => {
        await page.goto(`${baseUrl}${path}`);
        await page.waitForLoadState(wait);
        await hide(page);
        await page.screenshot({ path: `${outDir}/${file}` });
    };

    await full(`/centro/${centre}/puestos-guardia`, 'guardias-puestos-catalogo.png');

    // El editor de tramos con los puestos habilitados del tramo de la 2ª hora del lunes.
    await page.goto(`${baseUrl}/centro/${centre}/tramos-horarios`);
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: /2ª hora/ }).first().click();
    await page.waitForSelector('text=Puestos de guardia habilitados');
    await page.waitForTimeout(900);
    await hide(page);
    // Solo el panel de edición del tramo (en la página entera, los puestos quedan bajo el pliegue).
    await page.locator('form', { hasText: 'Puestos de guardia habilitados' }).first().screenshot({ path: `${outDir}/guardias-tramos-puestos.png` });

    await full(`/centro/${centre}/informes/guardias?from=2026-09-01&to=2026-10-31`, 'guardias-informe.png');

    // La ausencia de Pedro, con quién cubrió su actividad de la 1ª hora.
    await page.goto(`${baseUrl}/ausencias`);
    await page.waitForLoadState('networkidle');
    await page.locator('tr', { hasText: /Pedro/ }).locator('a[href^="/ausencias/"]').first().click();
    await page.waitForLoadState('networkidle');
    await hide(page);
    await page.screenshot({ path: `${outDir}/guardias-ausencia-cubierta.png` });
}

await browser.close();
console.log('Capturas guardadas en', outDir);
