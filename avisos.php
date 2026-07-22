<?php
/**
 * avisos.php
 * ==========
 * Lista de socios que necesitan un aviso de WhatsApp (vencidos / por vencer).
 *
 * 🔧 BUG CORREGIDO vs el original:
 *   Antes, el simple hecho de CARGAR esta página insertaba registros
 *   en avisos_log y actualizaba "ultimo_aviso" — si recargabas la
 *   página 5 veces, se registraban 5 avisos que nunca se enviaron.
 *
 *   Ahora: cargar la página es 100% de SOLO LECTURA. El registro
 *   en avisos_log solo ocurre cuando el usuario hace clic en
 *   "Enviar aviso" (POST + CSRF vía fetch, sin recargar la página).
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

// ── Endpoint AJAX: registrar que se envió un aviso ───────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'marcar_aviso') {
    header('Content-Type: application/json');
    csrf_verify();

    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("
        SELECT *, DATEDIFF(CURDATE(), ultimo_aviso) AS dias_desde_aviso
        FROM clientes WHERE id = ? AND estado IN ('vencido','por_vencer')
    ");
    $stmt->execute([$id]);
    $s = $stmt->fetch();

    if (!$s) {
        echo json_encode(['ok' => false, 'error' => 'Socio no encontrado']);
        exit;
    }

    $puede_avisar = $s['ultimo_aviso'] === null || (int)$s['dias_desde_aviso'] >= 4;
    if (!$puede_avisar) {
        echo json_encode(['ok' => false, 'error' => 'Anti-spam: ya se avisó recientemente']);
        exit;
    }

    $config = obtener_configuracion($pdo);
    if ($s['estado'] === 'vencido') {
        $msg = render_mensaje($config['msg_vencido'] ?? '', $s['nombre']);
    } else {
        $msg = render_mensaje($config['msg_por_vencer'] ?? '', $s['nombre']);
    }

    $pdo->prepare("INSERT INTO avisos_log (cliente_id, tipo_aviso, mensaje) VALUES (?, ?, ?)")
        ->execute([$id, $s['estado'], $msg]);

    $pdo->prepare("UPDATE clientes SET ultimo_aviso = CURDATE(), aviso_conteo = aviso_conteo + 1 WHERE id = ?")
        ->execute([$id]);

    echo json_encode(['ok' => true]);
    exit;
}

// ── Datos para la vista (SOLO LECTURA) ───────────────────────
$hoy = date('Y-m-d');
$config = obtener_configuracion($pdo);

$result = $pdo->query("
    SELECT *,
      DATEDIFF('$hoy', fecha_vencimiento) AS dias_vencido,
      DATEDIFF('$hoy', ultimo_aviso) AS dias_desde_aviso
    FROM clientes
    WHERE estado IN ('vencido','por_vencer')
    ORDER BY dias_vencido DESC, estado DESC
")->fetchAll();
// Nota: $hoy se genera con date('Y-m-d') en PHP, no viene del usuario — no hay riesgo de inyección.

$total_vencidos   = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='vencido'")->fetchColumn();
$total_por_vencer = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='por_vencer'")->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM clientes
    WHERE estado IN ('vencido','por_vencer')
    AND ultimo_aviso IS NOT NULL AND DATEDIFF(?, ultimo_aviso) < 4
");
$stmt->execute([$hoy]);
$ya_avisados = (int) $stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Avisos</title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('avisos'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">📲 Avisos del día</div>
        <div class="topbar-sub"><?= ucfirst(date('l d/m/Y')) ?> · Ordenados por urgencia</div>
      </div>
      <div class="topbar-right">
        <a href="automatizacion.php" class="btn btn-outline">⚡ Ir a automatización</a>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <!-- STATS -->
      <div class="stats-grid mb-4">
        <div class="stat-card red">
          <div class="stat-icon">🔴</div>
          <div class="stat-num"><?= $total_vencidos ?></div>
          <div class="stat-label">Vencidos</div>
        </div>
        <div class="stat-card yellow">
          <div class="stat-icon">⏰</div>
          <div class="stat-num"><?= $total_por_vencer ?></div>
          <div class="stat-label">Por vencer</div>
        </div>
        <div class="stat-card green">
          <div class="stat-icon">📤</div>
          <div class="stat-num"><?= max(0, $total_vencidos + $total_por_vencer - $ya_avisados) ?></div>
          <div class="stat-label">Listos para avisar</div>
        </div>
        <div class="stat-card purple">
          <div class="stat-icon">🛡️</div>
          <div class="stat-num"><?= $ya_avisados ?></div>
          <div class="stat-label">Anti-spam activo</div>
        </div>
      </div>

      <?php if (empty($result)): ?>
        <div class="card empty-state">
          <div class="icon">✅</div>
          <div class="title">Todo al día</div>
          <div class="text-sm">No hay socios con pagos pendientes hoy.</div>
        </div>
      <?php else: ?>

        <?php foreach ($result as $s):
            $fn     = primer_nombre($s['nombre']);
            $estado = $s['estado'];
            $dias_v = (int) $s['dias_vencido'];
            $dias_a = $s['dias_desde_aviso'];
            $puede_avisar = ($s['ultimo_aviso'] === null || (int)$dias_a >= 4);

            if ($estado === 'vencido') {
                if ($dias_v === 0) $dias_txt = 'Venció hoy';
                elseif ($dias_v === 1) $dias_txt = 'Vencido hace 1 día';
                else $dias_txt = "Vencido hace {$dias_v} días";
                $msg = render_mensaje($config['msg_vencido'] ?? '', $s['nombre']);
                $border = 'red'; $badge = 'badge-red';
            } else {
                $dias_rest = abs($dias_v);
                $dias_txt = $dias_rest <= 1 ? 'Vence mañana' : "Vence en {$dias_rest} días";
                $msg = render_mensaje($config['msg_por_vencer'] ?? '', $s['nombre']);
                $border = 'yellow'; $badge = 'badge-yellow';
            }

            $link_wa = wa_link($s['telefono'], $msg);
        ?>
        <div class="socio-row border-<?= $border ?>">

          <div class="avatar-circle"><?= e(mb_substr($s['nombre'],0,1)) ?></div>

          <div style="flex:1;min-width:200px">
            <div style="display:flex;align-items:center;gap:.625rem;margin-bottom:.4rem;flex-wrap:wrap">
              <span class="badge <?= $badge ?>"><span class="badge-dot"></span><?= $estado==='vencido' ? 'Vencido' : 'Por vencer' ?></span>
              <?php if (!$puede_avisar): ?>
                <span class="badge badge-purple" title="Ya recibió aviso hace <?= $dias_a ?> días">🛡️ Anti-spam</span>
              <?php endif; ?>
            </div>
            <div style="font-weight:700;font-size:.95rem;margin-bottom:.3rem;color:var(--text)"><?= e($s['nombre']) ?></div>
            <div class="text-xs text-muted" style="display:flex;gap:1rem;flex-wrap:wrap">
              <span>📞 <?= e($s['telefono']) ?></span>
              <span>📦 <?= ucfirst($s['plan']) ?></span>
              <span>📅 <?= fecha_es($s['fecha_vencimiento']) ?></span>
              <?php if ($s['ultimo_aviso']): ?>
                <span>💬 Último aviso: <?= fecha_es($s['ultimo_aviso'], 'd/m') ?></span>
              <?php endif; ?>
            </div>
          </div>

          <div style="text-align:center;padding:.625rem 1rem;background:var(--surface2);border-radius:10px;border:1px solid var(--border);min-width:100px">
            <div style="font-size:1.6rem;font-weight:900;color:var(--<?= $estado==='vencido'?'red':'yellow' ?>);line-height:1"><?= $dias_v >= 0 ? $dias_v : abs($dias_v) ?></div>
            <div style="font-size:.62rem;color:var(--muted);text-transform:uppercase;letter-spacing:1px;margin-top:2px"><?= $estado==='vencido' ? 'días vencido' : 'días para vencer' ?></div>
          </div>

          <div style="display:flex;flex-direction:column;gap:.5rem">
            <?php if ($puede_avisar): ?>
              <a href="<?= $link_wa ?>" target="_blank" class="btn btn-wa"
                 onclick="marcarAviso(<?= $s['id'] ?>, this)">📲 Enviar aviso</a>
            <?php else: ?>
              <button class="btn btn-outline" disabled
                      title="Ya avisado hace <?= $dias_a ?> días · esperá <?= 4 - (int)$dias_a ?> día(s) más">🛡️ Ya avisado</button>
            <?php endif; ?>
            <a href="perfil_socio.php?id=<?= $s['id'] ?>" class="btn btn-outline btn-sm">Ver perfil</a>
          </div>
        </div>
        <?php endforeach; ?>

      <?php endif; ?>
    </div>
  </div>
</div>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;

// Se ejecuta al hacer clic en "Enviar aviso".
// El link abre WhatsApp normalmente (target=_blank) y, en paralelo,
// avisamos al servidor que se envió el aviso (para el anti-spam).
function marcarAviso(id, el) {
  fetch('avisos.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
    body: `accion=marcar_aviso&id=${id}&csrf_token=${encodeURIComponent(CSRF_TOKEN)}`
  })
  .then(r => r.json())
  .then(data => {
    if (data.ok) {
      el.textContent = '✅ Enviado';
      el.classList.remove('btn-wa');
      el.classList.add('btn-outline');
      el.style.pointerEvents = 'none';
    }
  })
  .catch(() => {});
  // No usamos preventDefault(): el link sigue abriendo WhatsApp con normalidad.
}
</script>
</body>
</html>
