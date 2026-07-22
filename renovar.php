<?php
/**
 * renovar.php
 * ===========
 * Listado de todos los socios con un formulario rápido para
 * renovar su membresía (recalcula automáticamente el vencimiento).
 *
 * Para la ficha individual con más opciones, ver perfil_socio.php.
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$config = obtener_configuracion($pdo);
$wa_btn = null;

// ── Procesar renovación ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cliente_id'])) {
    csrf_verify();

    $id   = (int) $_POST['cliente_id'];
    $plan = $_POST['plan'] ?? 'mensual';
    if (!array_key_exists($plan, PLAN_DIAS)) $plan = 'mensual';

    $metodo_pago = $_POST['metodo_pago'] ?? 'efectivo';
    if (!array_key_exists($metodo_pago, METODOS_PAGO)) $metodo_pago = 'efectivo';

    $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
    $stmt->execute([$id]);
    $c = $stmt->fetch();

    $categoria = ($c['categoria'] ?? null);
    if ($plan === 'mensual' && !array_key_exists($categoria, CATEGORIAS_MENSUAL)) $categoria = 'funcional';
    if ($plan !== 'mensual') $categoria = null;

    $nueva_fecha = calcular_vencimiento($plan, date('Y-m-d'));

    if ($c) {
        $pdo->prepare("
            UPDATE clientes
            SET plan=?, categoria=?, max_asistencias_semana=?, fecha_inicio=CURDATE(), fecha_vencimiento=?,
                estado='activo', ultimo_aviso=NULL, aviso_conteo=0
            WHERE id=?
        ")->execute([$plan, $categoria, max_asistencias_por_categoria($categoria), $nueva_fecha, $id]);

        registrar_pago($pdo, $id, 'renovacion', $plan, $config, $metodo_pago, $categoria);

        $msg = render_mensaje(
            $config['msg_renovacion'] ?? '✅ Hola {nombre}! Tu membresía fue renovada hasta el {fecha}. ¡A entrenar! 💪',
            $c['nombre'],
            $nueva_fecha
        );

        $pdo->prepare("INSERT INTO avisos_log (cliente_id, tipo_aviso, mensaje) VALUES (?, 'renovacion', ?)")
            ->execute([$id, $msg]);

        // Guardamos el link de WA en sesión para mostrarlo después del redirect
        $_SESSION['renovacion_wa'] = [
            'link'   => wa_link($c['telefono'], $msg),
            'nombre' => $c['nombre'],
            'fecha'  => $nueva_fecha,
        ];
        flash_set('success', "✅ Membresía de \"{$c['nombre']}\" renovada hasta " . fecha_es($nueva_fecha));
    }

    header('Location: renovar.php');
    exit;
}

// Mostrar botón de WA de la última renovación (si existe)
if (!empty($_SESSION['renovacion_wa'])) {
    $wa_btn = $_SESSION['renovacion_wa'];
    unset($_SESSION['renovacion_wa']);
}

// ── Listado de socios ───────────────────────────────────────
$socios = $pdo->query("
    SELECT *, DATEDIFF(CURDATE(), fecha_vencimiento) AS dias_diff
    FROM clientes
    ORDER BY
      CASE estado WHEN 'vencido' THEN 0 WHEN 'por_vencer' THEN 1 ELSE 2 END,
      fecha_vencimiento ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Renovar</title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('renovar'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">🔄 Renovar Membresías</div>
        <div class="topbar-sub">La fecha se calcula automáticamente desde hoy</div>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <?php if ($wa_btn): ?>
        <div class="alert alert-success" style="justify-content:space-between">
          <span>✅ Renovación de <?= e($wa_btn['nombre']) ?> confirmada hasta <?= fecha_es($wa_btn['fecha']) ?></span>
          <a href="<?= $wa_btn['link'] ?>" target="_blank" class="btn btn-wa btn-sm">📲 Confirmar por WhatsApp</a>
        </div>
      <?php endif; ?>

      <?php if (empty($socios)): ?>
        <div class="card empty-state">
          <div class="icon">👋</div>
          <div class="title">Todavía no hay socios registrados</div>
          <a href="registro.php" class="btn btn-primary mt-2">➕ Registrar el primero</a>
        </div>
      <?php else: ?>

      <?php foreach ($socios as $s):
          $dias = (int) $s['dias_diff'];
          switch ($s['estado']) {
              case 'vencido':
                  $dias_txt = $dias === 0 ? 'Venció hoy' : "Hace {$dias}d";
                  $badge = 'badge-red'; $border = 'red';
                  break;
              case 'por_vencer':
                  $dias_txt = 'Vence en ' . abs($dias) . 'd';
                  $badge = 'badge-yellow'; $border = 'yellow';
                  break;
              default:
                  $dias_txt = abs($dias) . 'd restantes';
                  $badge = 'badge-green'; $border = 'green';
          }
      ?>
      <div class="socio-row border-<?= $border ?>">
        <div class="avatar-circle"><?= e(mb_substr($s['nombre'],0,1)) ?></div>
        <div style="flex:1;min-width:200px">
          <div style="font-weight:700;font-size:.92rem;margin-bottom:.25rem;color:var(--text)"><?= e($s['nombre']) ?></div>
          <div class="text-xs text-muted" style="display:flex;gap:.875rem;flex-wrap:wrap">
            <span>📞 <?= e($s['telefono']) ?></span>
            <span>Plan actual: <?= ucfirst($s['plan']) ?><?= $s['plan']==='mensual' && !empty($s['categoria']) ? ' (' . (CATEGORIAS_MENSUAL[$s['categoria']] ?? $s['categoria']) . ')' : '' ?></span>
            <span>📅 <?= fecha_es($s['fecha_vencimiento']) ?></span>
          </div>
        </div>
        <span class="badge <?= $badge ?>"><span class="badge-dot"></span><?= $dias_txt ?></span>
        <form method="POST" style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
          <?= csrf_field() ?>
          <input type="hidden" name="cliente_id" value="<?= $s['id'] ?>">
          <select name="plan" class="form-input" style="width:160px;padding:.5rem .875rem">
            <?php foreach (PLAN_LABELS as $key => $label): ?>
              <option value="<?= $key ?>" <?= $s['plan']===$key?'selected':'' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
          <select name="metodo_pago" class="form-input" style="width:140px;padding:.5rem .875rem">
            <?php foreach (METODOS_PAGO as $key => $label): ?>
              <option value="<?= $key ?>"><?= $label ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-primary" type="submit">🔄 Renovar</button>
        </form>
      </div>
      <?php endforeach; ?>

      <?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
