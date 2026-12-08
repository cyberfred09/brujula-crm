-- Brújula CRM - Migración 0001: esquema inicial (v1.0.0).
-- MariaDB 10.4+ / MySQL 8.0+. Sin datos: los catálogos los crea cada instalación desde la interfaz.
-- INMUTABLE una vez publicada: los cambios van en migraciones nuevas.

-- Tablas ---------------------------------------------------------------------
CREATE TABLE `roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `slug` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_name` (`name`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT 'modulo.accion o * (comodín)',
  `module` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `role_permissions` (
  `role_id` int(11) NOT NULL,
  `permission_id` int(11) NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `idx_rp_permission` (`permission_id`),
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `paises` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `codigo` char(2) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `departamentos` (
  `id` varchar(5) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contactos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `es_cliente` tinyint(1) NOT NULL DEFAULT 0,
  `es_proveedor` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `clientes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `ciudad` varchar(100) DEFAULT NULL,
  `provincia` varchar(100) DEFAULT NULL,
  `codigo_postal` varchar(15) DEFAULT NULL,
  `pais_id` int(11) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `contacto_email` varchar(255) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `contacto_telefono` varchar(50) DEFAULT NULL,
  `contacto_id` int(11) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `pais_id` (`pais_id`),
  KEY `contacto_id` (`contacto_id`),
  CONSTRAINT `clientes_contacto_fk` FOREIGN KEY (`contacto_id`) REFERENCES `contactos` (`id`),
  CONSTRAINT `clientes_pais_fk` FOREIGN KEY (`pais_id`) REFERENCES `paises` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cliente_contactos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cliente_id` int(11) NOT NULL,
  `contacto_id` int(11) NOT NULL,
  `es_principal` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cli_ctc` (`cliente_id`,`contacto_id`),
  KEY `cliente_id` (`cliente_id`),
  KEY `contacto_id` (`contacto_id`),
  CONSTRAINT `cc_cliente_fk` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cc_contacto_fk` FOREIGN KEY (`contacto_id`) REFERENCES `contactos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `proveedores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `pais_id` int(11) DEFAULT NULL,
  `direccion` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `contacto_id` int(11) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `pais_id` (`pais_id`),
  CONSTRAINT `proveedores_pais_fk` FOREIGN KEY (`pais_id`) REFERENCES `paises` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `proveedor_contactos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `proveedor_id` int(11) NOT NULL,
  `contacto_id` int(11) NOT NULL,
  `es_principal` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pv_ctc` (`proveedor_id`,`contacto_id`),
  KEY `proveedor_id` (`proveedor_id`),
  KEY `contacto_id` (`contacto_id`),
  CONSTRAINT `pc_contacto_fk` FOREIGN KEY (`contacto_id`) REFERENCES `contactos` (`id`) ON DELETE CASCADE,
  CONSTRAINT `pc_proveedor_fk` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vendedores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `apellidos` varchar(100) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `departamento_id` varchar(5) DEFAULT NULL,
  `pais_id` int(11) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `departamento_id` (`departamento_id`),
  KEY `vendedores_pais_fk` (`pais_id`),
  CONSTRAINT `vendedores_dep_fk` FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`),
  CONSTRAINT `vendedores_pais_fk` FOREIGN KEY (`pais_id`) REFERENCES `paises` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role_id` int(11) DEFAULT NULL,
  `sesion_version` int(11) NOT NULL DEFAULT 0,
  `nombre_completo` varchar(150) NOT NULL,
  `email` varchar(255) NOT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `ultimo_acceso` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `vendedor_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_username` (`username`),
  UNIQUE KEY `uq_email` (`email`),
  KEY `idx_vendedor` (`vendedor_id`),
  KEY `idx_usuarios_role` (`role_id`),
  CONSTRAINT `fk_usuarios_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
  CONSTRAINT `usr_vendedor_fk` FOREIGN KEY (`vendedor_id`) REFERENCES `vendedores` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `estado_proceso` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `color` varchar(20) DEFAULT '#6b7280',
  `orden` int(11) NOT NULL DEFAULT 0,
  `es_final` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Etapa de cierre del ciclo (no vence, fin del ciclo de ventas)',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `status_oferta` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `color` varchar(20) DEFAULT '#6b7280',
  `orden` int(11) NOT NULL DEFAULT 0,
  `tipo` enum('en_curso','aceptada','rechazada') NOT NULL DEFAULT 'en_curso' COMMENT 'Significado para KPIs y margen',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `oportunidades` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nro_oferta` varchar(30) NOT NULL COMMENT 'Ej: 1/EV25/21',
  `departamento_id` varchar(5) DEFAULT NULL,
  `pais_id` int(11) DEFAULT NULL,
  `anio` year(4) DEFAULT NULL,
  `fecha_emision` date DEFAULT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `status_oferta_id` int(11) DEFAULT NULL,
  `cliente_id` int(11) DEFAULT NULL,
  `referencia` varchar(255) DEFAULT NULL COMMENT 'Descripción del producto/proyecto',
  `monto_ofertado` decimal(15,2) DEFAULT NULL,
  `monto_aprobado` decimal(15,2) DEFAULT NULL,
  `monto_rechazado` decimal(15,2) DEFAULT NULL,
  `monto_coste` decimal(15,2) DEFAULT NULL COMMENT 'Coste total de la oportunidad',
  `moneda` char(3) NOT NULL DEFAULT 'EUR' COMMENT 'ISO 4217',
  `tasa_eur` decimal(20,8) DEFAULT NULL COMMENT '1 EUR = tasa_eur moneda (congelada al guardar)',
  `tasa_fecha` date DEFAULT NULL COMMENT 'Fecha del tipo de cambio usado',
  `centro_coste` varchar(20) DEFAULT NULL,
  `quien_oferta_id` int(11) DEFAULT NULL COMMENT 'Técnico que prepara la oferta',
  `comercial_id` int(11) DEFAULT NULL COMMENT 'Comercial responsable',
  `pedido_venta` varchar(30) DEFAULT NULL,
  `proveedor_id` int(11) DEFAULT NULL,
  `pedido_compra` varchar(30) DEFAULT NULL,
  `albaran_compra` varchar(30) DEFAULT NULL,
  `albaran_venta` varchar(30) DEFAULT NULL,
  `factura_venta` varchar(30) DEFAULT NULL,
  `estado_proceso_id` int(11) DEFAULT NULL,
  `observacion` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `nro_oferta_uq` (`nro_oferta`),
  KEY `status_oferta_id` (`status_oferta_id`),
  KEY `estado_proceso_id` (`estado_proceso_id`),
  KEY `cliente_id` (`cliente_id`),
  KEY `proveedor_id` (`proveedor_id`),
  KEY `quien_oferta_id` (`quien_oferta_id`),
  KEY `comercial_id` (`comercial_id`),
  KEY `fecha_emision` (`fecha_emision`),
  KEY `op_pais_fk` (`pais_id`),
  KEY `op_dep_fk` (`departamento_id`),
  KEY `idx_op_moneda` (`moneda`),
  CONSTRAINT `op_cliente_fk` FOREIGN KEY (`cliente_id`) REFERENCES `clientes` (`id`),
  CONSTRAINT `op_comerc_fk` FOREIGN KEY (`comercial_id`) REFERENCES `vendedores` (`id`),
  CONSTRAINT `op_dep_fk` FOREIGN KEY (`departamento_id`) REFERENCES `departamentos` (`id`),
  CONSTRAINT `op_pais_fk` FOREIGN KEY (`pais_id`) REFERENCES `paises` (`id`),
  CONSTRAINT `op_proceso_fk` FOREIGN KEY (`estado_proceso_id`) REFERENCES `estado_proceso` (`id`),
  CONSTRAINT `op_proveedor_fk` FOREIGN KEY (`proveedor_id`) REFERENCES `proveedores` (`id`),
  CONSTRAINT `op_quien_fk` FOREIGN KEY (`quien_oferta_id`) REFERENCES `vendedores` (`id`),
  CONSTRAINT `op_status_fk` FOREIGN KEY (`status_oferta_id`) REFERENCES `status_oferta` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `oportunidad_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `oportunidad_id` int(11) NOT NULL,
  `tipo_evento` varchar(50) NOT NULL COMMENT 'CREACION | CAMBIO_PROCESO | CAMBIO_STATUS | CAMBIO_MONTO | CAMBIO_CLIENTE | NOTA',
  `campo` varchar(50) DEFAULT NULL COMMENT 'Nombre del campo que cambió',
  `valor_anterior` varchar(255) DEFAULT NULL,
  `valor_nuevo` varchar(255) DEFAULT NULL,
  `estado_proceso_id` int(11) DEFAULT NULL COMMENT 'Estado del proceso en el momento del evento',
  `status_oferta_id` int(11) DEFAULT NULL COMMENT 'Status de la oferta en el momento del evento',
  `nota` text DEFAULT NULL COMMENT 'Texto libre para eventos manuales',
  `usuario` varchar(100) DEFAULT 'sistema' COMMENT 'Usuario que generó el cambio (futuro)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `oportunidad_id` (`oportunidad_id`),
  KEY `tipo_evento` (`tipo_evento`),
  KEY `created_at` (`created_at`),
  KEY `estado_proceso_id` (`estado_proceso_id`),
  CONSTRAINT `log_op_fk` FOREIGN KEY (`oportunidad_id`) REFERENCES `oportunidades` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Historial completo de cambios en cada oportunidad';

CREATE TABLE `tipos_cambio` (
  `moneda` char(3) NOT NULL,
  `fecha` date NOT NULL,
  `tasa` decimal(20,8) NOT NULL COMMENT '1 EUR = tasa moneda',
  `fuente` varchar(40) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`moneda`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `actor_id` bigint(20) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(100) NOT NULL,
  `entity_id` varchar(100) NOT NULL,
  `diff_payload` longtext DEFAULT NULL CHECK (`diff_payload` is null or json_valid(`diff_payload`)),
  `ip_address` varchar(45) NOT NULL,
  `user_agent` text DEFAULT NULL,
  `previous_hash` char(64) DEFAULT NULL,
  `current_hash` char(64) NOT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_audit_hash` (`current_hash`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_actor` (`actor_id`,`created_at`),
  KEY `idx_audit_action` (`action`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Datos de la empresa que instala el CRM (fila única id = 1; la crea el Wizard).
CREATE TABLE `empresa` (
  `id` tinyint(3) unsigned NOT NULL,
  `nombre` varchar(150) NOT NULL COMMENT 'Nombre comercial o razón social',
  `telefono` varchar(50) DEFAULT NULL,
  `web` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `direccion` varchar(500) DEFAULT NULL,
  `logo` varchar(64) DEFAULT NULL COMMENT 'Fichero en storage/app/empresa/ (NULL = sin logo)',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  CONSTRAINT `chk_empresa_unica` CHECK (`id` = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auditoría append-only e historial de oportunidades -------------------------
-- El historial registra el usuario real (@crm_usuario, lo fija la app al autenticar)
-- y una nota opcional (@crm_nota).
DELIMITER $$
CREATE TRIGGER `trg_audit_logs_no_update` BEFORE UPDATE ON `audit_logs` FOR EACH ROW BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs es append-only: UPDATE no permitido';
END$$
DELIMITER ;

DELIMITER $$
CREATE TRIGGER `trg_audit_logs_no_delete` BEFORE DELETE ON `audit_logs` FOR EACH ROW BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs es append-only: DELETE no permitido';
END$$
DELIMITER ;

DELIMITER $$
CREATE TRIGGER `after_oportunidad_insert` AFTER INSERT ON `oportunidades` FOR EACH ROW BEGIN
    INSERT INTO `oportunidad_log`
        (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
         estado_proceso_id, status_oferta_id, nota, usuario)
    VALUES
        (NEW.id, 'CREACION', NULL, NULL, NEW.nro_oferta,
         NEW.estado_proceso_id, NEW.status_oferta_id,
         CONCAT('Oportunidad creada: ', IFNULL(NEW.referencia, 'Sin referencia')),
         COALESCE(@crm_usuario, 'sistema'));
END$$
DELIMITER ;

DELIMITER $$
CREATE TRIGGER `after_oportunidad_update` AFTER UPDATE ON `oportunidades` FOR EACH ROW BEGIN
    IF NOT (OLD.estado_proceso_id <=> NEW.estado_proceso_id) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_PROCESO', 'estado_proceso_id', OLD.estado_proceso_id, NEW.estado_proceso_id,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.status_oferta_id <=> NEW.status_oferta_id) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_STATUS', 'status_oferta_id', OLD.status_oferta_id, NEW.status_oferta_id,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.monto_ofertado <=> NEW.monto_ofertado) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_MONTO', 'monto_ofertado', OLD.monto_ofertado, NEW.monto_ofertado,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.monto_aprobado <=> NEW.monto_aprobado) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_MONTO', 'monto_aprobado', OLD.monto_aprobado, NEW.monto_aprobado,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.monto_rechazado <=> NEW.monto_rechazado) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_MONTO', 'monto_rechazado', OLD.monto_rechazado, NEW.monto_rechazado,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.cliente_id <=> NEW.cliente_id) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_CLIENTE', 'cliente_id', OLD.cliente_id, NEW.cliente_id,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.proveedor_id <=> NEW.proveedor_id) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_PROVEEDOR', 'proveedor_id', OLD.proveedor_id, NEW.proveedor_id,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.monto_coste <=> NEW.monto_coste) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_MONTO', 'monto_coste', OLD.monto_coste, NEW.monto_coste,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
    IF NOT (OLD.moneda <=> NEW.moneda) THEN
        INSERT INTO `oportunidad_log`
            (oportunidad_id, tipo_evento, campo, valor_anterior, valor_nuevo,
             estado_proceso_id, status_oferta_id, nota, usuario)
        VALUES
            (NEW.id, 'CAMBIO_MONEDA', 'moneda', OLD.moneda, NEW.moneda,
             NEW.estado_proceso_id, NEW.status_oferta_id, @crm_nota, COALESCE(@crm_usuario, 'sistema'));
    END IF;
END$$
DELIMITER ;

-- Vistas (SQL SECURITY INVOKER: se ejecutan con los permisos del usuario de la app) --

-- Ficha de una oportunidad con sus nombres relacionados.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_oportunidades` AS
SELECT o.id, o.nro_oferta, o.fecha_emision, o.fecha_vencimiento, o.referencia,
       o.monto_ofertado, o.monto_aprobado, o.monto_rechazado, o.monto_coste, o.moneda, o.tasa_eur, o.tasa_fecha,
       o.centro_coste, o.pedido_venta, o.pedido_compra, o.albaran_compra, o.albaran_venta, o.factura_venta,
       o.observacion, o.anio, o.updated_at,
       c.nombre AS cliente, c.id AS cliente_id,
       p.nombre AS pais, d.nombre AS departamento,
       so.nombre AS status_oferta, so.color AS status_color, so.id AS status_oferta_id, so.tipo AS status_tipo,
       ep.nombre AS estado_proceso, ep.color AS proceso_color, ep.id AS estado_proceso_id,
       ep.orden AS proceso_orden, ep.es_final AS proceso_final,
       CONCAT(v1.nombre, ' ', COALESCE(v1.apellidos, '')) AS quien_oferta, o.quien_oferta_id,
       CONCAT(v2.nombre, ' ', COALESCE(v2.apellidos, '')) AS comercial, o.comercial_id,
       pr.nombre AS proveedor, o.proveedor_id
  FROM oportunidades o
  LEFT JOIN clientes c ON o.cliente_id = c.id
  LEFT JOIN paises p ON o.pais_id = p.id
  LEFT JOIN departamentos d ON o.departamento_id = d.id
  LEFT JOIN status_oferta so ON o.status_oferta_id = so.id
  LEFT JOIN estado_proceso ep ON o.estado_proceso_id = ep.id
  LEFT JOIN vendedores v1 ON o.quien_oferta_id = v1.id
  LEFT JOIN vendedores v2 ON o.comercial_id = v2.id
  LEFT JOIN proveedores pr ON o.proveedor_id = pr.id;

-- Tiempo que cada oportunidad pasó en cada etapa (la etapa actual cuenta hasta ahora).
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_tiempos_entre_etapas` AS
WITH cambios AS (
    SELECT l.oportunidad_id, l.estado_proceso_id AS etapa_id, ep.nombre AS etapa_nombre, ep.orden AS etapa_orden,
           l.created_at AS entrada,
           LEAD(l.created_at, 1) OVER (PARTITION BY l.oportunidad_id ORDER BY l.created_at, l.id) AS salida
      FROM oportunidad_log l
      JOIN estado_proceso ep ON l.estado_proceso_id = ep.id
     WHERE l.tipo_evento IN ('CREACION', 'CAMBIO_PROCESO')
)
SELECT ca.oportunidad_id, ca.etapa_id, ca.etapa_nombre, ca.etapa_orden, ca.entrada,
       COALESCE(ca.salida, CURRENT_TIMESTAMP()) AS salida_efectiva,
       TIMESTAMPDIFF(HOUR, ca.entrada, COALESCE(ca.salida, CURRENT_TIMESTAMP())) AS horas_en_etapa,
       ROUND(TIMESTAMPDIFF(HOUR, ca.entrada, COALESCE(ca.salida, CURRENT_TIMESTAMP())) / 24.0, 1) AS dias_en_etapa
  FROM cambios ca;
