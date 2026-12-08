# 0012 — Países del mundo: carga opcional, nunca automática

- Estado: aceptada (matiza el punto 3 de la ADR 0006)
- Fecha: 2026-12-08

## Contexto
La ADR 0006 deja la instalación sin ningún dato de negocio, países incluidos. En la práctica casi todos
los usuarios quieren la lista completa de países para clientes y proveedores, y darlos de alta uno a uno
es tedioso.

## Decisión
- `App\Domain\Crm\PaisesDelMundo::LISTA`: los 249 códigos de ISO 3166-1 con su nombre en español,
  generados desde iso-codes 4.18 (traducción de Debian) con el nombre común y erratas corregidas.
  Son datos de código, no una migración: el esquema sigue sin datos.
- **Wizard**, paso Empresa: casilla «Cargar todos los países del mundo», **marcada por defecto**. Quien
  instala decide; la carga va en la misma transacción que la empresa y el administrador.
- **Ajustes → Países**: botón «Cargar todos los países del mundo (faltan N)» mientras falte alguno.
  Solo añade los códigos que no existen; no cambia nombres editados ni reactiva los dados de baja.
  Auditado (`pais.world_loaded`).
- Se elimina la asignación de país por id fijo al crear oportunidades (heredada: «España = id 1»).

## Consecuencias
- Sin la casilla, la instalación sigue sin ningún dato de negocio (lo comprueba `MigracionesTest`).
- La lista se actualiza editando `PaisesDelMundo` (no requiere migración).
