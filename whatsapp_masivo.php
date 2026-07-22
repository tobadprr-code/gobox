<?php
/**
 * whatsapp_masivo.php — DESACTIVADO
 * =================================
 * El gimnasio prefiere el aviso individual normal (avisos.php) en vez
 * de campañas masivas. Se deja el archivo por si se quiere retomar,
 * pero queda inaccesible: sin botón/link y redirigiendo a avisos.php.
 */

require_once 'includes/auth.php';
header('Location: avisos.php');
exit;

require_once 'includes/db.php';
require_once 'includes/nav.php';

$config = obtener_configuracion($pdo);

// ── Filtros ───────────────────────────────────────────────────
$grupo   = $_GET['grupo']  ?? 'todos';
$plan_f  = $_GET['plan_f'] ?? 'todos';
$grupos_validos = ['todos','activo','por_vencer','vencido'];
$planes_validos = ['todos','diario','mensual'];
if (!in_array($grupo,$grupos_validos,true))   $grupo='todos';
if (!in_array($plan_f,$planes_validos,true))  $plan_f='todos';

// Plantilla de mensaje según grupo
$template_key = match($grupo){
    'vencido'    => 'msg_vencido',
    'por_vencer' => 'msg_por_vencer',
    default      => 'msg_por_vencer',
};
$template = $_GET['msg'] ?? ($config[$template_key] ?? 'Hola {nombre} 👋');

// ── Query socios ──────────────────────────────────────────────
$conds=[]; $params=[];
if ($grupo!=='todos') { $conds[]='estado=?'; $params[]=$grupo; }
if ($plan_f!=='todos'){ $conds[]='plan=?'; $params[]=$plan_f; }
$where=$conds?'WHERE '.implode(' AND ',$conds):'';

