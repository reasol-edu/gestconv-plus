/**
 * Captura las pantallas de los destinos de expulsión para el manual (escritorio 1280×900) y las fichas/presentación (móvil 390 px):
 *  · expulsiones/expulsiones-pantalla.png    — la pantalla del destino de quien lo atiende (esperados, uno que ha llegado y uno ausente)
 *  · expulsiones/expulsiones-tareas.png      — la tarjeta con el panel de tareas y observaciones abierto
 *  · docs/cheatsheets/img/atender-expulsados-1..4.png — las imágenes móviles (390 px) de la ficha rápida
 *  · expulsiones/parte-destino.png           — el bloque «Expulsión del aula» del formulario del parte con los destinos
 *  · expulsiones/parte-estado.png            — la ficha del parte con dónde está el alumno
 *  · expulsiones/alumno-atencion.png         — la tarjeta «Atención en destinos de expulsión» de la ficha del alumno
 *  · expulsiones/informe-expulsados.png      — el informe de ocupación
 *  · expulsiones/centro-puestos-destino.png  — la ficha de un puesto con la casilla de destino de expulsión
 *  · expulsiones/centro-medida-destino.png   — la ficha de una medida de sanción con su destino
 *
 * Necesita un servidor ya arrancado en SHOTS_BASE_URL con una BD DESECHABLE con fixtures, tmp:seed-shots y scripts/seed/seed-referrals.php
 * (ver scripts/seed/README.md) y el reloj fijado con scripts/seed/router-clock.php (lunes 2026-10-05 09:30). No modifica datos.
 * Variables: SHOTS_REPORT_ID (un parte de hoy con visita «presente»), SHOTS_STUDENT_ID (su alumno), SHOTS_CENTRE_ID.
 */
import { chromium, devices } from 'playwright';
import { mkdirSync } from 'node:fs';

const baseUrl   = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8744';
const root      = process.env.SHOTS_OUT_ROOT ?? 'docs/manual/img';
const reportId  = process.env.SHOTS_REPORT_ID;
const studentId = process.env.SHOTS_STUDENT_ID;
const centreId  = process.env.SHOTS_CENTRE_ID;
if (!reportId || !studentId || !centreId) {
    throw new Error('Faltan SHOTS_REPORT_ID, SHOTS_STUDENT_ID o SHOTS_CENTRE_ID');
}
const out = `${root}/expulsiones`;
mkdirSync(out, { recursive: true });

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const hide = (page) => page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; }' });

async function login(page, username, password) {
    await page.goto(`${baseUrl}/login`);
    await page.fill('#username', username);
    await page.fill('#password', password);
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    if (page.url().includes('/seleccion/centro')) {
        await page.click('button:has-text("IES Ada Lovelace")');
        await page.waitForLoadState('networkidle');
    }
}

async function goto(page, path) {
    await page.goto(`${baseUrl}${path}`);
    await page.waitForLoadState('networkidle');
    await hide(page);
    await page.evaluate(() => document.activeElement?.blur());
}

async function newPage(opts = {}) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'es-ES', ...opts });
    return ctx.newPage();
}

// ── Quien atiende el destino ─────────────────────────────────────────────────────────────────────
const guard = await newPage();
await login(guard, 'roberto.guerrero', 'ejemplo');
await goto(guard, '/expulsiones');
await guard.screenshot({ path: `${out}/expulsiones-pantalla.png` });

// El panel de tareas de la primera tarjeta que lo tenga (la del alumno que ya ha llegado).
await guard.getByRole('button', { name: /Tareas y notas/ }).first().click();
await guard.waitForTimeout(900);
await guard.locator('li, article').filter({ has: guard.getByRole('button', { name: /Guardar/ }) }).first().scrollIntoViewIfNeeded();
await guard.screenshot({ path: `${out}/expulsiones-tareas.png` });
await guard.getByRole('button', { name: /Tareas y notas/ }).first().click();
await guard.waitForTimeout(600);

