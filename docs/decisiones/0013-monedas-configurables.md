# 0013 — Monedas configurables: tabla `monedas` y lista ISO 4217

- Estado: aceptada (amplía la ADR 0007)
- Fecha: 2026-12-08

## Contexto
Hasta la 1.1 las monedas eran una lista fija de 8 en el código (`Monedas::LISTA`), heredada del CRM de
origen. Cada empresa necesita las suyas, y como con los países (ADR 0012), sin imponer ninguna.

## Decisión
- `MonedasDelMundo::LISTA`: 153 monedas ISO 4217 vigentes que tienen tipo de cambio en el BCE o en
  ExchangeRate-API (nombre en español de iso-codes 4.18, símbolo y decimales de ICU 76; las 8 de la v1.0
  conservan su formato). Fuera: retiradas (HRK, ANG, SLL, ZWL), unidades de cuenta (XDR, CLF) y
  códigos no ISO (CNH, GGP…). Dentro las nuevas XCG y ZWG.
- Tabla `monedas` (migración `0002_monedas`): solo `codigo` y `activa`; los datos vienen de la lista.
  El **EUR** es la moneda base (totales, márgenes, tipos) y la migración lo crea siempre: es parte del
  funcionamiento, no un dato de negocio. Al actualizar desde 1.0/1.1 se añaden las monedas que ya usan
  las oportunidades, para no romper nada.
- Wizard (paso Empresa): casilla «Cargar todas las monedas del mundo», marcada por defecto. Sin ella,
  solo EUR.
- Ajustes → Monedas (`catalogos.gestionar`): añadir una, cargar todas (solo las que faltan), activar y
  desactivar (no se borran). El EUR no se desactiva. Todo auditado (`moneda.*`).
- Una oportunidad nueva solo admite monedas activas; una existente conserva la suya aunque se desactive.
- Los tipos de cambio se descargan para todas las monedas de la tabla (activas o no).

## Consecuencias
- Actualizar a la 1.2 requiere aplicar la migración (`php console migrate`).
- Añadir una moneda nueva al mundo = editar `MonedasDelMundo` (sin migración).
