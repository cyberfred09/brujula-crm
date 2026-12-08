# v2 — Informes A4 imprimibles y exportación/importación con Excel

- Estado: **aprobada** el 2026-12-08 (decisiones en el apartado 6)
- Fecha: 2026-12-08 · Parte de Brújula CRM 1.3.0

## 1. Objetivo
1. Informes del dashboard listos para **imprimir o guardar en PDF en una hoja A4**, con el logo de
   Brújula y el de la empresa.
2. **Exportar** las oportunidades a Excel (.xlsx) e **importarlas** desde la misma hoja para crearlas
   en bloque, no una a una.
3. **Importar** también clientes, vendedores, contactos y proveedores.

## 2. Informes A4

### 2.1 Formato común (todas las hojas)
- **Una hoja A4 vertical** por informe (horizontal en los de tablas anchas), márgenes de 12 mm.
  `@page { size: A4; }` + hoja de estilos de impresión propia: sin menú, sin botones, fondo blanco,
  textos y colores pensados para papel (y escala de grises legible).
- **Cabecera:** logo de la empresa a la izquierda; a la derecha, título del informe, periodo y filtros
  aplicados (año, comercial, departamento, moneda base EUR).
- **Pie:** logo pequeño de Brújula CRM + «Generado el dd/mm/aaaa hh:mm por <usuario>» + nº de página.
- Gráficos (Chart.js, ya incluido) con tamaño fijo para papel y la tabla de datos debajo, para que el
  informe se entienda aunque se imprima en blanco y negro.
- Si una tabla no cabe, se muestra el *top N* y una fila «Resto (n)»; la hoja nunca se parte.
- Pantalla **Informes** con: selector de informe, filtros, vista previa a tamaño A4 y botones
  «Imprimir» y «Guardar como PDF» (el diálogo de impresión del navegador).

### 2.2 Informes propuestos
Los cuatro que pides (1–4) y seis más que aprovechan datos que el CRM ya tiene:

| # | Informe | Contenido | Quién |
|---|---|---|---|
| 1 | **Por vendedor** | Por comercial: ofertas, importe ofertado, ganado, perdido, tasa de éxito, ticket medio, margen; ranking y gráfico de barras. Versión individual (una hoja por comercial) para la reunión con cada uno. | Jefe de ventas, Admin; el comercial, solo la suya |
| 2 | **Beneficio bruto** | Precio − Coste de lo ganado, en EUR: total, margen %, evolución mensual (o trimestral), top 10 oportunidades por beneficio y las de margen negativo. | Con `ver_costes` |
| 3 | **Costes** | Coste por mes, por proveedor y por departamento; % del coste sobre la venta; oportunidades ganadas sin coste registrado (aviso de datos incompletos). | Con `ver_costes` |
| 4 | **Por departamento** | Por departamento: ofertado, ganado, tasa de éxito, margen y comparación con el año anterior. | Jefe de ventas, Admin |
| 5 | **Resumen ejecutivo** | Una hoja con los KPIs del periodo frente al mismo periodo del año anterior: pipeline, ganado, tasa de éxito, margen, nº de ofertas, ticket medio y 3 gráficos pequeños. Para dirección. | Jefe de ventas, Admin |
| 6 | **Embudo / pipeline** | Valor por etapa del Kanban, nº de oportunidades por etapa, tiempo medio en cada etapa (vista `v_tiempos_entre_etapas`). | Todos (con su alcance) |
| 7 | **Seguimiento: vencidas y por vencer** | Ofertas vencidas sin cerrar y las que vencen en los próximos 30 días, por comercial, con cliente, importe y días. Hoja de trabajo para la reunión semanal. | Todos (con su alcance) |
| 8 | **Por cliente** | Top clientes por importe ganado y margen; concentración (% del total en los 5 primeros); clientes sin actividad en 12 meses. | Jefe de ventas, Admin |
| 9 | **Ganadas vs. perdidas** | Por mes, comercial y departamento: nº e importe ganado/perdido; importe rechazado. | Jefe de ventas, Admin |
| 10 | **Por país y moneda** | Ventas por país del cliente y exposición por moneda (importe en cada moneda y su equivalente en EUR al tipo congelado). | Con `ver_costes` para el margen |

