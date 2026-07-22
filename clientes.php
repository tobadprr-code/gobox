<?php
/**
 * clientes.php — Listado moderno de socios (cards + tabla)
 */
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

// ── Eliminar ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['eliminar_id'])) {
    csrf_verify(); require_role('admin');
    $id = (int)$_POST['eliminar_id'];
    $stmt=$pdo->prepare('SELECT nombre FROM clientes WHERE id=?');$stmt->execute([$id]);
    $nombre=$stmt->fetchColumn();
    if ($nombre) { $pdo->prepare('DELETE FROM clientes WHERE id=?')->execute([$id]); flash_set('success',"Socio \"{$nombre}\" eliminado."); }
    header('Location: clientes.php'); exit;
}

// ── Filtros / búsqueda / paginación ──────────────────────────
$q      = trim($_GET['q']??'');
$estado = $_GET['estado']??'todos';
$vista  = in_array($_GET['vista']??'cards',['cards','tabla']) ? ($_GET['vista']??'cards') : 'cards';
if (!in_array($estado,['todos','activo','por_vencer','vencido'],true)) $estado='todos';

$por_pagina=20; $pagina=max(1,(int)($_GET['page']??1)); $offset=($pagina-1)*$por_pagina;

$conds=[]; $params=[];
if ($q!=='') { $conds[]='(nombre LIKE ? OR telefono LIKE ? OR dni LIKE ?)'; $params[]="%$q%"; $params[]="%$q%"; $params[]="%$q%"; }
if ($estado!=='todos') { $conds[]='estado=?'; $params[]=$estado; }
$where=$conds?'WHERE '.implode(' AND ',$conds):'';

$stmt=$pdo->prepare("SELECT COUNT(*) FROM clientes $where"); $stmt->execute($params);
$total_res=(int)$stmt->fetchColumn();
$total_pags=max(1,(int)ceil($total_res/$por_pagina));

$sql="SELECT *, DATEDIFF(CURDATE(),fecha_vencimiento) AS dias_diff FROM clientes $where
      ORDER BY CASE estado WHEN 'vencido' THEN 0 WHEN 'por_vencer' THEN 1 ELSE 2 END, fecha_vencimiento ASC
      LIMIT $por_pagina OFFSET $offset";
$stmt=$pdo->prepare($sql); $stmt->execute($params); $socios=$stmt->fetchAll();

$conteos=$pdo->query("SELECT COUNT(*) total, SUM(estado='activo') activos, SUM(estado='por_vencer') por_vencer, SUM(estado='vencido') vencidos FROM clientes")->fetch();

function burl(array $ov=[]): string {
    return 'clientes.php?'.http_build_query(array_filter(array_merge($_GET,$ov),fn($v)=>$v!==''&&$v!==null));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Socios</title>
<link rel="stylesheet" href="css/premium.css">
<style>
.filter-tabs{display:flex;gap:.375rem;flex-wrap:wrap}
.ftab{padding:.4rem .875rem;border-radius:20px;font-size:.75rem;font-weight:600;text-decoration:none;color:var(--muted);border:1px solid var(--border);transition:all .15s;white-space:nowrap}
.ftab:hover{color:var(--text2);border-color:var(--text2)}
.ftab.active{background:var(--primary-g);color:var(--primary);border-color:rgba(245,248,106,.3)}
.table-header{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.25rem;border-bottom:1px solid var(--border);gap:1rem;flex-wrap:wrap}
.search-input{display:flex;align-items:center;gap:.5rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.5rem .875rem;flex:1;max-width:320px}
.search-input input{background:none;border:none;outline:none;color:var(--text);font-size:.83rem;width:100%}
.view-toggle{display:flex;gap:.375rem}
.vt-btn{width:32px;height:32px;border-radius:6px;border:1px solid var(--border);background:transparent;color:var(--muted);cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:.9rem;transition:all .15s}
.vt-btn.active{background:var(--primary-g);border-color:var(--primary);color:var(--primary)}

/* CARDS */
.cards-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1rem;padding:1.25rem}
.socio-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;overflow:hidden;transition:transform .15s,border-color .15s;position:relative}
.socio-card:hover{transform:translateY(-2px);border-color:var(--primary)}
.socio-card-top{padding:1.1rem 1.1rem .75rem;display:flex;align-items:flex-start;gap:.875rem}
.sc-avatar{width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:900;flex-shrink:0}
.sc-av-green{background:var(--primary-g);color:var(--primary)}
.sc-av-yellow{background:rgba(245,158,11,.12);color:var(--yellow)}
.sc-av-red{background:rgba(239,68,68,.12);color:var(--red)}
.sc-nombre{font-weight:700;font-size:.92rem;color:var(--text);margin-bottom:.2rem;line-height:1.2}
.sc-dni{font-size:.7rem;color:var(--muted)}
.sc-plan{font-size:.75rem;color:var(--text2);margin-top:.2rem}
.sc-status{padding:0 1.1rem .875rem;display:flex;align-items:center;justify-content:space-between}
.sc-vence{font-size:.72rem;color:var(--muted)}
.sc-actions{border-top:1px solid var(--border);display:flex}
.sc-action{flex:1;padding:.6rem .25rem;display:flex;flex-direction:column;align-items:center;gap:.2rem;text-decoration:none;color:var(--muted);font-size:.62rem;font-weight:600;transition:all .15s;border-right:1px solid var(--border);cursor:pointer;background:none;border-bottom:none;border-top:none}
.sc-action:last-child{border-right:none}
.sc-action:hover{background:var(--surface2);color:var(--text2)}
.sc-action .ai{font-size:1rem}
.frec-bar{padding:.5rem 1.1rem .75rem}
.frec-bar-bg{height:4px;background:var(--surface2);border-radius:2px;overflow:hidden}
.frec-bar-fill{height:100%;border-radius:2px;transition:width .3s}

