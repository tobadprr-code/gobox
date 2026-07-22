<?php
/**
 * checkin.php — DESACTIVADO
 * =========================
 * Reemplazado por checkin_standalone.php. Se deja el archivo por
 * compatibilidad (y porque api_checkin.php lo usa como referencia)
 * pero ya no calcula bien los precios porque los planes ahora usan
 * categoría (funcional/musculación/combo) en vez de un precio fijo
 * por "mensual". No lo reactives sin actualizar antes ese cálculo.
 */

require_once 'includes/auth.php';
header('Location: checkin_standalone.php');
exit;

require_once 'includes/db.php';
require_once 'includes/functions.php';

$config     = obtener_configuracion($pdo);
$user       = current_user();
$precios    = obtener_precios_planes($config);
$alias_pago = $config['alias_pago'] ?? '';
$dias_gracia= (int)($config['dias_gracia'] ?? 3);

// Búsqueda por DNI (GET)
$socio     = null;
$dni_input = trim($_GET['dni'] ?? '');
if ($dni_input !== '') {
    $socio = buscar_socio_por_dni($pdo, $dni_input);
}

// Datos del socio para la vista
$necesita_pago = false;
$puede_gracia  = false;
$frec_info     = null;
$ult_ingreso   = null;

if ($socio) {
    $necesita_pago = in_array($socio['estado'], ['vencido','por_vencer']);
    $ult_ingreso   = ultimo_ingreso($pdo, (int)$socio['id']);
    $frec_info     = control_frecuencia($pdo, $socio);
    $dias_vencido  = (int)$pdo->query("SELECT DATEDIFF(CURDATE(),fecha_vencimiento) FROM clientes WHERE id={$socio['id']}")->fetchColumn();

    if ($socio['estado'] === 'vencido' && $dias_vencido <= $dias_gracia) {
        $ya_usado     = !empty($socio['pase_gracia_fecha'])
                        && $socio['pase_gracia_fecha'] >= $socio['fecha_inicio'];
        $puede_gracia = !$ya_usado;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Check-in</title>
<link rel="stylesheet" href="css/premium.css">
<style>
body{background:var(--bg);margin:0}
.ci-wrap{min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:2rem 1rem}
.ci-header{width:100%;max-width:680px;display:flex;align-items:center;justify-content:space-between;margin-bottom:2rem}
.ci-logo{font-size:1.4rem;font-weight:900;letter-spacing:2px;color:var(--primary)}
.ci-logo span{color:var(--text)}

/* ── BUSCADOR ── */
.ci-search{width:100%;max-width:520px;background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:2rem;position:relative;overflow:hidden;margin-bottom:1.5rem}
.ci-search::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--primary),var(--accent))}
.ci-search-tit{font-size:1rem;font-weight:700;color:var(--text);margin-bottom:1.25rem;text-align:center}
.ci-dni-input{width:100%;font-size:2.2rem;font-weight:700;text-align:center;letter-spacing:.25em;padding:.875rem 1rem;border-radius:12px;border:2px solid var(--border);background:var(--surface2);color:var(--text);outline:none;transition:border-color .15s,box-shadow .15s}
.ci-dni-input:focus{border-color:var(--primary);box-shadow:0 0 0 4px var(--primary-g)}
.ci-btn-buscar{width:100%;margin-top:.875rem;padding:1rem;font-size:1rem;font-weight:700;border-radius:10px;background:var(--primary);color:#000;border:none;cursor:pointer;transition:all .15s}
.ci-btn-buscar:hover{background:#d9dc55}

/* ── RESULTADO ── */
.ci-result{width:100%;max-width:680px;background:var(--surface);border-radius:20px;border:1px solid var(--border);overflow:hidden}
.ci-rhead{padding:1.5rem 2rem;display:flex;align-items:center;gap:1.25rem}
.ci-avatar{width:68px;height:68px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:900}
.av-green{background:var(--primary-g);color:var(--primary)}
.av-yellow{background:rgba(245,158,11,.12);color:var(--yellow)}
.av-red{background:rgba(239,68,68,.12);color:var(--red)}
.ci-nombre{font-size:1.4rem;font-weight:800;color:var(--text)}
.ci-meta{font-size:.75rem;color:var(--muted);margin-top:.2rem}

/* ── BANDA DE ESTADO ── */
.ci-band{padding:1.125rem 2rem;display:flex;align-items:center;gap:1.5rem;flex-wrap:wrap}
.band-ok    {background:rgba(245,248,106,.08);border-top:1px solid rgba(245,248,106,.2)}
.band-warn  {background:rgba(245,158,11,.08);border-top:1px solid rgba(245,158,11,.2)}
.band-danger{background:rgba(239,68,68,.08);border-top:1px solid rgba(239,68,68,.2)}
.ci-dias-big{font-size:3.5rem;font-weight:900;line-height:1}
.band-ok     .ci-dias-big{color:var(--primary)}
.band-warn   .ci-dias-big{color:var(--yellow)}
.band-danger .ci-dias-big{color:var(--red)}
.ci-estado-txt{font-size:1rem;font-weight:700}
.ci-vence-txt{font-size:.82rem;color:var(--muted);margin-top:.2rem}

/* ── ALERTA FRECUENCIA ── */
.ci-frec{padding:.75rem 2rem;background:rgba(245,158,11,.08);border-top:1px solid rgba(245,158,11,.2);display:flex;align-items:center;gap:.75rem;font-size:.82rem;color:var(--yellow)}

/* ── BOTONES DE ACCIÓN ── */
.ci-actions{padding:1.25rem 2rem;display:flex;gap:.875rem;flex-wrap:wrap}
.ci-btn{flex:1;min-width:150px;padding:1rem 1.25rem;font-size:.95rem;font-weight:700;border-radius:12px;border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:.5rem;transition:all .15s}
.cb-primary {background:var(--primary);color:#000}.cb-primary:hover{background:#d9dc55}
.cb-yellow  {background:rgba(245,158,11,.15);color:var(--yellow);border:1.5px solid rgba(245,158,11,.4)}.cb-yellow:hover{background:rgba(245,158,11,.25)}
.cb-gracia  {background:rgba(124,111,205,.15);color:var(--accent);border:1.5px solid rgba(124,111,205,.35)}.cb-gracia:hover{background:rgba(124,111,205,.25)}
.cb-outline {background:transparent;color:var(--red);border:1.5px solid rgba(239,68,68,.35)}.cb-outline:hover{background:rgba(239,68,68,.08)}
.ci-btn:disabled{opacity:.4;cursor:not-allowed}

/* ── SELECCIÓN DE PLAN (dentro del resultado) ── */
.plan-sel{padding:0 2rem 1.25rem;display:none}
.plan-sel.visible{display:block}
.plan-sel-tit{font-size:.8rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:.625rem}
.plan-radios{display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem}
.plan-radio{flex:1;min-width:110px;padding:.75rem .5rem;border:1.5px solid var(--border);border-radius:10px;cursor:pointer;text-align:center;transition:all .15s;font-size:.8rem;background:var(--surface2)}
.plan-radio input{display:none}
.plan-radio.sel{border-color:var(--primary);background:var(--primary-g);color:var(--primary)}
.plan-name{font-weight:700;margin-bottom:.15rem}
.plan-price{font-size:.72rem;color:var(--muted)}
.plan-radio.sel .plan-price{color:var(--primary)}
.plan-btn-row{display:flex;gap:.625rem}

/* ── ESPERANDO ADMIN ── */
.ci-espera{display:none;width:100%;max-width:680px;background:var(--surface);border:2px solid var(--accent);border-radius:20px;padding:2.5rem;text-align:center}
.ci-espera.visible{display:block}
.spin{width:56px;height:56px;border:4px solid var(--border);border-top-color:var(--accent);border-radius:50%;animation:spin .8s linear infinite;margin:0 auto 1.5rem}
@keyframes spin{to{transform:rotate(360deg)}}
.espera-tit{font-size:1.3rem;font-weight:800;color:var(--accent);margin-bottom:.5rem}
.espera-sub{font-size:.88rem;color:var(--text2);line-height:1.6}
.espera-timer{font-size:.75rem;color:var(--muted);margin-top:.875rem}
.espera-cancel{margin-top:1.25rem}

/* ── FEEDBACK FINAL (SÓLIDO, sin transparencia) ── */
.ci-feedback{display:none;position:fixed;inset:0;z-index:500;background:rgba(0,0,0,.96);align-items:center;justify-content:center;padding:1rem}
.ci-feedback.show{display:flex}
.ci-fb-box{border-radius:24px;padding:3rem 2.5rem;text-align:center;max-width:480px;width:100%;animation:fbIn .25s ease}
@keyframes fbIn{from{transform:scale(.85);opacity:0}to{transform:scale(1);opacity:1}}
/* SÓLIDOS — sin transparencia */
.fb-ok   {background:#071a0f;border:3px solid #f5f86a}
.fb-warn {background:#1a1400;border:3px solid #f59e0b}
.fb-err  {background:#1a0707;border:3px solid #ef4444}
.ci-fb-icon {font-size:5rem;margin-bottom:1rem}
.ci-fb-tit  {font-size:2rem;font-weight:900;margin-bottom:.5rem}
.fb-ok   .ci-fb-tit{color:#f5f86a}
.fb-warn .ci-fb-tit{color:#f59e0b}
.fb-err  .ci-fb-tit{color:#ef4444}
.ci-fb-sub  {font-size:1rem;color:var(--text2);line-height:1.6;white-space:pre-line}
.ci-fb-frec {margin-top:1.25rem;background:rgba(245,158,11,.12);border:1.5px solid rgba(245,158,11,.3);border-radius:10px;padding:.875rem 1rem;font-size:.85rem;color:var(--yellow);line-height:1.5}
</style>
</head>
<body>
<div class="ci-wrap">

  <!-- HEADER -->
  <div class="ci-header">
    <div class="ci-logo" style="display:flex;align-items:center;gap:.625rem">
      <img src="img/logo.png" alt="GO Fitness Box" style="width:38px;height:38px;object-fit:contain">
      <span style="font-size:.7rem;color:var(--muted);font-weight:400;letter-spacing:0">Check-in</span>
    </div>
    <?php if ($user['rol'] !== 'recepcion'): ?>
      <a href="index.php" style="font-size:.8rem;color:var(--muted);text-decoration:none">← Volver al sistema</a>
    <?php else: ?>
      <a href="logout.php" style="font-size:.8rem;color:var(--muted);text-decoration:none">🚪 Cerrar sesión</a>
    <?php endif; ?>
  </div>

  <!-- BUSCADOR -->
  <div class="ci-search">
    <div class="ci-search-tit">🚪 Ingresá tu DNI para acceder</div>
    <form method="GET" action="checkin.php">
      <input class="ci-dni-input" type="text" name="dni" id="dniInput"
             placeholder="DNI" inputmode="numeric" pattern="\d*"
             value="<?= e($dni_input) ?>" autofocus autocomplete="off">
      <button class="ci-btn-buscar" type="submit">BUSCAR →</button>
    </form>
  </div>

  <!-- SIN RESULTADO -->
  <?php if ($dni_input !== '' && $socio === null): ?>
  <div class="card" style="max-width:520px;width:100%;text-align:center;padding:2rem">
    <div style="font-size:2.5rem;margin-bottom:.75rem">🔍</div>
    <div style="font-size:1rem;font-weight:700;margin-bottom:.5rem">DNI no encontrado</div>
    <div class="text-sm text-muted mb-3">El DNI <strong><?= e($dni_input) ?></strong> no está registrado.</div>
    <?php if ($user['rol'] !== 'recepcion'): ?>
      <a href="registro.php" class="btn btn-primary">➕ Registrar nuevo socio</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- RESULTADO DEL SOCIO -->
  <?php if ($socio !== null):
    $dias_rest = (int)$socio['dias_restantes'];
    $estado    = $socio['estado'];
    $av_cls    = match($estado){'vencido'=>'av-red','por_vencer'=>'av-yellow',default=>'av-green'};
    $band_cls  = match($estado){'vencido'=>'band-danger','por_vencer'=>'band-warn',default=>'band-ok'};
    $vis       = estado_visual($estado, $dias_rest);
    $excede_frec = $frec_info && $frec_info['excede'] && !$frec_info['ilimitado'];
  ?>

  <div class="ci-result" id="resultadoSocio">

    <!-- Cabecera -->
    <div class="ci-rhead">
      <div class="ci-avatar <?= $av_cls ?>"><?= e(mb_strtoupper(mb_substr($socio['nombre'],0,1))) ?></div>
      <div>
        <div class="ci-nombre"><?= e($socio['nombre']) ?></div>
        <div class="ci-meta">
          DNI <?= e($socio['dni'] ?? '—') ?>
          <?php if ($ult_ingreso): ?> · Último ingreso: <?= fecha_es($ult_ingreso,'d/m H:i') ?><?php endif; ?>
        </div>
        <div class="ci-meta" style="margin-top:.3rem">
          Plan <?= ucfirst($socio['plan']) ?>
          <?php if ($frec_info && !$frec_info['ilimitado']): ?>
            · <?= $frec_info['asistencias'] ?>/<?= $frec_info['max'] ?> días esta semana
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Banda de estado -->
    <div class="ci-band <?= $band_cls ?>">
      <div class="ci-dias-big"><?= abs($dias_rest) ?></div>
      <div>
        <div class="ci-estado-txt"><?= $vis['texto'] ?></div>
        <div class="ci-vence-txt">Vence: <?= fecha_es($socio['fecha_vencimiento']) ?></div>
        <?php if ($estado === 'vencido'): ?>
          <div class="ci-vence-txt" style="color:var(--red);margin-top:.2rem">⚠ Debe renovar para ingresar</div>
        <?php elseif ($estado === 'por_vencer'): ?>
          <div class="ci-vence-txt" style="color:var(--yellow);margin-top:.2rem">⚠ Membresía vence pronto</div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Alerta de frecuencia -->
    <?php if ($excede_frec): ?>
    <div class="ci-frec">
      ⚠️ Excede frecuencia: <?= $frec_info['asistencias'] ?>/<?= $frec_info['max'] ?> días esta semana
    </div>
    <?php endif; ?>

    <!-- ACCIONES -->
    <div class="ci-actions">
      <?php if (!$necesita_pago): ?>
        <button class="ci-btn <?= $excede_frec ? 'cb-yellow' : 'cb-primary' ?>" onclick="accionIngresar(<?= $socio['id'] ?>)">
          <?= $excede_frec ? '⚠ REGISTRAR INGRESO (excede plan)' : '✅ REGISTRAR INGRESO' ?>
        </button>
        <button class="ci-btn cb-yellow" onclick="mostrarPlanSel('pago')">
          💵 Renovar y cobrar
        </button>
      <?php else: ?>
        <button class="ci-btn cb-yellow" onclick="mostrarPlanSel('efectivo')">
          💵 Pagar en efectivo
        </button>
        <button class="ci-btn" style="background:rgba(37,211,102,.12);color:#25D366;border:1.5px solid rgba(37,211,102,.3)"
                onclick="mostrarPlanSel('transferencia')">
          🏦 Mercado Pago / Transferencia
        </button>
        <?php if ($puede_gracia): ?>
        <button class="ci-btn cb-gracia" onclick="accionGracia(<?= $socio['id'] ?>)">
          🎟 Dejar pasar (1 vez)
        </button>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <!-- SELECTOR DE PLAN (aparece al elegir método) -->
    <div class="plan-sel" id="planSel">
      <div class="plan-sel-tit">Elegí el plan a renovar</div>
      <div class="plan-radios" id="planRadios">
        <?php foreach(PLAN_DIAS as $key => $_): ?>
          <label class="plan-radio <?= $key==='mensual'?'sel':'' ?>" onclick="selPlan(this)">
            <input type="radio" name="plan_ci" value="<?= $key ?>" <?= $key==='mensual'?'checked':'' ?>>
            <div class="plan-name"><?= ucfirst($key) ?></div>
            <div class="plan-price"><?= formato_dinero($precios[$key]??0) ?></div>
          </label>
        <?php endforeach; ?>
      </div>
      <?php if ($alias_pago): ?>
        <div id="aliasBox" style="display:none;background:var(--surface2);border:1px solid var(--border);border-radius:10px;padding:.875rem 1rem;margin-bottom:.875rem;font-size:1.2rem;font-weight:800;text-align:center;color:var(--text)">
          🏦 <?= e($alias_pago) ?>
        </div>
      <?php endif; ?>
      <div class="plan-btn-row">
        <button class="ci-btn cb-outline" style="flex:0 0 auto;padding:.75rem 1.25rem" onclick="ocultarPlanSel()">✕ Cancelar</button>
        <button class="ci-btn cb-primary" id="btnSolicitarPago" onclick="solicitarPago(<?= $socio['id'] ?>)">
          📤 Solicitar pago al encargado
        </button>
      </div>
    </div>

  </div><!-- /ci-result -->

  <?php endif; ?>

  <!-- PANTALLA: ESPERANDO AL ADMIN -->
  <div class="ci-espera" id="pantallaEspera">
    <div class="spin"></div>
    <div class="espera-tit">⏳ Esperando confirmación del encargado...</div>
    <div class="espera-sub">
      El encargado va a ver la solicitud en su pantalla.<br>
      Una vez que confirme el pago, el acceso se habilita automáticamente.
    </div>
    <div class="espera-timer" id="esperaTimer">Tiempo de espera: 0s</div>
    <div class="espera-cancel">
      <button class="ci-btn cb-outline" style="display:inline-flex;width:auto;padding:.75rem 1.5rem" onclick="cancelarEspera()">
        ✕ Cancelar solicitud
      </button>
    </div>
  </div>

</div><!-- /ci-wrap -->

<!-- ── FEEDBACK FINAL (sólido, sin transparencia) ── -->
<div class="ci-feedback" id="feedbackBox">
  <div class="ci-fb-box" id="fbBox">
    <div class="ci-fb-icon" id="fbIcon">✅</div>
    <div class="ci-fb-tit"  id="fbTit">Acceso habilitado</div>
    <div class="ci-fb-sub"  id="fbSub"></div>
    <div class="ci-fb-frec" id="fbFrec" style="display:none"></div>
  </div>
</div>

<?php if ($socio !== null && $socio['estado'] === 'vencido'): ?>
<script>
// Sonido de ALERTA para membresias vencidas (MÁS FUERTE)
document.addEventListener('DOMContentLoaded', () => sonar('alerta'));
</script>
<?php endif; ?>

<script>
const CSRF   = <?= json_encode(csrf_token()) ?>;
let metodoActual = 'efectivo';
let tokenPoll    = null;
let pollingId    = null;
let timerSeg     = 0;
let timerId      = null;

// ── Selección de plan ─────────────────────────────────────────
function selPlan(el) {
  document.querySelectorAll('#planRadios .plan-radio').forEach(l => l.classList.remove('sel'));
  el.classList.add('sel');
  el.querySelector('input').checked = true;
}

function mostrarPlanSel(metodo) {
  metodoActual = metodo;
  document.getElementById('planSel').classList.add('visible');
  const alias = document.getElementById('aliasBox');
  if (alias) alias.style.display = metodo === 'transferencia' ? 'block' : 'none';
  document.getElementById('planSel').scrollIntoView({behavior:'smooth'});
}

function ocultarPlanSel() {
  document.getElementById('planSel').classList.remove('visible');
}

// ── Solicitar pago (envía al admin) ──────────────────────────
function solicitarPago(clienteId) {
  const plan = document.querySelector('#planRadios input:checked')?.value ?? 'mensual';
  const btn  = document.getElementById('btnSolicitarPago');
  btn.disabled = true; btn.textContent = 'Enviando...';

  fetch('api_checkin.php?accion=solicitar', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`csrf_token=${encodeURIComponent(CSRF)}&cliente_id=${clienteId}&plan=${plan}&metodo_pago=${metodoActual}`
  })
  .then(r=>r.json())
  .then(data=>{
    btn.disabled = false; btn.textContent = '📤 Solicitar pago al encargado';
    if (!data.ok) { alert(data.error ?? 'Error al enviar solicitud'); return; }
    tokenPoll = data.token;
    document.getElementById('resultadoSocio').style.display = 'none';
    document.getElementById('pantallaEspera').classList.add('visible');
    iniciarPolling();
    iniciarTimer();
  })
  .catch(() => { btn.disabled = false; btn.textContent = '📤 Solicitar pago al encargado'; });
}

// ── Polling: esperar respuesta del admin ──────────────────────
function iniciarPolling() {
  pollingId = setInterval(() => {
    fetch(`api_checkin.php?accion=estado&token=${tokenPoll}`)
    .then(r=>r.json())
    .then(data=>{
      if (!data.ok) return;
      if (data.estado === 'confirmado') {
        detenerPolling();
        mostrarFeedback('ok', '¡ACCESO HABILITADO!', `¡Buen entrenamiento, ${data.nombre}! ✅`);
      } else if (data.estado === 'rechazado') {
        detenerPolling();
        mostrarFeedback('err', 'Pago no confirmado', 'El encargado no confirmó el pago.\nPodés intentarlo nuevamente.');
      } else if (data.estado === 'expirado') {
        detenerPolling();
        mostrarFeedback('err', 'Tiempo agotado', 'No hubo respuesta del encargado.\nVolvé a intentarlo.');
      }
    })
    .catch(()=>{});
  }, 2000);
}

function detenerPolling() {
  if (pollingId)  { clearInterval(pollingId);  pollingId = null; }
  if (timerId)    { clearInterval(timerId);     timerId   = null; }
  timerSeg = 0;
  document.getElementById('pantallaEspera').classList.remove('visible');
}

function iniciarTimer() {
  timerSeg = 0;
  const el = document.getElementById('esperaTimer');
  timerId  = setInterval(() => {
    timerSeg++;
    el.textContent = `Tiempo de espera: ${timerSeg}s`;
    if (timerSeg >= 300) { // 5 minutos → auto-cancelar
      detenerPolling();
      mostrarFeedback('err', 'Tiempo agotado', 'No hubo respuesta del encargado.\nVolvé a intentarlo.');
    }
  }, 1000);
}

function cancelarEspera() {
  detenerPolling();
  document.getElementById('resultadoSocio').style.display = 'block';
}

// ── Ingreso directo (socio activo) ────────────────────────────
function accionIngresar(clienteId) {
  const btn = event.currentTarget;
  btn.disabled = true; btn.textContent = 'Registrando...';
  fetch('api_checkin.php?accion=ingresar',{
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`csrf_token=${encodeURIComponent(CSRF)}&cliente_id=${clienteId}`
  })
  .then(r=>r.json())
  .then(data=>{
    btn.disabled = false;
    if (!data.ok) { mostrarFeedback('err','Error',data.error??'Error inesperado'); return; }
    if (data.excede) {
      mostrarFeedback('warn','Ingreso registrado',`¡Buen entrenamiento, ${data.nombre}!`, '⚠ Excede la frecuencia contratada esta semana. Notificar al encargado.');
    } else {
      mostrarFeedback('ok','¡ACCESO HABILITADO!',`¡Buen entrenamiento, ${data.nombre}! 💪`);
    }
  })
  .catch(()=>{ btn.disabled=false; });
}

// ── Pase de gracia ────────────────────────────────────────────
function accionGracia(clienteId) {
  if (!confirm('¿Autorizás el pase de gracia?\nEl socio podrá entrar pero DEBE pagar la próxima vez.')) return;
  const btn = event.currentTarget;
  btn.disabled = true; btn.textContent = 'Procesando...';
  fetch('api_checkin.php?accion=gracia',{
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`csrf_token=${encodeURIComponent(CSRF)}&cliente_id=${clienteId}`
  })
  .then(r=>r.json())
  .then(data=>{
    btn.disabled = false;
    if (!data.ok) { alert(data.error); return; }
    mostrarFeedback('warn','PASE DE GRACIA OTORGADO',data.mensaje);
  })
  .catch(()=>{ btn.disabled=false; });
}

// ── Feedback final ────────────────────────────────────────────
function mostrarFeedback(tipo, titulo, sub, frec='') {
  const box  = document.getElementById('feedbackBox');
  const fb   = document.getElementById('fbBox');
  const iconMap = {ok:'✅',warn:'⚠️',err:'❌'};
  document.getElementById('fbIcon').textContent = iconMap[tipo] ?? '✅';
  document.getElementById('fbTit').textContent  = titulo;
  document.getElementById('fbSub').textContent  = sub;
  fb.className = 'ci-fb-box fb-' + tipo;
  box.classList.add('show');

  const frecEl = document.getElementById('fbFrec');
  if (frec) { frecEl.textContent=frec; frecEl.style.display='block'; }
  else { frecEl.style.display='none'; }

  sonar(tipo === 'ok' ? 'exito' : tipo === 'warn' ? 'gracia' : 'error');

  const delay = tipo === 'ok' ? 3000 : tipo === 'warn' ? 4000 : 3500;
  setTimeout(() => {
    box.classList.remove('show');
    window.location.href = 'checkin.php';
  }, delay);
}

// ── SONIDOS (MÁS FUERTES con compresor) ──────────────────────
function sonar(tipo) {
  try {
    const ctx  = new (window.AudioContext || window.webkitAudioContext)();
    const comp = ctx.createDynamicsCompressor();
    comp.threshold.setValueAtTime(-10, ctx.currentTime);
    comp.knee.setValueAtTime(10, ctx.currentTime);
    comp.ratio.setValueAtTime(20, ctx.currentTime);
    comp.attack.setValueAtTime(0, ctx.currentTime);
    comp.release.setValueAtTime(0.1, ctx.currentTime);
    comp.connect(ctx.destination);

    function nota(freq, start, dur, tipo='sine', vol=1.5) {
      const osc = ctx.createOscillator();
      const g   = ctx.createGain();
      osc.type  = tipo;
      osc.frequency.setValueAtTime(freq, ctx.currentTime + start);
      g.gain.setValueAtTime(vol, ctx.currentTime + start);
      g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + start + dur);
      osc.connect(g); g.connect(comp);
      osc.start(ctx.currentTime + start);
      osc.stop(ctx.currentTime + start + dur + 0.01);
    }

    if (tipo === 'exito') {
      // Fanfarria: Do Mi Sol Do (ascendente, fuerte y largo)
      nota(523,  0,   0.5, 'sine', 2);
      nota(659,  0.2, 0.5, 'sine', 2);
      nota(784,  0.4, 0.5, 'sine', 2);
      nota(1047, 0.6, 0.9, 'sine', 2.5);
      nota(1047, 0.6, 0.9, 'triangle', 1.5); // segundo oscilador = más cuerpo
    } else if (tipo === 'alerta') {
      // Sirena descendente x3 (para vencidos)
      for (let i=0; i<3; i++) {
        nota(900,  i*0.5,      0.45, 'sawtooth', 2.5);
        nota(220,  i*0.5+0.45, 0.01, 'sine', 0);
      }
    } else if (tipo === 'gracia') {
      // Dos notas cortas (advertencia)
      nota(440, 0,   0.3, 'sine', 1.8);
      nota(330, 0.35,0.4, 'sine', 1.8);
    } else if (tipo === 'error') {
      // Bip descendente grave
      nota(300, 0,   0.4, 'sawtooth', 2);
      nota(180, 0.45,0.5, 'sawtooth', 2);
    }
  } catch(e) {}
}
</script>
</body>
</html>
