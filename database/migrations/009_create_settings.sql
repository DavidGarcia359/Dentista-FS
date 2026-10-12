-- 009_create_settings.sql — pares clave/valor de configuración del consultorio
-- (horario de atención semanal, regla y plantilla de recordatorios, política
-- de citas). El horario se guarda como JSON por día de la semana.

CREATE TABLE IF NOT EXISTS settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `key` VARCHAR(100) NOT NULL,
    `value` TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY settings_key_unique (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Horario de atención por defecto (provisional, se ajusta con el cliente):
-- lun-vie 09:00-19:00, sáb 09:00-14:00, dom cerrado.
INSERT IGNORE INTO settings (`key`, `value`, created_at, updated_at) VALUES (
    'business_hours',
    '{"lunes":{"v":"09:00","c":"19:00"},"martes":{"v":"09:00","c":"19:00"},"miércoles":{"v":"09:00","c":"19:00"},"jueves":{"v":"09:00","c":"19:00"},"viernes":{"v":"09:00","c":"19:00"},"sábado":{"v":"09:00","c":"14:00"},"domingo":null}',
    NOW(), NOW()
);
