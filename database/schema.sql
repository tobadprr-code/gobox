-- ============================================================
-- GO Fitness Box — Esquema de Base de Datos
-- ============================================================
-- Importar este archivo desde phpMyAdmin (pestaña "Importar")
-- o ejecutarlo en la consola de MySQL.
--
-- Crea la base de datos "gymflow" con todas las tablas
-- necesarias y datos de configuración por defecto.
-- ============================================================

CREATE DATABASE IF NOT EXISTS gymflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gymflow;

-- ────────────────────────────────────────────────────────────
-- Tabla: usuarios
-- Usuarios del SISTEMA (staff del gimnasio): admin / empleado.
-- Reemplaza el usuario/contraseña hardcodeado del login original.
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS usuarios (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    nombre          VARCHAR(100)        NOT NULL,
    username        VARCHAR(50)         NOT NULL UNIQUE,
    password_hash   VARCHAR(255)        NOT NULL,
    rol             ENUM('admin','empleado') NOT NULL DEFAULT 'empleado',
    activo          TINYINT(1)          NOT NULL DEFAULT 1,
    ultimo_acceso   DATETIME            NULL,
    fecha_creacion  DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ────────────────────────────────────────────────────────────
-- Tabla: clientes
-- Los socios del gimnasio (se mantiene el nombre original
-- "clientes" para no romper compatibilidad con datos existentes).
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS clientes (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    nombre              VARCHAR(150)    NOT NULL,
    telefono            VARCHAR(20)     NOT NULL,
    email               VARCHAR(150)    NULL,
    plan                ENUM('semanal','quincenal','mensual') NOT NULL DEFAULT 'mensual',
    dias_asiste         VARCHAR(100)    NULL,
    dia_pago            TINYINT         NULL,
    fecha_inicio        DATE            NOT NULL,
    fecha_vencimiento   DATE            NOT NULL,
    estado              ENUM('activo','por_vencer','vencido') NOT NULL DEFAULT 'activo',
    ultimo_aviso        DATE            NULL,
    aviso_conteo        INT             NOT NULL DEFAULT 0,
    notas               TEXT            NULL,
    fecha_registro      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_estado (estado),
    INDEX idx_vencimiento (fecha_vencimiento),
    INDEX idx_nombre (nombre)
) ENGINE=InnoDB;

-- ────────────────────────────────────────────────────────────
-- Tabla: avisos_log
-- Historial de avisos de WhatsApp enviados (sistema anti-spam).
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS avisos_log (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id  INT             NOT NULL,
    tipo_aviso  ENUM('vencido','por_vencer','renovacion') NOT NULL,
    mensaje     TEXT            NOT NULL,
    fecha_envio DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
    INDEX idx_cliente (cliente_id),
    INDEX idx_fecha (fecha_envio)
) ENGINE=InnoDB;

-- ────────────────────────────────────────────────────────────
-- Tabla: configuracion
-- Configuración del gimnasio en formato clave/valor.
-- ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS configuracion (
    id      INT AUTO_INCREMENT PRIMARY KEY,
    clave   VARCHAR(50)  NOT NULL UNIQUE,
    valor   TEXT         NULL
) ENGINE=InnoDB;

-- ────────────────────────────────────────────────────────────
-- Datos por defecto de configuración
-- ────────────────────────────────────────────────────────────
INSERT INTO configuracion (clave, valor) VALUES
    ('nombre_gym',     'GO Fitness Box'),
    ('telefono_dueno', '5493764000000'),
    ('dias_aviso',     '3'),
    ('msg_vencido',    'Hola {nombre} 👋 Te recordamos que tu membresía está vencida. Comunicate con nosotros para renovarla. ¡Gracias! 💪'),
    ('msg_por_vencer', 'Hola {nombre} 👋 Tu membresía vence pronto. ¡Renovála para seguir entrenando sin interrupciones! 💪'),
    ('msg_renovacion', '✅ Hola {nombre}! Tu membresía fue renovada hasta el {fecha}. ¡A entrenar! 💪')
ON DUPLICATE KEY UPDATE valor = VALUES(valor);

-- ────────────────────────────────────────────────────────────
-- Usuario administrador inicial
-- ────────────────────────────────────────────────────────────
-- ⚠️ La contraseña se configura aparte ejecutando setup_admin.php
-- (ver instrucciones en el mensaje de Claude). No se hardcodea
-- aquí ningún hash para que vos elijas tu propia contraseña.

-- ────────────────────────────────────────────────────────────
-- Datos de ejemplo (OPCIONAL)
-- Descomentá estas líneas si querés tener socios de prueba
-- para ver el sistema funcionando con datos.
-- ────────────────────────────────────────────────────────────
-- INSERT INTO clientes (nombre, telefono, plan, dias_asiste, dia_pago, fecha_inicio, fecha_vencimiento, estado) VALUES
-- ('Juan Pérez',    '5493764111111', 'mensual',   'Lun, Mié, Vie', 5,  CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'activo'),
-- ('Ana Gómez',     '5493764222222', 'quincenal', 'Mar, Jue',      12, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 2 DAY),  'por_vencer'),
-- ('Carlos Ruiz',   '5493764333333', 'semanal',   'Todos los días',1,  DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'vencido');
