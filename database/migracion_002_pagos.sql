-- ============================================================
-- GO Fitness Box — Migración 002: Pagos e ingresos
-- ============================================================
-- Agrega:
--   - Tabla "pagos" (registra cada alta y renovación con su monto)
--   - 3 claves de configuración con precios por plan
--   - Backfill: genera pagos retroactivos para socios y
--     renovaciones que ya existían, usando los precios definidos
--     más abajo.
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → pestaña "SQL" → pegar → Continuar.
-- ============================================================

-- ── Tabla de pagos ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS pagos (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id  INT NOT NULL,
    tipo        ENUM('alta','renovacion') NOT NULL,
    plan        ENUM('semanal','quincenal','mensual') NOT NULL,
    monto       DECIMAL(10,2) NOT NULL DEFAULT 0,
    fecha       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    INDEX idx_fecha (fecha),
    INDEX idx_cliente (cliente_id)
) ENGINE=InnoDB;

-- ── Precios por plan ───────────────────────────────────────────
-- ⚠️ Estos son valores de EJEMPLO. Editalos en Configuración con
--    los precios reales de tu gimnasio — los reportes los usan
--    para calcular "ingresos estimados".
INSERT INTO configuracion (clave, valor) VALUES
    ('precio_semanal',   '8000'),
    ('precio_quincenal', '15000'),
    ('precio_mensual',   '25000')
ON DUPLICATE KEY UPDATE valor = valor;  -- si ya existían, no los pisa

-- ── Backfill: un pago "alta" por cada socio existente ──────────
-- Usa el precio del plan de cada socio y la fecha en que se registró.
INSERT INTO pagos (cliente_id, tipo, plan, monto, fecha)
SELECT c.id, 'alta', c.plan,
    CASE c.plan
        WHEN 'semanal'   THEN (SELECT valor FROM configuracion WHERE clave='precio_semanal')
        WHEN 'quincenal' THEN (SELECT valor FROM configuracion WHERE clave='precio_quincenal')
        WHEN 'mensual'   THEN (SELECT valor FROM configuracion WHERE clave='precio_mensual')
    END,
    c.fecha_inicio
FROM clientes c
WHERE c.id NOT IN (SELECT cliente_id FROM pagos WHERE tipo = 'alta');

-- ── Backfill: pagos "renovacion" a partir del historial de avisos ──
-- Las renovaciones hechas ANTES de esta migración quedaron
-- registradas en avisos_log pero no generaron un pago. Esto
-- las completa (aproximando el monto con el plan actual del socio).
INSERT INTO pagos (cliente_id, tipo, plan, monto, fecha)
SELECT a.cliente_id, 'renovacion', c.plan,
    CASE c.plan
        WHEN 'semanal'   THEN (SELECT valor FROM configuracion WHERE clave='precio_semanal')
        WHEN 'quincenal' THEN (SELECT valor FROM configuracion WHERE clave='precio_quincenal')
        WHEN 'mensual'   THEN (SELECT valor FROM configuracion WHERE clave='precio_mensual')
    END,
    a.fecha_envio
FROM avisos_log a
JOIN clientes c ON c.id = a.cliente_id
WHERE a.tipo_aviso = 'renovacion'
AND NOT EXISTS (
    SELECT 1 FROM pagos p
    WHERE p.cliente_id = a.cliente_id AND p.tipo = 'renovacion' AND p.fecha = a.fecha_envio
);

-- ============================================================
-- Verificación rápida
-- ============================================================
-- SELECT tipo, COUNT(*), SUM(monto) FROM pagos GROUP BY tipo;
