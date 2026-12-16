# Revisión de seguridad — v2.1.0

- Fecha: 2026-12-16
- Alcance: cambios de la v2.1 (`git diff v2.0.0...develop`): comentarios de oportunidades, país del
  comercial, zona horaria de la sesión MySQL.

## Resultado

Sin hallazgos.

- **RBAC y alcance**: `POST /oportunidades/{id}/comentarios` exige `oportunidades.comentar` (RoutesTest) y
  comprueba el alcance del comercial (404 fuera de él, probado). En «Editar» el comentario solo se guarda
  con ese permiso. No hay rutas para editar ni borrar comentarios.
- **CSRF**: los dos formularios pasan por `CsrfMiddleware` (probado sin token → 403).
- **Entrada**: comentario recortado, vacío → 422, máximo 2.000 caracteres (también `maxlength`).
- **Salida**: el texto se escapa antes de `nl2br` (probado con HTML en el comentario); el país en
  `data-pais` y en el campo de solo lectura se escapa; el JS lo asigna con `value` (sin `innerHTML`).
- **SQL**: consultas parametrizadas; `PaisDelComercial` usa SQL constante con parámetros. La zona horaria
  de la sesión es un desfase generado por PHP (`DateTimeImmutable::format('P')`), nunca entrada del usuario.
- **Auditoría**: `oportunidad.comentada` con el texto (hasta 500 caracteres); los comentarios son append-only.
