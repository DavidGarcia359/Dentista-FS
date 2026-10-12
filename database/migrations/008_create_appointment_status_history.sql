-- 008_create_appointment_status_history.sql — historial de cambios de estatus
-- por cita (quién cambió, de qué estatus a cuánd, con notas).
-- user_id es el usuario del sistema que hizo el cambio; si se elimina,
-- el vínculo se limpia pero el registro se conserva (ON DELETE SET NULL).

CREATE TABLE IF NOT EXISTS appointment_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id BIGINT UNSIGNED NOT NULL,
    from_status VARCHAR(20) NULL DEFAULT NULL,
    to_status VARCHAR(20) NOT NULL,
    user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY appointment_status_history_appointment_id_foreign (appointment_id),
    KEY appointment_status_history_user_id_foreign (user_id),
    CONSTRAINT appointment_status_history_appointment_id_foreign FOREIGN KEY (appointment_id)
        REFERENCES appointments (id) ON DELETE CASCADE,
    CONSTRAINT appointment_status_history_user_id_foreign FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
