-- Migración 021: tablas de presupuestos y pagos (ya existentes en la BD de era Laravel).
-- Idempotente: si ya existen (BD real), no las recrea.

-- Presupuestos (tratamientos) y sus partidas.
CREATE TABLE IF NOT EXISTS treatment_plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    description TEXT NULL,
    notes TEXT NULL,
    total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    accepted_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    KEY idx_treatment_plans_patient (patient_id),
    CONSTRAINT fk_treatment_plans_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS treatment_plan_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    treatment_plan_id BIGINT UNSIGNED NOT NULL,
    procedure_id BIGINT UNSIGNED NULL,
    tooth VARCHAR(10) NULL,
    description TEXT NULL,
    quantity INT NOT NULL DEFAULT 1,
    price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    KEY idx_tpi_plan (treatment_plan_id),
    CONSTRAINT fk_tpi_plan FOREIGN KEY (treatment_plan_id) REFERENCES treatment_plans(id) ON DELETE CASCADE,
    CONSTRAINT fk_tpi_procedure FOREIGN KEY (procedure_id) REFERENCES procedures(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pagos: efectivo, transferencia o tarjeta. Vinculables a cita y/o presupuesto.
CREATE TABLE IF NOT EXISTS payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id BIGINT UNSIGNED NOT NULL,
    appointment_id BIGINT UNSIGNED NULL,
    treatment_plan_id BIGINT UNSIGNED NULL,
    amount DECIMAL(12,2) NOT NULL,
    method VARCHAR(20) NOT NULL DEFAULT 'cash',
    received_at TIMESTAMP NOT NULL,
    notes TEXT NULL,
    user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    KEY idx_payments_patient (patient_id),
    KEY idx_payments_plan (treatment_plan_id),
    KEY idx_payments_received (received_at),
    CONSTRAINT fk_payments_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
