-- 017_create_attachments.sql — adjuntos del expediente (fotos, radiografías, PDFs).
-- Fuera de /public: storage/attachments/{patient_id}/ con nombre aleatorio.
-- Referencia: esquema jb attachments (sin soft deletes: se borra archivo+fila).

CREATE TABLE IF NOT EXISTS attachments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id BIGINT UNSIGNED NOT NULL,
    appointment_id BIGINT UNSIGNED NULL DEFAULT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(255) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    size BIGINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY attachments_patient_id_foreign (patient_id),
    KEY attachments_appointment_id_foreign (appointment_id),
    KEY attachments_created_by_foreign (created_by),
    CONSTRAINT attachments_patient_id_foreign FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON DELETE CASCADE,
    CONSTRAINT attachments_appointment_id_foreign FOREIGN KEY (appointment_id)
        REFERENCES appointments (id) ON DELETE SET NULL,
    CONSTRAINT attachments_created_by_foreign FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
