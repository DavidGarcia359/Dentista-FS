-- 012_create_reminders.sql — recordatorios WhatsApp por cita.
-- Esquema espejo del sistema anterior (IF NOT EXISTS para instalaciones
-- nuevas y para la BD existente de XAMPP).
--
-- Un recordatorio se crea al agendar (y se regenera al reprogramar):
--   scheduled_at = regla configurable (cita < corte => día anterior;
--   cita >= corte => mismo día). status: pending => enviado por el
--   usuario con wa.me (sent_at + user_id); response registra la
--   contestación del paciente (tarjeta "Registrar respuesta").
-- recipient_phone guarda el teléfono YA normalizado al momento de
-- agendar (52+dígitos), por si el paciente cambia de número después.

CREATE TABLE IF NOT EXISTS reminders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id BIGINT UNSIGNED NOT NULL,
    scheduled_at DATETIME NOT NULL,
    sent_at DATETIME NULL DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    channel VARCHAR(20) NOT NULL DEFAULT 'whatsapp',
    recipient_phone VARCHAR(20) NOT NULL,
    response VARCHAR(20) NULL DEFAULT NULL,
    notes TEXT NULL DEFAULT NULL,
    user_id BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY reminders_appointment_id_foreign (appointment_id),
    KEY reminders_user_id_foreign (user_id),
    KEY reminders_status_scheduled_at_index (status, scheduled_at),
    CONSTRAINT reminders_appointment_id_foreign FOREIGN KEY (appointment_id)
        REFERENCES appointments (id) ON DELETE CASCADE,
    CONSTRAINT reminders_user_id_foreign FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
