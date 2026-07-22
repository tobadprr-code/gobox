-- ============================================================
-- GO Fitness Box — Datos de demo (15 socios)
-- ============================================================
-- Distribución:
--   🟢 5 Activos     → vencen entre 12 y 28 días desde hoy
--   🟡 5 Por vencer  → vencen entre hoy y +3 días (ventana configurable)
--   🔴 5 Vencidos    → vencieron entre 1 y 12 días atrás
--
-- Las fechas usan CURDATE() +/- INTERVAL, así que el demo se ve
-- bien (verde/amarillo/rojo) sin importar el día que lo ejecutes.
--
-- "dia_pago" se calcula con DAY(fecha_vencimiento), por lo que
-- queda repartido en distintos días del mes (no todos el mismo).
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → pestaña "SQL" → pegar → Continuar.
-- ============================================================

INSERT INTO clientes (nombre, telefono, plan, dias_asiste, dia_pago, fecha_inicio, fecha_vencimiento, estado) VALUES

-- ──────────────────────────────────────────────
-- 🟢 ACTIVOS (5) — vencen dentro de 12 a 28 días
-- ──────────────────────────────────────────────
('Martina Acosta',   '5493764100001', 'mensual',   'Lun, Mié, Vie',
   DAY(DATE_ADD(CURDATE(), INTERVAL 28 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 28 DAY), INTERVAL 30 DAY),
   DATE_ADD(CURDATE(), INTERVAL 28 DAY), 'activo'),

('Lucas Ferreyra',   '5493764100002', 'mensual',   'Lun a Vie',
   DAY(DATE_ADD(CURDATE(), INTERVAL 24 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 24 DAY), INTERVAL 30 DAY),
   DATE_ADD(CURDATE(), INTERVAL 24 DAY), 'activo'),

('Camila Sosa',      '5493764100003', 'quincenal', 'Mar, Jue, Sáb',
   DAY(DATE_ADD(CURDATE(), INTERVAL 20 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 20 DAY), INTERVAL 15 DAY),
   DATE_ADD(CURDATE(), INTERVAL 20 DAY), 'activo'),

('Mateo Benítez',    '5493764100004', 'mensual',   'Lun, Mié, Vie',
   DAY(DATE_ADD(CURDATE(), INTERVAL 16 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 16 DAY), INTERVAL 30 DAY),
   DATE_ADD(CURDATE(), INTERVAL 16 DAY), 'activo'),

('Valentina Rodríguez','5493764100005','quincenal','Mar, Jue',
   DAY(DATE_ADD(CURDATE(), INTERVAL 12 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 12 DAY), INTERVAL 15 DAY),
   DATE_ADD(CURDATE(), INTERVAL 12 DAY), 'activo'),

-- ──────────────────────────────────────────────
-- 🟡 POR VENCER (5) — vencen entre hoy y +3 días
-- ──────────────────────────────────────────────
('Joaquín Duarte',   '5493764100006', 'mensual',   'Lun, Mié, Vie',
   DAY(DATE_ADD(CURDATE(), INTERVAL 3 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 3 DAY), INTERVAL 30 DAY),
   DATE_ADD(CURDATE(), INTERVAL 3 DAY), 'por_vencer'),

('Sofía Cabrera',    '5493764100007', 'semanal',   'Todos los días',
   DAY(DATE_ADD(CURDATE(), INTERVAL 2 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 2 DAY), INTERVAL 7 DAY),
   DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'por_vencer'),

('Tomás Ramírez',    '5493764100008', 'mensual',   'Mar, Jue, Sáb',
   DAY(DATE_ADD(CURDATE(), INTERVAL 1 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 1 DAY), INTERVAL 30 DAY),
   DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'por_vencer'),

('Agustina Pereyra', '5493764100009', 'quincenal', 'Lun, Mié, Vie',
   DAY(CURDATE()),
   DATE_SUB(CURDATE(), INTERVAL 15 DAY),
   CURDATE(), 'por_vencer'),

('Nicolás Aguirre',  '5493764100010', 'mensual',   'Lun a Vie',
   DAY(DATE_ADD(CURDATE(), INTERVAL 2 DAY)),
   DATE_SUB(DATE_ADD(CURDATE(), INTERVAL 2 DAY), INTERVAL 30 DAY),
   DATE_ADD(CURDATE(), INTERVAL 2 DAY), 'por_vencer'),

-- ──────────────────────────────────────────────
-- 🔴 VENCIDOS (5) — vencieron hace 1 a 12 días
-- ──────────────────────────────────────────────
('Florencia Gómez',  '5493764100011', 'mensual',   'Lun, Mié, Vie',
   DAY(DATE_SUB(CURDATE(), INTERVAL 1 DAY)),
   DATE_SUB(CURDATE(), INTERVAL 31 DAY),
   DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'vencido'),

('Franco Almirón',   '5493764100012', 'semanal',   'Mar, Jue, Sáb',
   DAY(DATE_SUB(CURDATE(), INTERVAL 3 DAY)),
   DATE_SUB(CURDATE(), INTERVAL 10 DAY),
   DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'vencido'),

('Julieta Romero',   '5493764100013', 'quincenal', 'Lun, Mié, Vie',
   DAY(DATE_SUB(CURDATE(), INTERVAL 5 DAY)),
   DATE_SUB(CURDATE(), INTERVAL 20 DAY),
   DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'vencido'),

('Bruno Méndez',     '5493764100014', 'mensual',   'Mar, Jue',
   DAY(DATE_SUB(CURDATE(), INTERVAL 8 DAY)),
   DATE_SUB(CURDATE(), INTERVAL 38 DAY),
   DATE_SUB(CURDATE(), INTERVAL 8 DAY), 'vencido'),

('Catalina Ortiz',   '5493764100015', 'mensual',   'Lun a Vie',
   DAY(DATE_SUB(CURDATE(), INTERVAL 12 DAY)),
   DATE_SUB(CURDATE(), INTERVAL 42 DAY),
   DATE_SUB(CURDATE(), INTERVAL 12 DAY), 'vencido');

-- ============================================================
-- Verificación rápida — debería mostrar 5 / 5 / 5
-- ============================================================
-- SELECT estado, COUNT(*) FROM clientes GROUP BY estado;
