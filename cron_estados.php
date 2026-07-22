<?php
/**
 * cron_estados.php
 * ================
 * Motor de automatización — actualiza el campo "estado" de cada socio
 * según la fecha de vencimiento.
 *
 * MEJORAS vs el original:
 *  - Ya NO se ejecuta con un simple GET (eso permitía que cualquier
 *    link, imagen o bot disparara cambios en la base de datos).
 *  - Ahora es un endpoint AJAX que requiere estar logueado,
 *    método POST y token CSRF válido.
 *  - Usa prepared statements para las fechas.
 *
 * Lo llama automatizacion.php mediante fetch().
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
    exit;
}

csrf_verify();

$hoy = date('Y-m-d');

// Leemos "dias_aviso" desde configuración (antes estaba fijo en 3,
// ignorando lo que el admin configura en configuracion.php).
$config       = obtener_configuracion($pdo);
$dias_aviso   = (int) ($config['dias_aviso'] ?? 3);
$limite_aviso = date('Y-m-d', strtotime("+{$dias_aviso} days"));

// ── Lógica 100% basada en fechas (idempotente) ───────────────
// Antes, cada UPDATE exigía que el "estado" actual fuera uno
// específico (ej: "estado='activo'"). Eso causaba que un socio
// con un estado "desincronizado" respecto a su fecha quedara
// atascado para siempre, sin que ninguna de las 3 condiciones
// lo alcanzara.
//
// Ahora cada UPDATE se basa SOLO en la fecha. La única condición
// extra (estado != 'X') es para no tocar filas que ya están
// correctas (y así el contador refleje cambios reales).

// 1. VENCIDO: la fecha de vencimiento ya pasó
$stmt = $pdo->prepare("UPDATE clientes SET estado='vencido' WHERE fecha_vencimiento < ? AND estado != 'vencido'");
$stmt->execute([$hoy]);
$vencidos = $stmt->rowCount();

// 2. POR VENCER: vence hoy o dentro de los próximos N días (configurable)
$stmt = $pdo->prepare("UPDATE clientes SET estado='por_vencer' WHERE fecha_vencimiento BETWEEN ? AND ? AND estado != 'por_vencer'");
$stmt->execute([$hoy, $limite_aviso]);
$por_vencer = $stmt->rowCount();

// 3. ACTIVO: vence después de la ventana de aviso
$stmt = $pdo->prepare("UPDATE clientes SET estado='activo' WHERE fecha_vencimiento > ? AND estado != 'activo'");
$stmt->execute([$limite_aviso]);
$activos = $stmt->rowCount();

// 4. Anti-spam: cuántos están listos para recibir un aviso (sin espamear)
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM clientes
    WHERE estado IN ('vencido','por_vencer')
    AND (ultimo_aviso IS NULL OR DATEDIFF(?, ultimo_aviso) >= 4)
");
$stmt->execute([$hoy]);
$para_avisar = (int) $stmt->fetchColumn();

// ── Totales actualizados (para refrescar las tarjetas sin recargar la página) ──
$total_activos    = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='activo'")->fetchColumn();
$total_por_vencer = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='por_vencer'")->fetchColumn();
$total_vencidos   = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='vencido'")->fetchColumn();

echo json_encode([
    'ok'               => true,
    'vencidos'         => $vencidos,
    'por_vencer'       => $por_vencer,
    'activos'          => $activos,
    'para_avisar'      => $para_avisar,
    'fecha'            => $hoy,
    'total_activos'    => $total_activos,
    'total_por_vencer' => $total_por_vencer,
    'total_vencidos'   => $total_vencidos,
]);
