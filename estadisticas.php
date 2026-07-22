<?php
/**
 * estadisticas.php
 * ================
 * Estadísticas generales, gráficos (Chart.js) y ranking de socios
 * con más avisos recibidos.
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$total        = (int) $pdo->query("SELECT COUNT(*) FROM clientes")->fetchColumn();
$activos      = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='activo'")->fetchColumn();
$vencidos     = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='vencido'")->fetchColumn();
$por_vencer   = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='por_vencer'")->fetchColumn();
$total_avisos = (int) $pdo->query("SELECT COUNT(*) FROM avisos_log")->fetchColumn();
$avisos_hoy   = (int) $pdo->query("SELECT COUNT(*) FROM avisos_log WHERE DATE(fecha_envio)=CURDATE()")->fetchColumn();
$avisos_sem   = (int) $pdo->query("SELECT COUNT(*) FROM avisos_log WHERE fecha_envio>=DATE_SUB(NOW(),INTERVAL 7 DAY)")->fetchColumn();

$retencion = $total > 0 ? round(($activos / $total) * 100) : 0;

// ── Ingresos: mes actual vs mes anterior ───────────────────────
$ingresos_mes = (float) $pdo->query("
    SELECT COALESCE(SUM(monto),0) FROM pagos
    WHERE YEAR(fecha)=YEAR(CURDATE()) AND MONTH(fecha)=MONTH(CURDATE())
")->fetchColumn();
$ingresos_mes_ant = (float) $pdo->query("
    SELECT COALESCE(SUM(monto),0) FROM pagos
    WHERE YEAR(fecha)=YEAR(CURDATE()-INTERVAL 1 MONTH) AND MONTH(fecha)=MONTH(CURDATE()-INTERVAL 1 MONTH)
")->fetchColumn();
$variacion_ingresos = $ingresos_mes_ant > 0 ? round((($ingresos_mes - $ingresos_mes_ant) / $ingresos_mes_ant) * 100) : null;

// ── Asistencias (check-ins) ─────────────────────────────────────
$checkins_hoy    = (int) $pdo->query("SELECT COUNT(*) FROM asistencias WHERE DATE(fecha)=CURDATE()")->fetchColumn();
$checkins_semana = (int) $pdo->query("SELECT COUNT(*) FROM asistencias WHERE fecha>=DATE_SUB(NOW(),INTERVAL 7 DAY)")->fetchColumn();
$checkins_mes    = (int) $pdo->query("SELECT COUNT(*) FROM asistencias WHERE YEAR(fecha)=YEAR(CURDATE()) AND MONTH(fecha)=MONTH(CURDATE())")->fetchColumn();

// ── Altas nuevas: mes actual vs mes anterior ────────────────────
$altas_mes = (int) $pdo->query("
    SELECT COUNT(*) FROM clientes
    WHERE YEAR(fecha_registro)=YEAR(CURDATE()) AND MONTH(fecha_registro)=MONTH(CURDATE())
")->fetchColumn();
$altas_mes_ant = (int) $pdo->query("
    SELECT COUNT(*) FROM clientes
    WHERE YEAR(fecha_registro)=YEAR(CURDATE()-INTERVAL 1 MONTH) AND MONTH(fecha_registro)=MONTH(CURDATE()-INTERVAL 1 MONTH)
")->fetchColumn();

// ── Ingresos por método de pago (mes actual, para el gráfico) ──
$metodo_labels = []; $metodo_data = [];
$tmpM = $pdo->query("
    SELECT metodo_pago, COALESCE(SUM(monto),0) AS t FROM pagos
    WHERE YEAR(fecha)=YEAR(CURDATE()) AND MONTH(fecha)=MONTH(CURDATE())
    GROUP BY metodo_pago
");
foreach ($tmpM as $r) {
    $metodo_labels[] = ucfirst($r['metodo_pago']);
    $metodo_data[]   = (float) $r['t'];
}

// ── Asistencias por día de la semana (últimos 30 días) ──────────
$orden_dias = ['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'];
$asis_por_dia = array_fill_keys($orden_dias, 0);
$tmpD = $pdo->query("
    SELECT DAYOFWEEK(fecha) AS dow, COUNT(*) AS t
    FROM asistencias WHERE fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY DAYOFWEEK(fecha)
");
// DAYOFWEEK: 1=domingo ... 7=sábado → lo mapeamos a Lun..Dom
$mapa_dow = [2=>'Lun', 3=>'Mar', 4=>'Mié', 5=>'Jue', 6=>'Vie', 7=>'Sáb', 1=>'Dom'];
foreach ($tmpD as $r) {
    $etiqueta = $mapa_dow[(int)$r['dow']] ?? null;
    if ($etiqueta) $asis_por_dia[$etiqueta] = (int) $r['t'];
}

// Avisos de los últimos 7 días (para el gráfico de barras)
$dias_data = []; $dias_labels = [];
$tmp = $pdo->query("
    SELECT DATE(fecha_envio) AS d, COUNT(*) AS t
    FROM avisos_log WHERE fecha_envio>=DATE_SUB(NOW(),INTERVAL 7 DAY)
    GROUP BY DATE(fecha_envio) ORDER BY d ASC
");
foreach ($tmp as $r) {
    $dias_labels[] = fecha_es($r['d'], 'd/m');
    $dias_data[]   = (int) $r['t'];
}

// Distribución de planes (para el gráfico doughnut)
$planes_data = []; $planes_labels = [];
$tmp2 = $pdo->query("SELECT plan, COUNT(*) AS t FROM clientes GROUP BY plan");
foreach ($tmp2 as $r) {
    $planes_labels[] = ucfirst($r['plan']);
    $planes_data[]   = (int) $r['t'];
}

// Top 5 socios con más avisos recibidos
$top = $pdo->query("
    SELECT c.id, c.nombre, c.plan, c.estado, COUNT(a.id) AS tot
    FROM avisos_log a
    JOIN clientes c ON a.cliente_id = c.id
    GROUP BY a.cliente_id
    ORDER BY tot DESC LIMIT 5
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Estadísticas</title>
<link rel="stylesheet" href="css/premium.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('estadisticas'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">📈 Estadísticas</div>
        <div class="topbar-sub">Historial y análisis del sistema · <?= date('d/m/Y') ?></div>
      </div>
      <div class="topbar-right">
        <a href="exportar.php" class="btn btn-outline">📥 Exportar CSV</a>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <!-- STATS -->
      <div class="stats-grid mb-4">
        <div class="stat-card <?= $variacion_ingresos===null ? 'green' : ($variacion_ingresos>=0?'green':'red') ?>">
          <div class="stat-icon">💰</div>
          <div class="stat-num"><?= formato_dinero($ingresos_mes) ?></div>
          <div class="stat-label">Ingresos este mes<?= $variacion_ingresos!==null ? ' (' . ($variacion_ingresos>=0?'+':'') . $variacion_ingresos . '% vs anterior)' : '' ?></div>
        </div>
        <div class="stat-card purple">
          <div class="stat-icon">🚪</div>
          <div class="stat-num"><?= $checkins_semana ?></div>
          <div class="stat-label">Check-ins esta semana</div>
        </div>
        <div class="stat-card yellow">
          <div class="stat-icon">📅</div>
          <div class="stat-num"><?= $checkins_hoy ?></div>
          <div class="stat-label">Check-ins hoy</div>
        </div>
        <div class="stat-card <?= $altas_mes >= $altas_mes_ant ? 'green' : 'red' ?>">
          <div class="stat-icon">🆕</div>
          <div class="stat-num"><?= $altas_mes ?></div>
          <div class="stat-label">Altas este mes (antes: <?= $altas_mes_ant ?>)</div>
        </div>
      </div>

      <div class="stats-grid mb-4">
        <div class="stat-card green">
          <div class="stat-icon">📊</div>
          <div class="stat-num"><?= $total_avisos ?></div>
          <div class="stat-label">Avisos totales</div>
        </div>
        <div class="stat-card purple">
          <div class="stat-icon">📤</div>
          <div class="stat-num"><?= $avisos_sem ?></div>
          <div class="stat-label">Avisos esta semana</div>
        </div>
        <div class="stat-card yellow">
          <div class="stat-icon">🏋️</div>
          <div class="stat-num"><?= $checkins_mes ?></div>
          <div class="stat-label">Check-ins este mes</div>
        </div>
        <div class="stat-card <?= $retencion >= 70 ? 'green' : ($retencion >= 50 ? 'yellow' : 'red') ?>">
          <div class="stat-icon">💎</div>
          <div class="stat-num"><?= $retencion ?>%</div>
          <div class="stat-label">Retención</div>
        </div>
      </div>

      <div class="grid-2 mb-3">
        <!-- GRÁFICO INGRESOS POR MÉTODO -->
        <div class="card">
          <div class="card-title">💳 Ingresos por método (este mes)</div>
          <?php if (empty($metodo_data)): ?>
            <div class="empty-state" style="padding:2rem"><div class="text-sm">Sin pagos todavía este mes</div></div>
          <?php else: ?>
            <canvas id="chartMetodos" height="180"></canvas>
          <?php endif; ?>
        </div>

        <!-- GRÁFICO ASISTENCIAS POR DÍA ─-->
        <div class="card">
          <div class="card-title">🗓️ Asistencias por día (últimos 30 días)</div>
          <canvas id="chartAsisDia" height="180"></canvas>
        </div>
      </div>

      <div class="grid-2 mb-3">
        <!-- GRÁFICO AVISOS -->
        <div class="card">
          <div class="card-title">📈 Avisos últimos 7 días</div>
          <?php if (empty($dias_data)): ?>
            <div class="empty-state" style="padding:2rem"><div class="text-sm">Sin datos todavía</div></div>
          <?php else: ?>
            <canvas id="chartAvisos" height="180"></canvas>
          <?php endif; ?>
        </div>

        <!-- GRÁFICO PLANES -->
        <div class="card">
          <div class="card-title">📦 Distribución de planes</div>
          <?php if (empty($planes_data)): ?>
            <div class="empty-state" style="padding:2rem"><div class="text-sm">Sin datos</div></div>
          <?php else: ?>
            <canvas id="chartPlanes" height="180"></canvas>
          <?php endif; ?>
        </div>
      </div>

      <!-- ESTADO GENERAL -->
      <div class="card mb-3">
        <div class="card-title">🏋️ Estado general del gym</div>

        <div style="margin-bottom:1rem">
          <div style="display:flex;justify-content:space-between;font-size:.78rem;margin-bottom:.4rem">
            <span>Al día</span>
            <span style="color:var(--primary);font-weight:700"><?= $activos ?> socios (<?= $total>0?round($activos/$total*100):0 ?>%)</span>
          </div>
          <div class="prog-bar mb-2"><div class="prog-fill green" style="width:<?= $total>0?round($activos/$total*100):0 ?>%"></div></div>
        </div>

        <div style="margin-bottom:1rem">
          <div style="display:flex;justify-content:space-between;font-size:.78rem;margin-bottom:.4rem">
            <span>Por vencer</span>
            <span style="color:var(--yellow);font-weight:700"><?= $por_vencer ?> socios (<?= $total>0?round($por_vencer/$total*100):0 ?>%)</span>
          </div>
          <div class="prog-bar mb-2"><div class="prog-fill yellow" style="width:<?= $total>0?round($por_vencer/$total*100):0 ?>%"></div></div>
        </div>

        <div>
          <div style="display:flex;justify-content:space-between;font-size:.78rem;margin-bottom:.4rem">
            <span>Vencidos</span>
            <span style="color:var(--red);font-weight:700"><?= $vencidos ?> socios (<?= $total>0?round($vencidos/$total*100):0 ?>%)</span>
          </div>
          <div class="prog-bar"><div class="prog-fill red" style="width:<?= $total>0?round($vencidos/$total*100):0 ?>%"></div></div>
        </div>
      </div>

      <!-- TOP DEUDORES -->
      <div class="card">
        <div class="card-title">🔴 Socios con más avisos recibidos</div>
        <?php if (empty($top)): ?>
          <div class="empty-state" style="padding:1.5rem"><div class="text-sm">Sin datos todavía.</div></div>
        <?php else: ?>
          <?php $pos = 1; foreach ($top as $r): ?>
            <div style="display:flex;align-items:center;gap:.875rem;padding:.75rem 0;border-bottom:1px solid var(--border)">
              <div style="width:30px;height:30px;border-radius:50%;background:<?= $pos===1?'var(--yellow-g)':'var(--surface2)' ?>;border:1px solid <?= $pos===1?'var(--yellow)':'var(--border)' ?>;display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:700;color:<?= $pos===1?'var(--yellow)':'var(--muted)' ?>;flex-shrink:0"><?= $pos ?></div>
              <div style="flex:1">
                <div style="font-size:.88rem;font-weight:600;color:var(--text)"><?= e($r['nombre']) ?></div>
                <div class="text-xs text-muted"><?= ucfirst($r['plan']) ?> · <?= ucfirst($r['estado']) ?></div>
              </div>
              <div style="font-size:1.3rem;font-weight:800;color:var(--red)"><?= $r['tot'] ?></div>
              <div class="text-xs text-muted">avisos</div>
              <a href="perfil_socio.php?id=<?= $r['id'] ?>" class="btn btn-outline btn-sm">Ver</a>
            </div>
          <?php $pos++; endforeach; ?>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<script>
const chartOpts = {
  responsive:true,
  plugins:{ legend:{ display:false }, tooltip:{ backgroundColor:'#181815', titleColor:'#f0f0ea', bodyColor:'#b5b5a8', borderColor:'#2c2c27', borderWidth:1 } },
  scales:{
    x:{ grid:{ color:'#2c2c27' }, ticks:{ color:'#7a7a6e', font:{ size:11 } } },
    y:{ grid:{ color:'#2c2c27' }, ticks:{ color:'#7a7a6e', font:{ size:11 } }, beginAtZero:true }
  }
};
<?php if (!empty($dias_data)): ?>
new Chart(document.getElementById('chartAvisos'), {
  type:'bar',
  data:{
    labels: <?= json_encode($dias_labels) ?>,
    datasets:[{ data: <?= json_encode($dias_data) ?>, backgroundColor:'rgba(245,248,106,.25)', borderColor:'#f5f86a', borderWidth:2, borderRadius:6 }]
  },
  options: chartOpts
});
<?php endif; ?>
<?php if (!empty($planes_data)): ?>
new Chart(document.getElementById('chartPlanes'), {
  type:'doughnut',
  data:{
    labels: <?= json_encode($planes_labels) ?>,
    datasets:[{ data: <?= json_encode($planes_data) ?>, backgroundColor:['rgba(245,248,106,.7)','rgba(124,111,205,.7)','rgba(245,158,11,.7)'], borderColor:'#181815', borderWidth:3 }]
  },
  options:{
    responsive:true, cutout:'65%',
    plugins:{ legend:{ position:'bottom', labels:{ color:'#b5b5a8', font:{size:12}, padding:16 } }, tooltip:{ backgroundColor:'#181815', titleColor:'#f0f0ea', bodyColor:'#b5b5a8', borderColor:'#2c2c27', borderWidth:1 } }
  }
});
<?php endif; ?>
<?php if (!empty($metodo_data)): ?>
new Chart(document.getElementById('chartMetodos'), {
  type:'doughnut',
  data:{
    labels: <?= json_encode($metodo_labels) ?>,
    datasets:[{ data: <?= json_encode($metodo_data) ?>, backgroundColor:['rgba(34,197,94,.7)','rgba(124,111,205,.7)','rgba(245,158,11,.7)'], borderColor:'#181815', borderWidth:3 }]
  },
  options:{
    responsive:true, cutout:'65%',
    plugins:{ legend:{ position:'bottom', labels:{ color:'#b5b5a8', font:{size:12}, padding:16 } },
      tooltip:{ backgroundColor:'#181815', titleColor:'#f0f0ea', bodyColor:'#b5b5a8', borderColor:'#2c2c27', borderWidth:1,
        callbacks:{ label: (ctx) => ctx.label + ': $ ' + ctx.parsed.toLocaleString('es-AR') } } }
  }
});
<?php endif; ?>
new Chart(document.getElementById('chartAsisDia'), {
  type:'bar',
  data:{
    labels: <?= json_encode(array_keys($asis_por_dia)) ?>,
    datasets:[{ data: <?= json_encode(array_values($asis_por_dia)) ?>, backgroundColor:'rgba(124,111,205,.35)', borderColor:'#7c6fcd', borderWidth:2, borderRadius:6 }]
  },
  options: chartOpts
});
</script>
</body>
</html>
