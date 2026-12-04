/**
 * Captura las capturas móviles de las fichas rápidas (docs/cheatsheets/img/).
 *
 * Mismo patrón que scripts/capture-tutorial-shots.mjs y capture-misc-shots.mjs (servidor ya
 * arrancado en SHOTS_BASE_URL, datos sembrados), pero con el viewport móvil de Playwright
 * (devices['iPhone 13']) en vez del viewport de escritorio 1280×900 que usan los scripts del
 * manual — la app es una PWA pensada también para el móvil.
 *
 * Requiere, además de fixtures + tmp:seed-shots (partes/sanciones, ver
 * scripts/capture-misc-shots.mjs), datos que AppFixtures tampoco crea: alguna Absence con
 * actividad y adjuntos, una SanctionTask pendiente para roberto.guerrero, un TimeSlot con
 * guardias asignadas a un docente para hoy, y al menos dos IncidentReport ya notificados a la
 * familia para un mismo estudiante (para que salga sancionable en «Registrar una sanción») —
 * sembrar con un comando de consola desechable, igual que el resto de datos de demostración (ver
 * memoria project-screenshot-workflow). Para «Editar los datos de contacto» no hace falta sembrar
 * nada más: AppFixtures ya asigna a roberto.guerrero como tutor del primer grupo con alumnado, y
 * el propio script rellena el formulario (los campos empiezan vacíos).
 */
import { chromium, devices } from 'playwright';
import { mkdirSync } from 'node:fs';

const baseUrl = process.env.SHOTS_BASE_URL ?? 'http://127.0.0.1:8744';
const root    = process.env.SHOTS_OUT_DIR ?? 'docs/cheatsheets/img';

mkdirSync(root, { recursive: true });

const browser = await chromium.launch({ args: ['--lang=es-ES'] });
const iphone  = devices['iPhone 13'];

async function hideToolbar(page) {
    // La barra de envío fija de los formularios largos se suelta: en las capturas taparía la parte de abajo.
    await page.addStyleTag({ content: 'div[id^="sfwdt"] { display: none !important; } .form-actions-sticky { position: static !important; }' });
}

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
    await hideToolbar(page);
}

async function fillQuill(page, mountSelector, text) {
    const editor = page.locator(`${mountSelector} .ql-editor`);
    await editor.click();
    await editor.press('ControlOrMeta+a');
    await editor.press('Backspace');
    await editor.type(text, { delay: 5 });
}

// ── Registrar un parte (roberto.guerrero) ───────────────────────────────────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    await page.goto(`${baseUrl}/partes/nuevo`);
    await page.waitForLoadState('networkidle');
    await page.fill('#occurred_at', `${process.env.SHOTS_TODAY ?? new Date().toISOString().slice(0, 10)}T10:20`);  // el formulario usa el reloj real: se fija al día lectivo de la demo
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-parte-1.png` });

    const studentsControl = page.locator('#students-select').locator('..').locator('.ts-control');
    await studentsControl.click();
    await page.keyboard.type('Rodríguez Navarro', { delay: 30 });
    await page.waitForTimeout(700);
    await page.screenshot({ path: `${root}/registrar-parte-2.png` });
    await page.locator('.ts-dropdown .option').first().click();
    await page.waitForTimeout(300);

    const locationControl = page.locator('#location-select').locator('..').locator('.ts-control');
    await locationControl.click();
    await page.locator('.ts-dropdown:visible .option[data-selectable]').first().click();
    await page.waitForTimeout(200);
    await page.locator('input[name="behaviors[]"]').first().check();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-parte-3.png` });

    await fillQuill(page, '#description', 'El alumno interrumpió reiteradamente la clase y no atendió a las indicaciones del profesorado.');
    await page.click('input[name="expelled_from_class"][value="yes"]');
    await page.waitForTimeout(200);
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-parte-4.png` });

    await page.locator('button[type="submit"]').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-parte-5.png` });

    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');

    await page.close();
}

