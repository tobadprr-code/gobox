-- ============================================================
-- GO Fitness Box — Migración 011: Frecuencia según categoría
-- ============================================================
-- El límite de asistencias semanales (max_asistencias_semana) se
-- calculaba una sola vez contando comas en "dias_asiste" y nunca
-- más se actualizaba. Con las categorías del plan mensual (Musculación
-- 5 días / 3 días) recién agregadas, eso quedaba desincronizado:
-- un socio de "Musculación 5 días" podía tener el límite viejo en 2.
--
-- De ahora en más, cada vez que se registra o se renueva un socio,
-- el límite se recalcula solo según la categoría (eso ya está
-- resuelto en el código). Este script corrige a TODOS los socios
-- que ya existen en la base, de una sola vez:
--   - musculacion_5 → 5
--   - musculacion_3 → 3
--   - funcional / combo / diario / sin categoría → sin límite (NULL)
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar todo → Continuar
-- ============================================================

UPDATE clientes SET max_asistencias_semana = 5 WHERE categoria = 'musculacion_5';
UPDATE clientes SET max_asistencias_semana = 3 WHERE categoria = 'musculacion_3';
UPDATE clientes SET max_asistencias_semana = NULL WHERE categoria IN ('funcional','combo') OR categoria IS NULL;

-- ============================================================
-- Verificación
-- ============================================================
-- SELECT nombre, categoria, max_asistencias_semana FROM clientes WHERE plan='mensual';
