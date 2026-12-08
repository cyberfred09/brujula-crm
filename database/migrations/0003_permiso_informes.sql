-- Brújula CRM 2.0 — Permiso de informes A4 (docs/especificaciones/v2-informes-e-importacion.md).
-- En una instalación nueva los roles aún no existen: aquí solo se crea el permiso y RbacSeeder lo
-- concede después. En una actualización se concede a los roles predeterminados que ya existen.
INSERT IGNORE INTO `permissions` (`name`, `module`, `description`)
VALUES ('informes.ver', 'informes', 'Ver e imprimir informes (cada usuario, con el alcance de sus oportunidades)');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p ON p.name = 'informes.ver'
 WHERE r.slug IN ('comercial', 'jefe-ventas');
