# 0007 — Multimoneda: fuentes de tipos de cambio y tipo congelado por oportunidad

- Estado: aceptada
- Fecha: 2026-12-06
- Ampliada por la ADR 0013: las monedas ya no son una lista fija de 8 sino configurables (153 ISO 4217).

## Contexto
v1.1 permite registrar cada oportunidad en su moneda (EUR por defecto). Lista y Kanban muestran los
importes en esa moneda; el dashboard y los totales necesitan EUR. Monedas usadas por los países del CRM:
EUR, USD, GBP, CHF, MXN, CLP, COP y MAD.

## Decisión
1. **Fuentes** (sin clave, solo GET a URL fijas; no sale ningún dato del CRM):
   - **BCE** (tipos de referencia oficiales, días hábiles): USD, GBP, CHF, MXN…
   - **ExchangeRate-API** (`open.er-api.com`, uso gratuito con atribución) para las que el BCE no publica:
     CLP, COP y MAD. Se cita en el dashboard.
2. **Caché diaria** en `tipos_cambio` (1 EUR = tasa moneda). `php console tipos:actualizar` se programa a
   diario; además, al guardar una oportunidad en otra moneda se descarga si el último tipo tiene más de un día.
3. **Tipo congelado por oportunidad** (`tasa_eur`, `tasa_fecha`): se fija al crearla o al cambiar su moneda.
   Así las cifras en EUR del dashboard no varían solas con el mercado y se pueden auditar.
4. Sin conexión ni caché: la oportunidad se guarda igualmente sin tipo; el dashboard la excluye de los
   totales en EUR y avisa; `tipos:actualizar` la completa después.

## Consecuencias
- Dependencia de dos servicios externos para monedas distintas del EUR (no para el resto del CRM).
- El margen en EUR de una oportunidad usa el tipo del día de registro, no el del cobro. Si en el futuro se
  necesita el tipo real de cobro, añadir un campo «tipo de cambio de cobro» (v2).
- Cambiar las fuentes = cambiar `TipoCambioService` (las pruebas usan respuestas fijas: `tests/FakeTiposCambio.php`).
