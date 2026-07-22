-- ============================================================
-- GO Fitness Box — Migración 001
-- ============================================================
-- Tu base de datos "gymflow" ya existía de antes con las tablas
-- clientes, avisos_log y configuracion. Este script SOLO agrega
-- las 2 columnas nuevas que el sistema mejorado necesita en la
-- tabla "clientes". No borra ni modifica datos existentes.
--
-- Cómo ejecutarlo:
--   1. En phpMyAdmin, hacé clic en la base "gymflow" (panel izquierdo)
--      para que quede seleccionada/resaltada.
--   2. Pestaña "SQL" (arriba).
--   3. Pegá todo este contenido y presioná "Continuar".
-- ============================================================

ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS email VARCHAR(150) NULL AFTER telefono;

ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS notas TEXT NULL;

-- Verificación rápida: esto debería mostrar "email" y "notas"
-- en la lista de columnas de clientes.
-- DESCRIBE clientes;
