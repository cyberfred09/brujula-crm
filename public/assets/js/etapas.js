// Ajustes → Etapas y estados: modal de alta/edición compartido por las dos clases.
(function () {
    'use strict';
    var NOMBRES = { etapa: ['Nueva etapa', 'Editar etapa'], estado: ['Nuevo estado', 'Editar estado'] };

    function abrir(clase, d) {
        var form = document.getElementById('catForm');
        form.action = form.dataset[clase === 'etapa' ? 'urlEtapa' : 'urlEstado'];
        document.getElementById('catTitle').textContent = NOMBRES[clase][d ? 1 : 0];
        document.getElementById('cat_id').value = d ? d.id : '';
        document.getElementById('cat_nombre').value = d ? (d.nombre || '') : '';
        document.getElementById('cat_color').value = d && /^#[0-9a-fA-F]{6}$/.test(d.color || '') ? d.color : '#4f8eff';
        document.getElementById('cat_final_wrap').hidden = clase !== 'etapa';
        document.getElementById('cat_tipo_wrap').hidden = clase !== 'estado';
        document.getElementById('cat_final').checked = !!(d && Number(d.es_final) === 1);
        document.getElementById('cat_tipo').value = d && d.tipo ? d.tipo : 'en_curso';
        CRM.modal('modalCatalogo').show();
        setTimeout(function () { document.getElementById('cat_nombre').focus(); }, 300);
    }
    CRM.action('catalogo-nuevo', function (clase) { abrir(clase, null); });
    CRM.action('catalogo-editar', function (clase, d) { abrir(clase, d); });
})();
