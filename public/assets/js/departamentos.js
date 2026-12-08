// Departamentos: modal de alta/edición (el código es la clave: no se cambia al editar).
(function () {
    'use strict';
    var title = document.getElementById('modDepTitle');
    var idOriginal = document.getElementById('dep_id_original');
    var idDep = document.getElementById('dep_id');
    var nombre = document.getElementById('dep_nombre');

    CRM.action('edit', function (d) {
        title.innerHTML = '<i class="bi bi-pencil" style="color:var(--accent);margin-right:8px"></i>Editar Departamento';
        idOriginal.value = d.id;
        idDep.value = d.id;
        idDep.readOnly = true;
        idDep.style.opacity = '.55';
        nombre.value = d.nombre || '';
        CRM.modal('modalDep').show();
    });

    // Abierto desde el botón «Nuevo»: formulario limpio.
    document.getElementById('modalDep').addEventListener('show.bs.modal', function (e) {
        if (!e.relatedTarget) return;
        title.innerHTML = '<i class="bi bi-diagram-3" style="color:var(--accent);margin-right:8px"></i>Nuevo Departamento';
        idOriginal.value = '';
        idDep.value = '';
        idDep.readOnly = false;
        idDep.style.opacity = '';
        nombre.value = '';
    });

    idDep.addEventListener('input', function () { this.value = this.value.toUpperCase(); });
})();
