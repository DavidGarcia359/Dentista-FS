-- 023_add_procedure_price_range.sql — rango de precio para procedimientos.
-- base_price pasa a ser el precio mínimo (opcional; si es fijo, solo se usa
-- este valor). base_price_max es el precio máximo opcional (servicios cuya
-- tarifa varía según la complejidad).
-- Ambos son NULLABLE: si base_price_max es NULL, se entiende precio fijo
-- (solo base_price).

ALTER TABLE procedures
    MODIFY COLUMN base_price DECIMAL(10,2) NULL DEFAULT NULL;

ALTER TABLE procedures
    ADD COLUMN base_price_max DECIMAL(10,2) NULL DEFAULT NULL AFTER base_price;
