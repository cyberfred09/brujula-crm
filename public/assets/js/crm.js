/*
 * Brújula CRM - JS común.
 *
 * Compatible con la CSP (sin manejadores inline): los elementos declaran su acción con
 *   data-action="nombre" [data-args='[...]' (JSON)]       → click
 *   data-change="nombre" / data-input="nombre"            → change / input
 * y las páginas registran las acciones con CRM.action('nombre', fn(...args, el, ev)).
 *
 * Acciones comunes incluidas: delete (modal de confirmación), sort (ordenar tabla),
 * ficha-open / ficha-close.
 */
(function () {
    'use strict';

    var actions = {};
    var CRM = window.CRM = {};

    /** Escapa texto para insertarlo en HTML (usar SIEMPRE antes de innerHTML con datos). */
    CRM.esc = function (value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    };

    CRM.action = function (name, fn) { actions[name] = fn; };

    /** Datos de la página enviados por el servidor en <script type="application/json" id="...">. */
    CRM.data = function (id, fallback) {
        var el = document.getElementById(id);
        if (!el) return fallback;
        try { return JSON.parse(el.textContent); } catch (e) { return fallback; }
    };

    CRM.url = function (path) {
        var base = document.querySelector('meta[name="base-url"]').content;
        return base + '/' + String(path).replace(/^\/+/, '');
    };

    CRM.csrf = function () { return document.querySelector('meta[name="csrf-token"]').content; };

    /** POST JSON con el token CSRF en cabecera. Devuelve la Response de fetch. */
    CRM.postJson = function (path, body) {
        return fetch(CRM.url(path), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': CRM.csrf() },
            body: JSON.stringify(body)
        });
    };

    CRM.modal = function (id) { return bootstrap.Modal.getOrCreateInstance(document.getElementById(id)); };

    function argsOf(el) {
        if (!el.dataset.args) return [];
        try { var a = JSON.parse(el.dataset.args); return Array.isArray(a) ? a : [a]; } catch (e) { return []; }
    }

    function dispatch(attr, ev) {
        var el = ev.target.closest('[data-' + attr + ']');
        if (!el) return;
        var name = el.dataset[attr];
        var fn = actions[name];
        if (!fn) return;
        if (attr === 'action' && (el.tagName === 'A' || el.dataset.prevent !== undefined)) ev.preventDefault();
        fn.apply(el, argsOf(el).concat([el, ev]));
    }
    document.addEventListener('click', function (ev) { dispatch('action', ev); });
    document.addEventListener('change', function (ev) { dispatch('change', ev); });
    document.addEventListener('input', function (ev) { dispatch('input', ev); });

    // --- Borrado con confirmación (modal #modalConfirm con #delName y #delForm) ---------
    CRM.action('delete', function (el) {
        var form = document.getElementById('delForm');
        document.getElementById('delName').textContent = el.dataset.name || '';
        form.action = el.dataset.url;
        CRM.modal('modalConfirm').show();
    });

    // --- Ordenar tablas: <th data-action="sort" data-args='["tblId", 0]'> ----------------
    var sortDir = {};
    CRM.action('sort', function (tableId, col) {
        var tbl = document.getElementById(tableId);
        var rows = Array.prototype.slice.call(tbl.tBodies[0].rows);
        var key = tableId + '_' + col;
        var dir = sortDir[key] = !sortDir[key];
        rows.sort(function (a, b) {
            var av = a.cells[col] ? a.cells[col].textContent.trim() : '';
            var bv = b.cells[col] ? b.cells[col].textContent.trim() : '';
            return dir ? av.localeCompare(bv, 'es', { numeric: true }) : bv.localeCompare(av, 'es', { numeric: true });
        });
        rows.forEach(function (r) { tbl.tBodies[0].appendChild(r); });
    });

    // --- Fichas superpuestas (solo lectura) -------------------------------------------
    CRM.fichaOpen = function (id) { document.getElementById(id).classList.add('open'); document.body.style.overflow = 'hidden'; };
    CRM.fichaClose = function (id) { document.getElementById(id).classList.remove('open'); document.body.style.overflow = ''; };
    CRM.action('ficha-open', function (id) { CRM.fichaOpen(id); });
    CRM.action('ficha-close', function (id) { CRM.fichaClose(id); });
    CRM.action('ficha-switch', function (cerrar, abrir) { CRM.fichaClose(cerrar); CRM.fichaOpen(abrir); });
    document.addEventListener('click', function (e) {
        if (e.target.classList && e.target.classList.contains('ficha-overlay')) CRM.fichaClose(e.target.id);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') document.querySelectorAll('.ficha-overlay.open').forEach(function (el) { CRM.fichaClose(el.id); });
    });

    // --- Mostrar/ocultar contraseña: <button data-toggle-password="idDelInput"> ---------
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-toggle-password]') : null;
        if (!btn) return;
        var input = document.getElementById(btn.dataset.togglePassword);
        var icon = btn.querySelector('i');
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    });

    // --- Mayúsculas automáticas: <input data-uppercase> --------------------------------
    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('[data-uppercase]')) e.target.value = e.target.value.toUpperCase();
    });

    // --- Selector de contactos con autocompletado ------------------------------------
    var COLORS = ['#4f8eff', '#22c55e', '#f59e0b', '#06b6d4', '#a855f7', '#f43f5e'];
    CRM.color = function (text) { return COLORS[(String(text || 'A').charCodeAt(0)) % COLORS.length]; };

    /**
     * Modo simple: (inputId, hiddenId, contactos, filtro) → rellena el hidden y muestra un badge.
     * Modo múltiple: (inputId, null, contactos, filtro, onSelect) → llama a onSelect(contacto).
     */
    CRM.initContactSelector = function (inputId, hiddenId, contacts, filterFn, onSelect) {
        var isMulti = typeof onSelect === 'function';
        var hidden = isMulti ? null : document.getElementById(hiddenId);
        var original = document.getElementById(inputId);
        var wrap = original ? original.closest('.contact-selector') : null;
        if (!wrap) return;

        if (!isMulti) { var old = wrap.querySelector('.contact-selected-badge'); if (old) old.remove(); }
        original.style.display = '';
        original.value = '';
        var inp = original.cloneNode(true);
        original.parentNode.replaceChild(inp, original);

        var dropdown = wrap.querySelector('.contact-dropdown');
        if (!dropdown) { dropdown = document.createElement('div'); dropdown.className = 'contact-dropdown'; wrap.appendChild(dropdown); }
        dropdown.innerHTML = '';
        dropdown.classList.remove('open');

        function render(q) {
            var list = filterFn ? contacts.filter(filterFn) : contacts.slice();
            if (q) {
                var ql = q.toLowerCase();
                list = list.filter(function (c) {
                    return (c.nombre || '').toLowerCase().indexOf(ql) !== -1 || (c.email || '').toLowerCase().indexOf(ql) !== -1;
                });
            }
            dropdown.innerHTML = '';
            if (!list.length) { dropdown.innerHTML = '<div class="contact-no-results"><i class="bi bi-search"></i> Sin resultados</div>'; return; }
            list.slice(0, 10).forEach(function (c) {
                var col = CRM.color(c.nombre);
                var d = document.createElement('div');
                d.className = 'contact-option';
                d.dataset.id = c.id;
                d.innerHTML = '<span class="contact-option-avatar" style="background:' + col + '22;color:' + col + '">'
                    + CRM.esc((c.nombre || '?').substring(0, 2).toUpperCase()) + '</span><div><div class="contact-option-name">'
                    + CRM.esc(c.nombre) + '</div><div class="contact-option-sub">' + CRM.esc(c.email || c.telefono || '') + '</div></div>';
                d.addEventListener('mousedown', function (e) {
                    e.preventDefault();
                    if (isMulti) { onSelect(c); inp.value = ''; dropdown.classList.remove('open'); }
                    else { CRM.selectContact(c, inputId, hiddenId); }
                });
                dropdown.appendChild(d);
            });
        }
        function position() {
            var r = inp.getBoundingClientRect();
            dropdown.style.top = (r.bottom + 4) + 'px';
            dropdown.style.left = r.left + 'px';
            dropdown.style.width = r.width + 'px';
        }
        function open() { render(inp.value); position(); dropdown.classList.add('open'); }

        inp.addEventListener('focus', open);
        inp.addEventListener('input', open);
        inp.addEventListener('blur', function () { setTimeout(function () { dropdown.classList.remove('open'); }, 150); });
        window.addEventListener('scroll', function () { if (dropdown.classList.contains('open')) position(); }, true);

        if (!isMulti && hidden && hidden.value) {
            var found = contacts.filter(function (c) { return String(c.id) === String(hidden.value); })[0];
            if (found) CRM.selectContact(found, inputId, hiddenId);
        }
    };

    CRM.selectContact = function (c, inputId, hiddenId) {
        var input = document.getElementById(inputId);
        var hidden = document.getElementById(hiddenId);
        var wrap = input.closest('.contact-selector');
        hidden.value = c.id;
        input.value = c.nombre;
        var dd = wrap.querySelector('.contact-dropdown'); if (dd) dd.classList.remove('open');
        var badge = wrap.querySelector('.contact-selected-badge');
        if (!badge) { badge = document.createElement('div'); badge.className = 'contact-selected-badge'; wrap.appendChild(badge); }
        badge.innerHTML = '<i class="bi bi-person-fill"></i> ' + CRM.esc(c.nombre)
            + ' <span class="clear-btn" data-action="clear-contact"><i class="bi bi-x-lg"></i></span>';
        badge.querySelector('.clear-btn').dataset.args = JSON.stringify([inputId, hiddenId]);
        input.style.display = 'none';
    };

    CRM.action('clear-contact', function (inputId, hiddenId) {
        var input = document.getElementById(inputId);
        var wrap = input.closest('.contact-selector');
        var badge = wrap.querySelector('.contact-selected-badge'); if (badge) badge.remove();
        input.style.display = '';
        input.value = '';
        document.getElementById(hiddenId).value = '';
        input.focus();
    });
})();

/* País de la oportunidad = país del comercial (v2.1): el campo de solo lectura sigue al desplegable. */
(function () {
    function pintar(sel) {
        var destino = document.querySelector(sel.dataset.paisDestino);
        var opt = sel.options[sel.selectedIndex];
        if (destino) destino.value = opt && opt.value ? (opt.dataset.pais || '') : '';
    }
    document.addEventListener('change', function (ev) {
        if (ev.target.matches && ev.target.matches('select[data-pais-destino]')) pintar(ev.target);
    });
    document.addEventListener('reset', function (ev) {
        setTimeout(function () { ev.target.querySelectorAll('select[data-pais-destino]').forEach(pintar); }, 0);
    }, true);
})();
