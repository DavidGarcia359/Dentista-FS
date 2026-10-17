-- Migración 022: enlace citas ↔ presupuestos (tratamiento multi-cita).
-- Permite que una cita pertenezca a un presupuesto (p. ej. sesión 2 de un
-- blanqueamiento de 3 visitas). Nullable: la mayoría de citas no tienen plan.

ALTER TABLE appointments
    ADD COLUMN treatment_plan_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER series_id,
    ADD KEY appointments_treatment_plan_id_foreign (treatment_plan_id),
    ADD CONSTRAINT appointments_treatment_plan_id_foreign
        FOREIGN KEY (treatment_plan_id) REFERENCES treatment_plans (id) ON DELETE SET NULL;
