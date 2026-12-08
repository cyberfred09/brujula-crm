# 0003 — CSP: excepción temporal para atributos `style=""`

- Estado: aceptada (temporal, a eliminar en v2)
- Fecha: 2026-12-06

## Contexto
El estándar exige CSP con nonce y sin `unsafe-inline`. Las vistas heredadas del CRM tienen unos 330
atributos `style="…"`. Reescribirlos todos como clases es mucho trabajo sin beneficio de seguridad
inmediato, y bloquearlos rompería la interfaz.

## Decisión
- `script-src 'self' 'nonce-…'` estricto: no queda ningún `<script>` inline ni manejador `on*=`
  (las acciones usan `data-action` y `public/assets/js/crm.js`).
- `style-src 'self' 'nonce-…'` estricto para bloques `<style>` (extraídos a `public/assets/css/`).
- Excepción: `style-src-attr 'unsafe-inline'`, que solo permite atributos `style=""`.

## Consecuencias
- Un atacante que lograse inyectar HTML podría alterar estilos, pero no ejecutar JavaScript
  (el riesgo relevante de XSS sigue cubierto). Todo dato se escapa con `$e()` igualmente.
- Tarea v2: convertir los atributos `style` en clases y quitar la excepción.
