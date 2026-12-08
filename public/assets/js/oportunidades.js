// Oportunidades: vista Kanban/Lista y cambio de etapa arrastrando tarjetas.
(function () {
    'use strict';
    var puedeMover = CRM.data('puede-mover', false);

    function setView(v) {
        document.getElementById('kanban-view').style.display = v === 'kanban' ? 'block' : 'none';
        document.getElementById('list-view').style.display = v === 'list' ? 'block' : 'none';
        document.getElementById('btn-kanban').classList.toggle('active', v === 'kanban');
        document.getElementById('btn-list').classList.toggle('active', v === 'list');
        try { localStorage.setItem('crm_view', v); } catch (e) { /* modo privado */ }
    }
    CRM.action('set-view', setView);
    var inicial = CRM.data('vista-inicial', '');
    var guardada = null;
    try { guardada = localStorage.getItem('crm_view'); } catch (e) { /* modo privado */ }
    setView(inicial || guardada || 'kanban');

    // Clic en una tarjeta (sin arrastrar) → ficha
    document.querySelectorAll('.k-card[data-href]').forEach(function (card) {
        card.addEventListener('click', function () { window.location = card.dataset.href; });
        if (!puedeMover) card.setAttribute('draggable', 'false');
    });
    if (!puedeMover) return;

    var dragId = null;
    document.querySelectorAll('.k-card').forEach(function (card) {
        card.addEventListener('dragstart', function (e) {
            dragId = card.dataset.id;
            card.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
        });
        card.addEventListener('dragend', function () { card.classList.remove('dragging'); });
    });

    function actualizarContadores() {
        document.querySelectorAll('.kanban-col').forEach(function (col) {
            var n = col.querySelectorAll('.k-card').length;
            col.querySelector('.col-badge').textContent = n;
            if (n === 0 && !col.querySelector('.kanban-empty')) {
                col.querySelector('.kanban-col-body').insertAdjacentHTML('afterbegin',
                    '<div class="kanban-empty"><i class="bi bi-inbox" style="font-size:20px;display:block;margin-bottom:5px;opacity:.3"></i>Sin oportunidades</div>');
            }
        });
    }

    document.querySelectorAll('.kanban-col').forEach(function (col) {
        col.addEventListener('dragover', function (e) { e.preventDefault(); col.classList.add('drag-over'); });
        col.addEventListener('dragleave', function () { col.classList.remove('drag-over'); });
        col.addEventListener('drop', function (e) {
            e.preventDefault();
            col.classList.remove('drag-over');
            if (!dragId) return;
            var id = dragId;
            dragId = null;
            var estado = parseInt(col.dataset.estadoId, 10);
            var card = document.getElementById('card-' + id);
            var body = col.querySelector('.kanban-col-body');
            var vacio = body.querySelector('.kanban-empty');
            if (vacio) vacio.remove();
            body.appendChild(card);
            actualizarContadores();

            CRM.postJson('api/oportunidades/' + encodeURIComponent(id) + '/proceso', { estado_proceso_id: estado })
                .then(function (r) {
                    if (!r.ok) {
                        alert(r.status === 401 ? 'Tu sesión ha caducado. Vuelve a iniciar sesión.' : 'No se pudo mover la oportunidad.');
                        location.reload();
                    }
                })
                .catch(function () { alert('Error de red: no se guardó el cambio.'); location.reload(); });
        });
    });
})();
