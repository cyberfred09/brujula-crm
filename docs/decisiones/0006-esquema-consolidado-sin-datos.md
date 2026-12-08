# 0006 — Esquema consolidado y ningún dato precargado

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
Brújula CRM nace de un CRM interno con tres migraciones (esquema v0, núcleo v1, costes v1.1), una vía
de adopción de bases antiguas y seeders que cargaban países, etapas y estados propios de esa empresa.
Una versión libre debe instalarse en cualquier sitio, para cualquier negocio, sin arrastrar nada de eso.

## Decisión
1. Una sola migración inicial, `0001_esquema_inicial.sql`, generada desde la base resultante de las
   tres anteriores y depurada: sin columnas heredadas de usuarios, sin `sesiones_log`, sin las vistas
   que usaban ids fijos. Las dos vistas que quedan son `SQL SECURITY INVOKER`.
2. Sin adopción (`baseline`, `crm:adoptar`, `RolLegacyMapper`): el Wizard solo instala en una base
   vacía o reanuda una instalación a medias.
3. La instalación solo siembra **roles y permisos** (`RbacSeeder`). Países, departamentos, etapas,
   estados, clientes… empiezan vacíos. Las etapas y estados tienen una «plantilla básica» opcional
   que el administrador puede cargar con un botón (ADR 0010).
4. Los tests usan sus propios catálogos (`tests/CatalogosDePrueba.php`), nunca los de producción.

## Consecuencias
- Historial limpio: el repositorio público empieza en este esquema; las migraciones siguientes son 0002+.
- Un test (`MigracionesTest`) comprueba que una instalación nueva no trae ningún dato de negocio.
