# 0011 — Ningún trigger obligatorio: historial en la aplicación y append-only opcional

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
La primera ejecución de la release en MySQL 8.4 falló: con el binlog activo (por defecto en MySQL 8 y
habitual en hostings) un usuario sin SUPER no puede crear triggers (error 1419) y nadie que use un
hosting compartido puede conceder SUPER ni cambiar `log_bin_trust_function_creators`. El esquema
heredado tenía cuatro triggers: dos que hacen `audit_logs` append-only y dos que escribían el historial
de cada oportunidad (`oportunidad_log`) con el usuario tomado de `@crm_usuario`.

## Decisión
1. **El historial lo escribe la aplicación** (`HistorialOportunidad`, desde `OportunidadRepository`,
   en la misma transacción que el cambio y con el usuario explícito). Desaparecen los triggers
   `after_oportunidad_*` y la variable de sesión `@crm_usuario`.
2. **Los triggers append-only de `audit_logs` son opcionales**: van precedidos de `-- brujula:opcional`;
   si el servidor los rechaza por privilegios (1419, 1227, 1142) se omiten, `migrate` lo avisa y el
   Wizard lo explica al terminar. La cadena de hashes (`audit:verify` y la tarea semanal) sigue
   detectando cualquier alteración. Mismo criterio que KALYX (ADR-0038 de KALYX).
3. El CI prueba MariaDB y MySQL 8.4 (binlog activo, usuario sin SUPER).

## Consecuencias
- Brújula se instala en MySQL 8 y MariaDB sin privilegios especiales.
- Un `UPDATE oportunidades` hecho a mano fuera de la aplicación ya no deja historial (antes sí).
