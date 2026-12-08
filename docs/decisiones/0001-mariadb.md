# 0001 — MariaDB/MySQL en lugar de PostgreSQL

- Estado: aceptada
- Fecha: 2026-12-06

## Contexto
El estándar toma PostgreSQL como BD de referencia. El CRM ya funciona sobre MariaDB 10.4 (XAMPP en
local) y está pensado para hosting compartido, donde lo habitual es MySQL/MariaDB.

## Decisión
Se mantiene MariaDB/MySQL (≥ 10.4 / 8.0) como BD del proyecto.

## Consecuencias
- Rol de la app sin privilegios: `crm_app` con solo DML (`database/crear_usuario_app.sql`).
- Las migraciones deben tener en cuenta que en MySQL/MariaDB los DDL hacen commit implícito: se validarán
  en una BD temporal en lugar de con ROLLBACK.
- Vistas y triggers sin `DEFINER` de superusuario y con `SQL SECURITY INVOKER`.
