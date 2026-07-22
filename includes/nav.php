<?php
/**
 * includes/nav.php
 */

function navBar(string $active = ''): void
{
    global $pdo;

    $badge = '';
    if (isset($pdo)) {
        $n = (int) $pdo->query("SELECT COUNT(*) FROM clientes WHERE estado IN ('vencido','por_vencer')")->fetchColumn();
        if ($n > 0) {
            $badge = "<span style='background:var(--red);color:#fff;font-size:.58rem;font-weight:800;padding:.1rem .45rem;border-radius:20px;margin-left:auto'>$n</span>";
        }
    }

    $user         = current_user();
    $es_recepcion = $user['rol'] === 'recepcion';

    echo '<aside class="sidebar">';
    echo '<div class="sidebar-logo"><img src="img/logo.png" alt="GO Fitness Box" style="width:64px;height:64px;object-fit:contain;display:block"></div>';
    echo '<nav class="sidebar-nav">';

    if (!$es_recepcion) {

        echo '<div class="nav-section">Principal</div>';
        foreach ([
            ['href'=>'index.php',              'icon'=>'📊','label'=>'Dashboard',     'key'=>'dashboard'],
            ['href'=>'checkin_standalone.php', 'icon'=>'🚪','label'=>'Check-in',      'key'=>'checkin'],
            ['href'=>'caja.php',                'icon'=>'💰','label'=>'Caja',          'key'=>'caja'],
            ['href'=>'clientes.php',            'icon'=>'👥','label'=>'Socios',        'key'=>'clientes'],
            ['href'=>'rutinas.php',             'icon'=>'🏋️','label'=>'Rutinas',      'key'=>'rutinas'],
            ['href'=>'registro.php',            'icon'=>'➕','label'=>'Nuevo socio',   'key'=>'registro'],
        ] as $it) {
            $cls = $active === $it['key'] ? 'nav-item active' : 'nav-item';
            echo "<a href='{$it['href']}' class='$cls'><span class='nav-icon'>{$it['icon']}</span><span class='nav-label'>{$it['label']}</span></a>";
        }

        echo '<div class="nav-section">Comunicaciones</div>';
        foreach ([
            ['href'=>'avisos.php',           'icon'=>'📲','label'=>'Avisos WhatsApp','key'=>'avisos','badge'=>$badge],
            ['href'=>'resumen_whatsapp.php', 'icon'=>'💬','label'=>'Resumen WA',     'key'=>'resumen'],
            ['href'=>'renovar.php',          'icon'=>'🔄','label'=>'Renovaciones',   'key'=>'renovar'],
            ['href'=>'automatizacion.php',   'icon'=>'⚡','label'=>'Automatización', 'key'=>'automatizacion'],
        ] as $it) {
            $cls   = $active === $it['key'] ? 'nav-item active' : 'nav-item';
            $extra = $it['badge'] ?? '';
            echo "<a href='{$it['href']}' class='$cls'><span class='nav-icon'>{$it['icon']}</span><span class='nav-label'>{$it['label']}</span>$extra</a>";
        }

        echo '<div class="nav-section">Finanzas</div>';
        foreach ([
            ['href'=>'estadisticas.php',    'icon'=>'📈','label'=>'Estadísticas',  'key'=>'estadisticas'],
        ] as $it) {
            $cls = $active === $it['key'] ? 'nav-item active' : 'nav-item';
            echo "<a href='{$it['href']}' class='$cls'><span class='nav-icon'>{$it['icon']}</span><span class='nav-label'>{$it['label']}</span></a>";
        }

        if ($user['rol'] === 'admin') {
            echo '<div class="nav-section">Administración</div>';
            foreach ([
                ['href'=>'configuracion.php','icon'=>'⚙️','label'=>'Configuración','key'=>'config'],
                ['href'=>'exportar.php',     'icon'=>'📥','label'=>'Exportar CSV', 'key'=>'exportar'],
            ] as $it) {
                $cls = $active === $it['key'] ? 'nav-item active' : 'nav-item';
                echo "<a href='{$it['href']}' class='$cls'><span class='nav-icon'>{$it['icon']}</span><span class='nav-label'>{$it['label']}</span></a>";
            }
        }

    } else {
        echo '<a href="index.php" class="nav-item active"><span class="nav-icon">📊</span><span class="nav-label">Dashboard</span></a>';
    }

    echo '</nav>';
    echo '<div class="sidebar-footer">';
    echo '<div class="sidebar-userbox">';
    echo '<div class="sidebar-user-avatar">' . mb_strtoupper(mb_substr($user['nombre'] ?: $user['username'], 0, 1)) . '</div>';
    echo '<div class="sidebar-user-info"><div class="sidebar-user-name">' . e($user['nombre'] ?: $user['username']) . '</div>';
    echo '<div class="sidebar-user-role">' . e(ucfirst($user['rol'])) . '</div></div></div>';
    echo '<a href="logout.php" class="btn btn-ghost" style="width:100%;justify-content:flex-start;gap:.5rem;font-size:.8rem">🚪 Cerrar sesión</a>';
    echo '</div>';
    echo '</aside>';
    echo '<style>.nav-section{font-size:.6rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:1.2px;padding:.5rem .875rem .2rem}</style>';

    // Widget de pagos pendientes (solo admin/empleado)
    if (!$es_recepcion) {
        $csrf = csrf_token();
        notif_widget($csrf);
    }
}

