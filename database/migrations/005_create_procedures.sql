-- 005_create_procedures.sql — catálogo de procedimientos.
-- default_duration_minutes alimenta la duración por defecto de las citas
-- (editable al agendar); requires_deposit/deposit_percent definen el anticipo
-- del 50% en trabajos grandes (placa, puente…).

CREATE TABLE IF NOT EXISTS procedures (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    category VARCHAR(50) NOT NULL,
    default_duration_minutes INT UNSIGNED NOT NULL,
    base_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    requires_deposit TINYINT(1) NOT NULL DEFAULT 0,
    deposit_percent TINYINT UNSIGNED NOT NULL DEFAULT 50,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY procedures_category_index (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
