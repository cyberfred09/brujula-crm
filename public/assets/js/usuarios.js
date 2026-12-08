// Usuarios: alta/edición con rol RBAC y cambio de contraseña.
(function () {
    'use strict';
    var modal = document.getElementById('modalUsuario');
    var pass = document.getElementById('usr_pass');

    modal.addEventListener('show.bs.modal', function (e) {
        if (!e.relatedTarget) return; // abierto desde «Editar»
        document.getElementById('modUsrTitle').innerHTML = '<i class="bi bi-person-plus" style="color:var(--accent);margin-right:8px"></i>Nuevo Usuario';
        document.getElementById('formUsuario').reset();
        document.getElementById('usr_id').value = '';
        document.getElementById('usr_activo').checked = true;
        pass.required = true;
    });

    CRM.action('edit', function (d) {
        document.getElementById('modUsrTitle').innerHTML = '<i class="bi bi-pencil" style="color:var(--accent);margin-right:8px"></i>Editar Usuario';
        document.getElementById('usr_id').value = d.id;
        document.getElementById('usr_nombre').value = d.nombre_completo || '';
        document.getElementById('usr_username').value = d.username || '';
        document.getElementById('usr_email').value = d.email || '';
        document.getElementById('usr_tel').value = d.telefono || '';
        document.getElementById('usr_rol').value = d.role_id || '';
        document.getElementById('usr_vendedor').value = d.vendedor_id || '';
        document.getElementById('usr_activo').checked = String(d.activo) === '1';
        pass.required = false;
        pass.value = '';
        CRM.modal('modalUsuario').show();
    });

    CRM.action('pass', function (id, nombre, url) {
        document.getElementById('pass_nombre').textContent = nombre;
        document.getElementById('formPass').action = url;
        CRM.modal('modalPass').show();
    });
})();
