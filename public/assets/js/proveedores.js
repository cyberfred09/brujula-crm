// Proveedores: alta/edición con varios contactos.
CRM.multiContact({
    prefix: 'pv',
    modal: 'modalProveedor',
    titleId: 'modPvTitle',
    titleNew: '<i class="bi bi-truck" style="color:var(--accent);margin-right:8px"></i>Nuevo Proveedor',
    titleEdit: '<i class="bi bi-pencil" style="color:var(--accent);margin-right:8px"></i>Editar Proveedor',
    fields: { id: 'pv_id', nombre: 'pv_nombre', nif: 'pv_nif', pais_id: 'pv_pais', direccion: 'pv_dir', email: 'pv_email', telefono: 'pv_tel' },
    contacts: CRM.data('contactos-seleccionables', [])
});
