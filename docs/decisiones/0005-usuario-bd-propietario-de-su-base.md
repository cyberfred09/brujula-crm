# 0005 — El usuario de BD de la aplicación es propietario de SU base (DDL incluido)

- Estado: aceptada (sustituye la parte de «solo DML» del P0)
- Fecha: 2026-12-06

## Contexto
Un usuario con solo SELECT/INSERT/UPDATE/DELETE (+TRIGGER) no puede aplicar migraciones. Con migraciones
versionadas, las aplica la propia aplicación (Wizard y `console migrate`), como en la plantilla, donde
el rol de PostgreSQL es dueño de su esquema.

## Decisión
`brujula_app` tiene privilegios de datos y de esquema **solo sobre `su base (`brujula.*`)`**
(`database/crear_usuario_app.sql`): CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE VIEW, SHOW VIEW y
TRIGGER. Ningún privilegio global (SUPER, FILE, PROCESS, GRANT, CREATE USER…). El Wizard avisa si el
usuario tiene privilegios globales (p. ej. si se usa `root`).

## Consecuencias
- Cumple el principio 4 (mínimo privilegio a nivel de servidor) con el mismo modelo que la plantilla.
- Alternativa descartada por ahora: dos usuarios (migrador y aplicación). Se puede adoptar en v2 si
  el hosting lo permite.
- El trigger de `audit_logs` impide UPDATE/DELETE a la app; un usuario con TRIGGER podría borrar el
  trigger, pero la cadena de hashes lo delataría en `audit:verify`.
