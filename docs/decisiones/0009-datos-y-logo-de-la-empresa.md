# 0009 — Datos y logo de la empresa que instala

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
Brújula CRM tiene su propia marca, pero cada instalación pertenece a una empresa que quiere ver su
logo y sus datos (razón social, teléfono, web, email, dirección).

## Decisión
- Tabla `empresa` de una sola fila (`id = 1` con `CHECK`). Se rellena en un paso propio del Wizard y
  se edita en Ajustes → Empresa (permiso `ajustes.gestionar`, solo Administrador). Cambios auditados.
- Logo: solo PNG, JPEG, WebP o GIF (nunca SVG: puede llevar scripts), ≤ 2 MB y ≤ 25 Mpx. Se valida con
  `getimagesize` y se **recodifica a PNG con GD** (descarta metadatos y cualquier contenido incrustado),
  reducido a 600×240 como máximo. Nombre aleatorio `logo-<16 hex>.png` en `storage/app/empresa/`, fuera
  de la web; el nombre guardado en BD se valida con una expresión estricta antes de abrir el fichero.
- Se sirve en `GET /empresa/logo` (pública, porque se ve en el login) con `ETag`, caché inmutable
  versionada por `?v=`, `nosniff` y CSP `sandbox`.
- Marca: Brújula a la izquierda de la barra superior; **logo de la empresa arriba a la derecha** en
  todas las páginas (o su nombre si no hay logo) y en la pantalla de acceso.

## Consecuencias
- Sin GD el logo se guarda validado pero sin recodificar (el Wizard avisa de que GD es recomendable).
- La tarea `limpieza` borra los logos sustituidos.
