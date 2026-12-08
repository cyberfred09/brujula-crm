# 0015 — Informes A4: impresión del navegador y gráficos SVG del servidor

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
La v2 añade informes que deben caber en una hoja A4 con el logo de la empresa y el de Brújula
(`docs/especificaciones/v2-informes-e-importacion.md`, decisión A).

## Decisión
- Cada informe es una página HTML sin menú (`/informes/{tipo}`) con hoja de estilos de impresión
  (`@page A4`, vertical u horizontal según el ancho de las tablas). El PDF lo genera el navegador
  («Guardar como PDF»): sin dependencias nuevas y válido en cualquier hosting.
- Los gráficos son SVG generados en el servidor (`App\Http\GraficoSvg`), no Chart.js: se imprimen
  nítidos, no dependen de que el JavaScript haya terminado de dibujar antes de imprimir y cada serie
  lleva una trama distinta para leerse en blanco y negro.
- Para que la hoja nunca se parta, las tablas muestran un máximo de filas y agrupan el resto en
  «Resto (n)».
- Permiso `informes.ver` (migración `0003`, que lo concede a Comercial y Jefe de ventas en instalaciones
  existentes). Alcance como en el resto del CRM: sin `oportunidades.ver_todas` solo las oportunidades
  propias y solo la hoja de vendedor propia; beneficio y costes exigen `oportunidades.ver_costes`.
- Cada informe generado se audita (`informe.generado`, con los filtros).

## Consecuencias
- Enviar informes por email o programarlos exigiría un PDF en el servidor (dompdf u otro): se puede
  añadir después reutilizando las mismas plantillas.