/* TABLE WRAP */
.table-wrap{border:1px solid var(--border);border-radius:14px;overflow:hidden;background:var(--surface)}
</style>
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('clientes'); ?>
  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">👥 Socios</div>
        <div class="topbar-sub"><?= $total_res ?> resultado<?= $total_res!==1?'s':'' ?></div>
      </div>
      <div class="topbar-right">
        <a href="registro.php" class="btn btn-primary">➕ Nuevo socio</a>
      </div>
    </div>
    <div class="page">
      <?php flash_render(); ?>

      <div class="table-wrap">
        <!-- Header: búsqueda + filtros + toggle vista -->
        <div class="table-header">
          <form method="GET" class="search-input">
            <span>🔎</span>
            <input type="text" name="q" placeholder="Nombre, DNI o teléfono..." value="<?= e($q) ?>">
            <input type="hidden" name="estado" value="<?= e($estado) ?>">
            <input type="hidden" name="vista"  value="<?= e($vista) ?>">
          </form>

          <div class="filter-tabs">
            <a href="<?= burl(['estado'=>'todos','page'=>1]) ?>"       class="ftab <?= $estado==='todos'?'active':'' ?>">Todos (<?= $conteos['total'] ?>)</a>
            <a href="<?= burl(['estado'=>'activo','page'=>1]) ?>"      class="ftab <?= $estado==='activo'?'active':'' ?>">✅ Activos (<?= $conteos['activos'] ?>)</a>
            <a href="<?= burl(['estado'=>'por_vencer','page'=>1]) ?>"  class="ftab <?= $estado==='por_vencer'?'active':'' ?>">⏰ Por vencer (<?= $conteos['por_vencer'] ?>)</a>
            <a href="<?= burl(['estado'=>'vencido','page'=>1]) ?>"     class="ftab <?= $estado==='vencido'?'active':'' ?>">🔴 Vencidos (<?= $conteos['vencidos'] ?>)</a>
          </div>

          <div class="view-toggle">
            <a href="<?= burl(['vista'=>'cards']) ?>" class="vt-btn <?= $vista==='cards'?'active':'' ?>" title="Cards">⊞</a>
            <a href="<?= burl(['vista'=>'tabla']) ?>" class="vt-btn <?= $vista==='tabla'?'active':'' ?>" title="Tabla">☰</a>
          </div>
        </div>

        <?php if (empty($socios)): ?>
          <div class="empty-state"><div class="icon">🔍</div><div class="title">Sin resultados</div><div class="text-sm">Cambiá la búsqueda o el filtro.</div></div>

        <?php elseif ($vista==='cards'): ?>
        <!-- ── VISTA CARDS ── -->
        <div class="cards-grid">
          <?php foreach($socios as $s):
            $dias=(int)$s['dias_diff'];
            switch($s['estado']){
              case 'vencido':   $badge='badge-red';    $av='sc-av-red';    $dias_txt=$dias===0?'Venció hoy':"Hace {$dias}d"; break;
              case 'por_vencer':$badge='badge-yellow'; $av='sc-av-yellow'; $dias_txt='En '.abs($dias).'d'; break;
              default:          $badge='badge-green';  $av='sc-av-green';  $dias_txt=abs($dias).'d rest.';
            }
            $max_dias = $s['max_asistencias_semana'] ?? dias_contratados($s['dias_asiste']??'');
            $stmt=$pdo->prepare("SELECT COUNT(*) FROM asistencias WHERE cliente_id=? AND fecha>=?");
            $stmt->execute([$s['id'], date('Y-m-d',strtotime('monday this week')).' 00:00:00']);
            $asist_sem=(int)$stmt->fetchColumn();
            $excede_frec = $max_dias>0 && $asist_sem>=$max_dias;
            $frec_pct = $max_dias>0 ? min(100,round($asist_sem/$max_dias*100)) : 0;
            // WA link
            $msg="Hola ".primer_nombre($s['nombre'])." 👋";
            $wa=wa_link($s['telefono'],$msg);
          ?>
          <div class="socio-card">
            <div class="socio-card-top">
              <div class="sc-avatar <?= $av ?>"><?= e(mb_strtoupper(mb_substr($s['nombre'],0,1))) ?></div>
              <div style="flex:1;min-width:0">
                <div class="sc-nombre"><?= e($s['nombre']) ?></div>
                <div class="sc-dni">DNI <?= e($s['dni']??'—') ?></div>
                <div class="sc-plan"><?= ucfirst($s['plan']) ?> · <?= fecha_es($s['fecha_vencimiento']) ?></div>
              </div>
              <?php if ($excede_frec): ?>
                <span title="Excede frecuencia" style="font-size:.9rem">⚠️</span>
              <?php endif; ?>
            </div>

            <div class="sc-status">
              <span class="badge <?= $badge ?>"><span class="badge-dot"></span><?= $dias_txt ?></span>
              <span class="sc-vence">📅 <?= fecha_es($s['fecha_vencimiento'],'d/m/Y') ?></span>
            </div>

            <?php if ($max_dias>0): ?>
            <div class="frec-bar">
              <div style="display:flex;justify-content:space-between;font-size:.65rem;color:var(--muted);margin-bottom:.3rem">
                <span>Asistencias semana</span>
                <span style="color:<?= $excede_frec?'var(--yellow)':'var(--muted)' ?>"><?= $asist_sem ?>/<?= $max_dias ?></span>
              </div>
              <div class="frec-bar-bg">
                <div class="frec-bar-fill" style="width:<?= $frec_pct ?>%;background:<?= $excede_frec?'var(--yellow)':'var(--primary)' ?>"></div>
              </div>
            </div>
            <?php endif; ?>

            <div class="sc-actions">
              <a href="<?= $wa ?>" target="_blank" class="sc-action"><span class="ai">💬</span>WA</a>
              <a href="checkin_standalone.php?dni=<?= e($s['dni']??'') ?>" class="sc-action"><span class="ai">🚪</span>Check-in</a>
              <a href="renovar.php#s<?= $s['id'] ?>" class="sc-action"><span class="ai">🔄</span>Renovar</a>
              <a href="perfil_socio.php?id=<?= $s['id'] ?>" class="sc-action"><span class="ai">👤</span>Perfil</a>
              <?php if (is_admin()): ?>
              <form method="POST" onsubmit="return confirm('¿Eliminar a <?= e(addslashes($s['nombre'])) ?>?')" style="flex:1">
                <?= csrf_field() ?><input type="hidden" name="eliminar_id" value="<?= $s['id'] ?>">
                <button type="submit" class="sc-action" style="width:100%;border-radius:0"><span class="ai">🗑</span>Borrar</button>
              </form>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>

        <?php else: ?>
        <!-- ── VISTA TABLA ── -->
        <table>
          <thead><tr><th>Socio</th><th>DNI</th><th>Plan</th><th>Vencimiento</th><th>Estado</th><th>Semana</th><th></th></tr></thead>
          <tbody>
          <?php foreach($socios as $s):
            $dias=(int)$s['dias_diff'];
            switch($s['estado']){
              case 'vencido':    $badge='badge-red';    $dt=$dias===0?'Venció hoy':"Hace {$dias}d"; break;
              case 'por_vencer': $badge='badge-yellow'; $dt='En '.abs($dias).'d'; break;
              default:           $badge='badge-green';  $dt=abs($dias).'d rest.';
            }
            $max_dias=$s['max_asistencias_semana']??dias_contratados($s['dias_asiste']??'');
            $stmt=$pdo->prepare("SELECT COUNT(*) FROM asistencias WHERE cliente_id=? AND fecha>=?");
            $stmt->execute([$s['id'],date('Y-m-d',strtotime('monday this week')).' 00:00:00']);
            $asist_sem=(int)$stmt->fetchColumn();
          ?>
          <tr>
            <td><div style="display:flex;align-items:center;gap:.625rem">
              <div class="avatar-circle"><?= e(mb_substr($s['nombre'],0,1)) ?></div>
              <div><div style="font-weight:600;color:var(--text)"><?= e($s['nombre']) ?></div></div>
            </div></td>
            <td><?= e($s['dni']??'—') ?></td>
            <td><?= ucfirst($s['plan']) ?></td>
            <td><?= fecha_es($s['fecha_vencimiento']) ?></td>
            <td><span class="badge <?= $badge ?>"><span class="badge-dot"></span><?= $dt ?></span></td>
            <td>
              <?php if ($max_dias>0): ?>
                <span style="font-size:.78rem;color:<?= $asist_sem>=$max_dias?'var(--yellow)':'var(--muted)' ?>">
                  <?= $asist_sem ?>/<?= $max_dias ?> <?= $asist_sem>=$max_dias?'⚠':'' ?>
                </span>
              <?php else: ?><span class="text-xs text-muted">—</span><?php endif; ?>
            </td>
            <td style="text-align:right;white-space:nowrap">
              <a href="checkin_standalone.php?dni=<?= e($s['dni']??'') ?>" class="btn btn-outline btn-sm">🚪</a>
              <a href="perfil_socio.php?id=<?= $s['id'] ?>" class="btn btn-outline btn-sm">Ver</a>
              <?php if (is_admin()): ?>
              <form method="POST" onsubmit="return confirm('¿Eliminar?')" style="display:inline">
                <?= csrf_field() ?><input type="hidden" name="eliminar_id" value="<?= $s['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit">🗑</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>

        <!-- PAGINACIÓN -->
        <?php if ($total_pags>1): ?>
        <div class="pagination">
          <a href="<?= burl(['page'=>max(1,$pagina-1)]) ?>" class="page-link <?= $pagina<=1?'disabled':'' ?>">‹</a>
          <?php for($p=1;$p<=$total_pags;$p++): ?>
            <a href="<?= burl(['page'=>$p]) ?>" class="page-link <?= $p===$pagina?'active':'' ?>"><?= $p ?></a>
          <?php endfor; ?>
          <a href="<?= burl(['page'=>min($total_pags,$pagina+1)]) ?>" class="page-link <?= $pagina>=$total_pags?'disabled':'' ?>">›</a>
        </div>
        <?php endif; ?>

      </div><!-- /table-wrap -->
    </div>
  </div>
</div>

<!-- MODAL ELIMINAR -->
<div class="modal-overlay" id="modalEliminar">
  <div class="modal-box">
    <div class="modal-icon">🗑️</div>
    <div class="modal-title">¿Eliminar este socio?</div>
    <div class="modal-text">Esta acción no se puede deshacer.</div>
    <div class="modal-actions">
      <button class="btn btn-outline" onclick="document.getElementById('modalEliminar').classList.remove('open')">Cancelar</button>
      <form method="POST" id="fElim" style="display:inline">
        <?= csrf_field() ?><input type="hidden" name="eliminar_id" id="mElimId">
        <button type="submit" class="btn btn-danger">Eliminar</button>
      </form>
    </div>
  </div>
</div>
</body>
</html>
