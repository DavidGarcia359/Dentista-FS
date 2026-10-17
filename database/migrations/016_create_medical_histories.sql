-- 016_create_medical_histories.sql — historia clínica del paciente (1:1).
-- Enfermedades, alergias, medicamentos, embarazo y tabaquismo.
-- Referencia: esquema jb medical_histories (sin consentimientos: Fase 3).
-- Vista/edita con view/manage medical_history (el asistente no tiene acceso).

CREATE TABLE IF NOT EXISTS medical_histories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id BIGINT UNSIGNED NOT NULL,
    pathological_history TEXT NULL DEFAULT NULL,
    allergies TEXT NULL DEFAULT NULL,
    medications TEXT NULL DEFAULT NULL,
    pregnancy TINYINT(1) NULL DEFAULT NULL,
    smoking TINYINT(1) NULL DEFAULT NULL,
    dental_observations TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY medical_histories_patient_id_unique (patient_id),
    CONSTRAINT medical_histories_patient_id_foreign FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
