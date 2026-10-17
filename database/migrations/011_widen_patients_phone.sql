-- 011_widen_patients_phone.sql — teléfonos con formato internacional
-- "+52 644 123 4567" (16 caracteres) se truncaba en VARCHAR(15) y
-- rompía la normalización a wa.me. Se amplía a 20 sin tocar los índices.

ALTER TABLE patients MODIFY phone VARCHAR(20) NOT NULL;
