-- 010_create_provider_blocks.sql — bloqueos de agenda por dentista o globales
-- (vacaciones, festivos, ausencias). provider_id NULL = bloqueo global
-- (cierra la agenda para todos).

CREATE TABLE IF NOT EXISTS provider_blocks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    provider_id BIGINT UNSIGNED NULL DEFAULT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    reason VARCHAR(255) NULL DEFAULT NULL,
    type VARCHAR(20) NOT NULL DEFAULT 'absence',
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY provider_blocks_provider_id_starts_at_ends_at_index (provider_id, starts_at, ends_at),
    CONSTRAINT provider_blocks_provider_id_foreign FOREIGN KEY (provider_id)
        REFERENCES providers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
