# 0010 — Etapas y estados editables con significado, no con ids fijos

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
El CRM de origen usaba ids fijos (`status_oferta_id = 3` era «aceptada», la etapa 7 era «cerrada»)
en KPIs, vistas y plantillas. Con etapas y estados creados por cada empresa eso no sirve.

## Decisión
- `estado_proceso.es_final` marca la(s) etapa(s) de cierre (no vencen y cierran el ciclo).
- `status_oferta.tipo` ENUM(`en_curso`, `aceptada`, `rechazada`) da significado a cada estado: las
  aceptadas cuentan como éxito y su precio es el importe aprobado.
- Todo el código usa esos indicadores (`Margen::aceptada()`, `cerrada()`, `vencida()` y las
  subconsultas `Margen::*_SQL`); ningún id está escrito en el código.
- Ajustes → Etapas y estados (permiso `catalogos.gestionar`): alta, edición, color, orden y borrado
  (solo si ninguna oportunidad la usa). Botón «Usar la plantilla básica» solo si ambas tablas están vacías.
- Mientras falten etapas o estados, Oportunidades muestra un aviso que lleva a configurarlos.
