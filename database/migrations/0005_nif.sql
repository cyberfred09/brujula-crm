-- Brújula CRM 2.0 — NIF/CIF opcional en clientes y proveedores (decisión B de la v2).
-- Identifica la empresa al importar desde Excel y evita duplicados con el mismo nombre.
-- Se guarda normalizado (mayúsculas, sin espacios, puntos ni guiones). No es único: puede faltar.
ALTER TABLE `clientes` ADD COLUMN `nif` VARCHAR(20) DEFAULT NULL AFTER `nombre`, ADD KEY `idx_clientes_nif` (`nif`);
ALTER TABLE `proveedores` ADD COLUMN `nif` VARCHAR(20) DEFAULT NULL AFTER `nombre`, ADD KEY `idx_proveedores_nif` (`nif`);
