// Países: modal de alta/edición.
(function () {
    'use strict';
    function abrir(d) {
        document.getElementById('modPaisTitle').textContent = d ? 'Editar País' : 'Nuevo País';
        document.getElementById('pais_id').value = d ? d.id : '';
        document.getElementById('pais_nombre').value = d ? (d.nombre || '') : '';
        document.getElementById('pais_codigo').value = d ? (d.codigo || '') : '';
        if (d) CRM.modal('modalPais').show();
    }
    CRM.action('pais-editar', function (d) { abrir(d); });
    CRM.action('pais-nuevo', function () { abrir(null); });
})();
