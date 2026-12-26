/**
 * Captura la compensación de minutos de guardia (manual, capítulo «Ausencias y guardias»): el formulario con lo que se propone, y la
 * compensación en vigor con su línea en el historial. Entra como Carmen (jefatura).
 *
 * Necesita un servidor en SHOTS_BASE_URL con el reloj de la demo (scripts/seed/README.md) y una BD DESECHABLE con fixtures y
 * `tmp:seed-shots`: el histórico de la 2ª hora (Roberto 60 min, Carmen 30 y Rafael ninguno en la Biblioteca) sale de esa siembra.
 * Escribe una compensación: restaurar la BD antes de repetirla. Con SHOTS_CHECK_ROOT guarda además la vista en móvil.
 */
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const baseUrl = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8744';
const outDir  = `${process.env.SHOTS_OUT_ROOT ?? 'docs/manual/img'}/guardias`;
mkdirSync(outDir, { recursive: true });

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const page    = await browser.newPage({ viewport: { width: 1280, height: 900 }, locale: 'es-ES' });
page.on('pageerror', (e) => console.log('PAGEERROR', e.message));
const settle = (p = page) => p.waitForTimeout(900);
const hide   = (p = page) => p.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; } header.sticky { visibility: hidden !important; }' });
const slot   = (p = page) => p.locator('section', { hasText: '2ª hora' }).first().locator('[data-live-name-value="GuardSlotComponent"]').first();

await page.goto(`${baseUrl}/login`);
await page.fill('#username', 'carmen.diaz');
await page.fill('#password', 'ejemplo');
await page.click('button[type="submit"]');
await page.waitForLoadState('networkidle');
if (page.url().includes('/seleccion/centro')) {
    await page.click('button:has-text("IES Ada Lovelace")');
    await page.waitForLoadState('networkidle');
}

async function fill(p) {
    await p.goto(`${baseUrl}/guardias`);
    await p.waitForLoadState('networkidle');
    await hide(p);
    await slot(p).getByRole('button', { name: 'Compensar minutos' }).click();
    await settle(p);
    const select = slot(p).locator('select[data-model="compensationTeacherId"]');
    const value  = await select.locator('option', { hasText: 'Rafael' }).getAttribute('value');
    await select.selectOption(value);
    await settle(p);
    await slot(p).locator('textarea').fill('Vuelve de una ausencia corta sin sustituto');
    await p.evaluate(() => document.activeElement?.blur());
}

for (const width of [320, 390, 768]) {
    const mobile = await browser.newPage({ viewport: { width, height: 900 }, locale: 'es-ES', storageState: await page.context().storageState() });
    await fill(mobile);
    console.log(width, await mobile.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'px de desborde');
    if (process.env.SHOTS_CHECK_ROOT) {
        await slot(mobile).locator('form').screenshot({ path: `${process.env.SHOTS_CHECK_ROOT}/compensar-${width}.png` });
    }
    await mobile.close();
}

await fill(page);
const comp = slot();
const form = comp.locator('[data-testid="compensation-form"]');
await form.screenshot({ path: `${outDir}/guardias-compensar.png` });

// Escribir a mano y con los botones: el valor llega al servidor y el motivo no se pierde al redibujar.
const input = form.locator('[data-testid="compensation-row"]', { hasText: 'Biblioteca' }).locator('input');
console.log('Propuesta en la Biblioteca:', await input.inputValue());
await input.fill('20');
await input.blur();
await settle();
await form.getByRole('button', { name: 'Biblioteca: 5 minutos más' }).click();
await settle();
console.log('Tras escribir 20 y sumar 5:', await input.inputValue(), '· motivo:', await form.locator('textarea').inputValue());
await input.fill('30');
await input.blur();
await settle();
await form.getByRole('button', { name: 'Añadir compensación' }).click();
await settle();

await comp.getByRole('button', { name: 'Compensar minutos' }).click();
await settle();
await comp.getByRole('button', { name: /Historial/ }).click();
await settle();
console.log('Historial:', await comp.locator('ol li').allInnerTexts());
// Desde la lista de compensaciones hasta el final del tramo (el formulario vacío queda fuera).
const top    = await comp.locator('[data-testid="compensation-active"]').first().boundingBox();
const bottom = await comp.boundingBox();
await page.screenshot({
    path: `${outDir}/guardias-compensar-historial.png`,
    fullPage: true,
    clip: { x: bottom.x, y: top.y - 34 + await page.evaluate(() => window.scrollY), width: bottom.width, height: bottom.y + bottom.height - top.y + 34 },
});
await comp.locator('article', { hasText: 'Biblioteca' }).getByRole('button', { name: /Asignar/ }).click();
await settle();
console.log('Candidatos:', (await comp.locator('article', { hasText: 'Biblioteca' }).locator('ul button').allInnerTexts()).map((t) => t.replace(/\s+/g, ' ')));

await browser.close();