Además, **ficha de oportunidad imprimible** (una hoja con todos sus datos e historial) desde la propia ficha.

### 2.3 Permisos y datos
- Permiso nuevo `informes.ver` (Lectura no; Comercial sí, con su alcance; Jefe de ventas y Admin, todo).
- **Mismo alcance que el resto del CRM:** un comercial solo ve sus oportunidades; costes y márgenes
  solo con `oportunidades.ver_costes` (las columnas desaparecen, no se muestran vacías).
- Importes siempre en EUR con el tipo congelado de cada oportunidad (`Margen::TASA_SQL`).
- Las consultas reutilizan `DashboardRepository` (sin ids fijos: tipo del estado y etapa final).
- Generar un informe queda en la auditoría (`informe.generado`, con informe y filtros).

### 2.4 Cómo se genera el PDF (decisión abierta A)
**Recomendado: impresión del navegador** («Guardar como PDF»). Sin dependencias nuevas, funciona en
cualquier hosting, respeta la CSP y los gráficos salen nítidos. Alternativa: PDF en el servidor
(dompdf) para poder enviarlo por email o programarlo; añade una dependencia grande y peor soporte de
gráficos. Se puede añadir después sin rehacer los informes.

## 3. Exportar a Excel

- Botón **«Exportar a Excel»** en la lista de oportunidades: exporta **lo que se ve con los filtros
  actuales** (y con el alcance del usuario). También en clientes, contactos, proveedores y equipo.
- Fichero `.xlsx` con:
  - hoja **Oportunidades** con las mismas columnas que la plantilla de importación (cliente, comercial,
    etapa, estado… **por nombre**, no por id), fechas como fechas de Excel e importes como números;
  - columnas de coste y margen **solo** con `ver_costes`;
  - fila de cabecera fija, filtros de Excel activados y anchos ajustados.
- **Exportar → editar → importar** funciona: la misma hoja sirve para actualizar en bloque (ver 4.4).
- Seguridad: celdas que empiezan por `=`, `+`, `-`, `@` se exportan como texto (sin inyección de
  fórmulas); exportación auditada (`oportunidad.exportadas`, nº de filas y filtros).

## 4. Importar desde Excel

### 4.1 Flujo (igual para todas las entidades)
1. **Descargar la plantilla** (.xlsx): cabeceras, una fila de ejemplo, comentarios con el formato de
   cada columna y listas desplegables con los valores válidos (etapas, estados, monedas, comerciales…).
2. **Subir** el fichero (también se acepta `.csv`).
3. **Vista previa / validación** sin guardar nada: cada fila marcada como *nueva*, *actualiza*, *omitida*
   o *error*, con el motivo en lenguaje claro («Fila 14: el cliente “Acme SL” no existe»). Se puede
   descargar el informe de errores en Excel para corregirlo.
4. **Confirmar:** se importa **todo o nada** en una transacción; queda en el historial de cada
   oportunidad («Importada desde Excel») y en la auditoría un evento con el resumen.

### 4.2 Oportunidades: columnas
**Obligatorias** (las que pides): `Nº oferta`, `Fecha de emisión`, `Fecha de vencimiento`,
`Referencia`, `Cliente`, `Comercial`.

Opcionales: departamento, etapa, estado, moneda (por defecto EUR), importe ofertado / aprobado /
rechazado, coste (solo con `ver_costes`), proveedor, quién oferta, centro de coste, pedido de
venta/compra, albaranes, factura, observaciones.

Reglas:
- **Cliente / comercial / proveedor** se buscan por nombre (sin distinguir mayúsculas ni tildes); el
  comercial también por email. Etapa y estado por nombre; moneda por código ISO (solo activas);
  departamento por código o nombre; país, del cliente.
- **Etapa vacía** → la primera del Kanban; **estado vacío** → el primero «en curso».
- **Fechas**: fecha de Excel o texto `dd/mm/aaaa` / `aaaa-mm-dd`; vencimiento ≥ emisión.
- **Importes**: número de Excel o texto `1.234,56`; tipo de cambio del día de la emisión si existe
  (si no, el último disponible), congelado como en el alta manual.
