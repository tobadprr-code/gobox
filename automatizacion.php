<?php
/**
 * automatizacion.php
 * ==================
 * Panel de automatización: ejecuta el motor que actualiza los
 * estados de los socios y muestra el historial de avisos.
 *
 * El botón "Ejecutar" llama a cron_estados.php vía AJAX (POST + CSRF).
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$total      = (int) $pdo->query("SELECT COUNT(*) FROM clientes")->fetchColumn();
$activos    = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='activo'")->fetchColumn();
$por_vencer = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='por_vencer'")->fetchColumn();
$vencidos   = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado='vencido'")->fetchColumn();
$pendientes_count = $vencidos + $por_vencer;

// Última ejecución registrada
$ultima = $pdo->query("SELECT MAX(fecha_envio) FROM avisos_log")->fetchColumn();
$ultima_txt = $ultima ? fecha_es($ultima, 'd/m/Y H:i') : 'Nunca ejecutado';

// Historial de avisos (últimos 8)
$historial = $pdo->query("
    SELECT a.*, c.nombre, c.plan FROM avisos_log a
    JOIN clientes c ON a.cliente_id = c.id
    ORDER BY a.fecha_envio DESC LIMIT 8
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Automatización</title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('automatizacion'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">⚡ Panel de Automatización</div>
        <div class="topbar-sub">Última ejecución: <?= e($ultima_txt) ?></div>
      </div>
      <div class="topbar-right">
        <a href="resumen_whatsapp.php" class="btn btn-outline">💬 Resumen WA</a>
        <a href="exportar.php" class="btn btn-outline">📥 CSV</a>
        <span class="topbar-badge">LIVE</span>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <!-- STATS -->
      <div class="stats-grid mb-4">
        <div class="stat-card white">
          <div class="stat-icon">👥</div>
          <div class="stat-num"><?= $total ?></div>
          <div class="stat-label">Total socios</div>
        </div>
        <div class="stat-card green">
          <div class="stat-icon">✅</div>
          <div class="stat-num" id="numActivos"><?= $activos ?></div>
          <div class="stat-label">Al día</div>
        </div>
        <div class="stat-card yellow">
          <div class="stat-icon">⏰</div>
          <div class="stat-num" id="numPorVencer"><?= $por_vencer ?></div>
          <div class="stat-label">Por vencer</div>
        </div>
        <div class="stat-card red">
          <div class="stat-icon">🔴</div>
          <div class="stat-num" id="numVencidos"><?= $vencidos ?></div>
          <div class="stat-label">Vencidos</div>
        </div>
      </div>

      <div class="grid-2-wide mb-3">

        <!-- MOTOR -->
        <div class="card">
          <div class="card-title"><span class="live"></span>Motor de automatización</div>
          <button class="btn btn-primary btn-full btn-lg mb-2" id="btnAuto" onclick="ejecutar()">
            <span id="btn-icon">⚡</span>
            <span id="btn-txt">EJECUTAR AUTOMATIZACIÓN</span>
          </button>
          <div class="log-box mb-2" id="logBox">
            <div class="log-info">// Sistema listo · <?= date('d/m/Y H:i') ?></div>
            <div class="log-info">// Presioná el botón para analizar membresías...</div>
          </div>
          <div class="prog-bar mb-3"><div class="prog-fill green" id="progFill" style="width:0%"></div></div>

          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem">
            <span class="text-xs text-muted" style="text-transform:uppercase;letter-spacing:1px">Resumen del día</span>
            <button class="btn btn-ghost btn-sm" onclick="copiarResumen()">📋 Copiar</button>
          </div>
          <div id="resumenBox" style="background:#030308;border:1px solid var(--border);border-left:2px solid var(--primary);border-radius:8px;padding:.875rem 1rem;font-family:monospace;font-size:.75rem;line-height:1.9;color:var(--text2);white-space:pre-line;display:none;min-height:60px"></div>
        </div>

        <!-- ACCESOS RÁPIDOS + PENDIENTES -->
        <div style="display:flex;flex-direction:column;gap:1.25rem">
          <div class="card">
            <div class="card-title">Accesos rápidos</div>
            <div class="grid-2" style="gap:.6rem">
              <a href="avisos.php"        class="btn btn-wa">📲 Ver avisos WhatsApp</a>
              <a href="renovar.php"       class="btn btn-outline">🔄 Renovar membresías</a>
              <a href="estadisticas.php"  class="btn btn-outline">📈 Estadísticas</a>
              <?php if (is_admin()): ?>
                <a href="configuracion.php" class="btn btn-outline">⚙️ Configuración</a>
              <?php else: ?>
                <a href="clientes.php" class="btn btn-outline">👥 Ver socios</a>
              <?php endif; ?>
            </div>
          </div>

          <div class="card" style="flex:1">
            <div class="card-title"><span class="live"></span>Pendientes hoy (<?= $pendientes_count ?>)</div>
            <?php if ($pendientes_count === 0): ?>
              <div class="empty-state" style="padding:1.5rem">
                <div class="icon">✅</div>
                <div class="text-sm">Todo al día</div>
              </div>
            <?php else: ?>
              <p class="text-sm text-muted mb-2">Hay socios esperando un aviso de WhatsApp.</p>
              <a href="avisos.php" class="btn btn-wa btn-full">📲 Ir a Avisos (<?= $pendientes_count ?>)</a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- HISTORIAL -->
      <div class="table-wrap">
        <div class="table-header">
          <div class="card-title" style="margin-bottom:0">📋 Últimos avisos registrados</div>
        </div>
        <?php if (empty($historial)): ?>
          <div class="empty-state">
            <div class="icon">📭</div>
            <div class="text-sm">Sin registros todavía. Los avisos aparecen acá cuando se envían desde la sección "Avisos".</div>
          </div>
        <?php else: ?>
          <table>
            <thead><tr><th>Socio</th><th>Plan</th><th>Tipo</th><th>Fecha</th></tr></thead>
            <tbody>
            <?php foreach ($historial as $h):
                $tipo_badge = match($h['tipo_aviso']) {
                    'vencido'    => 'badge-red',
                    'por_vencer' => 'badge-yellow',
                    default      => 'badge-green',
                };
                $tipo_label = match($h['tipo_aviso']) {
                    'vencido'    => 'Vencido',
                    'por_vencer' => 'Por vencer',
                    default      => 'Renovación',
                };
            ?>
            <tr>
              <td style="font-weight:600;color:var(--text)"><?= e($h['nombre']) ?></td>
              <td><?= ucfirst($h['plan']) ?></td>
              <td><span class="badge <?= $tipo_badge ?>"><span class="badge-dot"></span><?= $tipo_label ?></span></td>
              <td><?= fecha_es($h['fecha_envio'], 'd/m/Y H:i') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>

<script>
const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const TOTAL_SOCIOS = <?= $total ?>;

function log(texto, cls, delay) {
  return new Promise(r => setTimeout(() => {
    const b = document.getElementById('logBox');
    const l = document.createElement('div');
    l.className = cls; l.textContent = texto;
    b.appendChild(l); b.scrollTop = 9999; r();
  }, delay));
}

async function ejecutar() {
  const btn  = document.getElementById('btnAuto');
  const icon = document.getElementById('btn-icon');
  const txt  = document.getElementById('btn-txt');
  const prog = document.getElementById('progFill');

  btn.disabled = true; icon.textContent = '⏳'; txt.textContent = 'Analizando...';
  document.getElementById('logBox').innerHTML = '';
  prog.style.width = '0%';

  await log('> Iniciando GO Fitness Box...', 'log-info', 200);
  await log('> Conectando base de datos...', 'log-info', 400);
  prog.style.width = '15%';
  await log('✓ Conexión establecida', 'log-ok', 600);

  let data;
  try {
    const resp = await fetch('cron_estados.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'csrf_token=' + encodeURIComponent(CSRF_TOKEN)
    });
    data = await resp.json();
  } catch (e) {
    await log('✗ Error de conexión con el servidor', 'log-bad', 800);
    btn.disabled = false; icon.textContent = '⚡'; txt.textContent = 'VOLVER A EJECUTAR';
    return;
  }

  if (!data.ok) {
    await log('✗ Error al ejecutar la automatización', 'log-bad', 800);
    btn.disabled = false; icon.textContent = '⚡'; txt.textContent = 'VOLVER A EJECUTAR';
    return;
  }

  prog.style.width = '40%';
  await log(`> Fecha de análisis: ${formatearFecha(data.fecha)}`, 'log-info', 300);
  prog.style.width = '65%';
  await log('✓ Fechas analizadas correctamente', 'log-ok', 500);

  if (data.vencidos   > 0) await log(`⚠ ${data.vencidos} socios pasaron a VENCIDO`, 'log-bad', 400);
  if (data.por_vencer > 0) await log(`~ ${data.por_vencer} socios pasaron a POR VENCER`, 'log-warn', 400);
  if (data.activos    > 0) await log(`✓ ${data.activos} socios confirmados como ACTIVOS`, 'log-ok', 400);
  if (data.vencidos === 0 && data.por_vencer === 0 && data.activos === 0) {
    await log('✓ No hubo cambios de estado — todo ya estaba actualizado', 'log-ok', 400);
  }

  prog.style.width = '90%';
  await log(`> ${data.para_avisar} socio(s) listos para recibir aviso (anti-spam)`, 'log-info', 400);
  prog.style.width = '100%';
  await log('✅ AUTOMATIZACIÓN COMPLETADA', 'log-ok', 400);

  const r = `📋 Resumen GO Fitness Box — ${formatearFecha(data.fecha)}\n\n` +
            `🔴 Pasaron a vencidos:    ${data.vencidos}\n` +
            `🟡 Pasaron a por vencer:  ${data.por_vencer}\n` +
            `🟢 Confirmados activos:   ${data.activos}\n` +
            `📲 Listos para avisar:    ${data.para_avisar}\n\n` +
            `👥 Total: ${TOTAL_SOCIOS} socios registrados`;

  const rb = document.getElementById('resumenBox');
  rb.textContent = r; rb.style.display = 'block';

  // Actualizamos las tarjetas con los totales reales — SIN recargar la
  // página (antes un location.reload() a los 1.5s borraba este resumen
  // antes de que se pudiera leer o copiar).
  document.getElementById('numActivos').textContent   = data.total_activos;
  document.getElementById('numPorVencer').textContent = data.total_por_vencer;
  document.getElementById('numVencidos').textContent  = data.total_vencidos;

  btn.disabled = false; icon.textContent = '⚡'; txt.textContent = 'VOLVER A EJECUTAR';
}

function formatearFecha(iso) {
  const [y,m,d] = iso.split('-');
  return `${d}/${m}/${y}`;
}

function copiarResumen() {
  const r = document.getElementById('resumenBox').textContent;
  if (!r.trim()) { alert('Primero ejecutá la automatización.'); return; }
  navigator.clipboard.writeText(r).then(() => {
    const b = event.target;
    const orig = b.textContent;
    b.textContent = '✅ Copiado!';
    setTimeout(() => b.textContent = orig, 2000);
  });
}
</script>
</body>
</html>
