// Equipo: modal de alta/edición de miembros.
(function () {
    'use strict';
    CRM.action('edit', function (d) {
        document.getElementById('modVdTitle').innerHTML = '<i class="bi bi-pencil" style="color:var(--accent);margin-right:8px"></i>Editar Miembro';
        document.getElementById('vd_id').value = d.id;
        document.getElementById('vd_nombre').value = d.nombre || '';
        document.getElementById('vd_apellidos').value = d.apellidos || '';
        document.getElementById('vd_email').value = d.email || '';
        document.getElementById('vd_dep').value = d.departamento_id || '';
        document.getElementById('vd_pais').value = d.pais_id || '';
        CRM.modal('modalVendedor').show();
    });
    var modal = document.getElementById('modalVendedor');
    if (modal) {
        modal.addEventListener('show.bs.modal', function (e) {
            if (!e.relatedTarget) return;
            document.getElementById('modVdTitle').innerHTML = '<i class="bi bi-person-plus" style="color:var(--accent);margin-right:8px"></i>Nuevo Miembro';
            modal.querySelector('form').reset();
            document.getElementById('vd_id').value = '';
        });
    }
})();
