# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/); versiones SemVer.

## [Sin publicar] — 2.1.0

### Añadido
- **Comentarios en las oportunidades**: en la ficha y en «Editar» hay un campo «Comentario» (opcional)
  para dejar constancia de un cambio de estado o un evento que el equipo deba conocer. Debajo aparece el
  histórico, del más reciente al más antiguo, con fecha, hora y usuario. Los comentarios solo se añaden:
  no se editan ni se borran. Salen también en la ficha impresa. Permiso nuevo `oportunidades.comentar`
  (Comercial y Jefe de ventas; el rol Lectura los ve pero no comenta). Auditado (`oportunidad.comentada`).

### Cambiado
- **El país de la oportunidad es el de su comercial** (ADR 0018): se muestra en el formulario al elegir
  el comercial, se guarda al crear, editar o importar, y sigue al comercial si cambia de país en Equipo.
  El informe «Por país y moneda» agrupa ahora por ese país (antes, por el país del cliente).

### Corregido
- **Hora de los registros**: la conexión a MySQL/MariaDB usa la zona horaria de la aplicación
  (`app.timezone`). Antes, si el servidor de base de datos estaba en UTC, el historial, la «última
  actualización» y los comentarios se guardaban con una o dos horas de diferencia. Los registros
  anteriores a la actualización conservan la hora con la que se guardaron.
- Ficha de la oportunidad: los nombres con «&» o comillas se mostraban escapados dos veces y los saltos de
  línea de «Observaciones» aparecían como `<br />`.

### Actualizar desde 2.0
- Migración `0006_comentarios_pais_comercial` (botón «Actualizar la base de datos»): crea la tabla de
  comentarios, el permiso para los roles predeterminados y asigna a cada oportunidad el país de su comercial.
  Revisa en Equipo que cada comercial tenga su país.

## [2.0.0] — 2026-12-10

### Añadido
- **Informes A4** (menú «Informes», permiso `informes.ver`): por vendedor (comparativa y hoja individual
  frente al año anterior), beneficio bruto, costes y por departamento. Una hoja A4 con el logo de la
  empresa y el de Brújula, lista para imprimir o guardar como PDF; gráficos SVG legibles en grises
  (ADR 0015). Cada usuario ve solo lo que su alcance le permite. Auditado (`informe.generado`).
- Más informes A4: **resumen ejecutivo** (KPIs frente al año anterior y cartera abierta), **embudo por
  etapas** (con días de media en cada etapa), **vencidas y por vencer** a fecha de hoy, **por cliente**
  (peso de los 5 primeros y clientes sin actividad en 12 meses), **ganadas frente a perdidas** y **por
  país y moneda**. Embudo y vencidas, para todos con su alcance; el resto, para quien ve todo el equipo.
- **Ficha de oportunidad imprimible** (botón «Imprimir» en la ficha): datos, importes, coste y margen
  (con permiso), documentos, observaciones, tiempo en cada etapa e historial, en una hoja A4.
- **Exportar a Excel** (.xlsx) en oportunidades, clientes, contactos, proveedores y equipo: lo que se ve
  con los filtros actuales y el alcance del usuario; el coste solo con permiso. Fechas e importes como
  valores de Excel, cabecera fija con filtros y hoja «Información». Sin dependencias ni extensión zip
  (ADR 0016). Permiso `datos.exportar`; auditado (`datos.exportados`).
- **Importar oportunidades desde Excel o CSV** (botón «Importar desde Excel» en Oportunidades):
  plantilla .xlsx con desplegables y hoja de valores válidos, vista previa fila a fila (nuevas,
  actualizan, omitidas, con errores) y **todo o nada**. Cliente, comercial y demás se buscan por nombre
  sin tildes ni mayúsculas; un nº de oferta existente se omite o, si se elige, se actualiza sin borrar
  lo que la hoja deja vacío. Las filas con error se descargan con el motivo. Sirve también un fichero
  exportado. Permisos `datos.importar` y `oportunidades.crear`; historial y auditoría
  (`oportunidades.importadas`). ADR 0017.
- **Importar contactos, clientes, proveedores y equipo** desde Excel o CSV, con el mismo flujo
  (plantilla, vista previa, todo o nada, informe de errores). Página «Importar desde Excel»
  (`/importar`) con el orden recomendado y botón en cada lista. Clientes y proveedores se reconocen por
  NIF/CIF (o por nombre), contactos y comerciales por email (o por nombre); país, departamento y
  contacto principal deben existir. Auditado (`contactos.importados`, `clientes.importados`,
  `proveedores.importados`, `vendedores.importados`).
- **NIF/CIF** opcional en clientes y proveedores: formulario, ficha, búsqueda y exportación. Se guarda
  sin espacios, puntos ni guiones, y no se admiten dos registros activos con el mismo.

- **`php console user:password USUARIO|EMAIL`**: restablece la contraseña desde el servidor cuando
  nadie puede entrar (p. ej. el administrador la olvidó). La pide sin eco, la recibe por tubería o
  genera una con `--generar`; mismas reglas que la aplicación, cierra las sesiones del usuario,
  levanta su bloqueo por intentos fallidos y queda auditado (`usuario.password_reset`).

