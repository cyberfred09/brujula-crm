# 0016 — Excel (.xlsx) sin dependencias ni extensión zip

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
La v2 exporta e importa hojas de Excel (`docs/especificaciones/v2-informes-e-importacion.md`). Un
`.xlsx` es un ZIP con XML. La extensión `zip` de PHP falta en muchos hostings compartidos (y en el
contenedor de referencia), y librerías como PhpSpreadsheet son grandes para lo que necesitamos.

## Decisión
- `App\Core\Spreadsheet\ZipWriter` / `ZipReader`: ZIP propio sobre `zlib` (`gzdeflate`/`gzinflate`,
  `crc32`), extensión presente en prácticamente cualquier PHP. El lector es defensivo: lee el
  directorio central, limita entradas (200) y tamaño descomprimido (50 MiB, contra *zip bombs*),
  rechaza ZIP cifrados y comprueba el CRC de cada parte.
- `XlsxWriter`: una o varias hojas, cabecera fija con autofiltro, anchos, fechas como número de serie
  de Excel, importes como números. Los textos se escriben como *inline strings*: Excel no los evalúa
  nunca como fórmulas, así que no hay inyección de fórmulas y el valor se conserva para reimportarlo
  (por eso no se antepone `'` a los textos que empiezan por `=`).
- Las columnas de cada entidad (`App\Domain\Datos\Columnas`) son el contrato común de exportación,
  plantilla e importación: referencias por nombre, nunca por id.
- Permisos `datos.exportar` (todos los roles que ven datos) y `datos.importar` (Comercial, solo sus
  oportunidades, y Jefe de ventas), migración `0004`. Cada exportación se audita (`datos.exportados`).

## Consecuencias
- El instalador recomienda `zlib`; sin ella no se puede exportar ni importar Excel.
- No se exporta a CSV (evita la inyección de fórmulas propia de CSV); la importación sí aceptará CSV.
