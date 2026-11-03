-- ============================================================
--  Usuario de base de datos DEDICADO para producción
--  (mínimo privilegio: solo la BD de la aplicación).
--
--  USO:
--    1. Reemplaza CAMBIA_ESTA_CONTRASENA por una contraseña fuerte.
--    2. Ejecuta:  C:\xampp\mysql\bin\mysql.exe -u root -p < scripts\crear-usuario-app.sql
--    3. Copia esas credenciales al .env del proyecto:
--           DB_USERNAME=dentistafs
--           DB_PASSWORD=(la contraseña que elegiste)
--
--  Si tu BD no se llama dentista_fs, ajusta el nombre en los GRANT.
-- ============================================================

CREATE USER IF NOT EXISTS 'dentistafs'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASENA';
CREATE USER IF NOT EXISTS 'dentistafs'@'127.0.0.1' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASENA';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, CREATE VIEW, SHOW VIEW
    ON `dentista_fs`.* TO 'dentistafs'@'localhost';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, CREATE VIEW, SHOW VIEW
    ON `dentista_fs`.* TO 'dentistafs'@'127.0.0.1';

FLUSH PRIVILEGES;
