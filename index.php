<?php
/**
 * index.php — Dashboard principal (rediseño visual)
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$config = obtener_configuracion($pdo);
$hoy    = date('Y-m-d');
$user   = current_user();

// Helper: fecha en español sin strftime (deprecada en PHP 8.1+)
function fecha_larga(string $fecha_ymd): string {
    $dias   = ['Sunday'=>'Domingo','Monday'=>'Lunes','Tuesday'=>'Martes',
               'Wednesday'=>'Miércoles','Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado'];
    $meses  = [1=>'enero',2=>'febrero',3=>'marzo',4=>'abril',5=>'mayo',6=>'junio',
               7=>'julio',8=>'agosto',9=>'septiembre',10=>'octubre',11=>'noviembre',12=>'diciembre'];
    $ts = strtotime($fecha_ymd);
    return $dias[date('l',$ts)] . ' ' . date('j',$ts) . ' de ' . $meses[(int)date('n',$ts)];
}

// ── Estadísticas de socios ────────────────────────────────────
$stats = $pdo->query("
    SELECT COUNT(*) AS total,
           SUM(estado='activo')              AS activos,
           SUM(estado='por_vencer')          AS por_vencer,
           SUM(estado='vencido')             AS vencidos,
           SUM(DATE(fecha_registro)=CURDATE()) AS altas_hoy
    FROM clientes
")->fetch();
$retencion = $stats['total'] > 0 ? round(($stats['activos'] / $stats['total']) * 100) : 0;

// ── Caja del día ──────────────────────────────────────────────
$caja_hoy     = caja_obtener($pdo, $hoy);
$resumen_caja = caja_resumen_dia($pdo, $hoy);
$ingresos_mes = (float)$pdo->query("SELECT COALESCE(SUM(monto),0) FROM pagos WHERE YEAR(fecha)=YEAR(CURDATE()) AND MONTH(fecha)=MONTH(CURDATE())")->fetchColumn();
$ingresos_hoy = (float)$pdo->query("SELECT COALESCE(SUM(monto),0) FROM pagos WHERE DATE(fecha)=CURDATE()")->fetchColumn();

// ── Últimos check-ins ─────────────────────────────────────────
$ultimos_checkins = $pdo->query("
    SELECT a.fecha, c.id, c.nombre, c.plan, c.estado
    FROM asistencias a JOIN clientes c ON c.id=a.cliente_id
    ORDER BY a.fecha DESC LIMIT 6
")->fetchAll();

// ── Próximos vencimientos ─────────────────────────────────────
$proximos = $pdo->query("
    SELECT *, DATEDIFF(fecha_vencimiento,CURDATE()) AS dias_rest
    FROM clientes WHERE estado IN ('por_vencer','vencido')
    ORDER BY fecha_vencimiento ASC LIMIT 6
")->fetchAll();

// ── Altas últimos 7 días ──────────────────────────────────────
$altas_labels = []; $altas_data = [];
for ($i=6;$i>=0;$i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $altas_labels[] = date('d/m', strtotime($d));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM clientes WHERE DATE(fecha_registro)=?");
    $stmt->execute([$d]);
    $altas_data[] = (int)$stmt->fetchColumn();
}

// ── Distribución planes ───────────────────────────────────────
$dist_planes = $pdo->query("SELECT plan, COUNT(*) AS t FROM clientes GROUP BY plan")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Dashboard</title>
<link rel="stylesheet" href="css/premium.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<style>
.dash-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:1.25rem;margin-bottom:1.5rem}
.dash-stat{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:1.5rem 1.75rem;position:relative;overflow:hidden;transition:transform .15s;cursor:default}
.dash-stat:hover{transform:translateY(-2px)}
.dash-stat::before{content:'';position:absolute;top:0;left:0;right:0;height:3px}
.ds-green::before{background:var(--primary)}.ds-yellow::before{background:var(--yellow)}
.ds-red::before{background:var(--red)}.ds-purple::before{background:var(--accent)}
.ds-white::before{background:var(--text2)}.ds-teal::before{background:linear-gradient(90deg,var(--primary),var(--accent))}
.dash-stat-icon{font-size:1.6rem;margin-bottom:.75rem;display:flex;align-items:center;justify-content:space-between}
.dash-stat-num{font-size:2.6rem;font-weight:900;line-height:1;letter-spacing:-.02em}
.ds-green .dash-stat-num{color:var(--primary)}.ds-yellow .dash-stat-num{color:var(--yellow)}
.ds-red .dash-stat-num{color:var(--red)}.ds-purple .dash-stat-num{color:var(--accent)}
.ds-white .dash-stat-num{color:var(--text)}.ds-teal .dash-stat-num{color:var(--primary)}
.dash-stat-label{font-size:.78rem;color:var(--muted);margin-top:.4rem;text-transform:uppercase;letter-spacing:.5px}
.dash-stat-sub{font-size:.72rem;color:var(--muted);margin-top:.2rem}
.dash-grid{display:grid;grid-template-columns:1fr 1.4fr;gap:1.25rem;margin-bottom:1.25rem}
.quick-access{display:grid;grid-template-columns:repeat(3,1fr);gap:.75rem}
.qa-btn{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.45rem;padding:1rem .5rem;border-radius:12px;text-decoration:none;background:var(--surface2);border:1px solid var(--border);transition:all .15s;text-align:center}
.qa-btn:hover{border-color:var(--primary);background:var(--primary-g)}
.qa-icon{font-size:1.4rem}.qa-label{font-size:.68rem;font-weight:600;color:var(--text2)}
.qa-btn:hover .qa-label{color:var(--primary)}
.ci-row{display:flex;align-items:center;gap:.75rem;padding:.65rem 0;border-bottom:1px solid var(--border)}
.ci-row:last-child{border-bottom:none}
.ci-time{font-size:.7rem;color:var(--muted);min-width:38px}
.vr{display:flex;align-items:center;gap:.75rem;padding:.65rem 0;border-bottom:1px solid var(--border)}
.vr:last-child{border-bottom:none}
.vd{width:42px;height:42px;border-radius:10px;flex-shrink:0;display:flex;flex-direction:column;align-items:center;justify-content:center;font-weight:900;line-height:1}
.vd-r{background:rgba(239,68,68,.12);color:var(--red)}.vd-y{background:rgba(245,158,11,.12);color:var(--yellow)}
.vd .n{font-size:1.1rem}.vd .u{font-size:.55rem;text-transform:uppercase}
.caja-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:.625rem;margin-top:.875rem}
.caja-item{text-align:center;padding:.75rem .5rem;background:var(--surface2);border-radius:10px;border:1px solid var(--border)}
.caja-n{font-size:1.1rem;font-weight:800}.caja-l{font-size:.65rem;color:var(--muted);text-transform:uppercase;margin-top:.2rem}
@media(max-width:900px){.dash-grid{grid-template-columns:1fr}.quick-access{grid-template-columns:repeat(2,1fr)}.dash-stats{grid-template-columns:repeat(2,1fr)}}
</style>
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('dashboard'); ?>
  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">👋 Hola, <?= e(primer_nombre($user['nombre'] ?: $user['username'])) ?></div>
        <div class="topbar-sub"><?= fecha_larga($hoy) ?> · <?= e($config['nombre_gym'] ?? 'GO Fitness Box') ?></div>
      </div>
      <div class="topbar-right">
        <span class="topbar-badge">LIVE</span>
      </div>
    </div>
    <div class="page">
      <?php flash_render(); ?>

      <!-- STATS GRANDES -->
      <div class="dash-stats">
        <div class="dash-stat ds-white">
          <div class="dash-stat-icon">
            <span>👥</span>
            <?php if ($stats['altas_hoy'] > 0): ?>
              <span class="badge badge-green">+<?= $stats['altas_hoy'] ?> hoy</span>
            <?php endif; ?>
          </div>
          <div class="dash-stat-num"><?= $stats['total'] ?></div>
          <div class="dash-stat-label">Socios totales</div>
        </div>

        <div class="dash-stat ds-green">
          <div class="dash-stat-icon">✅</div>
          <div class="dash-stat-num"><?= $stats['activos'] ?></div>
          <div class="dash-stat-label">Al día</div>
          <div class="dash-stat-sub"><?= $retencion ?>% retención</div>
          <div class="prog-bar mt-2"><div class="prog-fill green" style="width:<?= $retencion ?>%"></div></div>
        </div>

        <div class="dash-stat ds-yellow">
          <div class="dash-stat-icon">⏰</div>
          <div class="dash-stat-num"><?= $stats['por_vencer'] ?></div>
          <div class="dash-stat-label">Por vencer</div>
          <div class="dash-stat-sub">Próximos <?= e($config['dias_aviso'] ?? '3') ?> días</div>
        </div>

        <div class="dash-stat ds-red">
          <div class="dash-stat-icon">🔴</div>
          <div class="dash-stat-num"><?= $stats['vencidos'] ?></div>
          <div class="dash-stat-label">Vencidos</div>
          <div class="dash-stat-sub">
            <?php if ($stats['vencidos'] > 0): ?>
              <a href="avisos.php" style="color:var(--red)">Enviar avisos →</a>
            <?php else: ?>Todo al día ✓<?php endif; ?>
          </div>
        </div>

        <div class="dash-stat ds-teal">
          <div class="dash-stat-icon">💰</div>
          <div class="dash-stat-num" style="font-size:1.5rem"><?= formato_dinero($ingresos_mes) ?></div>
          <div class="dash-stat-label">Ingresos del mes</div>
          <div class="dash-stat-sub">Hoy: <?= formato_dinero($ingresos_hoy) ?></div>
        </div>
      </div>

      <div class="dash-grid">

        <!-- COLUMNA IZQ -->
        <div style="display:flex;flex-direction:column;gap:1.25rem">

          <!-- Accesos rápidos -->
          <div class="card">
            <div class="card-title">⚡ Accesos rápidos</div>
            <div class="quick-access">
              <a href="checkin_standalone.php"  class="qa-btn"><span class="qa-icon">🚪</span><span class="qa-label">Check-in</span></a>
              <a href="registro.php"          class="qa-btn"><span class="qa-icon">➕</span><span class="qa-label">Nuevo socio</span></a>
              <a href="caja.php"              class="qa-btn"><span class="qa-icon">💰</span><span class="qa-label">Caja</span></a>
              <a href="avisos.php"            class="qa-btn"><span class="qa-icon">📲</span><span class="qa-label">Avisos WA</span></a>
              <a href="renovar.php"           class="qa-btn"><span class="qa-icon">🔄</span><span class="qa-label">Renovar</span></a>
            </div>
          </div>

          <!-- Caja del día -->
          <div class="card">
            <div class="card-title" style="justify-content:space-between">
              <span>💰 Caja de hoy</span>
              <span class="badge <?= $caja_hoy ? ($caja_hoy['estado']==='abierta' ? 'badge-green':'badge-purple'):'badge-yellow' ?>">
                <span class="badge-dot"></span>
                <?= $caja_hoy ? ($caja_hoy['estado']==='abierta' ? 'Abierta':'Cerrada') : 'Sin abrir' ?>
              </span>
            </div>
            <div class="caja-grid">
              <div class="caja-item">
                <div class="caja-n" style="color:var(--primary)"><?= formato_dinero($resumen_caja['ingresos']['efectivo']) ?></div>
                <div class="caja-l">💵 Efectivo</div>
              </div>
              <div class="caja-item">
                <div class="caja-n" style="color:var(--accent)"><?= formato_dinero($resumen_caja['ingresos']['transferencia']+$resumen_caja['ingresos']['tarjeta']) ?></div>
                <div class="caja-l">🏦 Digital</div>
              </div>
              <div class="caja-item">
                <div class="caja-n" style="color:var(--red)"><?= formato_dinero($resumen_caja['egresos_total']) ?></div>
                <div class="caja-l">📤 Egresos</div>
              </div>
            </div>
            <a href="caja.php" class="btn btn-outline btn-full mt-2">
              <?= $caja_hoy ? 'Ver caja completa →' : '🔓 Abrir caja →' ?>
            </a>
          </div>

          <!-- Gráfico altas -->
          <div class="card">
            <div class="card-title">📈 Altas de la semana</div>
            <canvas id="chartAltas" height="130"></canvas>
          </div>

          <!-- Distribución planes -->
          <?php if (!empty($dist_planes) && $stats['total'] > 0): ?>
          <div class="card">
            <div class="card-title">📦 Distribución de planes</div>
            <?php foreach($dist_planes as $dp):
              $pct = round(($dp['t']/$stats['total'])*100);
              $col = match($dp['plan']){'mensual'=>'var(--primary)','diario'=>'var(--accent)',default=>'var(--yellow)'};
            ?>
            <div style="margin-bottom:.875rem">
              <div style="display:flex;justify-content:space-between;font-size:.78rem;margin-bottom:.35rem">
                <span style="color:var(--text2)"><?= ucfirst($dp['plan']) ?></span>
                <span style="color:<?= $col ?>;font-weight:700"><?= $dp['t'] ?> (<?= $pct ?>%)</span>
              </div>
              <div class="prog-bar"><div class="prog-fill" style="width:<?= $pct ?>%;background:<?= $col ?>"></div></div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>

        </div>

        <!-- COLUMNA DER -->
        <div style="display:flex;flex-direction:column;gap:1.25rem">

          <!-- Próximos vencimientos -->
          <div class="card">
            <div class="card-title" style="justify-content:space-between">
              <span>⏰ Próximos vencimientos</span>
              <a href="avisos.php" class="btn btn-outline btn-sm">Ver todos</a>
            </div>
            <?php if (empty($proximos)): ?>
              <div class="empty-state" style="padding:1.5rem"><div class="icon">✅</div><div class="text-sm">Todo al día</div></div>
            <?php else: ?>
              <?php foreach($proximos as $p):
                $dias = (int)$p['dias_rest'];
                $venc = $p['estado']==='vencido';
              ?>
              <div class="vr">
                <div class="vd <?= $venc?'vd-r':'vd-y' ?>">
                  <div class="n"><?= abs($dias) ?></div>
                  <div class="u">días</div>
                </div>
                <div style="flex:1">
                  <div style="font-size:.85rem;font-weight:600;color:var(--text)"><?= e($p['nombre']) ?></div>
                  <div class="text-xs text-muted"><?= ucfirst($p['plan']) ?> · <?= $venc?'venció hace':'vence en' ?> <?= abs($dias) ?>d</div>
                </div>
                <div style="display:flex;gap:.4rem">
                  <a href="perfil_socio.php?id=<?= $p['id'] ?>" class="btn btn-outline btn-sm">Ver</a>
                </div>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <!-- Últimos check-ins -->
          <div class="card">
            <div class="card-title" style="justify-content:space-between">
              <span><span class="live"></span>Últimos ingresos</span>
            </div>
            <?php if (empty($ultimos_checkins)): ?>
              <div class="empty-state" style="padding:1.5rem"><div class="icon">🚪</div><div class="text-sm">Sin check-ins hoy todavía</div></div>
            <?php else: ?>
              <?php foreach($ultimos_checkins as $ci): ?>
              <div class="ci-row">
                <div class="ci-time"><?= fecha_es($ci['fecha'],'H:i') ?></div>
                <div class="avatar-circle" style="width:32px;height:32px;font-size:.78rem"><?= e(mb_substr($ci['nombre'],0,1)) ?></div>
                <div style="flex:1">
                  <div style="font-size:.85rem;font-weight:600;color:var(--text)"><?= e($ci['nombre']) ?></div>
                  <div class="text-xs text-muted"><?= ucfirst($ci['plan']) ?></div>
                </div>
                <span class="badge <?= $ci['estado']==='activo'?'badge-green':($ci['estado']==='por_vencer'?'badge-yellow':'badge-red') ?>">
                  <span class="badge-dot"></span><?= ucfirst($ci['estado']) ?>
                </span>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

        </div>
      </div><!-- /dash-grid -->
    </div>
  </div>
</div>
<script>
new Chart(document.getElementById('chartAltas'),{
  type:'bar',
  data:{
    labels:<?= json_encode($altas_labels) ?>,
    datasets:[{
      data:<?= json_encode($altas_data) ?>,
      backgroundColor:'rgba(245,248,106,.2)',borderColor:'#f5f86a',borderWidth:2,borderRadius:8
    }]
  },
  options:{responsive:true,plugins:{legend:{display:false}},scales:{
    x:{grid:{color:'#2c2c27'},ticks:{color:'#7a7a6e',font:{size:11}}},
    y:{grid:{color:'#2c2c27'},ticks:{color:'#7a7a6e',font:{size:11}},beginAtZero:true,precision:0}
  }}
});
</script>
</body>
</html>