- **Alcance**: un comercial solo puede importar oportunidades suyas (comercial = él mismo).
- **Duplicados** por nº de oferta → decisión abierta D.

### 4.3 Clientes, vendedores, contactos y proveedores
| Entidad | Obligatorias | Opcionales | Se reconoce por |
|---|---|---|---|
| Clientes | Nombre | NIF/CIF (nuevo, decisión B), dirección, ciudad, provincia, CP, país (nombre o ISO), email, teléfono, contacto | NIF si lo hay; si no, nombre |
| Vendedores | Nombre | Apellidos, email, departamento, país | Email; si no, nombre + apellidos |
| Contactos | Nombre | Email, teléfono, es cliente, es proveedor | Email; si no, nombre |
| Proveedores | Nombre | NIF/CIF (nuevo), país, dirección, email, teléfono, contacto | NIF si lo hay; si no, nombre |

Orden recomendado (la pantalla lo indica): contactos → clientes y proveedores → vendedores → oportunidades.

### 4.4 Permisos, límites y seguridad
- Permiso nuevo `datos.importar` (Admin y Jefe de ventas; el Comercial solo sus oportunidades) y
  `datos.exportar` (todos los que ven los datos, con su alcance).
- Límites: 5 MB y 5 000 filas por fichero; tiempo máximo de validación.
- Lector de `.xlsx` propio (ZIP + XML de la hoja), sin librerías externas: protección contra *zip
  bombs* (tamaño descomprimido máximo), XML sin entidades externas (XXE), solo la primera hoja, solo
  valores (las fórmulas se leen por su resultado guardado). Requiere la extensión `zip` de PHP (el
  Wizard la comprobará; sin ella se puede importar CSV).
- Escritor de `.xlsx` propio (mínimo: una hoja, estilos básicos, cabecera fija, autofiltro).

## 5. Hitos propuestos
| Hito | Contenido |
|---|---|
| **V2-a** | Infraestructura de informes (plantilla A4, cabecera con los dos logos, pie, impresión), permiso `informes.ver` y los informes 1–4 (los tuyos). |
| **V2-b** | Informes 5–10 y ficha de oportunidad imprimible. |
| **V2-c** | Escritor `.xlsx` y exportación de oportunidades y directorio. |
| **V2-d** | Lector `.xlsx`/CSV, plantilla, vista previa y **importación de oportunidades**. |
| **V2-e** | Importación de clientes, vendedores, contactos y proveedores (+ NIF si se aprueba). |
| **v2.0.0** | Revisión de seguridad, instalación limpia y actualización desde 1.3 verificadas, release. |

Los hitos se integran en `develop` y se publican juntos en la 2.0.0 (decisión E).

## 6. Decisiones (aprobadas el 2026-12-08)

**A** impresión del navegador · **B** sí, NIF/CIF opcional · **C** error en la fila · **D** omitir por defecto,
actualizar como opción · **E** todo junto en la **v2.0.0** (los hitos se integran en `develop`) · **F** sí, los 6
campos también en el alta manual (las oportunidades antiguas los completan al editarse).

Planteamiento original:
- **A. PDF:** ¿impresión del navegador (recomendado) o PDF generado en el servidor?
- **B. NIF/CIF:** ¿añadir un campo de identificación fiscal opcional a clientes y proveedores? Evita
  duplicados al importar (dos clientes con el mismo nombre). Recomendado: sí.
- **C. Referencias que no existen al importar oportunidades** (cliente o comercial desconocido):
  ¿error en la fila (recomendado: obliga a importar antes clientes y equipo) o crear el cliente
  automáticamente?
- **D. Nº de oferta que ya existe:** ¿omitir la fila (recomendado por defecto) o actualizar la
  oportunidad con los datos del Excel (opción a elegir en la vista previa)?
- **E. Entregas:** ¿publicar cada hito como 1.4, 1.5… o todo junto en la 2.0?
- **F. Formulario manual:** ¿exigir también los 6 campos obligatorios al crear una oportunidad a mano
  (hoy solo el nº de oferta), para que importación y alta manual tengan las mismas reglas?
