<?php
/**
 * includes/functions.php
 * =======================
 * Funciones de utilidad compartidas por todo el sistema.
 * Este archivo NO requiere estar logueado — se puede usar
 * tanto en páginas protegidas como en login.php.
 */

// Inicia la sesión solo si todavía no fue iniciada
// (evita el error "session already started" si se incluye 2 veces)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ────────────────────────────────────────────────────────────
// Duración en días de cada plan de membresía
// ────────────────────────────────────────────────────────────
const PLAN_DIAS = [
    'diario'  => 0,   // válido solo el día de hoy (fecha_vencimiento = fecha_inicio)
    'mensual' => 30,
];

const PLAN_LABELS = [
    'diario'  => 'Diario (1 día)',
    'mensual' => 'Mensual (30 días)',
];

const CATEGORIAS_MENSUAL = [
    'funcional'     => 'Funcional',
    'musculacion_5' => 'Musculación (5 días)',
    'musculacion_3' => 'Musculación (3 días)',
    'combo'         => 'Combo (Funcional + Musculación)',
];


// ════════════════════════════════════════════════════════════
// CSRF — Protección contra Cross-Site Request Forgery
// ════════════════════════════════════════════════════════════

/**
 * Devuelve el token CSRF de la sesión actual (lo crea si no existe).
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Devuelve el <input hidden> listo para pegar dentro de un <form>.
 * Uso en el HTML:  <?= csrf_field() ?>
 */
function csrf_field(): string
{
    $token = htmlspecialchars(csrf_token(), ENT_QUOTES);
    return "<input type=\"hidden\" name=\"csrf_token\" value=\"{$token}\">";
}

/**
 * Verifica el token CSRF recibido por POST.
 * Si no coincide, corta la ejecución con error 403.
 * Llamar SIEMPRE al inicio de cualquier procesamiento de POST.
 */
function csrf_verify(): void
{
    $enviado = $_POST['csrf_token'] ?? '';
    $real    = $_SESSION['csrf_token'] ?? '';

    if ($real === '' || !hash_equals($real, $enviado)) {
        http_response_code(403);
        die('⚠ Token de seguridad inválido o expirado. Volvé atrás, recargá la página e intentá nuevamente.');
    }
}


// ════════════════════════════════════════════════════════════
// MENSAJES FLASH — Avisos que se muestran una sola vez
// ════════════════════════════════════════════════════════════

/**
 * Guarda un mensaje para mostrar en la PRÓXIMA página
 * (después de un redirect). Tipo: success | error | warning | info
 */