// El mismo aspecto en el móvil (y las imágenes de la ficha rápida, docs/cheatsheets/img/atender-expulsados-N.png).
const sheetOut = process.env.SHOTS_CHEATSHEET_ROOT ?? 'docs/cheatsheets/img';
const phone = await newPage({ ...devices['iPhone 13'], viewport: { width: 390, height: 760 }, deviceScaleFactor: 2 });
await login(phone, 'roberto.guerrero', 'ejemplo');
await goto(phone, '/expulsiones');
await phone.screenshot({ path: `${sheetOut}/atender-expulsados-1.png` });

// Una tarjeta con el alumno ya presente: Sale, Tareas y notas, Cambiar de destino.
const present = phone.locator('article, li').filter({ hasText: 'Está aquí' }).first();
await present.scrollIntoViewIfNeeded();
await present.screenshot({ path: `${sheetOut}/atender-expulsados-2.png` });

await present.getByRole('button', { name: /Tareas y notas/ }).click();
await phone.waitForTimeout(900);
await present.screenshot({ path: `${sheetOut}/atender-expulsados-3.png` });
await present.getByRole('button', { name: /Tareas y notas/ }).click();
await phone.waitForTimeout(600);

await phone.getByRole('button', { name: /Añadir alumno/ }).click();
await phone.waitForTimeout(500);
await phone.fill('#referral-add-q', 'Gar');
await phone.waitForTimeout(1500);
await phone.locator('#referral-add-q').evaluate((el) => el.scrollIntoView({ block: 'start' }));
await phone.evaluate(() => window.scrollBy(0, -140));
await phone.waitForTimeout(300);
await phone.screenshot({ path: `${sheetOut}/atender-expulsados-4.png` });

// ── El parte: la pregunta del destino ───────────────────────────────────────────────────────────
await goto(guard, '/partes/nuevo');
await guard.locator('input[name="expelled_from_class"][value="yes"]').check({ force: true });
await guard.waitForTimeout(500);
const block = guard.locator('[data-controller="incident-expulsion"]');
await block.scrollIntoViewIfNeeded();
await block.screenshot({ path: `${out}/parte-destino.png` });

// ── Dirección: el parte con su estado, la ficha del alumno, el informe y los catálogos ──────────
const manager = await newPage();
await login(manager, 'carmen.diaz', 'ejemplo');

await goto(manager, `/partes/${reportId}`);
const status = manager.locator('[data-testid="referral-status"]');
await status.scrollIntoViewIfNeeded();
await manager.screenshot({ path: `${out}/parte-estado.png` });

await goto(manager, `/alumnado/${studentId}`);
const card = manager.locator('[data-testid="student-referrals"]');
await card.scrollIntoViewIfNeeded();
await card.screenshot({ path: `${out}/alumno-atencion.png` });

await goto(manager, `/centro/${centreId}/informes/expulsados?from=2026-09-15&to=2026-10-05`);
await manager.screenshot({ path: `${out}/informe-expulsados.png` });

// Los catálogos son del administrador global.
const admin = await newPage();
await login(admin, 'admin', 'admin');
await goto(admin, `/centro/${centreId}/puestos-guardia`);
const post = admin.locator(`a[href^="/centro/${centreId}/puestos-guardia/"][href$="/editar"]`).first();
await post.click();
await admin.waitForLoadState('networkidle');
await hide(admin);
await admin.screenshot({ path: `${out}/centro-puestos-destino.png` });

await goto(admin, `/centro/${centreId}/sanciones/medidas`);
const measure = admin.locator(`a[href^="/centro/${centreId}/sanciones/medidas/"][href$="/editar"]`).filter({ hasText: /./ }).first();
await measure.click();
await admin.waitForLoadState('networkidle');
await hide(admin);
await admin.screenshot({ path: `${out}/centro-medida-destino.png` });

await browser.close();