// ── Registrar una nota (roberto.guerrero) ────────────────────────────────────
// Necesita datos sembrados con `tmp:seed-daily-notes` (ver
// src/Command/TmpSeedDailyNotesCommand.php): dos notas previas de tipo «Retraso»
// (umbral 3) para la misma estudiante, para que esta tercera nota alcance el
// umbral y dispare el aviso de parte en la confirmación.
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    await page.goto(`${baseUrl}/notas`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.locator('a:has-text("Nueva nota")').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-nota-1.png` });

    await page.goto(`${baseUrl}/notas/nuevo`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);

    const studentControl = page.locator('#student-select').locator('..').locator('.ts-control');
    await studentControl.click();
    await page.keyboard.type('Gil Cabrera', { delay: 30 });
    await page.waitForTimeout(700);
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-nota-2.png` });
    await page.locator('.ts-dropdown .option').first().click();
    await page.waitForTimeout(500);

    const retrasoLabel = page.locator('.type-radio-label', { hasText: 'Retraso' });
    await retrasoLabel.click();
    await page.waitForTimeout(500);
    // scrollIntoViewIfNeeded sobre el historial deja el radio seleccionado fuera de la pantalla
    // (por encima del viewport); en su lugar se calcula un desplazamiento fijo que deja tanto el
    // radio resaltado en rojo como el historial visibles a la vez.
    await retrasoLabel.evaluate(el => {
        const rect = el.getBoundingClientRect();
        window.scrollBy(0, rect.top - 90);
    });
    await page.waitForTimeout(150);
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-nota-3.png` });

    await page.fill('#observations', 'Tercer retraso esta semana, sin justificante.');
    await page.locator('button[type="submit"]').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-nota-4.png` });

    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    // Un pantallazo del viewport completo (o incluso recortado solo por abajo) deja el botón fuera
    // de la ficha impresa: a la altura máxima de imagen del tema (62mm) le sobra alto de sitio de
    // página en este paso. Se recorta también por arriba, descartando la barra de navegación y la
    // tarjeta con los datos (ya vistos en los pasos anteriores) y dejando solo el recuento de
    // ocurrencias y el botón de aviso, con lo que la imagen queda más apaisada y el tema la
    // encaja a una altura bastante menor de esos 62mm.
    const reportButton = page.locator('a', { hasText: 'debería ir acompañada de un parte' });
    let clipTop, clipBottom;
    if (await reportButton.count() > 0) {
        const box = await reportButton.boundingBox();
        clipTop    = Math.max(0, box.y - 130);
        clipBottom = box.y + box.height;
    } else {
        const box = await page.locator('.rounded-2xl.border').first().boundingBox();
        clipTop    = box.y;
        clipBottom = box.y + box.height;
    }
    await page.screenshot({
        path: `${root}/registrar-nota-5.png`,
        clip: { x: 0, y: clipTop, width: 390, height: Math.ceil(clipBottom - clipTop + 16) },
    });

    await page.close();
}

// ── Notificar un parte (beatriz.alonso) ──────────────────────────────────────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'beatriz.alonso', 'ejemplo');

    await page.goto(`${baseUrl}/notificaciones`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/notificar-parte-1.png` });

    // El botón de la campana del encabezado incluye un enlace oculto con el mismo href que la
    // fila de la lista (visible); ":visible" descarta ese duplicado del desplegable de campana.
    const registrarLink = page.locator('a[href*="/notificaciones/partes/"]:not([href*="estudiante"]):visible').first();
    const registrarHref = await registrarLink.getAttribute('href');
    await registrarLink.scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/notificar-parte-2.png` });

    await page.goto(`${baseUrl}${registrarHref}`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.selectOption('#method_id', { index: 1 });
    await page.fill('input[name="occurred_at"], input[type="datetime-local"]', (process.env.SHOTS_TODAY ?? new Date().toISOString().slice(0, 10)) + 'T10:00');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/notificar-parte-3.png` });

    await page.locator('button[type="submit"]').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/notificar-parte-4.png` });

    await page.close();
}

