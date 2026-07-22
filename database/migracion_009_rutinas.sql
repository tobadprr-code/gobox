-- ============================================================
-- GO Fitness Box — Migración 009: Rutinas personalizadas
-- ============================================================
-- Agrega el módulo de rutinas de entrenamiento:
--   - Se puede armar una rutina para un socio puntual, o guardarla
--     como "plantilla" (sin socio asignado) para reutilizarla.
--   - Cada rutina tiene un objetivo (pérdida de peso, hipertrofia,
--     fuerza, resistencia, principiantes, general) para poder
--     filtrar plantillas por tipo de gente.
--   - Cada rutina tiene ejercicios agrupados por día (texto libre:
--     "Día 1", "Lunes", como prefiera cada quien).
--
-- Cómo ejecutarlo:
--   phpMyAdmin → base "gymflow" → SQL → pegar todo → Continuar
-- ============================================================

CREATE TABLE IF NOT EXISTS rutinas (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id     INT NULL,                         -- NULL = es una plantilla, no asignada a nadie
    nombre         VARCHAR(150) NOT NULL,
    objetivo       ENUM('perdida_peso','hipertrofia','fuerza','resistencia','principiantes','general') NOT NULL DEFAULT 'general',
    es_plantilla   TINYINT(1) NOT NULL DEFAULT 0,
    notas          TEXT NULL,
    creado_por     INT NULL,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_cliente (cliente_id),
    INDEX idx_objetivo (objetivo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rutina_ejercicios (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    rutina_id     INT NOT NULL,
    dia           VARCHAR(50)  NOT NULL DEFAULT 'Día 1',
    ejercicio     VARCHAR(150) NOT NULL,
    series        INT NULL,
    repeticiones  VARCHAR(30)  NULL,
    descanso      VARCHAR(30)  NULL,
    notas         VARCHAR(255) NULL,
    orden         INT NOT NULL DEFAULT 0,

    FOREIGN KEY (rutina_id) REFERENCES rutinas(id) ON DELETE CASCADE,
    INDEX idx_rutina (rutina_id)
) ENGINE=InnoDB;

-- ============================================================
-- Verificación
-- ============================================================
-- DESCRIBE rutinas; DESCRIBE rutina_ejercicios;
