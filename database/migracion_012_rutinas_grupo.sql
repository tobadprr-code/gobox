-- ============================================================
-- GO Fitness Box — Migración 012: Rutinas por grupo
-- ============================================================
-- Antes una rutina se asignaba a un solo socio (columna cliente_id
-- en "rutinas"). Ahora se puede asignar a varios a la vez (un grupo),
-- usando una tabla intermedia. Esta migración:
--   1. Crea la tabla rutina_socios (relación muchos a muchos)
--   2. Migra las asignaciones que ya existían (cliente_id) a esa tabla
--   3. Saca la columna cliente_id de "rutinas" (ya no hace falta)
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar todo → Continuar
-- ============================================================

CREATE TABLE IF NOT EXISTS rutina_socios (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    rutina_id  INT NOT NULL,
    cliente_id INT NOT NULL,

    FOREIGN KEY (rutina_id)  REFERENCES rutinas(id)  ON DELETE CASCADE,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_rutina_socio (rutina_id, cliente_id),
    INDEX idx_cliente (cliente_id)
) ENGINE=InnoDB;

-- Migrar las asignaciones individuales que ya existían
INSERT IGNORE INTO rutina_socios (rutina_id, cliente_id)
SELECT id, cliente_id FROM rutinas WHERE cliente_id IS NOT NULL;

-- Ya no hace falta cliente_id en rutinas (ahora vive en rutina_socios)
ALTER TABLE rutinas DROP FOREIGN KEY IF EXISTS rutinas_ibfk_1;
ALTER TABLE rutinas DROP COLUMN IF EXISTS cliente_id;

-- Nota: si tu MySQL/MariaDB es viejo y no soporta "IF NOT EXISTS" en
-- ADD/DROP COLUMN o DROP FOREIGN KEY, quitá esas palabras y ejecutá
-- cada línea a mano (si tira error porque ya no existe, seguí).
-- El nombre exacto de la foreign key puede variar; si el DROP FOREIGN
-- KEY falla, hacé "SHOW CREATE TABLE rutinas;" para ver el nombre real
-- y reemplazalo en esa línea.

-- ============================================================
-- Verificación
-- ============================================================
-- DESCRIBE rutinas; DESCRIBE rutina_socios;
-- SELECT r.nombre, GROUP_CONCAT(c.nombre SEPARATOR ', ') AS socios
--   FROM rutinas r
--   LEFT JOIN rutina_socios rs ON rs.rutina_id = r.id
--   LEFT JOIN clientes c ON c.id = rs.cliente_id
--   GROUP BY r.id;
