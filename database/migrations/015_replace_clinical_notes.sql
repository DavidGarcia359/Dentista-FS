-- 015_replace_clinical_notes.sql — alinear clinical_notes con notas por cita.
-- La tabla viva en producción venía de la era Laravel (patient_id NOT NULL,
-- provider_id, soft deletes; 1 fila semilla de demo). La reemplazamos por el
-- esquema de notas de evolución por cita de PHP puro.

DROP TABLE IF EXISTS clinical_notes;

CREATE TABLE clinical_notes (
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
