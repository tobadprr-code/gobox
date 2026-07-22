<?php
/**
 * api_checkin.php
 * ===============
 * Endpoints AJAX usados por checkin.php:
 *  - solicitar  → crea una solicitud de pago que el admin debe confirmar
 *  - estado     → polling: ¿el admin ya confirmó o rechazó?
 *  - ingresar   → registra asistencia (socio activo, sin pago pendiente)
 *  - gracia     → pase de gracia (vencido hasta 3 días, 1 sola vez)
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');

$accion = $_GET['accion'] ?? $_POST['accion'] ?? '';

// ── SOLICITAR PAGO ────────────────────────────────────────────
if ($accion === 'solicitar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok'=>false]); exit; }
    csrf_verify();

    $cliente_id = (int)($_POST['cliente_id'] ?? 0);
    $plan       = $_POST['plan']       ?? 'mensual';
    $metodo     = $_POST['metodo_pago']?? 'efectivo';

    if (!array_key_exists($plan, PLAN_DIAS))   $plan   = 'mensual';
    if (!array_key_exists($metodo, METODOS_PAGO)) $metodo = 'efectivo';

    $stmt = $pdo->prepare('SELECT id, nombre FROM clientes WHERE id = ?');
    $stmt->execute([$cliente_id]);
    $socio = $stmt->fetch();
    if (!$socio) { echo json_encode(['ok'=>false,'error'=>'Socio no encontrado']); exit; }

    $config  = obtener_configuracion($pdo);
    $precios = obtener_precios_planes($config);
    $monto   = $precios[$plan === 'mensual' ? 'funcional' : $plan] ?? 0;
    $token   = bin2hex(random_bytes(32));

    // Expirar solicitudes anteriores pendientes de este socio
    $pdo->prepare("UPDATE solicitudes_pago SET estado='expirado' WHERE cliente_id=? AND estado='pendiente'")
        ->execute([$cliente_id]);

    $pdo->prepare("INSERT INTO solicitudes_pago (cliente_id, plan, metodo_pago, monto, token) VALUES (?,?,?,?,?)")
        ->execute([$cliente_id, $plan, $metodo, $monto, $token]);

    echo json_encode([
        'ok'     => true,
        'token'  => $token,
        'monto'  => formato_dinero($monto),
        'plan'   => ucfirst($plan),
        'metodo' => METODOS_PAGO[$metodo],
        'nombre' => primer_nombre($socio['nombre']),
    ]);
    exit;
}

// ── POLLING: ESTADO DE SOLICITUD ─────────────────────────────
if ($accion === 'estado') {
    $token = trim($_GET['token'] ?? '');
    if ($token === '') { echo json_encode(['ok'=>false,'error'=>'Token inválido']); exit; }

    $stmt = $pdo->prepare("
        SELECT s.*, c.nombre
        FROM solicitudes_pago s
        JOIN clientes c ON c.id = s.cliente_id
        WHERE s.token = ? LIMIT 1
    ");
    $stmt->execute([$token]);
    $sol = $stmt->fetch();

    if (!$sol) { echo json_encode(['ok'=>false,'error'=>'Solicitud no encontrada']); exit; }

    // Auto-expirar tras 5 minutos sin respuesta
    if ($sol['estado'] === 'pendiente' && strtotime($sol['fecha_creacion']) < time() - 300) {
        $pdo->prepare("UPDATE solicitudes_pago SET estado='expirado' WHERE token=?")->execute([$token]);
        $sol['estado'] = 'expirado';
    }

    echo json_encode([
        'ok'     => true,
        'estado' => $sol['estado'],
        'nombre' => primer_nombre($sol['nombre']),
    ]);
    exit;
}

// ── REGISTRAR INGRESO (socio activo, sin pago) ────────────────
if ($accion === 'ingresar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok'=>false]); exit; }
    csrf_verify();

    $cliente_id = (int)($_POST['cliente_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT nombre FROM clientes WHERE id = ?');
    $stmt->execute([$cliente_id]);
    $nombre = $stmt->fetchColumn();
    if (!$nombre) { echo json_encode(['ok'=>false,'error'=>'Socio no encontrado']); exit; }

    registrar_asistencia($pdo, $cliente_id);

    $frec = control_frecuencia($pdo, ['id'=>$cliente_id,'dias_asiste'=>'','max_asistencias_semana'=>null]);

    echo json_encode([
        'ok'      => true,
        'nombre'  => primer_nombre($nombre),
        'excede'  => $frec['excede'] ?? false,
    ]);
    exit;
}

// ── PASE DE GRACIA ────────────────────────────────────────────
if ($accion === 'gracia') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['ok'=>false]); exit; }
    csrf_verify();

    $cliente_id = (int)($_POST['cliente_id'] ?? 0);

    $stmt = $pdo->prepare("SELECT * FROM clientes WHERE id = ? AND estado = 'vencido'");
    $stmt->execute([$cliente_id]);
    $socio = $stmt->fetch();

    if (!$socio) {
        echo json_encode(['ok'=>false,'error'=>'Socio no encontrado o no vencido.']);
        exit;
    }

    // Verificar que el pase no fue usado ya en este ciclo
    $ya_usado = !empty($socio['pase_gracia_fecha'])
                && $socio['pase_gracia_fecha'] >= $socio['fecha_inicio'];

    if ($ya_usado) {
        echo json_encode(['ok'=>false,'error'=>'El pase de gracia ya fue utilizado en este ciclo. Debe abonar para ingresar.']);
        exit;
    }

    $config   = obtener_configuracion($pdo);
    $max_dias = (int)($config['dias_gracia'] ?? 3);
    $dias_ven = (int)$pdo->query("SELECT DATEDIFF(CURDATE(),fecha_vencimiento) FROM clientes WHERE id={$cliente_id}")->fetchColumn();

    if ($dias_ven > $max_dias) {
        echo json_encode(['ok'=>false,'error'=>"El pase de gracia solo aplica hasta {$max_dias} días de vencimiento."]);
        exit;
    }

    // Marcar gracia y registrar asistencia
    $pdo->prepare("UPDATE clientes SET pase_gracia_fecha = CURDATE() WHERE id = ?")
        ->execute([$cliente_id]);
    registrar_asistencia($pdo, $cliente_id);

    echo json_encode([
        'ok'      => true,
        'nombre'  => primer_nombre($socio['nombre']),
        'mensaje' => 'Acceso otorgado por esta vez. La próxima clase debe abonar sí o sí.',
    ]);
    exit;
}

echo json_encode(['ok'=>false,'error'=>'Acción no válida']);
