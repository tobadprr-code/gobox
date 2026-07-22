-- ============================================================
-- GO Fitness Box — Migración 005: Frecuencia y rol Recepción
-- ============================================================
-- Agrega:
--   - Rol 'recepcion' en usuarios (solo accede a checkin.php)
--   - max_asistencias_semana en clientes (control de frecuencia)
--   - Índice semanal en asistencias (para queries rápidas)
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar → Continuar
-- ============================================================

-- ── Nuevo rol: recepcion ──────────────────────────────────────
ALTER TABLE usuarios
    MODIFY COLUMN rol ENUM('admin','empleado','recepcion')
    NOT NULL DEFAULT 'empleado';

-- ── Límite de asistencias semanales por socio ─────────────────
-- NULL = sin límite (planes "ilimitado")
-- Ej: socio con plan "3 días por semana" → max_asistencias_semana = 3
ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS max_asistencias_semana TINYINT UNSIGNED NULL
    AFTER dias_asiste;

-- Se rellena automáticamente contando las comas en dias_asiste
-- (ej: "Lun, Mié, Vie" = 3 días). El admin puede corregirlo.
UPDATE clientes
SET max_asistencias_semana = (
    LENGTH(dias_asiste) - LENGTH(REPLACE(dias_asiste,',','')) + 1
)
WHERE dias_asiste IS NOT NULL AND dias_asiste != ''
  AND max_asistencias_semana IS NULL;

-- ── Índice para queries semanales de asistencia ──────────────
CREATE INDEX IF NOT EXISTS idx_asistencia_semana
    ON asistencias (cliente_id, fecha);

-- ============================================================
-- Crear usuario de Recepción (ejemplo)
-- ============================================================
-- Ejecutar setup_admin.php para crear el usuario, o insertar
-- manualmente reemplazando el hash. El hash abajo corresponde
-- a la contraseña "recepcion2026" generado con password_hash().
-- Recomendación: regenerarlo con setup_admin.php para usar tu
-- propia contraseña.
-- 
-- INSERT INTO usuarios (nombre, username, password_hash, rol)
-- VALUES ('Recepción', 'recepcion', '$2y$10$HASH_AQUI', 'recepcion');

-- ============================================================
-- Verificación
-- ============================================================
-- SELECT id, username, rol FROM usuarios;
-- DESCRIBE clientes;
