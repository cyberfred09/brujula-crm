// Contactos: modal de alta/edición.
(function () {
    'use strict';
    CRM.action('edit', function (d) {
        document.getElementById('modCtcTitle').innerHTML = '<i class="bi bi-pencil" style="color:var(--accent);margin-right:8px"></i>Editar Contacto';
        document.getElementById('ctc_id').value = d.id;
        document.getElementById('ctc_nombre').value = d.nombre || '';
        document.getElementById('ctc_email').value = d.email || '';
        document.getElementById('ctc_tel').value = d.telefono || '';
        document.getElementById('ctc_es_cliente').checked = String(d.es_cliente) === '1';
        document.getElementById('ctc_es_proveedor').checked = String(d.es_proveedor) === '1';
        CRM.modal('modalContacto').show();
    });
    var modal = document.getElementById('modalContacto');
    if (modal) {
        modal.addEventListener('show.bs.modal', function (e) {
            if (!e.relatedTarget) return;
            document.getElementById('modCtcTitle').innerHTML = '<i class="bi bi-person-plus" style="color:var(--accent);margin-right:8px"></i>Nuevo Contacto';
            modal.querySelector('form').reset();
            document.getElementById('ctc_id').value = '';
        });
    }
})();