// ── Registrar una ausencia (roberto.guerrero) ────────────────────────────────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    await page.goto(`${baseUrl}/ausencias`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.locator('a:has-text("Nueva ausencia")').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-ausencia-1.png` });

    await page.goto(`${baseUrl}/ausencias/nuevo`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    const today = process.env.SHOTS_TODAY ?? new Date().toISOString().slice(0, 10);
    await page.fill('#start_date', today);
    await page.fill('#end_date', today);
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-ausencia-2.png` });

    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);

    const newActivityHref = await page.locator('a:has-text("Nueva actividad")').first().getAttribute('href');
    await page.locator('a:has-text("Nueva actividad")').first().scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-ausencia-3.png` });

    await page.goto(`${baseUrl}${newActivityHref}`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.selectOption('#time_slot_id', { index: 1 });
    const firstSubject = page.locator('input[name="subjects[]"]').first();
    if (await firstSubject.count()) {
        await firstSubject.check();
    }
    await fillQuill(page, '#description', 'Ejercicios del tema 4, páginas 32 y 33. Corregir en la próxima clase.');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-ausencia-4.png` });

    await page.locator('#attachments').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-ausencia-5.png` });

    await page.close();
}

// ── Cumplimentar tareas para una sanción (roberto.guerrero) ─────────────────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    await page.goto(`${baseUrl}/tareas-de-sancion`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/tareas-sancion-1.png` });

    const taskHref = await page.locator('a[href*="/tareas/"]').first().getAttribute('href');
    await page.goto(`${baseUrl}${taskHref}`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await fillQuill(page, '#description', 'Resumen del tema 5 y ejercicios 1 a 6, para entregar al reincorporarse.');
    await hideToolbar(page);

    // La página es corta y el bloque de adjuntos ya está en el primer pantallazo, así que un
    // scrollIntoViewIfNeeded no cambia nada entre las capturas 2 y 3 (mismo problema que en
    // «Mis guardias»): se recorta cada bloque con locator().screenshot() en su lugar.
    await page.locator('#description').locator('xpath=../..')
        .screenshot({ path: `${root}/tareas-sancion-2.png` });

    await page.locator('#attachments').locator('xpath=..')
        .screenshot({ path: `${root}/tareas-sancion-3.png` });

    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/tareas-sancion-4.png` });

    await page.close();
}

// ── La sección «Mis guardias» (docente con guardia asignada hoy) ────────────
// Capturas de elementos concretos (no de viewport completo): la página es corta y todos los
// bloques caben en el primer pantallazo, así que un scrollIntoViewIfNeeded no cambia nada entre
// capturas — se recorta cada bloque con locator().screenshot() en su lugar.
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    await page.goto(`${baseUrl}/guardias`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);

    await page.locator('div.flex.items-start.justify-between.gap-4.flex-wrap').first()
        .screenshot({ path: `${root}/mis-guardias-1.png` });

    await page.locator('h3', { hasText: 'Profesorado de guardia' }).first()
        .locator('xpath=..')
        .screenshot({ path: `${root}/mis-guardias-2.png` });

    await page.locator('h3', { hasText: 'Ausencias' }).first()
        .locator('xpath=../..')
        .screenshot({ path: `${root}/mis-guardias-3.png` });

    await page.locator('#sanctioned-students')
        .screenshot({ path: `${root}/mis-guardias-4.png` });

    await page.close();
}

// ── Editar los datos de contacto de un estudiante (roberto.guerrero, tutor de grupo) ────────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    await page.goto(`${baseUrl}/mi-tutoria`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);

    const viewProfileLink = page.locator('a:has-text("Ver ficha")').first();
    await viewProfileLink.scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/editar-contacto-1.png` });

    await viewProfileLink.click();
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);

    // El formulario no tiene id en los campos, solo name (a diferencia del resto de formularios de
    // la app), así que se seleccionan por name.
    const contactHeading = page.locator('h2', { hasText: 'Datos de contacto' }).first();
    await contactHeading.scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await contactHeading.locator('xpath=../..').screenshot({ path: `${root}/editar-contacto-2.png` });

    await page.click('button:has-text("Editar contacto")');
    await page.waitForTimeout(200);
    await hideToolbar(page);

    await page.fill('input[name="tutorName1"]', 'María Fernández Ruiz');
    await page.fill('input[name="tutorEmail1"]', 'maria.fernandez@example.com');
    await page.fill('input[name="tutorName2"]', 'José Fernández Ruiz');
    await page.fill('input[name="tutorEmail2"]', 'jose.fernandez@example.com');
    await hideToolbar(page);
    await page.locator('dialog').screenshot({ path: `${root}/editar-contacto-3.png` });

    await page.fill('input[name="contactPhone1"]', '600 111 222');
    await page.fill('input[name="contactPhone1Notes"]', 'Madre, preferible por la tarde');
    await page.fill('input[name="contactPhone2"]', '600 333 444');
    await page.fill('input[name="contactPhone2Notes"]', 'Padre');
    await page.fill('textarea[name="details"]', 'Recogida autorizada solo a los tutores legales.');
    await hideToolbar(page);
    await page.locator('dialog').screenshot({ path: `${root}/editar-contacto-4.png` });

    await page.click('dialog button[type="submit"]');
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    const savedHeading = page.locator('h2', { hasText: 'Datos de contacto' }).first();
    await savedHeading.scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await savedHeading.locator('xpath=../..').screenshot({ path: `${root}/editar-contacto-5.png` });

    await page.close();
}

