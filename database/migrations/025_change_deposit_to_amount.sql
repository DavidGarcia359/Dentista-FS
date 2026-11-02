-- 025_change_deposit_to_amount.sql — el anticipo pasa de porcentaje a
-- cantidad fija (MXN) por procedimiento (solicitud del cliente, UAT).
-- Antes: deposit_percent sobre el precio; ahora: deposit_amount, una
-- cantidad fija que se cobra como anticipo cuando requires_deposit = 1.
-- El dato existente se conserva calculando el equivalente del porcentaje
-- vigente sobre el precio mínimo.

ALTER TABLE procedures
    ADD COLUMN deposit_amount DECIMAL(10,2) NULL DEFAULT NULL AFTER requires_deposit;

UPDATE procedures
   SET deposit_amount = ROUND(COALESCE(base_price, 0) * deposit_percent / 100, 2)
 WHERE requires_deposit = 1 AND deposit_percent > 0;

ALTER TABLE procedures DROP COLUMN deposit_percent;
