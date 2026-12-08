-- Brújula CRM 1.2.0 — Monedas configurables (ADR 0013).
-- Qué monedas se pueden usar en las oportunidades. Nombre, símbolo y decimales vienen de
-- App\Domain\Crm\MonedasDelMundo (ISO 4217); aquí solo se guarda cuáles tiene esta instalación.
CREATE TABLE `monedas` (
  `codigo` char(3) NOT NULL COMMENT 'ISO 4217',
  `activa` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 = no se ofrece en oportunidades nuevas',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- El EUR es la moneda base (totales, márgenes y tipos de cambio): siempre existe.
INSERT INTO `monedas` (`codigo`) VALUES ('EUR');

-- Instalaciones 1.0/1.1: se conservan las monedas que ya usan sus oportunidades.
INSERT INTO `monedas` (`codigo`)
SELECT DISTINCT `moneda` FROM `oportunidades` WHERE `moneda` <> 'EUR';