// ── Registrar una sanción (carmen.diaz, comisión de convivencia) ────────────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'carmen.diaz', 'ejemplo');

    await page.goto(`${baseUrl}/sanciones/nueva`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    const searchInput = page.locator('input[type="search"]');
    await searchInput.click();
    await page.keyboard.type('Gil Cabrera', { delay: 30 });
    await page.waitForTimeout(700);
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-sancion-1.png` });

    // El enlace «Nueva sanción» de cada fila reutiliza la misma ruta que el buscador
    // (app_sanctions_new), pero con studentId/groupId como query string, no como segmento.
    const newSanctionLink = page.locator('a[href*="/sanciones/nueva?studentId="]').first();
    await newSanctionLink.click();
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);

    await page.locator('input[name="reports[]"]').first().check();
    await page.locator('input[name="reports[]"]').nth(1).check();
    await hideToolbar(page);
    await page.locator('input[name="reports[]"]').first().locator('xpath=../..')
        .screenshot({ path: `${root}/registrar-sancion-2.png` });

    const measuresSection = page.locator('h2', { hasText: 'Medida disciplinaria' }).first().locator('xpath=..');
    await measuresSection.scrollIntoViewIfNeeded();
    await page.locator('input[name="measures[]"]').first().check();
    await page.waitForTimeout(200);
    await hideToolbar(page);
    await measuresSection.screenshot({ path: `${root}/registrar-sancion-3.png` });

    await fillQuill(page, '#details', 'Se aplica una amonestación oral y se informa a la familia de la reiteración de conductas disruptivas.');
    await page.fill('#calendar_label', 'Amonestación');
    await hideToolbar(page);
    const detailsSection = page.locator('h2', { hasText: 'Detalle de la sanción' }).first().locator('xpath=..');
    await detailsSection.scrollIntoViewIfNeeded();
    await detailsSection.screenshot({ path: `${root}/registrar-sancion-4.png` });

    await page.locator('button[type="submit"]').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/registrar-sancion-5.png` });

    await page.close();
}

// ── Añadir la app a la pantalla de inicio (roberto.guerrero, panel de inicio) ──────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    await page.goto(`${baseUrl}/`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/instalar-app-1.png` });

    await page.close();
}

