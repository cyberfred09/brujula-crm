/*
 * Gestor de varios contactos con uno principal (clientes y proveedores).
 *
 * CRM.multiContact({
 *   prefix: 'cli',                       // ids: <prefix>_ctc_chips, _ctc_hiddens, _ctc_search, _principal_id
 *   modal: 'modalCliente', titleId: 'modCliTitle',
 *   titleNew: '...', titleEdit: '...',   // HTML fijo (sin datos de usuario)
 *   fields: { id: 'cli_id', nombre: 'cli_nombre', ... },   // campo del registro => id del input
 *   contacts: [...]                       // contactos seleccionables
 * })
 */
(function () {
    'use strict';
    CRM.multiContact = function (cfg) {
        var selected = [];
        var chips = document.getElementById(cfg.prefix + '_ctc_chips');
        var hiddens = document.getElementById(cfg.prefix + '_ctc_hiddens');
        var principal = document.getElementById(cfg.prefix + '_principal_id');
        var actionPrefix = cfg.prefix + '-ctc-';

        function render() {
            chips.innerHTML = '';
            hiddens.innerHTML = '';
            selected.forEach(function (c) {
                var chip = document.createElement('div');
                chip.className = 'ctc-chip';
                chip.innerHTML = (c.es_principal ? '<i class="bi bi-star-fill ctc-chip-star"></i> ' : '')
                    + CRM.esc(c.nombre)
                    + (!c.es_principal ? ' <button type="button" class="ctc-chip-btn" title="Marcar como principal" data-action="'
                        + actionPrefix + 'principal"><i class="bi bi-star"></i></button>' : '')
                    + ' <button type="button" class="ctc-chip-btn" title="Quitar" data-action="' + actionPrefix + 'quitar"><i class="bi bi-x-lg"></i></button>';
                chip.querySelectorAll('[data-action]').forEach(function (b) { b.dataset.args = JSON.stringify([c.id]); });
                chips.appendChild(chip);

                var h = document.createElement('input');
                h.type = 'hidden';
                h.name = 'contactos_ids[]';
                h.value = c.id;
                hiddens.appendChild(h);
            });
            var main = selected.filter(function (c) { return c.es_principal; })[0] || selected[0];
            principal.value = main ? main.id : '';
        }

        function add(c) {
            if (selected.some(function (x) { return x.id === c.id; })) return;
            selected.push({ id: parseInt(c.id, 10), nombre: c.nombre, email: c.email || '', telefono: c.telefono || '', es_principal: selected.length === 0 });
            render();
        }

        CRM.action(actionPrefix + 'quitar', function (id) {
            var era = selected.filter(function (c) { return c.id === id; })[0];
            selected = selected.filter(function (c) { return c.id !== id; });
            if (era && era.es_principal && selected.length) selected[0].es_principal = true;
            render();
        });
        CRM.action(actionPrefix + 'principal', function (id) {
            selected.forEach(function (c) { c.es_principal = (c.id === id); });
            render();
        });

        var modal = document.getElementById(cfg.modal);
        var title = document.getElementById(cfg.titleId);
        if (!modal) return;

        modal.addEventListener('show.bs.modal', function (e) {
            if (!e.relatedTarget) return; // abierto desde «Editar»
            title.innerHTML = cfg.titleNew;
            Object.keys(cfg.fields).forEach(function (k) { document.getElementById(cfg.fields[k]).value = ''; });
            principal.value = '';
            selected = [];
            render();
        });
        modal.addEventListener('shown.bs.modal', function () {
            CRM.initContactSelector(cfg.prefix + '_ctc_search', null, cfg.contacts, null, add);
        });

        CRM.action('edit', function (d) {
            title.innerHTML = cfg.titleEdit;
            Object.keys(cfg.fields).forEach(function (k) {
                document.getElementById(cfg.fields[k]).value = d[k] === null || d[k] === undefined ? '' : d[k];
            });
            selected = (d.contactos || []).map(function (c) {
                return { id: parseInt(c.id, 10), nombre: c.nombre, email: c.email || '', telefono: c.telefono || '', es_principal: String(c.es_principal) === '1' || c.es_principal === true };
            });
            if (selected.length && !selected.some(function (c) { return c.es_principal; })) selected[0].es_principal = true;
            render();
            CRM.modal(cfg.modal).show();
        });
    };
})();
