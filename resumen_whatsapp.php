<?php
/**
 * resumen_whatsapp.php
 * ====================
 * Genera un resumen de texto (formato WhatsApp) con el estado
 * del día, listo para copiar o enviar directo al dueño del gym.
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$hoy        = date('Y-m-d');
$total      = (int) $pdo->query("SELECT COUNT(*) FROM clientes")->fetchColumn();
$activos    = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='activo'")->fetchColumn();
$por_vencer = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='por_vencer'")->fetchColumn();
$vencidos   = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='vencido'")->fetchColumn();

$config     = obtener_configuracion($pdo);
$nombre_gym = $config['nombre_gym'] ?? 'GO Fitness Box';

$detalle_vencidos = $pdo->prepare("
    SELECT nombre, plan, DATEDIFF(?, fecha_vencimiento) AS dias
    FROM clientes WHERE estado='vencido' ORDER BY dias DESC LIMIT 10
");
$detalle_vencidos->execute([$hoy]);
$detalle_vencidos = $detalle_vencidos->fetchAll();

$detalle_por_vencer = $pdo->prepare("
    SELECT nombre, plan, DATEDIFF(fecha_vencimiento, ?) AS dias
    FROM clientes WHERE estado='por_vencer' ORDER BY dias ASC LIMIT 10
");
$detalle_por_vencer->execute([$hoy]);
$detalle_por_vencer = $detalle_por_vencer->fetchAll();

// ── Generar texto del resumen ─────────────────────────────────
$dias_semana = [
    'Sunday'=>'Domingo','Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles',
    'Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado',
];
$dia_actual = $dias_semana[date('l')];
$fecha_hoy  = date('d/m/Y');

$resumen = "📋 *Resumen {$nombre_gym} — {$dia_actual} {$fecha_hoy}*\n\n";

if ($vencidos > 0) {
    $resumen .= "🔴 *Vencidos ({$vencidos}):*\n";
    foreach ($detalle_vencidos as $r) {
        $d = (int) $r['dias'];
        $txt = $d===0 ? 'hoy' : ($d===1 ? 'hace 1 día' : "hace {$d} días");
        $resumen .= "   • {$r['nombre']} — venció {$txt}\n";
    }
    $resumen .= "\n";
}

if ($por_vencer > 0) {
    $resumen .= "🟡 *Por vencer ({$por_vencer}):*\n";
    foreach ($detalle_por_vencer as $r) {
        $d = (int) $r['dias'];
        $txt = $d===0 ? 'hoy' : ($d===1 ? 'mañana' : "en {$d} días");
        $resumen .= "   • {$r['nombre']} — vence {$txt}\n";
    }
    $resumen .= "\n";
}

$resumen .= "🟢 *Al día: {$activos} socios*\n";
$resumen .= "👥 *Total: {$total} socios registrados*\n";
$resumen .= "\n_Generado por GO Fitness Box_";

$tel_dueno = $config['telefono_dueno'] ?? '';
$link_wa_dueno = $tel_dueno ? wa_link($tel_dueno, $resumen) : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Resumen WhatsApp</title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('resumen'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">💬 Resumen para WhatsApp</div>
        <div class="topbar-sub">Copiá y pegalo directo en WhatsApp</div>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <div class="grid-2-wide">

        <!-- PREVIEW -->
        <div class="card">
          <div class="card-title">Vista previa del mensaje</div>

          <div style="background:#0a1a10;border:1px solid rgba(37,211,102,.15);border-radius:14px;padding:1.5rem;margin-bottom:1.25rem">
            <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1rem;padding-bottom:.75rem;border-bottom:1px solid rgba(37,211,102,.1)">
              <div style="width:38px;height:38px;border-radius:50%;background:rgba(37,211,102,.2);border:1.5px solid #25D366;display:flex;align-items:center;justify-content:center;font-size:.9rem">🏋️</div>
              <div>
                <div style="font-size:.85rem;font-weight:600;color:#f0f0f0"><?= e($nombre_gym) ?></div>
                <div style="font-size:.68rem;color:#25D366">En línea</div>
              </div>
            </div>
            <div style="background:#1a2e1a;border-radius:4px 12px 12px 12px;padding:1rem 1.125rem;font-size:.85rem;line-height:1.8;color:#e0e0e0;white-space:pre-line;border:1px solid rgba(37,211,102,.1)"><?= nl2br(e($resumen)) ?></div>
            <div style="font-size:.65rem;color:#555;margin-top:.5rem;text-align:right">Generado automáticamente · ✓✓</div>
          </div>

          <div style="display:flex;gap:.75rem;flex-wrap:wrap">
            <button class="btn btn-primary btn-lg" onclick="copiar()">📋 Copiar mensaje</button>
            <?php if ($link_wa_dueno): ?>
              <a href="<?= $link_wa_dueno ?>" target="_blank" class="btn btn-wa btn-lg">📲 Enviar al dueño por WhatsApp</a>
            <?php else: ?>
              <a href="configuracion.php" class="btn btn-outline btn-lg">⚙️ Configurar teléfono del dueño</a>
            <?php endif; ?>
          </div>
          <div id="copiado" style="display:none" class="alert alert-success mt-2">✅ ¡Mensaje copiado! Pegalo en WhatsApp.</div>
        </div>

        <!-- STATS RÁPIDAS -->
        <div style="display:flex;flex-direction:column;gap:1rem">
          <div class="stat-card red">
            <div class="stat-icon">🔴</div>
            <div class="stat-num"><?= $vencidos ?></div>
            <div class="stat-label">Vencidos hoy</div>
          </div>
          <div class="stat-card yellow">
            <div class="stat-icon">⏰</div>
            <div class="stat-num"><?= $por_vencer ?></div>
            <div class="stat-label">Por vencer</div>
          </div>
          <div class="stat-card green">
            <div class="stat-icon">✅</div>
            <div class="stat-num"><?= $activos ?></div>
            <div class="stat-label">Al día</div>
          </div>
          <div class="card">
            <div class="card-title">Acciones rápidas</div>
            <div style="display:flex;flex-direction:column;gap:.5rem">
              <a href="avisos.php"       class="btn btn-outline">📲 Ver avisos individuales</a>
              <a href="automatizacion.php" class="btn btn-outline">⚡ Panel de automatización</a>
              <a href="exportar.php"     class="btn btn-outline">📥 Exportar CSV</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const texto = <?= json_encode($resumen) ?>;
function copiar() {
  navigator.clipboard.writeText(texto).then(() => {
    document.getElementById('copiado').style.display = 'flex';
    setTimeout(() => document.getElementById('copiado').style.display = 'none', 3000);
  });
}
</script>
</body>
</html>