function flash_set(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

/**
 * Devuelve todos los mensajes flash pendientes y los borra.
 */
function flash_get(): array
{
    $mensajes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $mensajes;
}

/**
 * Imprime los mensajes flash como HTML (alerts del design system).
 */
function flash_render(): void
{
    foreach (flash_get() as $f) {
        $tipo = htmlspecialchars($f['tipo']);
        $msg  = htmlspecialchars($f['mensaje']);
        echo "<div class=\"alert alert-{$tipo}\">{$msg}</div>";
    }
}


// ════════════════════════════════════════════════════════════
// FECHAS
// ════════════════════════════════════════════════════════════

/** Formatea una fecha SQL (Y-m-d) a formato argentino (d/m/Y). */
function fecha_es(?string $fecha, string $formato = 'd/m/Y'): string
{
    if (!$fecha) return '';
    return date($formato, strtotime($fecha));
}

/** Cantidad de días enteros entre dos fechas (puede ser negativo). */
function dias_entre(string $desde, string $hasta): int
{
    $a = new DateTime($desde);
    $b = new DateTime($hasta);
    return (int) $a->diff($b)->format('%r%a');
}

/** Calcula la fecha de vencimiento a partir de un plan y una fecha de inicio. */
function calcular_vencimiento(string $plan, string $fecha_inicio): string
{
    $dias = PLAN_DIAS[$plan] ?? 30;
    return date('Y-m-d', strtotime("{$fecha_inicio} +{$dias} days"));
}


// ════════════════════════════════════════════════════════════
// WHATSAPP
// ════════════════════════════════════════════════════════════

/** Devuelve solo el primer nombre de un nombre completo. */
function primer_nombre(string $nombre_completo): string
{
    $partes = explode(' ', trim($nombre_completo));
    return $partes[0];
}

/** Limpia un teléfono dejando solo dígitos (para el link de WhatsApp). */
function limpiar_telefono(string $telefono): string
{
    return preg_replace('/\D/', '', $telefono);
}

/** Genera el link "https://wa.me/..." con el mensaje codificado. */
function wa_link(string $telefono, string $mensaje): string
{
    $tel = limpiar_telefono($telefono);
    return 'https://wa.me/' . $tel . '?text=' . urlencode($mensaje);
}

/**
 * Reemplaza placeholders {nombre} y {fecha} en una plantilla de mensaje.
 */
function render_mensaje(string $plantilla, string $nombre, string $fecha = ''): string
{
    $reemplazos = [
        '{nombre}' => primer_nombre($nombre),
        '{fecha}'  => $fecha ? fecha_es($fecha) : '',
    ];
    return strtr($plantilla, $reemplazos);
}


// ════════════════════════════════════════════════════════════
// CONFIGURACIÓN DEL GIMNASIO
// ════════════════════════════════════════════════════════════

/**
 * Lee toda la tabla "configuracion" y la devuelve como array clave => valor.
 * Requiere que $pdo ya esté definido (incluir includes/db.php antes).
 */
function obtener_configuracion(PDO $pdo): array
{
    $config = [];
    $stmt = $pdo->query('SELECT clave, valor FROM configuracion');
    foreach ($stmt as $fila) {
        $config[$fila['clave']] = $fila['valor'];
    }
    return $config;
}


// ════════════════════════════════════════════════════════════
// PAGOS E INGRESOS
// ════════════════════════════════════════════════════════════

const MESES_ES = [
    1=>'Enero', 2=>'Febrero', 3=>'Marzo', 4=>'Abril', 5=>'Mayo', 6=>'Junio',
    7=>'Julio', 8=>'Agosto', 9=>'Septiembre', 10=>'Octubre', 11=>'Noviembre', 12=>'Diciembre',
];

/** Formatea un monto en pesos argentinos: "$ 25.000,00" */
function formato_dinero(float $monto): string
{
    return '$ ' . number_format($monto, 2, ',', '.');
}

/** Devuelve los precios configurados de cada plan (0 si no se configuraron). */
function obtener_precios_planes(array $config): array
{
    return [
        'diario'        => (float) ($config['precio_diario']        ?? 0),
        'funcional'     => (float) ($config['precio_funcional']     ?? 0),
        'musculacion_5' => (float) ($config['precio_musculacion_5'] ?? 0),
        'musculacion_3' => (float) ($config['precio_musculacion_3'] ?? 0),
        'combo'         => (float) ($config['precio_combo']         ?? 0),
    ];
}

/** Etiquetas legibles para cada método de pago. */
const METODOS_PAGO = [
    'efectivo'      => '💵 Efectivo',
    'transferencia' => '🏦 Transferencia',
    'tarjeta'       => '💳 Tarjeta',
];

const OBJETIVOS_RUTINA = [
    'perdida_peso'  => '🔥 Pérdida de peso',
    'hipertrofia'   => '💪 Hipertrofia',
    'fuerza'        => '🏋️ Fuerza',
    'resistencia'   => '🏃 Resistencia',
    'principiantes' => '🌱 Principiantes',
    'general'       => '📋 General',
];

/**
 * Registra un pago (alta o renovación) en la tabla "pagos".
 * $config debe venir de obtener_configuracion().
 */
function registrar_pago(PDO $pdo, int $cliente_id, string $tipo, string $plan, array $config, string $metodo_pago = 'efectivo', ?string $categoria = null): void
{
    $precios  = obtener_precios_planes($config);
    $priceKey = $plan === 'mensual' ? ($categoria ?: 'funcional') : 'diario';
    $monto    = $precios[$priceKey] ?? 0;

    if (!array_key_exists($metodo_pago, METODOS_PAGO)) {
        $metodo_pago = 'efectivo';
    }

    $pdo->prepare('INSERT INTO pagos (cliente_id, tipo, plan, categoria, monto, metodo_pago) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$cliente_id, $tipo, $plan, $plan === 'mensual' ? $priceKey : null, $monto, $metodo_pago]);
}

/**
 * Devuelve [desde, hasta, etiqueta, periodo] para 'semana' | 'mes' | 'anio'.
 * 'semana' = últimos 7 días · 'mes' = mes calendario actual · 'anio' = año actual.
 */
function rango_periodo(string $periodo): array
{
    $hoy = date('Y-m-d');

    switch ($periodo) {
        case 'mes':
            $desde    = date('Y-m-01');
            $etiqueta = MESES_ES[(int) date('n')] . ' ' . date('Y');
            break;

        case 'anio':
            $desde    = date('Y-01-01');
            $etiqueta = 'Año ' . date('Y');
            break;

        default:
            $periodo  = 'semana';
            $desde    = date('Y-m-d', strtotime('-6 days'));
            $etiqueta = 'Últimos 7 días';
    }

    return [$desde, $hoy, $etiqueta, $periodo];
}

/**
 * Resumen de actividad entre dos fechas (inclusive):
 * altas, renovaciones, avisos enviados e ingresos totales.
 */
function obtener_resumen_periodo(PDO $pdo, string $desde, string $hasta): array
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM clientes WHERE DATE(fecha_registro) BETWEEN ? AND ?');
    $stmt->execute([$desde, $hasta]);
    $altas = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM pagos WHERE tipo='renovacion' AND DATE(fecha) BETWEEN ? AND ?");
    $stmt->execute([$desde, $hasta]);
    $renovaciones = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM avisos_log WHERE tipo_aviso IN ('vencido','por_vencer') AND DATE(fecha_envio) BETWEEN ? AND ?");
    $stmt->execute([$desde, $hasta]);
    $avisos = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(monto),0) FROM pagos WHERE DATE(fecha) BETWEEN ? AND ?');
    $stmt->execute([$desde, $hasta]);
    $ingresos = (float) $stmt->fetchColumn();

    return [
        'altas'        => $altas,
        'renovaciones' => $renovaciones,
        'avisos'       => $avisos,
        'ingresos'     => $ingresos,
        'desde'        => $desde,
        'hasta'        => $hasta,
    ];
}


