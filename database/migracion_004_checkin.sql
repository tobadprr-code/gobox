-- ============================================================
-- GO Fitness Box — Migración 004: Check-in, DNI y Cuenta Corriente
-- ============================================================
-- Agrega:
--   - Columna "dni" en clientes (para buscar en check-in)
--   - Tabla "asistencias" (registro de ingresos al gym)
--   - Columna "saldo_cuenta" en clientes (cuenta corriente:
--     positivo = a favor del socio, negativo = debe)
--   - Tabla "movimientos_cuenta" (historial de la cuenta corriente)
--   - Config: alias de Mercado Pago / transferencia
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → pestaña "SQL" → pegar → Continuar.
-- ============================================================

-- ── DNI ─────────────────────────────────────────────────────
ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS dni VARCHAR(20) NULL AFTER nombre;

CREATE INDEX IF NOT EXISTS idx_dni ON clientes (dni);

-- Le asigna un DNI de ejemplo a los socios que no tengan
-- (para poder probar check-in con los datos de demo).
UPDATE clientes SET dni = LPAD(30000000 + id, 8, '0') WHERE dni IS NULL OR dni = '';

-- ── Asistencias (check-in) ────────────────────────────────────
CREATE TABLE IF NOT EXISTS asistencias (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id  INT NOT NULL,
    fecha       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    INDEX idx_cliente_fecha (cliente_id, fecha),
    INDEX idx_fecha (fecha)
) ENGINE=InnoDB;

-- ── Cuenta corriente ───────────────────────────────────────────
ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS saldo_cuenta DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER notas;

CREATE TABLE IF NOT EXISTS movimientos_cuenta (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id  INT NOT NULL,
    tipo        ENUM('credito','debito') NOT NULL,
    monto       DECIMAL(10,2) NOT NULL,
    concepto    VARCHAR(200) NOT NULL,
    usuario_id  INT NULL,
    fecha       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_cliente (cliente_id)
) ENGINE=InnoDB;

-- ── Alias para mostrar en el check-in (transferencia / Mercado Pago) ──
INSERT INTO configuracion (clave, valor) VALUES
    ('alias_pago', 'migym.mp')
ON DUPLICATE KEY UPDATE valor = valor;

-- ============================================================
-- Verificación rápida
-- ============================================================
-- SELECT id, nombre, dni FROM clientes LIMIT 5;
-- DESCRIBE asistencias;
