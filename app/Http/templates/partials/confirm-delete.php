<?php
defined('APP_ENTRY') || exit;
/**
 * Modal común de confirmación de borrado. Lo abre la acción JS «delete»:
 *   <button data-action="delete" data-url="/ruta/eliminar" data-name="Nombre">
 *
 * @var string $csrfField
 */
?>
<div class="modal fade modal-crm" id="modalConfirm" tabindex="-1">
    <div class="modal-dialog modal-sm"><div class="modal-content">
        <div class="modal-header">
            <h6 class="modal-title"><i class="bi bi-exclamation-triangle-fill" style="color:var(--red);margin-right:6px"></i>Confirmar</h6>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body"><p style="font-size:13.5px">¿Eliminar <strong id="delName"></strong>? Esta acción no se puede deshacer.</p></div>
        <div class="modal-footer">
            <button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancelar</button>
            <form id="delForm" method="POST" action="" style="display:inline">
                <?= $csrfField ?>
                <button type="submit" class="btn-primary-crm" style="background:var(--red);border:none">Eliminar</button>
            </form>
        </div>
    </div></div>
</div>
