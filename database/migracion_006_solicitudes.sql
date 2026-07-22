-- ============================================================
-- GO Fitness Box — Migración 006: Solicitudes de pago y pase de gracia
-- ============================================================
-- Agrega:
--   - Tabla solicitudes_pago (flujo checkin → admin → confirmación)
--   - Columna pase_gracia_fecha en clientes (botón "dejar pasar")
--   - Config: dias_gracia (días que puede estar vencido y usar gracia)
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar → Continuar
-- ============================================================

-- ── Pase de gracia por socio ──────────────────────────────────
ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS pase_gracia_fecha DATE NULL
    COMMENT 'Fecha en que se usó el pase de gracia (se resetea al renovar)'
    AFTER aviso_conteo;

-- ── Tabla de solicitudes de pago ─────────────────────────────
-- El flujo es: checkin crea una solicitud → admin la confirma o rechaza
-- → checkin recibe la respuesta vía polling y muestra el resultado.
CREATE TABLE IF NOT EXISTS solicitudes_pago (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id      INT NOT NULL,
    plan            ENUM('semanal','quincenal','mensual') NOT NULL DEFAULT 'mensual',
    metodo_pago     ENUM('efectivo','transferencia','tarjeta') NOT NULL DEFAULT 'efectivo',
    monto           DECIMAL(10,2) NOT NULL DEFAULT 0,
    estado          ENUM('pendiente','confirmado','rechazado','expirado') NOT NULL DEFAULT 'pendiente',
    token           VARCHAR(64) NOT NULL UNIQUE,
    fecha_creacion  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_resolucion DATETIME NULL,

    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    INDEX idx_estado    (estado),
    INDEX idx_token     (token),
    INDEX idx_creacion  (fecha_creacion)
) ENGINE=InnoDB;

-- ── Días máximos de vencimiento para mostrar pase de gracia ───
INSERT INTO configuracion (clave, valor) VALUES ('dias_gracia', '3')
ON DUPLICATE KEY UPDATE valor = valor;

-- ============================================================
-- Verificación
-- ============================================================
-- SELECT id, nombre, pase_gracia_fecha FROM clientes LIMIT 5;
-- DESCRIBE solicitudes_pago;