// ════════════════════════════════════════════════════════════
// CONTROL DE CAJA
// ════════════════════════════════════════════════════════════

/** Lista de métodos válidos (en el orden que se muestran en la UI). */
const METODOS_PAGO_LISTA = ['efectivo', 'transferencia', 'tarjeta'];

/** Devuelve la fila de caja_dias para una fecha, o null si no existe. */
function caja_obtener(PDO $pdo, string $fecha): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM caja_dias WHERE fecha = ?');
    $stmt->execute([$fecha]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/** Saldo final real del último día cerrado (sugerido como apertura del día siguiente). */
function caja_saldo_sugerido(PDO $pdo): float
{
    $valor = $pdo->query("SELECT saldo_final_real FROM caja_dias WHERE estado='cerrada' ORDER BY fecha DESC LIMIT 1")->fetchColumn();
    return $valor !== false && $valor !== null ? (float) $valor : 0.0;
}

/** Abre la caja del día. */
function caja_abrir(PDO $pdo, string $fecha, float $saldo_inicial, int $usuario_id): void
{
    $pdo->prepare("
        INSERT INTO caja_dias (fecha, saldo_inicial, estado, abierto_por, fecha_apertura)
        VALUES (?, ?, 'abierta', ?, NOW())
    ")->execute([$fecha, $saldo_inicial, $usuario_id]);
}

/** Cierra la caja del día, registrando el saldo contado y la diferencia. */
function caja_cerrar(PDO $pdo, int $caja_id, float $saldo_esperado, float $saldo_final_real, int $usuario_id, ?string $notas): void
{
    $diferencia = round($saldo_final_real - $saldo_esperado, 2);
    $pdo->prepare("
        UPDATE caja_dias
        SET saldo_esperado=?, saldo_final_real=?, diferencia=?,
            estado='cerrada', cerrado_por=?, fecha_cierre=NOW(), notas=?
        WHERE id=?
    ")->execute([$saldo_esperado, $saldo_final_real, $diferencia, $usuario_id, $notas, $caja_id]);
}

/**
 * Resumen de movimientos de un día: ingresos y egresos por método de
 * pago (combinando pagos de membresías + movimientos manuales de caja),
 * más el detalle ordenado cronológicamente para mostrar en pantalla.
 */
function caja_resumen_dia(PDO $pdo, string $fecha): array
{
    $ingresos = array_fill_keys(METODOS_PAGO_LISTA, 0.0);
    $egresos  = array_fill_keys(METODOS_PAGO_LISTA, 0.0);

    // Ingresos por pagos de membresía (altas + renovaciones)
    $stmt = $pdo->prepare("SELECT metodo_pago, COALESCE(SUM(monto),0) AS total FROM pagos WHERE DATE(fecha) = ? GROUP BY metodo_pago");
    $stmt->execute([$fecha]);
    foreach ($stmt as $r) {
        $ingresos[$r['metodo_pago']] = (float) $r['total'];
    }

    // Movimientos manuales (ingresos y egresos) por método
    $stmt = $pdo->prepare("SELECT tipo, metodo_pago, COALESCE(SUM(monto),0) AS total FROM caja_movimientos WHERE DATE(fecha) = ? GROUP BY tipo, metodo_pago");
    $stmt->execute([$fecha]);
    foreach ($stmt as $r) {
        if ($r['tipo'] === 'ingreso') {
            $ingresos[$r['metodo_pago']] += (float) $r['total'];
        } else {
            $egresos[$r['metodo_pago']] += (float) $r['total'];
        }
    }

    // Detalle combinado, más reciente primero
    $stmt = $pdo->prepare("
        SELECT p.fecha, 'ingreso' AS tipo,
               CONCAT(CASE p.tipo WHEN 'alta' THEN 'Alta — ' ELSE 'Renovación — ' END, c.nombre) AS concepto,
               p.monto, p.metodo_pago, c.id AS cliente_id
        FROM pagos p
        JOIN clientes c ON c.id = p.cliente_id
        WHERE DATE(p.fecha) = ?

        UNION ALL

        SELECT fecha, tipo, concepto, monto, metodo_pago, NULL AS cliente_id
        FROM caja_movimientos
        WHERE DATE(fecha) = ?

        ORDER BY fecha DESC
    ");
    $stmt->execute([$fecha, $fecha]);
    $movimientos = $stmt->fetchAll();

    return [
        'ingresos'       => $ingresos,
        'egresos'        => $egresos,
        'ingresos_total' => array_sum($ingresos),
        'egresos_total'  => array_sum($egresos),
        'movimientos'    => $movimientos,
    ];
}


// ════════════════════════════════════════════════════════════
// CHECK-IN / ASISTENCIAS
// ════════════════════════════════════════════════════════════

/** Busca un socio por DNI (solo dígitos). Devuelve null si no existe. */
function buscar_socio_por_dni(PDO $pdo, string $dni): ?array
{
    $dni = preg_replace('/\D/', '', $dni);
    if ($dni === '') return null;

    $stmt = $pdo->prepare("
        SELECT *, DATEDIFF(fecha_vencimiento, CURDATE()) AS dias_restantes
        FROM clientes WHERE dni = ? LIMIT 1
    ");
    $stmt->execute([$dni]);
    $fila = $stmt->fetch();
    return $fila ?: null;
}

/** Registra un ingreso (check-in) del socio. */
function registrar_asistencia(PDO $pdo, int $cliente_id): void
{
    $pdo->prepare('INSERT INTO asistencias (cliente_id) VALUES (?)')->execute([$cliente_id]);
}

/** Fecha/hora del último ingreso registrado, o null si nunca entró. */
function ultimo_ingreso(PDO $pdo, int $cliente_id): ?string
{
    $stmt = $pdo->prepare('SELECT MAX(fecha) FROM asistencias WHERE cliente_id = ?');
    $stmt->execute([$cliente_id]);
    $valor = $stmt->fetchColumn();
    return $valor ?: null;
}

/**
 * Devuelve info visual lista para usar en templates a partir de un
 * socio (con "dias_restantes" o "dias_diff" ya calculado en la query):
 * ['badge' => 'badge-red', 'border' => 'red', 'texto' => '...'].
 * Sirve tanto para filas con DATEDIFF(fecha_vencimiento, CURDATE())
 * como con DATEDIFF(CURDATE(), fecha_vencimiento) — pasar $dias en
 * la convención "días restantes" (positivo = falta, negativo = vencido).
 */
function estado_visual(string $estado, int $dias_restantes): array
{
    switch ($estado) {
        case 'vencido':
            $dias = abs($dias_restantes);
            $texto = $dias === 0 ? 'Venció hoy' : ($dias === 1 ? 'Vencido hace 1 día' : "Vencido hace {$dias} días");
            return ['badge' => 'badge-red', 'border' => 'red', 'texto' => $texto];

        case 'por_vencer':
            $texto = $dias_restantes <= 0 ? 'Vence hoy' : ($dias_restantes === 1 ? 'Vence mañana' : "Vence en {$dias_restantes} días");
            return ['badge' => 'badge-yellow', 'border' => 'yellow', 'texto' => $texto];

        default:
            $texto = "{$dias_restantes} días restantes";
            return ['badge' => 'badge-green', 'border' => 'green', 'texto' => $texto];
    }
}


// ════════════════════════════════════════════════════════════
// CUENTA CORRIENTE
// ════════════════════════════════════════════════════════════

/**
 * Registra un movimiento de cuenta corriente y actualiza el saldo
 * acumulado del socio. "credito" suma a favor del socio (ej: pagó de
 * más, o se le da un descuento), "debito" resta (ej: quedó debiendo).
 */
function registrar_movimiento_cuenta(PDO $pdo, int $cliente_id, string $tipo, float $monto, string $concepto, ?int $usuario_id = null): void
{
    if (!in_array($tipo, ['credito', 'debito'], true)) {
        $tipo = 'credito';
    }
    $monto = abs($monto);

    $pdo->prepare('INSERT INTO movimientos_cuenta (cliente_id, tipo, monto, concepto, usuario_id) VALUES (?, ?, ?, ?, ?)')
        ->execute([$cliente_id, $tipo, $monto, $concepto, $usuario_id]);

    $delta = $tipo === 'credito' ? $monto : -$monto;
    $pdo->prepare('UPDATE clientes SET saldo_cuenta = saldo_cuenta + ? WHERE id = ?')
        ->execute([$delta, $cliente_id]);
}


// ════════════════════════════════════════════════════════════
// CONTROL DE FRECUENCIA DE ASISTENCIA
// ════════════════════════════════════════════════════════════

/**
 * Cuenta cuántas veces asistió un socio en la semana actual
 * (lunes 00:00 hasta ahora).
 */
function asistencias_esta_semana(PDO $pdo, int $cliente_id): int
{
    // Lunes de la semana actual
    $lunes = date('Y-m-d', strtotime('monday this week'));
    $stmt  = $pdo->prepare("
        SELECT COUNT(*) FROM asistencias
        WHERE cliente_id = ? AND fecha >= ?
    ");
    $stmt->execute([$cliente_id, $lunes . ' 00:00:00']);
    return (int) $stmt->fetchColumn();
}

/**
 * Cuenta los días contratados a partir del texto "dias_asiste"
 * (ej: "Lun, Mié, Vie" → 3). Retorna 0 si el campo está vacío.
 */
/**
 * Máximo de asistencias semanales según la categoría del plan mensual.
 * La categoría manda por sobre "dias_asiste" (texto libre, informativo).
 * NULL = sin límite (funcional, combo, plan diario, o sin categoría).
 */
function max_asistencias_por_categoria(?string $categoria): ?int
{
    return match ($categoria) {
        'musculacion_5' => 5,
        'musculacion_3' => 3,
        default         => null,
    };
}

function dias_contratados(string $dias_asiste): int
{
    $dias_asiste = trim($dias_asiste);
    if ($dias_asiste === '') return 0;
    return count(array_filter(array_map('trim', explode(',', $dias_asiste))));
}

/**
 * Verifica si un socio excede su frecuencia semanal contratada.
 * Retorna un array con: excede (bool), asistencias (int), max (int).
 * Si max = 0 (plan ilimitado o sin datos), no alerta nunca.
 */
function control_frecuencia(PDO $pdo, array $socio): array
{
    $max = isset($socio['max_asistencias_semana']) && $socio['max_asistencias_semana'] !== null
        ? (int) $socio['max_asistencias_semana']
        : dias_contratados($socio['dias_asiste'] ?? '');

    if ($max <= 0) {
        return ['excede' => false, 'asistencias' => 0, 'max' => 0, 'ilimitado' => true];
    }

    $asistencias = asistencias_esta_semana($pdo, (int) $socio['id']);

    return [
        'excede'      => $asistencias >= $max,
        'asistencias' => $asistencias,
        'max'         => $max,
        'ilimitado'   => false,
    ];
}


// ════════════════════════════════════════════════════════════
// VALIDACIÓN / SANITIZACIÓN
// ════════════════════════════════════════════════════════════

/** Escapa texto para imprimir de forma segura en HTML. */
function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

