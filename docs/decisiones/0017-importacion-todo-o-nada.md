# 0017 — Importación desde Excel: vista previa y todo o nada

- Estado: aceptada (v2, hito V2-d)
- Fecha: 2026-12-09

## Contexto

La v2 permite crear y actualizar oportunidades en bloque desde una hoja de Excel o CSV
(especificación `docs/especificaciones/v2-informes-e-importacion.md` §4, decisiones C, D y F).
Una importación a medias deja el CRM en un estado difícil de corregir, y quien sube la hoja
necesita ver qué va a pasar antes de que pase.

## Decisión

1. **Dos pasos.** Subir el fichero solo lo lee y lo valida: se guardan las filas leídas (nunca el
   fichero) en `storage/app/importaciones/<token>.json`, ligadas al usuario y a la entidad, con
   caducidad de 2 horas. La vista previa muestra cada fila como *nueva*, *actualiza*, *omitida* o
   *error*. Al confirmar se **vuelve a validar** contra los datos del momento.
2. **Todo o nada.** Con un solo error no se guarda nada; las filas buenas se guardan en una única
   transacción. Las filas con error se descargan en un .xlsx con el motivo, para corregirlas.
3. **Referencias por nombre** (cliente, comercial, proveedor, departamento, etapa y estado), sin
   distinguir mayúsculas ni tildes; el comercial también por email. Si no existe o es ambiguo, la
   fila es un error (decisión C): nunca se crean clientes ni comerciales implícitamente.
4. **Nº de oferta existente** (sin distinguir mayúsculas): se omite por defecto o, si se elige y se
   tiene `oportunidades.editar`, se actualiza; una celda vacía conserva el valor actual y el nº no
   se reescribe (decisión D). Una fila idéntica a lo guardado cuenta como omitida.
5. **Mismas reglas que el alta manual**: seis campos obligatorios (decisión F), longitudes, moneda
   activa, vencimiento ≥ emisión, alcance (sin `ver_todas`, solo filas propias) y costes (sin
   `ver_costes`, la columna se ignora con un aviso).
6. **Tipo de cambio sin red**: el de la hoja; si no, el guardado del día de emisión o anterior, o el
   último guardado (`TipoCambioService::enFecha`). Importar miles de filas no descarga nada.
7. **Trazabilidad**: cada oportunidad lleva en su historial «Importada/Actualizada desde Excel
   (fichero)» y la auditoría registra `oportunidades.importadas` con el resumen y los ids.
8. **Lectura segura**: lector .xlsx propio (ADR 0016) con XMLReader sin red ni DTD (se rechaza
   cualquier DOCTYPE), límites de ZIP, 5 MB y 5.000 filas; las fórmulas se leen por su último valor
   y nunca se evalúan. CSV con separador, BOM y Windows-1252 detectados. `.xls` y `.ods` se rechazan
   con un mensaje que explica cómo guardarlos.

## Ampliación: directorio (V2-e)

El mismo flujo importa contactos, clientes, proveedores y equipo (`ImportadorDirectorio`):

- Un registro existente se reconoce por **NIF/CIF** (clientes y proveedores; si la empresa guardada no
  tiene NIF y coincide el nombre, es la misma y recibe el NIF) o por **email** (contactos y equipo); sin
  ese dato, por nombre (y apellidos). Varias coincidencias = error que pide el NIF o el email.
- País (nombre o código ISO), departamento (código o nombre) y contacto principal (email o nombre)
  deben existir. Por eso `/importar` indica el orden: contactos → clientes y proveedores → equipo →
  oportunidades. El contacto principal queda marcado como de cliente o de proveedor.
- Un nombre que solo cambia de mayúsculas o tildes no se reescribe. La vista previa dice qué cambia.
- Permisos: `datos.importar` y el `*.gestionar` de la entidad (alta y actualización).

## Consecuencias

- El usuario puede repetir la misma hoja sin miedo: lo que ya existe no se duplica.
- La vista previa cuesta un segundo análisis al confirmar, a cambio de no confiar en un estado viejo.
- Requiere la extensión `xmlreader` para .xlsx (el instalador la recomienda); sin ella, CSV.
