/*
 * Tema de color. El servidor escribe en <html> data-theme="system|light|dark" según el ajuste de la persona. Con «system» esto lo
 * resuelve según el dispositivo (prefers-color-scheme) en data-theme-applied, que es lo que miran los estilos, y lo mantiene al día si
 * el dispositivo cambia de tema. Se carga en la cabecera, sin diferir, para que la primera pintura ya tenga el tema correcto.
 */
(function () {
    var root = document.documentElement;
    var query = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function apply() {
        var theme = root.getAttribute('data-theme');
        var applied = theme === 'dark' || (theme === 'system' && query !== null && query.matches) ? 'dark' : 'light';
        root.setAttribute('data-theme-applied', applied);
    }

    apply();
    if (query !== null) {
        if (query.addEventListener) {
            query.addEventListener('change', apply);
        } else if (query.addListener) {
            query.addListener(apply);
        }
    }
}());
