-- ============================================================
-- GO Fitness Box — Migración 008: Planes diario/mensual + gracia
-- ============================================================
-- Este script hace 3 cosas:
--   1. Saca los planes "semanal" y "quincenal": de ahora en más
--      solo existen "diario" y "mensual". Los socios que tenían
--      semanal/quincenal pasan a mensual automáticamente (revisá
--      sus fechas de vencimiento después si hace falta ajustarlas
--      a mano).
--   2. Agrega precio del plan diario y "días de gracia" a
--      Configuración (si "días de gracia" ya existía, no lo pisa).
--   3. Agrega el contador de pases de gracia usados por socio
--      (máximo 2 en total, lo controla checkin_standalone.php).
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar todo → Continuar
-- ============================================================

-- 1) Planes
UPDATE clientes SET plan = 'mensual' WHERE plan IN ('semanal','quincenal');

ALTER TABLE clientes
    MODIFY plan ENUM('diario','mensual') NOT NULL DEFAULT 'mensual';

-- 2) Configuración nueva
INSERT INTO configuracion (clave, valor) VALUES ('precio_diario', '3000')
ON DUPLICATE KEY UPDATE valor = valor;

INSERT INTO configuracion (clave, valor) VALUES ('dias_gracia', '3')
ON DUPLICATE KEY UPDATE valor = valor;

-- (Opcional, cuando confirmes que ya no hace falta el precio viejo)
-- DELETE FROM configuracion WHERE clave IN ('precio_semanal','precio_quincenal');

-- 3) Contador de pases de gracia
ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS pase_gracia_usos INT NOT NULL DEFAULT 0 AFTER pase_gracia_fecha;

-- Nota: si tu MySQL/MariaDB es viejo y no soporta "IF NOT EXISTS" en
-- ADD COLUMN, sacá esas palabras y ejecutá la línea a mano (ignorá el
-- error si la columna ya existe).

-- ============================================================
-- Verificación
-- ============================================================
-- DESCRIBE clientes;  -- debería mostrar plan ENUM('diario','mensual') y pase_gracia_usos
-- SELECT * FROM configuracion WHERE clave IN ('precio_diario','dias_gracia');
-- SELECT plan, COUNT(*) FROM clientes GROUP BY plan;  -- ya no debería haber 'semanal'/'quincenal'
