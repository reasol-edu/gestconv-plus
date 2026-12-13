/*
 * Red de seguridad de accesibilidad para lo que la interfaz construye o rehace en el navegador:
 *  · Tom Select oculta el <select> original (clase ts-hidden-accessible) y la etiqueta pasa a su campo de búsqueda: el original se
 *    marca aria-hidden para que no cuente como un campo sin nombre.
 *  · Un <select> de filtro suele llevar su nombre en la primera opción («Todos los grupos»): si no tiene etiqueta, aria-label ni
 *    título, se toma de ahí (también tras cada repintado de un Live Component).
 * Lo que sí se puede escribir en la plantilla debe ir en la plantilla; esto solo cubre los filtros que no llevan nombre propio.
 */
function accessibleName(select) {
    if (select.hasAttribute('aria-label') || select.hasAttribute('aria-labelledby') || select.hasAttribute('title')) {
        return true;
    }
    if (select.closest('label') !== null) {
        return true;
    }

    return select.id !== '' && document.querySelector(`label[for="${CSS.escape(select.id)}"]`) !== null;
}

function enhance() {
    document.querySelectorAll('select.ts-hidden-accessible, select.tomselected').forEach((select) => {
        if (select.getAttribute('aria-hidden') !== 'true') {
            select.setAttribute('aria-hidden', 'true');
        }
    });

    document.querySelectorAll('select:not([aria-hidden="true"])').forEach((select) => {
        if (accessibleName(select)) {
            return;
        }
        const first = select.options[0];
        const text = first !== undefined ? first.textContent.trim() : '';
        if (text !== '') {
            select.setAttribute('aria-label', text);
        }
    });
}

let pending = false;
function schedule() {
    if (pending) {
        return;
    }
    pending = true;
    requestAnimationFrame(() => {
        pending = false;
        enhance();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    enhance();
    new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
});