// ── Buscar con la paleta de comandos (carmen.diaz, admin de centro) ────────
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'carmen.diaz', 'ejemplo');

    await page.goto(`${baseUrl}/`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/busqueda-rapida-1.png` });

    await page.click('header button[data-action="command-palette#open"]:visible');
    await page.waitForTimeout(200);
    await hideToolbar(page);
    await page.locator('[data-command-palette-target="dialog"]').screenshot({ path: `${root}/busqueda-rapida-2.png` });

    const paletteInput = page.locator('[data-command-palette-target="input"]');
    await paletteInput.click();
    await page.keyboard.type('García', { delay: 30 });
    await page.waitForTimeout(700);
    await hideToolbar(page);
    await page.locator('[data-command-palette-target="dialog"]').screenshot({ path: `${root}/busqueda-rapida-3.png` });

    await page.locator('a[data-item]').first().click();
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.screenshot({ path: `${root}/busqueda-rapida-4.png` });

    await page.close();
}

// ── Reservar un recurso (roberto.guerrero) ───────────────────────────────────────────────────
// Rellena el formulario sin guardarlo: no crea nada. Necesita las categorías, los recursos y los tramos de tmp:seed-shots.
{
    const page = await browser.newPage({ ...iphone, locale: 'es-ES' });
    await login(page, 'roberto.guerrero', 'ejemplo');

    // 1. El calendario de Reservas, con el botón para reservar.
    await page.goto(`${baseUrl}/reservas`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    // Solo la cabecera (título, botón Reservar, pestañas y navegación): la ficha es de una página.
    await page.screenshot({ path: `${root}/reservar-recurso-1.png`, clip: { x: 0, y: 0, width: 390, height: 330 } });

    // 2. El formulario: el recurso se busca escribiendo.
    await page.goto(`${baseUrl}/reservas/nueva`);
    await page.waitForLoadState('networkidle');
    await hideToolbar(page);
    await page.locator('#resource ~ .ts-wrapper .ts-control').click();
    await page.keyboard.type('salon', { delay: 30 });
    await page.waitForTimeout(400);
    await hideToolbar(page);
    const resourceBox = await page.locator('#resource ~ .ts-wrapper').boundingBox();
    await page.screenshot({ path: `${root}/reservar-recurso-2.png`, clip: { x: 0, y: resourceBox.y - 56, width: 390, height: 210 } });
    await page.keyboard.press('Enter');
    await page.waitForTimeout(300);

    // 3. La fecha y los tramos horarios (solo los del día elegido).
    const slots = page.locator('input[name="slots[]"]:not([disabled])');
    await slots.first().check();
    await hideToolbar(page);
    // Desde la fecha hasta los tramos (sin los grupos ni la descripción, que van en el paso siguiente).
    const dateBox  = await page.locator('#date').boundingBox();
    const slotsBox = await page.locator('fieldset', { hasText: 'Tramos horarios' }).boundingBox();
    const scrollY  = await page.evaluate(() => window.scrollY);
    await page.screenshot({
        path: `${root}/reservar-recurso-3.png`,
        fullPage: true,
        clip: { x: 0, y: dateBox.y + scrollY - 40, width: 390, height: slotsBox.y + slotsBox.height - dateBox.y + 52 },
    });

    // 4. Repetir cada semana (opcional) y guardar.
    await page.locator('input[name="repeat"]').scrollIntoViewIfNeeded();
    await hideToolbar(page);
    // Desde la tarjeta «Repetir cada semana» hasta los botones.
    const repeatCard = await page.locator('input[name="repeat"]').locator('xpath=ancestor::div[contains(@class,"rounded-2xl")][1]').boundingBox();
    const saveButton = await page.locator('form button[type="submit"]').first().boundingBox();
    await page.screenshot({
        path: `${root}/reservar-recurso-4.png`,
        fullPage: true,
        clip: { x: 0, y: repeatCard.y + await page.evaluate(() => window.scrollY) - 12, width: 390, height: saveButton.y + saveButton.height - repeatCard.y + 28 },
    });

    await page.close();
}

await browser.close();
console.log('Capturas guardadas en', root);
