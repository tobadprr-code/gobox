-- ============================================================
-- GO Fitness Box — Migración 007: Rebranding
-- ============================================================
-- Si tu base de datos ya existía de antes (con "Mi Gimnasio" u
-- otro nombre cargado en Configuración), este script actualiza
-- el nombre que se muestra en el sistema y en los mensajes de
-- WhatsApp generados.
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar → Continuar
-- ============================================================

INSERT INTO configuracion (clave, valor) VALUES ('nombre_gym', 'GO Fitness Box')
ON DUPLICATE KEY UPDATE valor = 'GO Fitness Box';

-- ============================================================
-- Verificación
-- ============================================================
-- SELECT * FROM configuracion WHERE clave='nombre_gym';
