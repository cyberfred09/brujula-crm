# 0004 — Recursos de terceros servidos en local y runner de tests propio

- Estado: aceptada
- Fecha: 2026-12-06

## Contexto
El CRM de origen cargaba Bootstrap 5.3.2, Bootstrap Icons 1.11.3 y Chart.js 4.4.0 desde jsDelivr y la fuente
Plus Jakarta Sans desde Google Fonts. El plan inicial de v1 mencionaba PHPUnit.

## Decisión
1. **Recursos en `public/assets/vendor/`**, las mismas versiones que ya se usaban (sin código nuevo de
   terceros). Los hashes de Bootstrap se verificaron contra sus SRI oficiales. La fuente se sirve desde
   `@fontsource/plus-jakarta-sans` (licencia OFL). `.gitattributes` los marca como binarios para que Git
   no altere los ficheros minificados.
2. **Runner de tests nativo** (`php tests/run.php`, heredado de la plantilla) en lugar de PHPUnit: el
   estándar lo admite (06-stacks) y evita introducir Composer y dependencias (principio 7).

## Consecuencias
- CSP con `'self'` sin dominios externos; sin dependencia de un CDN; no se envían las IP de los
  usuarios a Google (RGPD).
- Actualizar una librería = sustituir el fichero en `vendor/` y anotarlo en el CHANGELOG.
- Suites: `tests/Unit`, `tests/Security` y `tests/Integration` (BD temporal `crm_test_*` que se crea y se
  borra en cada ejecución; ver `tests/TestDatabase.php`).
