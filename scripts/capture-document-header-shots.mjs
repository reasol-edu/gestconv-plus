/**
 * Capturas del encabezado único de los documentos y de la verificación en dos pasos:
 *
 *  · ajustes/ajustes-encabezado-documentos.png — Ajustes del centro: el encabezado con logotipos en el editor, con su vista previa
 *  · informes/pdf-encabezado-logotipos.png      — la primera página de un parte en PDF, con el encabezado y los logotipos
 *  · admin/perfil-verificacion-dos-pasos.png     — Mi perfil › Verificación en dos pasos: el QR, la clave y la confirmación
 *  · admin/login-verificacion-dos-pasos.png      — el segundo paso del inicio de sesión
 *
 * Necesita un servidor en SHOTS_BASE_URL (fixtures + tmp:seed-shots, el usuario admin/admin), el centro en SHOTS_CENTRE_ID, un parte
 * en SHOTS_REPORT_ID y dos imágenes PNG de ejemplo en SHOTS_LOGO_CENTRE y SHOTS_LOGO_AUTHORITY. El código de la aplicación del
 * móvil se calcula aquí: con el servidor de scripts/seed/router-clock.php, pasar en SHOTS_EPOCH el instante de SHOTS_NOW (segundos).
 *
 * Además comprueba que las tres pantallas no se desbordan a 320, 390 y 768 px.
 */
import { chromium } from 'playwright';
import { createHmac } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const baseUrl  = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8746';
const root     = process.env.SHOTS_OUT_ROOT ?? 'docs/manual/img';
const centreId = process.env.SHOTS_CENTRE_ID;
const reportId = process.env.SHOTS_REPORT_ID;
for (const dir of ['ajustes', 'admin', 'informes']) {
    mkdirSync(`${root}/${dir}`, { recursive: true });
}

/** El código TOTP (RFC 6238: SHA-1, 6 cifras, 30 s) de un secreto en base32. */
function totp(secret) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const c of secret.replace(/\s|=/g, '').toUpperCase()) {
        bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
    }
    const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const counter = Buffer.alloc(8);
    // La hora del servidor: con router-clock.php es SHOTS_NOW, fija (SHOTS_EPOCH, en segundos); si no, la real.
    const now = process.env.SHOTS_EPOCH ? Number(process.env.SHOTS_EPOCH) : Date.now() / 1000;
    counter.writeBigUInt64BE(BigInt(Math.floor(now / 30)));
    const h = createHmac('sha1', key).update(counter).digest();
    const o = h[19] & 15;

    return ((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).toString().padStart(6, '0');
}

async function hideToolbar(page) {
    await page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; } header.sticky, .form-actions-sticky { position: static !important; }' });
}

async function open(page, path) {
    await page.goto(`${baseUrl}${path}`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
}

async function login(page, username, password) {
    await page.goto(`${baseUrl}/login`);
    await page.fill('#username', username);
    await page.fill('#password', password);
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
}

async function noOverflow(page, label) {
    for (const width of [320, 390, 768]) {
        await page.setViewportSize({ width, height: 900 });
        await page.waitForTimeout(150);
        const over = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        console.log(`${over > 0 ? 'DESBORDA' : 'ok'} ${label} a ${width} px${over > 0 ? ` (+${over} px)` : ''}`);
    }
    await page.setViewportSize({ width: 1280, height: 900 });
}

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const page    = await browser.newPage({ viewport: { width: 1280, height: 900 }, locale: 'es-ES' });
const errors  = [];
page.on('pageerror', (e) => errors.push(e.message));
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));

await login(page, 'admin', 'admin');
if (page.url().includes('/seleccion/centro')) {
    await page.locator('button[type="submit"]').first().click();
    await page.waitForLoadState('networkidle');
}

// ── Logotipos y encabezado ────────────────────────────────────────────────────
const settings = `/centro/${centreId}/ajustes`;
for (const [key, file] of [['centre.logo', process.env.SHOTS_LOGO_CENTRE], ['centre.education_authority_logo', process.env.SHOTS_LOGO_AUTHORITY]]) {
    await open(page, settings);
    const form = page.locator(`form[action$="/imagenes/${key}/subir"]`);
    if (await form.count() === 0) {
        continue; // ya subido
    }
    await form.locator('input[type="file"]').setInputFiles(file);
    await form.locator('button[type="submit"]').click();
    await page.waitForLoadState('networkidle');
}

await open(page, settings);
const editor = page.locator('#setting-layout-reports_document_header_logos');
await editor.waitFor();
await page.waitForFunction(() => document.querySelector('#setting-layout-reports_document_header_logos [data-doc-layout-editor-target="preview"] img'));
// La fila recortada a su caja, con su principio por debajo de la barra fija de categorías de los ajustes (que la taparía).
const row = page.locator('li', { has: editor });
await row.evaluate((el) => {
    el.scrollIntoView({ block: 'start' });
    window.scrollBy(0, -230);
});
await page.waitForTimeout(400);
const box = await row.boundingBox();
await page.screenshot({ path: `${root}/ajustes/ajustes-encabezado-documentos.png`, clip: { x: box.x, y: box.y, width: box.width, height: Math.min(box.height, 900 - box.y) } });
console.log('OK ajustes-encabezado-documentos.png');
await noOverflow(page, 'ajustes del centro');

// ── El PDF de un parte, con el encabezado y los logotipos ────────────────────
if (reportId) {
    const pdf = await page.context().request.get(`${baseUrl}/partes/${reportId}/pdf`);
    const tmp = join(tmpdir(), 'parte-encabezado.pdf');
    writeFileSync(tmp, await pdf.body());
    const prefix = join(tmpdir(), 'parte-encabezado');
    execFileSync('pdftoppm', ['-png', '-r', '110', '-f', '1', '-l', '1', '-singlefile', tmp, prefix]);
    // La mitad de arriba de la página: el encabezado y el principio del contenido.
    execFileSync('magick', [`${prefix}.png`, '-gravity', 'North', '-crop', '100%x45%+0+0', '+repage', '-bordercolor', '#d1d5db', '-border', '1', `${root}/informes/pdf-encabezado-logotipos.png`]);
    console.log('OK pdf-encabezado-logotipos.png');
}

// ── Verificación en dos pasos ─────────────────────────────────────────────────
await open(page, '/admin/ajustes');
const mode = page.locator('select[data-setting-key="security.two_factor"]');
await mode.selectOption('optional');
await page.waitForLoadState('networkidle');
await page.waitForTimeout(500);

await open(page, '/perfil/verificacion-en-dos-pasos');
await page.locator('[data-testid="two-factor-qr"] svg').waitFor();
await page.screenshot({ path: `${root}/admin/perfil-verificacion-dos-pasos.png` });
console.log('OK perfil-verificacion-dos-pasos.png');
await noOverflow(page, 'perfil › verificación en dos pasos');

const secret = (await page.locator('[data-testid="two-factor-secret"]').textContent()).replace(/\s/g, '');
await page.fill('#enable-code', totp(secret));
await page.fill('#enable-password', 'admin');
await page.click('[data-testid="two-factor-enable"]');
await page.waitForLoadState('networkidle');
await page.locator('[data-testid="two-factor-codes"]').waitFor();

await page.context().clearCookies();
await login(page, 'admin', 'admin');
await open(page, '/2fa');
await page.screenshot({ path: `${root}/admin/login-verificacion-dos-pasos.png` });
console.log('OK login-verificacion-dos-pasos.png');
await noOverflow(page, 'segundo paso del inicio de sesión');

await browser.close();
if (errors.length > 0) {
    console.log('Errores de la página:', errors);
}
console.log('Listo.');
