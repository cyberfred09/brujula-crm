-- Brújula CRM: crea la base de datos y su usuario con MÍNIMO PRIVILEGIO (opcional).
-- En un hosting con cPanel/Plesk basta con crear la base y el usuario desde su panel.
-- Ejecutar como administrador de MariaDB/MySQL, cambiando antes la contraseña.
-- Después, usar estos datos en el Wizard (/install) o en config/database.php (nunca en Git).
--
-- Privilegios SOLO sobre brujula.* (ninguno global: sin SUPER, FILE, PROCESS, GRANT...).
-- Incluye DDL sobre su propia base porque las migraciones (`php console migrate`) las aplica
-- la propia aplicación (ADR 0001). El Wizard avisa si el usuario tiene privilegios globales.

CREATE DATABASE IF NOT EXISTS brujula CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'brujula_app'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASEÑA';
CREATE USER IF NOT EXISTS 'brujula_app'@'127.0.0.1' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASEÑA';

GRANT SELECT, INSERT, UPDATE, DELETE,
      CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE VIEW, SHOW VIEW, TRIGGER
   ON brujula.* TO 'brujula_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE,
      CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE VIEW, SHOW VIEW, TRIGGER
   ON brujula.* TO 'brujula_app'@'127.0.0.1';

FLUSH PRIVILEGES;
