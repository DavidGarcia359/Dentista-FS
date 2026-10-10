-- 003_create_providers.sql — dentistas (type: internal | guest).
-- El especialista invitado no usa el sistema: solo se le agenda (user_id NULL).
-- Si se desactiva el usuario vinculado, el vínculo se limpia (ON DELETE SET NULL).

CREATE TABLE IF NOT EXISTS providers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    type VARCHAR(20) NOT NULL DEFAULT 'internal',
    specialty VARCHAR(255) NULL DEFAULT NULL,
    user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    phone VARCHAR(15) NULL DEFAULT NULL,
    email VARCHAR(255) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY providers_user_id_foreign (user_id),
    KEY providers_type_index (type),
    CONSTRAINT providers_user_id_foreign FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
