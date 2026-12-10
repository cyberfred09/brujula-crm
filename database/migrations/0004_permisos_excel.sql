-- Brújula CRM 2.0 — Permisos de exportación e importación con Excel (ADR 0016).
-- Como en 0003: en una instalación nueva solo se crean los permisos (RbacSeeder los concede después);
-- en una actualización se conceden a los roles predeterminados que ya existen.
INSERT IGNORE INTO `permissions` (`name`, `module`, `description`) VALUES
  ('datos.exportar', 'datos', 'Exportar a Excel las listas que puede ver (con su alcance)'),
  ('datos.importar', 'datos', 'Importar desde Excel (el comercial, solo sus oportunidades)');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p ON p.name = 'datos.exportar'
 WHERE r.slug IN ('lectura', 'comercial', 'jefe-ventas');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p ON p.name = 'datos.importar'
 WHERE r.slug IN ('comercial', 'jefe-ventas');