// Widget flotante de notificaciones — función separada para evitar problemas de heredoc
function notif_widget(string $csrf): void
{
?>
<style>
#notifBadge{position:fixed;bottom:1.5rem;right:1.5rem;z-index:400;background:var(--red);color:#fff;width:56px;height:56px;border-radius:50%;display:none;align-items:center;justify-content:center;font-size:1.4rem;cursor:pointer;box-shadow:0 4px 20px rgba(239,68,68,.55);animation:pulseB 1.4s ease-in-out infinite;border:3px solid rgba(255,255,255,.25)}
@keyframes pulseB{0%,100%{transform:scale(1)}50%{transform:scale(1.12)}}
#notifCount{position:absolute;top:-5px;right:-5px;background:#fff;color:var(--red);font-size:.62rem;font-weight:900;min-width:18px;height:18px;border-radius:20px;display:flex;align-items:center;justify-content:center;padding:0 3px}
#modalPago{display:none;position:fixed;inset:0;z-index:500;background:rgba(0,0,0,.94);align-items:center;justify-content:center;padding:1rem}
#modalPago.open{display:flex}
.mp-box{background:#0a0a15;border:2px solid var(--primary);border-radius:20px;padding:2.5rem;max-width:460px;width:100%;text-align:center;animation:mpIn .22s ease;position:relative;overflow:hidden}
.mp-box::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--primary),var(--accent))}
@keyframes mpIn{from{transform:scale(.88);opacity:0}to{transform:scale(1);opacity:1}}
.mp-icon{font-size:3rem;margin-bottom:.875rem}
.mp-tit{font-size:1.3rem;font-weight:900;color:var(--text);margin-bottom:.5rem}
.mp-socio{font-size:1.1rem;color:var(--primary);font-weight:700;margin-bottom:.25rem}
.mp-info{font-size:.85rem;color:var(--text2);line-height:1.6;margin-bottom:.875rem}
.mp-monto{font-size:2.2rem;font-weight:900;color:var(--primary);margin-bottom:1.5rem}
.mp-btns{display:flex;gap:.875rem;justify-content:center}
.mp-btn{flex:1;max-width:190px;padding:.875rem 1rem;border-radius:12px;font-size:.92rem;font-weight:700;border:none;cursor:pointer;transition:all .15s}
.mp-ok {background:var(--primary);color:#000}.mp-ok:hover{background:#d9dc55}
.mp-no {background:transparent;color:var(--red);border:1.5px solid rgba(239,68,68,.4)}.mp-no:hover{background:rgba(239,68,68,.08)}
.mp-btn:disabled{opacity:.4;cursor:not-allowed}
.mp-tbar{height:4px;background:rgba(255,255,255,.08);border-radius:2px;margin-top:1.5rem;overflow:hidden}
.mp-tfill{height:100%;background:var(--primary);border-radius:2px;transition:width 1s linear}
#navToast{position:fixed;bottom:2rem;left:50%;transform:translateX(-50%);background:#181815;border:1px solid var(--border);border-radius:10px;padding:.875rem 1.5rem;font-size:.85rem;color:var(--text);z-index:600;box-shadow:0 8px 32px rgba(0,0,0,.5);max-width:90vw;text-align:center;display:none}
</style>

<div id="notifBadge" onclick="abrirModalPago()" title="Pago pendiente">
  💰<span id="notifCount">1</span>
</div>

<div id="modalPago">
  <div class="mp-box">
    <div class="mp-icon">💰</div>
    <div class="mp-tit">Solicitud de pago</div>
    <div class="mp-socio" id="mpSocio"></div>
    <div class="mp-info"  id="mpInfo"></div>
    <div class="mp-monto" id="mpMonto"></div>
    <div class="mp-btns">
      <button class="mp-btn mp-no" id="btnRechazar" onclick="responderPago('rechazar')">✕ Rechazar</button>
      <button class="mp-btn mp-ok" id="btnConfirmar" onclick="responderPago('confirmar')">✅ Confirmar pago</button>
    </div>
    <div class="mp-tbar"><div class="mp-tfill" id="mpTfill"></div></div>
  </div>
</div>

<div id="navToast"></div>

<script>
var CSRF_NAV    = '<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>';
var solActual   = null;
var notifVistas = {};
var timerFillId = null;

setInterval(checkPendientes, 3000);
checkPendientes();

function checkPendientes() {
    fetch('api_admin.php?accion=pendientes')
    .then(function(r){ return r.json(); })
    .then(function(data) {
        if (!data.ok || !data.total) {
            document.getElementById('notifBadge').style.display = 'none';
            return;
        }
        document.getElementById('notifBadge').style.display = 'flex';
        document.getElementById('notifCount').textContent = data.total;

        var sol = data.solicitudes[0];
        if (!notifVistas[sol.id]) {
            notifVistas[sol.id] = true;
            sonarNotif();
            mostrarModalPago(sol);
        }
    })
    .catch(function(){});
}

function mostrarModalPago(sol) {
    solActual = sol;
    var metLabels = {efectivo:'💵 Efectivo', transferencia:'🏦 Transferencia/MP', tarjeta:'💳 Tarjeta'};
    document.getElementById('mpSocio').textContent = sol.nombre;
    document.getElementById('mpInfo').textContent  =
        'Plan: ' + sol.plan.charAt(0).toUpperCase() + sol.plan.slice(1) +
        ' · ' + (metLabels[sol.metodo_pago] || sol.metodo_pago);
    document.getElementById('mpMonto').textContent =
        '$ ' + parseFloat(sol.monto).toLocaleString('es-AR', {minimumFractionDigits:2});
    document.getElementById('btnConfirmar').disabled = false;
    document.getElementById('btnRechazar').disabled  = false;
    document.getElementById('btnConfirmar').textContent = '✅ Confirmar pago';

    var fill = document.getElementById('mpTfill');
    fill.style.transition = 'none';
    fill.style.width = '100%';
    if (timerFillId) clearInterval(timerFillId);
    var inicio = Date.now();
    timerFillId = setInterval(function() {
        var pct = Math.max(0, 100 - ((Date.now() - inicio) / 3000));
        fill.style.transition = 'width 1s linear';
        fill.style.width = pct + '%';
        if (pct <= 0) clearInterval(timerFillId);
    }, 1000);

    document.getElementById('modalPago').classList.add('open');
}

function abrirModalPago() {
    if (solActual) mostrarModalPago(solActual);
}

function responderPago(accion) {
    if (!solActual) return;
    var btnC = document.getElementById('btnConfirmar');
    var btnR = document.getElementById('btnRechazar');
    btnC.disabled = true; btnR.disabled = true;
    btnC.textContent = 'Procesando...';

    var body = 'csrf_token=' + encodeURIComponent(CSRF_NAV) + '&solicitud_id=' + solActual.id;
    fetch('api_admin.php?accion=' + accion, {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: body
    })
    .then(function(r){ return r.json(); })
    .then(function(data) {
        if (timerFillId) clearInterval(timerFillId);
        document.getElementById('modalPago').classList.remove('open');
        document.getElementById('notifBadge').style.display = 'none';
        delete notifVistas[solActual.id];
        solActual = null;

        if (data.ok && accion === 'confirmar') {
            mostrarToast('✅ Pago confirmado — ' + data.nombre + ' · Hasta ' + data.nueva_fecha + ' · ' + data.monto);
        } else if (accion === 'rechazar') {
            mostrarToast('❌ Solicitud rechazada.');
        } else {
            mostrarToast('⚠ ' + (data.error || 'Error inesperado'));
        }
    })
    .catch(function() {
        btnC.disabled = false; btnR.disabled = false;
        btnC.textContent = '✅ Confirmar pago';
    });
}

function mostrarToast(msg) {
    var t = document.getElementById('navToast');
    t.textContent = msg;
    t.style.display = 'block';
    setTimeout(function(){ t.style.display = 'none'; }, 4500);
}

function sonarNotif() {
    try {
        var AudioCtx = window.AudioContext || window.webkitAudioContext;
        var ctx  = new AudioCtx();
        var comp = ctx.createDynamicsCompressor();
        comp.threshold.setValueAtTime(-10, ctx.currentTime);
        comp.ratio.setValueAtTime(15, ctx.currentTime);
        comp.connect(ctx.destination);
        var notas = [[880,0,0.15],[1100,0.18,0.15],[880,0.36,0.25]];
        for (var i=0; i<notas.length; i++) {
            (function(f,t,d){
                var o=ctx.createOscillator(), g=ctx.createGain();
                o.type='sine'; o.frequency.value=f;
                g.gain.setValueAtTime(2, ctx.currentTime+t);
                g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime+t+d);
                o.connect(g); g.connect(comp);
                o.start(ctx.currentTime+t);
                o.stop(ctx.currentTime+t+d+0.01);
            })(notas[i][0], notas[i][1], notas[i][2]);
        }
    } catch(e){}
}
</script>
<?php
}
