-- Brújula CRM 2.1 — Comentarios de las oportunidades y país de la oportunidad = país de su comercial.

-- Comentarios: solo se añaden (no se editan ni se borran); cada uno guarda quién y cuándo.
CREATE TABLE `oportunidad_comentarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `oportunidad_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `usuario` varchar(150) NOT NULL COMMENT 'Nombre del autor al escribirlo',
  `texto` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_op_comentarios` (`oportunidad_id`, `created_at`),
  KEY `op_coment_usuario_fk` (`usuario_id`),
  CONSTRAINT `op_coment_op_fk` FOREIGN KEY (`oportunidad_id`) REFERENCES `oportunidades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `op_coment_usuario_fk` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Comentarios del equipo en cada oportunidad';

-- Como en 0003: en una instalación nueva RbacSeeder concede el permiso después.
INSERT IGNORE INTO `permissions` (`name`, `module`, `description`)
VALUES ('oportunidades.comentar', 'oportunidades', 'Añadir comentarios a las oportunidades que puede ver');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id FROM `roles` r JOIN `permissions` p ON p.name = 'oportunidades.comentar'
 WHERE r.slug IN ('comercial', 'jefe-ventas');

-- El país de cada oportunidad pasa a ser el de su comercial (sin tocar la fecha de modificación).
UPDATE `oportunidades` o LEFT JOIN `vendedores` v ON v.id = o.comercial_id
   SET o.pais_id = v.pais_id, o.updated_at = o.updated_at
 WHERE NOT (o.pais_id <=> v.pais_id);