### Cambiado
- El alta y la edición de oportunidades exigen nº de oferta, fechas de emisión y vencimiento
  (vencimiento no anterior a la emisión), referencia, cliente y comercial: las mismas reglas que la
  importación.
- El instalador recomienda la extensión `xmlreader` (importar .xlsx; sin ella, CSV).
- El menú superior cabe en pantallas medianas: por debajo de 1440 px muestra solo iconos (salvo la
  sección activa), con el nombre como tooltip.

### Seguridad
- Revisión de la v2 (`docs/seguridad/revision-v2.0.md`): sin hallazgos críticos, altos ni medios. El
  lector `.xlsx` rechaza cualquier DTD en todo el documento, las hojas admiten como máximo 200 columnas y
  una importación no puede aplicarse dos veces por un doble clic.

### Corregido
- Equipo: los apellidos (100) y el código de departamento (5) se validan con la longitud de la base de
  datos; antes un valor más largo daba un error 500 en MySQL estricto.

### Actualizar desde 1.3
- Migraciones `0003_permiso_informes` (`informes.ver` para Comercial y Jefe de ventas) y
  `0004_permisos_excel` (`datos.exportar` para Lectura, Comercial y Jefe de ventas; `datos.importar`
  para Comercial y Jefe de ventas) y `0005_nif` (columna NIF/CIF en clientes y proveedores; los
  existentes quedan sin NIF). Se aplican con el botón «Actualizar la base de datos».

## [1.3.0] — 2026-12-08

### Añadido
- Actualizar la base de datos desde el navegador: tras subir una versión nueva, el administrador ve la
  pantalla «Actualizar a Brújula CRM X» con las migraciones pendientes y un botón; el resto de usuarios
  ve «en mantenimiento» hasta que termine. Auditado (`system.updated`). Ya no hace falta la consola (ADR 0014).

### Cambiado
- Las tareas automáticas esperan a que la base de datos esté al día.

### Actualizar desde 1.2
- Sube los archivos nuevos encima (sin borrar `config/` ni `storage/`). Esta versión no tiene migraciones.
  A partir de ahora, cada actualización se completa entrando como administrador.

## [1.2.0] — 2026-12-08

### Añadido
- Monedas configurables: 153 monedas ISO 4217 con tipo de cambio diario. Casilla «Cargar todas las monedas
  del mundo» en el paso Empresa del Wizard (marcada por defecto) y Ajustes → Monedas para añadir una,
  cargarlas todas, activarlas o desactivarlas (ADR 0013).

### Cambiado
- Las oportunidades nuevas solo admiten las monedas activas; las existentes conservan la suya.
- Los tipos de cambio se descargan para todas las monedas de la instalación.

### Actualizar desde 1.0 o 1.1
- Sube los archivos nuevos y ejecuta `php console migrate` (migración `0002_monedas`). Se conservan las
  monedas que ya usan tus oportunidades; el resto se añade desde Ajustes → Monedas.

## [1.1.0] — 2026-12-08

### Añadido
- Países del mundo (249, ISO 3166-1, en español): casilla en el paso Empresa del Wizard (marcada por
  defecto) y botón «Cargar todos los países del mundo» en Ajustes → Países para instalaciones existentes.
  Solo añade los que faltan, sin tocar los existentes (ADR 0012).

### Corregido
- Las oportunidades nuevas ya no reciben el país con id 1 por defecto (herencia del CRM de origen).

## [1.0.0] — 2026-12-08

Primera versión libre (AGPL-3.0). Nace del código de un CRM interno, sin su historial ni sus datos.

### Añadido
- Marca propia Brújula CRM (logo y favicon).
- Paso «Empresa» en el Wizard: razón social, teléfono, web, email, dirección y logo (validado y
  recodificado a PNG). Se muestra arriba a la derecha en todas las páginas y en el login.
- Ajustes: Empresa (solo Administrador) y Etapas y estados (alta, edición, color, orden, borrado
  protegido y plantilla básica opcional). Usuarios y Auditoría agrupados en Ajustes.
- Etapas con «etapa final» y estados con tipo (en curso, aceptada, rechazada): los KPIs ya no
  dependen de ids fijos.
- Tareas programadas sin cron del sistema (cron web): tipos de cambio, verificación semanal de la
  auditoría con aviso en la interfaz y limpieza. `console cron:run` y `cron:status`.
- Compatible con MySQL 8 y MariaDB sin privilegios especiales: el historial de oportunidades lo escribe
  la aplicación y los triggers append-only de la auditoría son opcionales (ADR 0011). CI en ambos motores.

### Cambiado
- Esquema consolidado en una sola migración `0001_esquema_inicial` sin columnas ni vistas heredadas.
- La instalación no carga ningún dato de negocio (ni países, ni etapas, ni estados): solo roles y permisos.

### Eliminado
- Adopción de instalaciones antiguas (`crm:adoptar`, modo adopción del Wizard) y redirecciones `*.php`.
