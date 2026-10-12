-- 006_create_appointments.sql — citas de la agenda.
-- Esquema espejo del sistema anterior (IF NOT EXISTS para instalaciones nuevas
-- y para la BD existente de XAMPP).
--
-- Estatus (almacenados en inglés, etiqueta en español en la UI):
--   scheduled=Programada, confirmed=Confirmada, in_attention=En atención,
--   completed=Completada, cancelled=Cancelada, no_show=No asistió,
--   rescheduled=Reprogramada
--
-- Los índices (provider_id, starts_at, ends_at) y (starts_at, ends_at)
-- son los que soportan la validación de empalmes y la vista de agenda.

CREATE TABLE IF NOT EXISTS appointments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NOT NULL,
    chair_id BIGINT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    duration_minutes INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
    notes TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    deleted_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY appointments_patient_id_foreign (patient_id),
    KEY appointments_chair_id_foreign (chair_id),
    KEY appointments_provider_id_starts_at_ends_at_index (provider_id, starts_at, ends_at),
    KEY appointments_starts_at_ends_at_index (starts_at, ends_at),
    KEY appointments_status_index (status),
    CONSTRAINT appointments_patient_id_foreign FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON DELETE CASCADE,
    CONSTRAINT appointments_provider_id_foreign FOREIGN KEY (provider_id)
        REFERENCES providers (id) ON DELETE CASCADE,
    CONSTRAINT appointments_chair_id_foreign FOREIGN KEY (chair_id)
        REFERENCES chairs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
