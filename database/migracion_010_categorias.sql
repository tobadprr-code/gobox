-- ============================================================
-- GO Fitness Box — Migración 010: Categorías de membresía
-- ============================================================
-- El plan mensual ahora se cobra según una categoría, en vez de
-- tener un único "precio mensual":
--   - Funcional
--   - Musculación (5 días)
--   - Musculación (3 días)
--   - Combo (Funcional + Musculación)
-- El plan diario no cambia (sigue con un precio único).
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar todo → Continuar
-- ============================================================

-- 1) Categoría del socio (solo aplica si plan = 'mensual')
ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS categoria ENUM('funcional','musculacion_5','musculacion_3','combo') NULL
    AFTER plan;

-- 2) Categoría pagada en cada pago (para reportes e historial)
ALTER TABLE pagos
    ADD COLUMN IF NOT EXISTS categoria VARCHAR(20) NULL AFTER plan;

-- 3) Precios nuevos en Configuración
INSERT INTO configuracion (clave, valor) VALUES ('precio_funcional', '0')
ON DUPLICATE KEY UPDATE valor = valor;
INSERT INTO configuracion (clave, valor) VALUES ('precio_musculacion_5', '0')
ON DUPLICATE KEY UPDATE valor = valor;
INSERT INTO configuracion (clave, valor) VALUES ('precio_musculacion_3', '0')
ON DUPLICATE KEY UPDATE valor = valor;
INSERT INTO configuracion (clave, valor) VALUES ('precio_combo', '0')
ON DUPLICATE KEY UPDATE valor = valor;

-- Si querías arrancar con el precio mensual que ya tenías cargado como
-- punto de partida para "Funcional" (después lo ajustás en Configuración):
UPDATE configuracion c1
JOIN configuracion c2 ON c2.clave = 'precio_mensual'
SET c1.valor = c2.valor
WHERE c1.clave = 'precio_funcional' AND c1.valor = '0';

-- 4) A los socios mensuales existentes (recién migrados de
--    semanal/quincenal en la migración 008) les asignamos "funcional"
--    como categoría por defecto — cambiala manualmente en cada perfil
--    si corresponde otra.
UPDATE clientes SET categoria = 'funcional' WHERE plan = 'mensual' AND categoria IS NULL;

-- (Opcional) borrar el precio mensual viejo que ya no se usa:
-- DELETE FROM configuracion WHERE clave = 'precio_mensual';

-- Nota: si tu MySQL/MariaDB es viejo y no soporta "IF NOT EXISTS" en
-- ADD COLUMN, sacá esas palabras y ejecutá esa línea a mano (ignorá el
-- error si la columna ya existe).

-- ============================================================
-- Verificación
-- ============================================================
-- DESCRIBE clientes; DESCRIBE pagos;
-- SELECT clave, valor FROM configuracion WHERE clave LIKE 'precio_%';
-- SELECT categoria, COUNT(*) FROM clientes WHERE plan='mensual' GROUP BY categoria;
