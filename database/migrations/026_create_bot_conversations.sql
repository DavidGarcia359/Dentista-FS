-- Memoria conversacional del bot de WhatsApp y bandeja de solicitudes para el asistente/dentista.
CREATE TABLE IF NOT EXISTS bot_conversations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(20) NOT NULL UNIQUE,
    state VARCHAR(50) NOT NULL DEFAULT 'idle',
    patient_id BIGINT UNSIGNED NULL,
    captured_name VARCHAR(150) NULL,
    captured_birth_date DATE NULL,
    provider_id BIGINT UNSIGNED NULL,
    procedure_id BIGINT UNSIGNED NULL,
    target_date DATE NULL,
    target_time VARCHAR(10) NULL,
    deposit_amount DECIMAL(10, 2) NULL,
    request_type VARCHAR(30) NULL,
    pending_assistant TINYINT(1) NOT NULL DEFAULT 0,
    last_message VARCHAR(500) NULL,
    context_json TEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_bot_pending_assistant (pending_assistant, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
