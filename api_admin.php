<?php
/**
 * api_admin.php
 * =============
 * Endpoints AJAX usados por el sistema admin:
 *  - pendientes → lista solicitudes de pago sin resolver (para el widget flotante)
 *  - confirmar  → confirma el pago, renueva membresía y registra asistencia
 *  - rechazar   → rechaza la solicitud
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';

// ── PENDIENTES (polling del admin) ────────────────────────────
if ($accion === 'pendientes') {
    // Auto-expirar solicitudes con más de 5 minutos
    $pdo->exec("UPDATE solicitudes_pago SET estado='expirado'
                WHERE estado='pendiente'
                AND fecha_creacion < DATE_SUB(NOW(), INTERVAL 5 MINUTE)");

    $stmt = $pdo->query("
        SELECT s.id, s.plan, s.metodo_pago, s.monto,
               TIMESTAMPDIFF(SECOND, s.fecha_creacion, NOW()) AS segundos_espera,
               c.id AS cliente_id, c.nombre, c.dni, c.estado AS estado_membresia
        FROM solicitudes_pago s
        JOIN clientes c ON c.id = s.cliente_id
        WHERE s.estado = 'pendiente'
        ORDER BY s.fecha_creacion ASC
    ");

    $rows = $stmt->fetchAll();
    echo json_encode(['ok'=>true, 'total'=>count($rows), 'solicitudes'=>$rows]);
    exit;
}

// ── CONFIRMAR PAGO ────────────────────────────────────────────
if ($accion === 'confirmar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok'=>false]); exit; }
    csrf_verify();
    require_role('admin','empleado');

    $sol_id = (int)($_POST['solicitud_id'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT s.*, c.nombre, c.telefono
        FROM solicitudes_pago s
        JOIN clientes c ON c.id = s.cliente_id
        WHERE s.id = ? AND s.estado = 'pendiente'
    ");
    $stmt->execute([$sol_id]);
    $sol = $stmt->fetch();

    if (!$sol) {
        echo json_encode(['ok'=>false,'error'=>'Solicitud no encontrada o ya procesada.']);
        exit;
    }

    $config      = obtener_configuracion($pdo);
    $nueva_fecha = calcular_vencimiento($sol['plan'], date('Y-m-d'));

    // Renovar membresía
    $pdo->prepare("
        UPDATE clientes
        SET plan=?, fecha_inicio=CURDATE(), fecha_vencimiento=?,
            estado='activo', ultimo_aviso=NULL, aviso_conteo=0, pase_gracia_fecha=NULL
        WHERE id=?
    ")->execute([$sol['plan'], $nueva_fecha, $sol['cliente_id']]);

    // Registrar pago e ingreso
    registrar_pago($pdo, $sol['cliente_id'], 'renovacion', $sol['plan'], $config, $sol['metodo_pago'], 'funcional');
    registrar_asistencia($pdo, $sol['cliente_id']);

    // Marcar solicitud como confirmada
    $pdo->prepare("UPDATE solicitudes_pago SET estado='confirmado', fecha_resolucion=NOW() WHERE id=?")
        ->execute([$sol_id]);

    echo json_encode([
        'ok'          => true,
        'nombre'      => primer_nombre($sol['nombre']),
        'nueva_fecha' => fecha_es($nueva_fecha),
        'monto'       => formato_dinero((float)$sol['monto']),
    ]);
    exit;
}

// ── RECHAZAR PAGO ─────────────────────────────────────────────
if ($accion === 'rechazar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok'=>false]); exit; }
    csrf_verify();
    require_role('admin','empleado');

    $sol_id = (int)($_POST['solicitud_id'] ?? 0);
    $pdo->prepare("UPDATE solicitudes_pago SET estado='rechazado', fecha_resolucion=NOW() WHERE id=? AND estado='pendiente'")
        ->execute([$sol_id]);

    echo json_encode(['ok'=>true]);
    exit;
}

echo json_encode(['ok'=>false,'error'=>'Acción no válida']);
