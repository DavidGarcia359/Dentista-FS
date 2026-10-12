-- 007_create_appointment_procedure.sql — procedimientos de cada cita
-- (una cita puede llevar varios procedimientos; el precio por paciente
-- se edita en presupuestos, Fase 2).

CREATE TABLE IF NOT EXISTS appointment_procedure (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id BIGINT UNSIGNED NOT NULL,
    procedure_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY appointment_procedure_appointment_id_foreign (appointment_id),
    KEY appointment_procedure_procedure_id_foreign (procedure_id),
    CONSTRAINT appointment_procedure_appointment_id_foreign FOREIGN KEY (appointment_id)
        REFERENCES appointments (id) ON DELETE CASCADE,
    CONSTRAINT appointment_procedure_procedure_id_foreign FOREIGN KEY (procedure_id)
        REFERENCES procedures (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
