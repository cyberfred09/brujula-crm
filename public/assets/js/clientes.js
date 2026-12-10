// Clientes: alta/edición con varios contactos.
CRM.multiContact({
    prefix: 'cli',
    modal: 'modalCliente',
    titleId: 'modCliTitle',
    titleNew: '<i class="bi bi-building" style="color:var(--accent);margin-right:8px"></i>Nuevo Cliente',
    titleEdit: '<i class="bi bi-pencil" style="color:var(--accent);margin-right:8px"></i>Editar Cliente',
    fields: { id: 'cli_id', nombre: 'cli_nombre', nif: 'cli_nif', pais_id: 'cli_pais', direccion: 'cli_dir', ciudad: 'cli_ciudad', codigo_postal: 'cli_cp', email: 'cli_email', telefono: 'cli_tel' },
    contacts: CRM.data('contactos-seleccionables', [])
});
