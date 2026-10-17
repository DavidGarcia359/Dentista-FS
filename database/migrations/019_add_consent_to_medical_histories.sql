-- 019_add_consent_to_medical_histories.sql — aviso de privacidad y
-- consentimiento registrado por paciente (Fase 3). Referencia: jb ya
-- tenía consent_agreed_at y privacy_agreed_at; en producción la tabla
-- viva de la era Laravel también, por eso se añaden solo si faltan.

SET @has_privacy = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'medical_histories'
      AND COLUMN_NAME = 'privacy_agreed_at'
);
SET @sql = IF(@has_privacy = 0,
    'ALTER TABLE medical_histories ADD COLUMN privacy_agreed_at TIMESTAMP NULL DEFAULT NULL AFTER dental_observations',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_consent = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'medical_histories'
      AND COLUMN_NAME = 'consent_agreed_at'
);
SET @sql = IF(@has_consent = 0,
    'ALTER TABLE medical_histories ADD COLUMN consent_agreed_at TIMESTAMP NULL DEFAULT NULL AFTER privacy_agreed_at',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
