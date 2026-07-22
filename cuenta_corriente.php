<?php
/**
 * cuenta_corriente.php — DESACTIVADO
 * ====================
 * El gimnasio decidió no usar cuenta corriente (solo Caja). Se deja
 * el archivo en el proyecto por si en algún momento se quiere retomar,
 * pero queda inaccesible: sin link en el menú y redirigiendo acá.
 */

require_once 'includes/auth.php';
header('Location: index.php');
exit;

require_once 'includes/db.php';
require_once 'includes/nav.php';

$user = current_user();

// ── AJAX: agregar movimiento ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_GET['accion']??'')==='mover') {
    header('Content-Type: application/json');
    csrf_verify();

    $cliente_id = (int)($_POST['cliente_id']??0);
    $tipo       = $_POST['tipo']??'credito';
    $monto      = (float)str_replace(',','.',$_POST['monto']??'0');
    $concepto   = trim($_POST['concepto']??'');

    if (!in_array($tipo,['credito','debito'],true)) $tipo='credito';
    if ($monto<=0 || $concepto==='') { echo json_encode(['ok'=>false,'error'=>'Completá todos los campos.']); exit; }

    registrar_movimiento_cuenta($pdo,$cliente_id,$tipo,$monto,$concepto,(int)$user['id']);

    $saldo=(float)$pdo->prepare('SELECT saldo_cuenta FROM clientes WHERE id=?')->execute([$cliente_id]) ? $pdo->query("SELECT saldo_cuenta FROM clientes WHERE id=$cliente_id")->fetchColumn() : 0;
    echo json_encode(['ok'=>true,'saldo'=>$saldo]); exit;
}

// ── Historial de un socio (AJAX) ──────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='GET' && ($_GET['accion']??'')==='historial') {
    header('Content-Type: application/json');
    $id=(int)($_GET['id']??0);
    $stmt=$pdo->prepare("SELECT * FROM movimientos_cuenta WHERE cliente_id=? ORDER BY fecha DESC LIMIT 20");
    $stmt->execute([$id]); $rows=$stmt->fetchAll();
    echo json_encode($rows); exit;
}

// ── Datos para la vista ───────────────────────────────────────
$filtro = $_GET['filtro']??'todos';
if (!in_array($filtro,['todos','favor','deuda'],true)) $filtro='todos';

$where = match($filtro) {
    'favor' => 'WHERE saldo_cuenta > 0',
    'deuda' => 'WHERE saldo_cuenta < 0',
    default => ''
};

