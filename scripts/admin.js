// admin.js
// Reemplaza los onclick / onsubmit "en línea" que antes había en el HTML
// (así la política de seguridad del sitio puede prohibir scripts en línea).

document.addEventListener('DOMContentLoaded', function () {

    // Filas de la tabla de socios: click para abrir la ficha de pagos
    document.querySelectorAll('tr[data-href]').forEach(function (fila) {
        fila.addEventListener('click', function () {
            window.location.href = fila.getAttribute('data-href');
        });
    });

    // Formularios que piden confirmación antes de enviarse
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });

});
