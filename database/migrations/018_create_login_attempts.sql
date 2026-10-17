-- 018_create_login_attempts.sql — rate limiting de login.
-- Cuenta fallos por email+IP en una ventana; se limpia al entrar bien.

CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(190) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    attempted_at TIMESTAMP NOT NULL,
    PRIMARY KEY (id),
    KEY login_attempts_email_ip_time (email, ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
