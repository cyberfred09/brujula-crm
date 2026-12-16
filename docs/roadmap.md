# Roadmap — Brújula CRM

## v1.0 — primera versión libre ✅ (2026-12-08)
- [x] Código del CRM de origen (núcleo `plantilla-php-base`, RBAC, auditoría, márgenes multimoneda)
      sin historial, datos ni marca de terceros. Licencia AGPL-3.0.
- [x] Esquema consolidado y sin datos precargados (ADR 0006).
- [x] Cron web sin configuración (ADR 0008).
- [x] Datos y logo de la empresa en el Wizard y en Ajustes (ADR 0009).
- [x] Etapas y estados editables con significado (ADR 0010).
- [x] Sin triggers obligatorios: instalable en MySQL 8 con binlog y sin SUPER (ADR 0011); CI en MariaDB y MySQL.
- [x] Tests Unit / Security / Integration (89) e instalación completa por HTTP verificada.

## v1.1 — países del mundo ✅ (2026-12-08)
- [x] Carga opcional de los 249 países de ISO 3166-1 en el Wizard y en Ajustes → Países (ADR 0012).

## v1.2 — monedas configurables ✅ (2026-12-08)
- [x] 153 monedas ISO 4217 opcionales en el Wizard y en Ajustes → Monedas (ADR 0013, migración 0002).

## v1.3 — actualizar desde el navegador ✅ (2026-12-08)
- [x] Pantalla `/actualizar` para el administrador y «en mantenimiento» para el resto (ADR 0014).

## v2 — informes A4 y Excel ✅ (2.0.0, 2026-12-10)
Especificación: `docs/especificaciones/v2-informes-e-importacion.md`.
- [x] V2-a Informes A4 con los dos logos: por vendedor, beneficio bruto, costes, por departamento.
- [x] V2-b Resumen ejecutivo, embudo, seguimiento de vencidas, por cliente, ganadas/perdidas, por país y moneda; ficha imprimible.
- [x] V2-c Exportar oportunidades y directorio a Excel (.xlsx).
- [x] V2-d Importar oportunidades desde Excel/CSV con plantilla y vista previa.
- [x] V2-e Importar clientes, vendedores, contactos y proveedores.

## v2.1 — comentarios y país del comercial ✅ (2.1.0, 2026-12-16)
- [x] Comentarios en las oportunidades: solo se añaden, con fecha, hora y usuario (migración 0006).
- [x] País de la oportunidad = país de su comercial; informe por país y moneda según ese país (ADR 0018).

## v1.x — siguientes pasos
- [ ] Revisión de seguridad del proyecto completo (la de la v2 cubre sus cambios: `docs/seguridad/revision-v2.0.md`).
- [ ] Traducción de la interfaz (i18n) empezando por inglés.
- [ ] Quitar la excepción `style-src-attr` (atributos `style` → clases, ADR 0003).
- [ ] MFA para el rol Administrador.
- [ ] Proxies de confianza (`trusted_proxies`) para despliegues detrás de un proxy TLS.
- [ ] Auditoría: ocultar costes a roles con `auditoria.ver` sin `oportunidades.ver_costes`.
- [ ] Tipos de cambio: rechazar variaciones anómalas (> 20 %) de la fuente externa.
- [ ] Copias de seguridad programables desde la interfaz.
- [ ] Opcional: usuario de BD migrador separado del de la aplicación (ADR 0005).
