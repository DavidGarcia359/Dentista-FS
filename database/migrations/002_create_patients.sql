-- 002_create_patients.sql — pacientes con borrado lógico (soft delete).
-- Esquema espejo del sistema anterior (la BD existente lo tiene ya; IF NOT EXISTS
-- lo hace compatible con instalaciones nuevas y con datos existentes).

CREATE TABLE IF NOT EXISTS patients (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(255) NOT NULL,
    last_name VARCHAR(255) NOT NULL,
    phone VARCHAR(15) NOT NULL,
    email VARCHAR(255) NULL DEFAULT NULL,
    birth_date DATE NULL DEFAULT NULL,
    referred_by VARCHAR(255) NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY patients_phone_index (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