$socios = $pdo->query("
    SELECT id, nombre, dni, telefono, plan, estado, saldo_cuenta
    FROM clientes $where
    ORDER BY saldo_cuenta ASC
")->fetchAll();

$stats = $pdo->query("
    SELECT
        SUM(CASE WHEN saldo_cuenta>0 THEN saldo_cuenta ELSE 0 END) AS total_favor,
        SUM(CASE WHEN saldo_cuenta<0 THEN ABS(saldo_cuenta) ELSE 0 END) AS total_deuda,
        SUM(CASE WHEN saldo_cuenta>0 THEN 1 ELSE 0 END) AS cnt_favor,
        SUM(CASE WHEN saldo_cuenta<0 THEN 1 ELSE 0 END) AS cnt_deuda
    FROM clientes
")->fetch();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Cuenta Corriente</title>
<link rel="stylesheet" href="css/premium.css">
<style>
.cc-row{display:flex;align-items:center;gap:1rem;padding:.875rem 1.25rem;border-bottom:1px solid var(--border);flex-wrap:wrap}
.cc-row:last-child{border-bottom:none}
.cc-saldo{font-size:1.2rem;font-weight:900;min-width:120px;text-align:right}
.saldo-pos{color:var(--primary)}.saldo-neg{color:var(--red)}.saldo-zero{color:var(--muted)}
.ftab{padding:.4rem .875rem;border-radius:20px;font-size:.75rem;font-weight:600;text-decoration:none;color:var(--muted);border:1px solid var(--border);transition:all .15s}
.ftab.active{background:var(--primary-g);color:var(--primary);border-color:rgba(245,248,106,.3)}
.hist-row{display:flex;align-items:center;gap:.875rem;padding:.625rem 0;border-bottom:1px solid var(--border);font-size:.82rem}
.hist-row:last-child{border-bottom:none}
</style>
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('cuenta'); ?>
  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">💳 Cuenta Corriente</div>
        <div class="topbar-sub">Saldos a favor y deudas de socios</div>
      </div>
    </div>
    <div class="page">
      <?php flash_render(); ?>

      <!-- STATS -->
      <div class="stats-grid mb-4">
        <div class="stat-card green">
          <div class="stat-icon">💚</div>
          <div class="stat-num" style="font-size:1.5rem"><?= formato_dinero((float)($stats['total_favor']??0)) ?></div>
          <div class="stat-label">Total a favor (<?= (int)($stats['cnt_favor']??0) ?> socios)</div>
        </div>
        <div class="stat-card red">
          <div class="stat-icon">💸</div>
          <div class="stat-num" style="font-size:1.5rem"><?= formato_dinero((float)($stats['total_deuda']??0)) ?></div>
          <div class="stat-label">Total en deuda (<?= (int)($stats['cnt_deuda']??0) ?> socios)</div>
        </div>
      </div>

      <div class="table-wrap" style="border:1px solid var(--border);border-radius:14px;overflow:hidden;background:var(--surface)">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:1rem 1.25rem;border-bottom:1px solid var(--border);flex-wrap:wrap;gap:.75rem">
          <div style="display:flex;gap:.375rem;flex-wrap:wrap">
            <a href="cuenta_corriente.php?filtro=todos"  class="ftab <?= $filtro==='todos'?'active':'' ?>">Todos</a>
            <a href="cuenta_corriente.php?filtro=favor"  class="ftab <?= $filtro==='favor'?'active':'' ?>">💚 A favor</a>
            <a href="cuenta_corriente.php?filtro=deuda"  class="ftab <?= $filtro==='deuda'?'active':'' ?>">🔴 En deuda</a>
          </div>
        </div>

        <?php if (empty($socios)): ?>
          <div class="empty-state"><div class="icon">💳</div><div class="title">Sin movimientos</div><div class="text-sm">Todos los saldos están en cero.</div></div>
        <?php else: ?>
          <?php foreach($socios as $s):
            $saldo=(float)$s['saldo_cuenta'];
            $sc_cls = $saldo>0?'saldo-pos':($saldo<0?'saldo-neg':'saldo-zero');
          ?>
          <div class="cc-row">
            <div class="avatar-circle"><?= e(mb_substr($s['nombre'],0,1)) ?></div>
            <div style="flex:1;min-width:140px">
              <div style="font-weight:600;color:var(--text)"><?= e($s['nombre']) ?></div>
              <div class="text-xs text-muted">DNI <?= e($s['dni']??'—') ?> · <?= ucfirst($s['plan']) ?></div>
            </div>
            <div class="cc-saldo <?= $sc_cls ?>">
              <?= $saldo>=0?'+':'' ?><?= formato_dinero($saldo) ?>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
              <button class="btn btn-outline btn-sm" onclick="verHistorial(<?= $s['id'] ?>,'<?= e(addslashes($s['nombre'])) ?>')">📋 Historial</button>
              <button class="btn btn-primary btn-sm"  onclick="abrirMov(<?= $s['id'] ?>,'<?= e(addslashes($s['nombre'])) ?>')">➕ Movimiento</button>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- MODAL: agregar movimiento -->
<div class="modal-overlay" id="modalMov">
  <div class="modal-box" style="max-width:420px">
    <div class="modal-icon">💳</div>
    <div class="modal-title" id="movTitle">Movimiento de cuenta</div>
    <form id="fMov" onsubmit="guardarMov(event)">
      <input type="hidden" id="movClienteId">
      <div class="form-group" style="text-align:left">
        <label class="form-label">Tipo</label>
        <div style="display:flex;gap:.5rem">
          <label style="flex:1;display:flex;align-items:center;justify-content:center;gap:.35rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.6rem;cursor:pointer;font-size:.82rem">
            <input type="radio" name="tipo_mov" id="tipoCredito" value="credito" checked> 💚 Crédito (a favor)
          </label>
          <label style="flex:1;display:flex;align-items:center;justify-content:center;gap:.35rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.6rem;cursor:pointer;font-size:.82rem">
            <input type="radio" name="tipo_mov" id="tipoDebito" value="debito"> 🔴 Débito (debe)
          </label>
        </div>
      </div>
      <div class="form-group" style="text-align:left">
        <label class="form-label">Monto</label>
        <input class="form-input" type="text" id="movMonto" placeholder="0.00" required>
      </div>
      <div class="form-group" style="text-align:left">
        <label class="form-label">Concepto</label>
        <input class="form-input" type="text" id="movConcepto" placeholder="Ej: Pago parcial, clase extra, etc." required>
      </div>
      <div id="movError" class="alert alert-error" style="display:none;font-size:.82rem;text-align:left"></div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" onclick="document.getElementById('modalMov').classList.remove('open')">Cancelar</button>
        <button type="submit" class="btn btn-primary" id="btnGuardarMov">💾 Guardar</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL: historial -->
<div class="modal-overlay" id="modalHist">
  <div class="modal-box" style="max-width:520px;text-align:left">
    <div class="modal-title" id="histTitle" style="margin-bottom:1.25rem">Historial</div>
    <div id="histCuerpo" style="max-height:340px;overflow-y:auto"></div>
    <div class="modal-actions" style="margin-top:1.25rem">
      <button class="btn btn-outline" onclick="document.getElementById('modalHist').classList.remove('open')">Cerrar</button>
    </div>
  </div>
</div>

<script>
const CSRF = <?= json_encode(csrf_token()) ?>;

function abrirMov(id, nombre) {
  document.getElementById('movClienteId').value = id;
  document.getElementById('movTitle').textContent = 'Movimiento — ' + nombre;
  document.getElementById('movMonto').value = '';
  document.getElementById('movConcepto').value = '';
  document.getElementById('movError').style.display = 'none';
  document.getElementById('modalMov').classList.add('open');
}

function guardarMov(e) {
  e.preventDefault();
  const id      = document.getElementById('movClienteId').value;
  const tipo    = document.querySelector('input[name="tipo_mov"]:checked').value;
  const monto   = document.getElementById('movMonto').value;
  const concepto= document.getElementById('movConcepto').value;
  const btn     = document.getElementById('btnGuardarMov');
  btn.disabled=true; btn.textContent='Guardando...';

  fetch('cuenta_corriente.php?accion=mover',{
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`csrf_token=${encodeURIComponent(CSRF)}&cliente_id=${id}&tipo=${tipo}&monto=${monto}&concepto=${encodeURIComponent(concepto)}`
  })
  .then(r=>r.json())
  .then(data=>{
    btn.disabled=false; btn.textContent='💾 Guardar';
    if (data.ok) { document.getElementById('modalMov').classList.remove('open'); location.reload(); }
    else { document.getElementById('movError').textContent=data.error; document.getElementById('movError').style.display='flex'; }
  })
  .catch(()=>{ btn.disabled=false; btn.textContent='💾 Guardar'; });
}

function verHistorial(id, nombre) {
  document.getElementById('histTitle').textContent = '📋 Historial — ' + nombre;
  document.getElementById('histCuerpo').innerHTML = '<div style="text-align:center;padding:1rem;color:var(--muted)">Cargando...</div>';
  document.getElementById('modalHist').classList.add('open');

  fetch(`cuenta_corriente.php?accion=historial&id=${id}`)
  .then(r=>r.json())
  .then(rows=>{
    if (!rows.length) { document.getElementById('histCuerpo').innerHTML='<div style="color:var(--muted);text-align:center;padding:1rem">Sin movimientos registrados.</div>'; return; }
    let html='';
    rows.forEach(r=>{
      const pos=r.tipo==='credito';
      html+=`<div class="hist-row">
        <span class="badge ${pos?'badge-green':'badge-red'}" style="flex-shrink:0"><span class="badge-dot"></span>${pos?'Crédito':'Débito'}</span>
        <div style="flex:1">${escHtml(r.concepto)}</div>
        <div style="font-weight:700;color:${pos?'var(--primary)':'var(--red)'}">${pos?'+':'-'} ${r.monto}</div>
        <div style="font-size:.7rem;color:var(--muted);min-width:70px;text-align:right">${r.fecha.substring(0,10)}</div>
      </div>`;
    });
    document.getElementById('histCuerpo').innerHTML=html;
  });
}

function escHtml(s){ const d=document.createElement('div');d.textContent=s;return d.innerHTML; }
</script>
</body>
</html>
