-- 013_create_appointment_series.sql — series de citas mensuales
-- (ortodoncia, N visitas editables individualmente).
--
-- Una serie agrupa N visitas mensuales del mismo paciente, dentista,
-- sillón y procedimiento. Cada visita es una cita normal (editable,
-- reprogramable y cancelable por su ficha) con el mismo series_id;
-- al borrar la serie los vínculos se limpian pero las citas quedan.

CREATE TABLE IF NOT EXISTS appointment_series (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NOT NULL,
    chair_id BIGINT UNSIGNED NOT NULL,
    procedure_id BIGINT UNSIGNED NOT NULL,
    duration_minutes INT UNSIGNED NOT NULL,
    visits_planned INT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    start_time TIME NOT NULL,
    notes TEXT NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY appointment_series_patient_id_foreign (patient_id),
    KEY appointment_series_provider_id_foreign (provider_id),
    CONSTRAINT appointment_series_patient_id_foreign FOREIGN KEY (patient_id)
        REFERENCES patients (id) ON DELETE CASCADE,
    CONSTRAINT appointment_series_provider_id_foreign FOREIGN KEY (provider_id)
        REFERENCES providers (id) ON DELETE CASCADE,
    CONSTRAINT appointment_series_chair_id_foreign FOREIGN KEY (chair_id)
        REFERENCES chairs (id) ON DELETE CASCADE,
    CONSTRAINT appointment_series_procedure_id_foreign FOREIGN KEY (procedure_id)
        REFERENCES procedures (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE appointments
    ADD COLUMN series_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ADD KEY appointments_series_id_foreign (series_id),
    ADD CONSTRAINT appointments_series_id_foreign FOREIGN KEY (series_id)
        REFERENCES appointment_series (id) ON DELETE SET NULL;
