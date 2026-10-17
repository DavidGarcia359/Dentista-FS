-- 020_create_audit_logs.sql — bitácora de auditoría (Fase 3).
-- Registra accesos y cambios sensibles: login, pacientes, citas,
-- consentimientos, configuración, usuarios, adjuntos.
--
-- En producción existía una tabla audit_logs de la era Laravel con otro
-- esquema (auditable_type/auditable_id). Se elimina y se recrea con el
-- esquema propio del rebuild.

DROP TABLE IF EXISTS audit_logs;

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    user_name VARCHAR(100) NULL,
    action VARCHAR(50) NOT NULL,
    entity_type VARCHAR(50) NULL,
    entity_id INT UNSIGNED NULL,
    details TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_created (created_at),
    INDEX idx_audit_action (action),
    INDEX idx_audit_entity (entity_type, entity_id),
    INDEX idx_audit_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
