-- 024_create_procedure_categories.sql — catálogo de categorías de procedimientos.
-- Antes la categoría era texto libre en procedures.category (propensa a errores
-- de dedo y variantes). Ahora se elige de este catálogo, editable desde
-- Configuración → Categorías de procedimientos.
-- Se siembra con las categorías distintas ya existentes en procedures para no
-- perder el dato actual.

CREATE TABLE IF NOT EXISTS procedure_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(50) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY procedure_categories_name_unique (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO procedure_categories (name, created_at, updated_at)
SELECT DISTINCT TRIM(category), NOW(), NOW()
FROM procedures
WHERE category IS NOT NULL AND TRIM(category) <> '';
