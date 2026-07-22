-- ============================================================
-- GO Fitness Box — Migración 003: Control de Caja
-- ============================================================
-- Agrega:
--   - Columna "metodo_pago" en la tabla "pagos"
--     (efectivo / transferencia / tarjeta)
--   - Tabla "caja_movimientos" → ingresos y egresos manuales
--     (ventas de productos, gastos, etc.)
--   - Tabla "caja_dias" → apertura y cierre diario de caja,
--     con saldo inicial, saldo declarado y diferencia.
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → pestaña "SQL" → pegar → Continuar.
-- ============================================================

-- ── Método de pago en cada cobro de membresía ─────────────────
ALTER TABLE pagos
    ADD COLUMN IF NOT EXISTS metodo_pago ENUM('efectivo','transferencia','tarjeta')
        NOT NULL DEFAULT 'efectivo' AFTER monto;

-- ── Movimientos manuales de caja (ingresos y egresos extra) ───
-- Ej: "Venta de proteína" (ingreso) o "Pago de luz" (egreso).
-- Los pagos de membresías NO se duplican acá — viven en "pagos"
-- y se combinan con esta tabla solo para los reportes de caja.
CREATE TABLE IF NOT EXISTS caja_movimientos (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    tipo        ENUM('ingreso','egreso') NOT NULL,
    concepto    VARCHAR(200) NOT NULL,
    monto       DECIMAL(10,2) NOT NULL,
    metodo_pago ENUM('efectivo','transferencia','tarjeta') NOT NULL DEFAULT 'efectivo',
    usuario_id  INT NULL,
    fecha       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_fecha (fecha),
    INDEX idx_tipo (tipo)
) ENGINE=InnoDB;

-- ── Apertura / cierre diario de caja ──────────────────────────
-- Una fila por día. "saldo_inicial" es el efectivo con el que se
-- abre (normalmente el "saldo_final_real" del día anterior).
-- "saldo_final_real" es lo que se cuenta físicamente al cerrar.
-- La diferencia entre lo esperado y lo real queda registrada.
CREATE TABLE IF NOT EXISTS caja_dias (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    fecha               DATE NOT NULL UNIQUE,
    saldo_inicial       DECIMAL(10,2) NOT NULL DEFAULT 0,
    saldo_esperado      DECIMAL(10,2) NULL,
    saldo_final_real    DECIMAL(10,2) NULL,
    diferencia          DECIMAL(10,2) NULL,
    estado              ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta',
    abierto_por         INT NULL,
    cerrado_por         INT NULL,
    fecha_apertura      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_cierre        DATETIME NULL,
    notas               TEXT NULL,

    FOREIGN KEY (abierto_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (cerrado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- Verificación rápida
-- ============================================================
-- DESCRIBE pagos;
-- SELECT * FROM caja_dias ORDER BY fecha DESC LIMIT 5;