$socios=$pdo->prepare("
    SELECT *, DATEDIFF(CURDATE(),fecha_vencimiento) AS dias_diff
    FROM clientes $where ORDER BY estado ASC, nombre ASC
");
$socios->execute($params);
$socios=$socios->fetchAll();
$total=count($socios);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — WhatsApp Masivo</title>
<link rel="stylesheet" href="css/premium.css">
<style>
.wa-preview{background:#0a1a10;border:1px solid rgba(37,211,102,.15);border-radius:14px;padding:1.5rem}
.wa-burbuja{background:#1a2e1a;border-radius:4px 12px 12px 12px;padding:1rem 1.125rem;font-size:.85rem;line-height:1.8;color:#e0e0e0;white-space:pre-line;border:1px solid rgba(37,211,102,.1)}
.ftab{padding:.4rem .875rem;border-radius:20px;font-size:.75rem;font-weight:600;text-decoration:none;color:var(--muted);border:1px solid var(--border);transition:all .15s}
.ftab.active{background:var(--primary-g);color:var(--primary);border-color:rgba(245,248,106,.3)}
.wa-row{display:flex;align-items:center;gap:.875rem;padding:.75rem 1rem;border-bottom:1px solid var(--border)}
.wa-row:last-child{border-bottom:none}
.wa-num{font-size:.72rem;color:var(--muted);min-width:24px;text-align:right}
</style>
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('wa_masivo'); ?>
  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">📢 WhatsApp Masivo</div>
        <div class="topbar-sub"><?= $total ?> destinatario<?= $total!==1?'s':'' ?></div>
      </div>
    </div>
    <div class="page">

      <div class="grid-2-wide mb-3">

        <!-- CONFIGURACIÓN -->
        <div style="display:flex;flex-direction:column;gap:1.25rem">
          <div class="card">
            <div class="card-title">🎯 Destinatarios</div>

            <div class="form-group">
              <label class="form-label">Por estado</label>
              <div style="display:flex;gap:.375rem;flex-wrap:wrap">
                <?php
                  $grupos_ui=[
                    'todos'      =>['label'=>'Todos','cnt'=>null],
                    'activo'     =>['label'=>'✅ Activos','cnt'=>null],
                    'por_vencer' =>['label'=>'⏰ Por vencer','cnt'=>null],
                    'vencido'    =>['label'=>'🔴 Vencidos','cnt'=>null],
                  ];
                  foreach($grupos_ui as $k=>$g):
                    $qs=http_build_query(['grupo'=>$k,'plan_f'=>$plan_f,'msg'=>$template]);
                ?>
                <a href="whatsapp_masivo.php?<?= $qs ?>" class="ftab <?= $grupo===$k?'active':'' ?>"><?= $g['label'] ?></a>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Por plan</label>
              <div style="display:flex;gap:.375rem;flex-wrap:wrap">
                <?php foreach(['todos'=>'Todos','diario'=>'Diario','mensual'=>'Mensual'] as $k=>$l):
                  $qs=http_build_query(['grupo'=>$grupo,'plan_f'=>$k,'msg'=>$template]);
                ?>
                <a href="whatsapp_masivo.php?<?= $qs ?>" class="ftab <?= $plan_f===$k?'active':'' ?>"><?= $l ?></a>
                <?php endforeach; ?>
              </div>
            </div>
          </div>

          <div class="card">
            <div class="card-title">✏️ Plantilla del mensaje</div>
            <div class="text-xs text-muted mb-2">
              Usá <code style="color:var(--primary)">{nombre}</code> para el primer nombre del socio.
              El preview se actualiza al escribir.
            </div>
            <form method="GET" id="fMsg">
              <input type="hidden" name="grupo"  value="<?= e($grupo) ?>">
              <input type="hidden" name="plan_f" value="<?= e($plan_f) ?>">
              <div class="form-group">
                <textarea class="form-input" name="msg" id="msgTemplate" rows="4"
                          oninput="actualizarPreview()"><?= e($template) ?></textarea>
              </div>
              <button class="btn btn-primary" type="submit">🔄 Actualizar lista</button>
            </form>
          </div>

          <!-- PREVIEW -->
          <div class="card">
            <div class="card-title">👁 Vista previa</div>
            <div class="wa-preview">
              <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:1rem;padding-bottom:.75rem;border-bottom:1px solid rgba(37,211,102,.1)">
                <div style="width:36px;height:36px;border-radius:50%;background:rgba(37,211,102,.2);display:flex;align-items:center;justify-content:center">🏋️</div>
                <div>
                  <div style="font-size:.82rem;font-weight:600;color:#f0f0f0"><?= e($config['nombre_gym']??'GO Fitness Box') ?></div>
                  <div style="font-size:.68rem;color:#25D366">En línea</div>
                </div>
              </div>
              <div class="wa-burbuja" id="waPreview">
                <?= nl2br(e(str_replace('{nombre}', 'Juan', $template))) ?>
              </div>
            </div>
          </div>
        </div>

        <!-- LISTA DE DESTINATARIOS -->
        <div class="card" style="display:flex;flex-direction:column">
          <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:.75rem">
            <div class="card-title" style="margin-bottom:0">📲 Destinatarios (<?= $total ?>)</div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
              <button class="btn btn-outline btn-sm" onclick="copiarNumeros()">📋 Copiar números</button>
              <button class="btn btn-wa btn-sm" onclick="abrirTodos()" id="btnAbrirTodos">
                📲 Abrir primeros 10
              </button>
            </div>
          </div>

          <?php if (empty($socios)): ?>
            <div class="empty-state" style="padding:2rem"><div class="icon">📭</div><div class="text-sm">Sin socios para este filtro.</div></div>
          <?php else: ?>
          <div style="overflow-y:auto;flex:1;max-height:520px">
            <?php $num=1; foreach($socios as $s):
              $fn = primer_nombre($s['nombre']);
              $msg_ws = str_replace('{nombre}',$fn,$template);
              $link = wa_link($s['telefono'],$msg_ws);
              $dias=(int)$s['dias_diff'];
              switch($s['estado']){
                case 'vencido':    $badge='badge-red';    $dt=$dias===0?'Hoy':"Hace {$dias}d"; break;
                case 'por_vencer': $badge='badge-yellow'; $dt='En '.abs($dias).'d'; break;
                default:           $badge='badge-green';  $dt=abs($dias).'d rest.';
              }
            ?>
            <div class="wa-row" data-tel="<?= e($s['telefono']) ?>" data-link="<?= e($link) ?>">
              <span class="wa-num"><?= $num ?></span>
              <div class="avatar-circle" style="width:32px;height:32px;font-size:.78rem"><?= e(mb_substr($s['nombre'],0,1)) ?></div>
              <div style="flex:1;min-width:0">
                <div style="font-size:.85rem;font-weight:600;color:var(--text);overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($s['nombre']) ?></div>
                <div class="text-xs text-muted"><?= ucfirst($s['plan']) ?></div>
              </div>
              <span class="badge <?= $badge ?>"><span class="badge-dot"></span><?= $dt ?></span>
              <a href="<?= e($link) ?>" target="_blank" class="btn btn-wa btn-sm" style="flex-shrink:0">📲</a>
            </div>
            <?php $num++; endforeach; ?>
          </div>
          <?php endif; ?>

          <div id="copiadoMsg" style="display:none" class="alert alert-success mt-2">✅ Números copiados al portapapeles.</div>
        </div>

      </div>
    </div>
  </div>
</div>

<script>
function actualizarPreview() {
  const tmpl = document.getElementById('msgTemplate').value;
  const preview = document.getElementById('waPreview');
  const texto = tmpl.replace(/{nombre}/g, 'Juan');
  // Sanitiza y muestra con saltos de línea
  const div = document.createElement('div');
  div.textContent = texto;
  preview.innerHTML = div.innerHTML.replace(/\n/g,'<br>');
}

function copiarNumeros() {
  const nums = Array.from(document.querySelectorAll('.wa-row'))
    .map(r => r.dataset.tel).filter(Boolean).join('\n');
  navigator.clipboard.writeText(nums).then(() => {
    const msg = document.getElementById('copiadoMsg');
    msg.style.display = 'flex';
    setTimeout(() => msg.style.display = 'none', 3000);
  });
}

function abrirTodos() {
  const links = Array.from(document.querySelectorAll('.wa-row'))
    .slice(0, 10).map(r => r.dataset.link).filter(Boolean);
  if (!links.length) return;
  const btn = document.getElementById('btnAbrirTodos');
  btn.disabled = true;
  let i = 0;
  const intervalo = setInterval(() => {
    if (i >= links.length) { clearInterval(intervalo); btn.disabled = false; return; }
    window.open(links[i], '_blank');
    i++;
  }, 800); // 800ms entre apertura para no ser bloqueado como popup
}
</script>
</body>
</html>
