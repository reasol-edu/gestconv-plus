import { chromium } from 'playwright';

const baseUrl = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8744';
const imgRoot = 'docs/manual/img';

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const page    = await browser.newPage({ viewport: { width: 1280, height: 900 }, locale: 'es-ES' });

async function hideToolbar() {
    await page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; }' });
}

async function goto(url) {
    await page.goto(url);
    await page.waitForLoadState('networkidle');
    await hideToolbar();
}

async function login(username, password) {
    await goto(`${baseUrl}/login`);
    await page.fill('#username', username);
    await page.fill('#password', password);
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await hideToolbar();
    if (page.url().includes('/seleccion/centro')) {
        await page.click('button:has-text("IES Ada Lovelace")');
        await page.waitForLoadState('networkidle');
        await hideToolbar();
    }
}

await login('admin', 'admin');

// 1. Ubicaciones (nueva sección sin captura)
await goto(`${baseUrl}/centro/${process.env.SHOTS_CENTRE_ID}`);
const locationsHref = await page.locator('a:has-text("Ubicaciones")').first().getAttribute('href');
await goto(`${baseUrl}${locationsHref}`);
await page.screenshot({ path: `${imgRoot}/partes/admin-ubicaciones.png` });
console.log('OK admin-ubicaciones.png');

// 2. Formulario de docente (radio buttons: modo de acceso, forzar cambio de contraseña, admin global, cuenta activa)
await goto(`${baseUrl}/admin/usuarios/nuevo`);
await page.locator('#first_name').blur();
await page.screenshot({ path: `${imgRoot}/admin/admin-docente-formulario.png`, fullPage: true });
console.log('OK admin-docente-formulario.png');

// (La personalización de informes la captura scripts/capture-document-header-shots.mjs.)

await browser.close();
console.log('Listo.');
