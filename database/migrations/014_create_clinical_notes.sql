-- 014_create_clinical_notes.sql — notas de evolución por cita.
-- Registro clínico atado a la cita (evolución, hallazgos, indicaciones).
-- user_id quien la escribe; si se borra el usuario, la nota se conserva.
-- Permisos: view/manage medical_history (el asistente no tiene acceso).

CREATE TABLE IF NOT EXISTS clinical_notes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY clinical_notes_appointment_id_foreign (appointment_id),
    KEY clinical_notes_user_id_foreign (user_id),
    CONSTRAINT clinical_notes_appointment_id_foreign FOREIGN KEY (appointment_id)
        REFERENCES appointments (id) ON DELETE CASCADE,
    CONSTRAINT clinical_notes_user_id_foreign FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
