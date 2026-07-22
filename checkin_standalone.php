<?php
/**
 * checkin_standalone.php — Check-in de mostrador (pantalla dedicada)
 * ===================================================================
 * A diferencia de checkin.php (que envía una "solicitud de pago" para
 * que un admin la confirme desde otra pantalla, con polling), esta
 * pantalla está pensada para que la maneje directamente la persona
 * del mostrador: busca por DNI, ve el estado, y si hay que cobrar,
 * cobra y confirma ahí mismo — sin esperar a nadie.
 *
 * Reutiliza los helpers de includes/functions.php para que la caja,
 * los reportes y el historial de pagos no se desincronicen.
 *
 * El rol "recepcion" ya está configurado en includes/auth.php para
 * aterrizar directo acá (reemplaza a checkin.php como pantalla
 * principal de mostrador).
 *
 * Funciones nuevas de esta versión:
 *  - Plan "diario": si el socio es de plan diario, el check-in del
 *    mismo día muestra un mensaje distinto ("vino por hoy") en vez
 *    del aviso de vencimiento; al otro día ya figura vencido y entra
 *    directo al flujo de renovación.
 *  - Pase de gracia: si está vencido dentro de la ventana de gracia
 *    configurada (dias_gracia), se lo puede dejar entrar sin pagar,
 *    pero como máximo 2 veces en total (columna clientes.pase_gracia_usos,
 *    ver migracion_diario_gracia.sql).
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

const TOLERANCIA_PAGO_MIN = 2;  // minutos de gracia tras un pago recién registrado
const MAX_PASES_GRACIA    = 2;  // pases de gracia totales por socio

$config      = obtener_configuracion($pdo);
$user        = current_user();
$precios     = obtener_precios_planes($config);
$alias_pago  = $config['alias_pago'] ?? '';
$nombre_gym  = $config['nombre_gym'] ?? 'GO Fitness Box';
$dias_gracia = (int) ($config['dias_gracia'] ?? 3);

// =====================================================================
// BACKEND AJAX
// =====================================================================
$accion = $_GET['accion'] ?? $_POST['accion'] ?? null;

if ($accion !== null) {
    header('Content-Type: application/json; charset=utf-8');

    try {
        switch ($accion) {

            // -----------------------------------------------------------
            // BUSCAR SOCIO POR DNI
            // -----------------------------------------------------------
            case 'buscar':
                $dni = trim($_GET['dni'] ?? '');
                $socio = buscar_socio_por_dni($pdo, $dni);

                if (!$socio) {
                    echo json_encode(['ok' => false, 'error' => 'No se encontró ningún socio con ese DNI.']);
                    exit;
                }

                // Se recalcula con el reloj de PHP (no el de MySQL) para evitar
                // que un desfase de huso horario entre el servidor de base de
                // datos y el servidor web corra el resultado un día y marque
                // como "vencido" a alguien al que en realidad le quedan días.
                $dias = (int) (new DateTimeImmutable('today'))
                    ->diff(new DateTimeImmutable($socio['fecha_vencimiento']))
                    ->format('%r%a');

                // Tolerancia: si pagó hace <= N minutos, se lo trata como al día
                $tolerancia = false;
                if ($dias < 0) {
                    $stmt = $pdo->prepare('SELECT MAX(fecha) FROM pagos WHERE cliente_id = ?');
                    $stmt->execute([$socio['id']]);
                    $ultimoPago = $stmt->fetchColumn();
                    if ($ultimoPago && (time() - strtotime($ultimoPago)) / 60 <= TOLERANCIA_PAGO_MIN) {
                        $tolerancia = true;
                    }
                }

                $esDiarioVigente = ($socio['plan'] === 'diario' && $dias >= 0);

                if ($dias < 0 && !$tolerancia) {
                    $estado = 'vencido';
                } elseif ($esDiarioVigente) {
                    // El pase diario es válido todo el día de hoy: no es un
                    // "aviso de vencimiento", es su funcionamiento normal.
                    $estado = 'activo';
                } elseif ($dias <= 2) {
                    $estado = 'por_vencer';
                } else {
                    $estado = 'activo';
                }

                $visual = estado_visual($estado, $dias);
                $frec   = control_frecuencia($pdo, $socio);

                // ¿Puede usar un pase de gracia?
                $pasesUsados     = (int) ($socio['pase_gracia_usos'] ?? 0);
                $diasVencido     = abs($dias);
                $puedeGracia     = $estado === 'vencido'
                    && $diasVencido <= $dias_gracia
                    && $pasesUsados < MAX_PASES_GRACIA;

                $categoriasOut = [];
                foreach (CATEGORIAS_MENSUAL as $catKey => $catLabel) {
                    $categoriasOut[$catKey] = ['label' => $catLabel, 'precio' => $precios[$catKey] ?? 0];
                }

                echo json_encode([
                    'ok' => true,
                    'socio' => [
                        'id'                => (int) $socio['id'],
                        'nombre'            => $socio['nombre'],
                        'dni'               => $socio['dni'],
                        'plan'              => $socio['plan'],
                        'categoria'         => $socio['categoria'],
                        'fecha_vencimiento' => fecha_es($socio['fecha_vencimiento']),
                        'dias_restantes'    => $dias,
                        'estado'            => $estado,
                        'tolerancia'        => $tolerancia,
                        'es_diario_vigente' => $esDiarioVigente,
                        'texto_estado'      => $visual['texto'],
                        'excede_frecuencia' => $frec['excede'],
                        'puede_gracia'      => $puedeGracia,
                        'pases_restantes'   => max(0, MAX_PASES_GRACIA - $pasesUsados),
                    ],
                    'precio_diario' => $precios['diario'] ?? 0,
                    'categorias'    => $categoriasOut,
                    'metodos'       => array_intersect_key(METODOS_PAGO, array_flip(['efectivo', 'transferencia'])),
                    'alias_pago'    => $alias_pago,
                ]);
                exit;

            // -----------------------------------------------------------
            // CONFIRMAR INGRESO (socio activo, por vencer, o diario vigente)
            // -----------------------------------------------------------
            case 'checkin':
                csrf_verify();
                $clienteId = (int) ($_POST['cliente_id'] ?? 0);

                $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
                $stmt->execute([$clienteId]);
                $socio = $stmt->fetch();

                if (!$socio) {
                    echo json_encode(['ok' => false, 'error' => 'Socio no encontrado.']);
                    exit;
                }

                registrar_asistencia($pdo, $clienteId);
                $frec = control_frecuencia($pdo, $socio);

                echo json_encode([
                    'ok'     => true,
                    'nombre' => primer_nombre($socio['nombre']),
                    'plan'   => $socio['plan'],
                    'excede' => $frec['excede'],
                ]);
                exit;

            // -----------------------------------------------------------
            // PASE DE GRACIA (vencido reciente, máx. 2 veces en total)
            // -----------------------------------------------------------
            case 'gracia':
                csrf_verify();
                $clienteId = (int) ($_POST['cliente_id'] ?? 0);

                $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
                $stmt->execute([$clienteId]);
                $socio = $stmt->fetch();

                if (!$socio) {
                    echo json_encode(['ok' => false, 'error' => 'Socio no encontrado.']);
                    exit;
                }

                $dias = (int) (new DateTimeImmutable('today'))
                    ->diff(new DateTimeImmutable($socio['fecha_vencimiento']))
                    ->format('%r%a');
                $diasVencido = abs($dias);
                $pasesUsados = (int) ($socio['pase_gracia_usos'] ?? 0);

                if ($dias >= 0 || $diasVencido > $dias_gracia) {
                    echo json_encode(['ok' => false, 'error' => 'Este socio no está en ventana de gracia.']);
                    exit;
                }
                if ($pasesUsados >= MAX_PASES_GRACIA) {
                    echo json_encode(['ok' => false, 'error' => 'Ya usó los ' . MAX_PASES_GRACIA . ' pases de gracia disponibles. Tiene que abonar para ingresar.']);
                    exit;
                }

                $pdo->prepare('UPDATE clientes SET pase_gracia_fecha = CURDATE(), pase_gracia_usos = pase_gracia_usos + 1 WHERE id = ?')
                    ->execute([$clienteId]);
                registrar_asistencia($pdo, $clienteId);

                $restantes = MAX_PASES_GRACIA - ($pasesUsados + 1);

                echo json_encode([
                    'ok'        => true,
                    'nombre'    => primer_nombre($socio['nombre']),
                    'restantes' => $restantes,
                ]);
                exit;

            // -----------------------------------------------------------
            // COBRAR Y RENOVAR (membresía vencida) + check-in inmediato
            // -----------------------------------------------------------
            case 'pagar':
                csrf_verify();
                $clienteId = (int) ($_POST['cliente_id'] ?? 0);
                $plan      = $_POST['plan']      ?? 'mensual';
                $categoria = $_POST['categoria'] ?? null;
                $metodo    = $_POST['metodo']    ?? 'efectivo';

                if (!array_key_exists($plan, PLAN_DIAS))                     $plan   = 'mensual';
                if (!in_array($metodo, ['efectivo', 'transferencia'], true)) $metodo = 'efectivo';

                if ($plan === 'mensual') {
                    if (!array_key_exists($categoria, CATEGORIAS_MENSUAL)) $categoria = 'funcional';
                } else {
                    $categoria = null;
                }

                $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
                $stmt->execute([$clienteId]);
                $socio = $stmt->fetch();

                if (!$socio) {
                    echo json_encode(['ok' => false, 'error' => 'Socio no encontrado.']);
                    exit;
                }

                $nuevaFecha = calcular_vencimiento($plan, date('Y-m-d'));

                $pdo->beginTransaction();
                try {
                    $pdo->prepare("
                        UPDATE clientes
                        SET plan = ?, categoria = ?, max_asistencias_semana = ?, fecha_inicio = CURDATE(), fecha_vencimiento = ?,
                            estado = 'activo', ultimo_aviso = NULL, aviso_conteo = 0
                        WHERE id = ?
                    ")->execute([$plan, $categoria, max_asistencias_por_categoria($categoria), $nuevaFecha, $clienteId]);

                    registrar_pago($pdo, $clienteId, 'renovacion', $plan, $config, $metodo, $categoria);

                    $msgRenovacion = render_mensaje(
                        $config['msg_renovacion'] ?? '✅ Hola {nombre}! Tu membresía fue renovada hasta el {fecha}. ¡A entrenar! 💪',
                        $socio['nombre'],
                        $nuevaFecha
                    );
                    $pdo->prepare("INSERT INTO avisos_log (cliente_id, tipo_aviso, mensaje) VALUES (?, 'renovacion', ?)")
                        ->execute([$clienteId, $msgRenovacion]);

                    // Ya pagó: lo dejamos entrar directamente, sin volver a buscar el DNI
                    registrar_asistencia($pdo, $clienteId);

                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    throw $e;
                }

                echo json_encode([
                    'ok'                => true,
                    'nombre'            => primer_nombre($socio['nombre']),
                    'plan'              => $plan,
                    'nuevo_vencimiento' => fecha_es($nuevaFecha),
                ]);
                exit;

            default:
                echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
                exit;
        }
    } catch (Throwable $e) {
        error_log('[checkin_standalone] ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'Error interno del servidor.']);
        exit;
    }
}

// DNI precargado (deep link desde clientes.php / perfil_socio.php)
$dni_inicial = trim($_GET['dni'] ?? '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title><?= e($nombre_gym) ?> — Check-in</title>
<link rel="stylesheet" href="css/premium.css">
<style>
html,body{height:100%;overflow:hidden}
body{background:var(--bg);margin:0}

.cks-wrap{height:100vh;display:flex;flex-direction:column;transition:background .4s ease}
.cks-topbar{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.75rem;border-bottom:1px solid var(--border);flex-shrink:0;position:relative}
.cks-topbar::after{content:'';position:absolute;bottom:-1px;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--primary),var(--accent))}
.cks-logo{display:flex;align-items:center;gap:.625rem;font-size:1rem;font-weight:900;letter-spacing:1px;color:var(--primary)}
.cks-logo img{width:32px;height:32px;object-fit:contain}
.cks-logo span.sub{font-size:.68rem;color:var(--muted);font-weight:500;letter-spacing:0;margin-left:.4rem}
.cks-clock{font-variant-numeric:tabular-nums;color:var(--muted);font-size:.9rem}
.cks-exit{font-size:.78rem;color:var(--muted);text-decoration:none}
.cks-exit:hover{color:var(--text)}

.cks-main{flex:1;display:flex;align-items:center;justify-content:center;padding:1.5rem}
.cks-panel{width:100%;max-width:720px;text-align:center}

.cks-orb{width:110px;height:110px;margin:0 auto 1.5rem;border-radius:50%;background:var(--surface2);border:2px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:2.4rem;animation:cksPulse 2.6s ease-in-out infinite}
@keyframes cksPulse{0%,100%{box-shadow:0 0 0 0 var(--primary-g)}50%{box-shadow:0 0 0 20px rgba(245,248,106,0)}}
.cks-tit{font-size:1.3rem;font-weight:700;margin:0 0 .3rem}
.cks-sub{color:var(--muted);margin:0 0 1.75rem;font-size:.95rem}
.cks-dni-input{width:100%;font-size:clamp(2.2rem,7vw,3.6rem);text-align:center;letter-spacing:.2em;font-weight:800;background:var(--surface2);border:2px solid var(--border);color:var(--text);border-radius:16px;padding:1.1rem;outline:none;transition:border-color .15s,box-shadow .15s}
.cks-dni-input:focus{border-color:var(--primary);box-shadow:0 0 0 4px var(--primary-g)}
.cks-error{margin-top:1.1rem;padding:.75rem 1rem;border-radius:10px;background:var(--red-g);color:var(--red);font-weight:600;display:none}

.cks-resultado{display:none}
.cks-icono{font-size:4.5rem;line-height:1;margin-bottom:.5rem}
.cks-mensaje{font-size:clamp(1.5rem,5vw,2.3rem);font-weight:900;margin:0 0 .3rem}
.cks-submensaje{font-size:1.05rem;color:var(--text2);margin:0 0 1.5rem}

.cks-datos{background:rgba(0,0,0,.18);border:1px solid var(--border);border-radius:16px;padding:1.25rem 1.5rem;display:grid;grid-template-columns:1fr 1fr;gap:.75rem 1.5rem;text-align:left;margin-bottom:1.5rem}
.cks-datos .d .l{font-size:.68rem;text-transform:uppercase;letter-spacing:.5px;color:var(--muted)}
.cks-datos .d .v{font-size:1.1rem;font-weight:700;color:var(--text)}

.cks-botonera{display:flex;gap:1rem;justify-content:center;flex-wrap:wrap}
.cks-btn{border:none;border-radius:14px;cursor:pointer;font-size:1.15rem;font-weight:800;padding:1.15rem 2rem;min-width:270px;transition:transform .1s,filter .1s,box-shadow .15s}
.cks-btn:active{transform:scale(.97)}
.cks-btn-ok{background:var(--primary);color:#000;box-shadow:0 6px 24px rgba(245,248,106,.25)}
.cks-btn-ok:hover{filter:brightness(1.08)}
.cks-btn-pagar{background:var(--red);color:#fff;box-shadow:0 6px 24px rgba(239,68,68,.3)}
.cks-btn-pagar:hover{filter:brightness(1.1)}
.cks-btn-gracia{background:var(--surface2);color:var(--yellow);border:2px solid var(--yellow) !important;box-shadow:none}
.cks-btn-gracia:hover{filter:brightness(1.15)}
.cks-btn-out{background:transparent;color:var(--muted);border:2px solid var(--border);font-size:.9rem;padding:.7rem 1.25rem;min-width:auto}

.cks-frec{margin-top:1rem;padding:.75rem 1rem;border-radius:10px;background:var(--yellow-g);color:var(--yellow);font-size:.85rem;font-weight:600}

.cks-wrap.activo{background:radial-gradient(ellipse at 50% 25%,rgba(245,248,106,.10),var(--bg) 65%)}
.cks-wrap.por_vencer{background:radial-gradient(ellipse at 50% 25%,rgba(245,158,11,.12),var(--bg) 65%)}
.cks-wrap.vencido{background:radial-gradient(ellipse at 50% 25%,rgba(239,68,68,.16),var(--bg) 70%);animation:cksFlash 1s ease-in-out 3}
@keyframes cksFlash{0%,100%{filter:brightness(1)}50%{filter:brightness(1.22)}}
.cks-resultado.activo .cks-icono,.cks-resultado.activo .cks-mensaje{color:var(--primary)}
.cks-resultado.por_vencer .cks-icono,.cks-resultado.por_vencer .cks-mensaje{color:var(--yellow)}
.cks-resultado.vencido .cks-icono,.cks-resultado.vencido .cks-mensaje{color:var(--red)}

.cks-pago{display:none;margin-top:1.5rem;text-align:left;background:rgba(0,0,0,.22);border-radius:16px;padding:1.4rem}
.cks-pago .lbl{font-size:.72rem;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:.5rem;display:block}
.cks-plan-row,.cks-metodo-row{display:flex;gap:.6rem;margin-bottom:1.1rem;flex-wrap:wrap}
.cks-chip{flex:1;min-width:130px;padding:.75rem .5rem;border-radius:10px;border:2px solid var(--border);background:var(--surface2);color:var(--text);cursor:pointer;font-weight:700;text-align:center;font-size:.85rem;transition:all .12s}
.cks-chip .p{font-size:.72rem;color:var(--muted);font-weight:500;margin-top:.15rem}
.cks-chip.sel{border-color:var(--primary);background:var(--primary-g);color:var(--primary)}
.cks-chip.sel .p{color:var(--primary)}

.cks-alias-modal{display:none;position:fixed;inset:0;z-index:520;background:rgba(0,0,0,.85);align-items:center;justify-content:center;padding:1rem}
.cks-alias-modal.show{display:flex}
.cks-alias-box{background:var(--surface);border:2px solid var(--primary);border-radius:20px;padding:2.25rem;max-width:420px;width:100%;text-align:center;animation:cksFbIn .2s ease}
.cks-alias-icono{font-size:2.75rem;margin-bottom:.5rem}
.cks-alias-tit{font-size:1.15rem;font-weight:800;margin-bottom:.9rem;color:var(--text)}
.cks-alias-valor{font-size:1.6rem;font-weight:900;color:var(--primary);background:rgba(0,0,0,.25);border-radius:12px;padding:1rem;margin-bottom:.9rem;word-break:break-all}
.cks-alias-hint{font-size:.85rem;color:var(--text2);margin-bottom:1.25rem;line-height:1.5}

.cks-feedback{display:none;position:fixed;inset:0;z-index:500;background:rgba(0,0,0,.96);align-items:center;justify-content:center;padding:1rem}
.cks-feedback.show{display:flex}
.cks-fb-box{border-radius:24px;padding:2.75rem 2.25rem;text-align:center;max-width:460px;width:100%;animation:cksFbIn .25s ease}
@keyframes cksFbIn{from{transform:scale(.85);opacity:0}to{transform:scale(1);opacity:1}}
.cks-fb-ok{background:#071a0f;border:3px solid var(--primary)}
.cks-fb-warn{background:#1a1400;border:3px solid var(--yellow)}
.cks-fb-icon{font-size:4.5rem;margin-bottom:.75rem}
.cks-fb-tit{font-size:1.9rem;font-weight:900;margin-bottom:.4rem}
.cks-fb-ok .cks-fb-tit{color:var(--primary)}
.cks-fb-warn .cks-fb-tit{color:var(--yellow)}
.cks-fb-sub{font-size:1rem;color:var(--text2);line-height:1.6}

@media(max-width:640px){
  .cks-datos{grid-template-columns:1fr}
  .cks-botonera{flex-direction:column}
  .cks-btn{width:100%;min-width:0}
}
</style>
</head>
<body>

<div class="cks-wrap" id="cksWrap">

  <div class="cks-topbar">
    <div class="cks-logo">
      <img src="img/logo.png" alt="<?= e($nombre_gym) ?>" onerror="this.style.display='none'">
      <?= e($nombre_gym) ?> <span class="sub">Check-in</span>
    </div>
    <div style="display:flex;align-items:center;gap:1.25rem">
      <div class="cks-clock" id="cksReloj">--:--:--</div>
      <?php if (($user['rol'] ?? '') !== 'recepcion'): ?>
        <a href="index.php" class="cks-exit">← Volver al sistema</a>
      <?php else: ?>
        <a href="logout.php" class="cks-exit">🚪 Cerrar sesión</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="cks-main">
    <div class="cks-panel">

      <div id="cksIdle">
        <div class="cks-orb">🪪</div>
        <h1 class="cks-tit">Ingresá tu DNI</h1>
        <p class="cks-sub">Escribí el número y presioná Enter</p>
        <input type="text" id="cksDni" class="cks-dni-input" inputmode="numeric" pattern="\d*"
               maxlength="10" placeholder="DNI" value="<?= e($dni_inicial) ?>" autofocus autocomplete="off">
        <div class="cks-error" id="cksError"></div>
      </div>

      <div id="cksResultado" class="cks-resultado">
        <div class="cks-icono" id="cksIcono">✅</div>
        <h1 class="cks-mensaje" id="cksMensaje">Bienvenido</h1>
        <p class="cks-submensaje" id="cksSub"></p>

        <div class="cks-datos">
          <div class="d"><div class="l">Nombre</div><div class="v" id="cksNombre">—</div></div>
          <div class="d"><div class="l">Plan</div><div class="v" id="cksPlan">—</div></div>
          <div class="d"><div class="l">Vencimiento</div><div class="v" id="cksVencimiento">—</div></div>
          <div class="d"><div class="l">Días</div><div class="v" id="cksDias">—</div></div>
        </div>

        <div class="cks-botonera" id="cksBotonera"></div>
        <div class="cks-frec" id="cksFrec" style="display:none"></div>

        <div class="cks-pago" id="cksPago">
          <span class="lbl">Plan a renovar</span>
          <div class="cks-plan-row" id="cksPlanRow"></div>

          <div id="cksCategoriaBlock" style="display:none">
            <span class="lbl">Categoría</span>
            <div class="cks-plan-row" id="cksCategoriaRow"></div>
          </div>

          <span class="lbl">Método de pago</span>
          <div class="cks-metodo-row" id="cksMetodoRow"></div>

          <div class="cks-botonera">
            <button class="cks-btn cks-btn-ok" id="cksConfirmarPago">✅ Confirmar pago e ingreso</button>
            <button class="cks-btn cks-btn-out" id="cksCancelarPago">Cancelar</button>
          </div>
        </div>

        <div style="margin-top:1.25rem">
          <button class="cks-btn cks-btn-out" id="cksVolver">← Buscar otro DNI</button>
        </div>
      </div>

    </div>
  </div>
</div>

<div class="cks-alias-modal" id="cksAliasModal">
  <div class="cks-alias-box">
    <div class="cks-alias-icono">🏦</div>
    <div class="cks-alias-tit">Datos para transferir</div>
    <div class="cks-alias-valor" id="cksAliasValor">—</div>
    <p class="cks-alias-hint">Mostrale esto al socio para que transfiera, después confirmá el pago.</p>
    <button class="cks-btn cks-btn-ok" id="cksAliasCerrar" style="min-width:0;width:100%">Entendido</button>
  </div>
</div>

<div class="cks-feedback" id="cksFeedback">
  <div class="cks-fb-box" id="cksFbBox">
    <div class="cks-fb-icon" id="cksFbIcono">✅</div>
    <div class="cks-fb-tit" id="cksFbTitulo">¡Bienvenido!</div>
    <div class="cks-fb-sub" id="cksFbSub"></div>
  </div>
</div>

<script>
const CSRF = "<?= csrf_token() ?>";
const DNI_INICIAL = "<?= e($dni_inicial) ?>";

const wrap        = document.getElementById('cksWrap');
const dniInput     = document.getElementById('cksDni');
const vistaIdle     = document.getElementById('cksIdle');
const vistaResultado= document.getElementById('cksResultado');
const errorBox      = document.getElementById('cksError');
const feedback       = document.getElementById('cksFeedback');

let socioActual = null;
let planSeleccionado = null;
let metodoSeleccionado = null;
let aliasPagoActual = '';

function actualizarReloj(){
  document.getElementById('cksReloj').textContent =
    new Date().toLocaleTimeString('es-AR', {hour:'2-digit',minute:'2-digit',second:'2-digit'});
}
setInterval(actualizarReloj, 1000);
actualizarReloj();

function sonar(tipo){
  try{
    const ctx  = new (window.AudioContext || window.webkitAudioContext)();
    const comp = ctx.createDynamicsCompressor();
    comp.threshold.setValueAtTime(-10, ctx.currentTime);
    comp.knee.setValueAtTime(10, ctx.currentTime);
    comp.ratio.setValueAtTime(20, ctx.currentTime);
    comp.attack.setValueAtTime(0, ctx.currentTime);
    comp.release.setValueAtTime(0.1, ctx.currentTime);
    comp.connect(ctx.destination);

    function nota(freq, start, dur, tipoOsc='sine', vol=1.5){
      const osc = ctx.createOscillator();
      const g   = ctx.createGain();
      osc.type  = tipoOsc;
      osc.frequency.setValueAtTime(freq, ctx.currentTime + start);
      g.gain.setValueAtTime(vol, ctx.currentTime + start);
      g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + start + dur);
      osc.connect(g); g.connect(comp);
      osc.start(ctx.currentTime + start);
      osc.stop(ctx.currentTime + start + dur + 0.01);
    }

    if (tipo === 'exito'){
      nota(523,0,0.5,'sine',2); nota(659,0.2,0.5,'sine',2);
      nota(784,0.4,0.5,'sine',2); nota(1047,0.6,0.9,'sine',2.5);
      nota(1047,0.6,0.9,'triangle',1.5);
    } else if (tipo === 'aviso'){
      nota(440,0,0.3,'sine',1.8); nota(330,0.35,0.4,'sine',1.8);
    } else if (tipo === 'alerta'){
      for (let i=0;i<3;i++){ nota(900,i*0.5,0.45,'sawtooth',2.5); nota(220,i*0.5+0.45,0.01,'sine',0); }
    }
  }catch(e){}
}

function mostrarError(msg){
  errorBox.textContent = msg;
  errorBox.style.display = 'block';
  sonar('alerta');
  setTimeout(()=>{ errorBox.style.display='none'; }, 2500);
}

function volverAIdle(){
  wrap.className = 'cks-wrap';
  vistaResultado.style.display = 'none';
  vistaResultado.className = 'cks-resultado';
  vistaIdle.style.display = 'block';
  document.getElementById('cksPago').style.display = 'none';
  document.getElementById('cksFrec').style.display = 'none';
  dniInput.value = '';
  dniInput.focus();
  socioActual = null;
  planSeleccionado = null;
  metodoSeleccionado = null;
}

dniInput.addEventListener('keydown', e => { if (e.key === 'Enter') buscar(); });

async function buscar(){
  const dni = dniInput.value.trim();
  if (!dni) return;
  try{
    const r = await fetch(`checkin_standalone.php?accion=buscar&dni=${encodeURIComponent(dni)}`);
    const data = await r.json();
    if (!data.ok){ mostrarError(data.error || 'No se pudo buscar.'); return; }
    mostrarResultado(data);
  }catch(e){ mostrarError('Error de conexión. Probá de nuevo.'); }
}

function mostrarResultado(data){
  const s = data.socio;
  socioActual = s;

  vistaIdle.style.display = 'none';
  vistaResultado.style.display = 'block';
  vistaResultado.className = `cks-resultado ${s.estado}`;
  wrap.className = `cks-wrap ${s.estado}`;

  document.getElementById('cksNombre').textContent = s.nombre;
  const categoriaLabel = (s.plan === 'mensual' && s.categoria && data.categorias[s.categoria])
    ? ' — ' + data.categorias[s.categoria].label : '';
  document.getElementById('cksPlan').textContent = s.plan.charAt(0).toUpperCase()+s.plan.slice(1) + categoriaLabel;
  document.getElementById('cksVencimiento').textContent = s.fecha_vencimiento;
  document.getElementById('cksDias').textContent = s.texto_estado;

  const icono = document.getElementById('cksIcono');
  const mensaje = document.getElementById('cksMensaje');
  const sub = document.getElementById('cksSub');
  const botonera = document.getElementById('cksBotonera');
  const pagoPanel = document.getElementById('cksPago');
  const frecBox = document.getElementById('cksFrec');
  pagoPanel.style.display = 'none';

  if (s.excede_frecuencia){
    frecBox.style.display = 'block';
    frecBox.textContent = '⚠ Este socio ya superó los días semanales de su plan.';
  } else {
    frecBox.style.display = 'none';
  }

  if (s.estado === 'activo' && s.es_diario_vigente){
    // Pase diario, válido hoy
    icono.textContent = '🎫';
    mensaje.textContent = '¡Bienvenido!';
    sub.textContent = 'Pase diario — vino solo por hoy.';
    botonera.innerHTML = `<button class="cks-btn cks-btn-ok" id="cksConfirmarIngreso">CONFIRMAR INGRESO</button>`;
    document.getElementById('cksConfirmarIngreso').onclick = confirmarIngreso;

  } else if (s.estado === 'activo'){
    icono.textContent = '✅';
    mensaje.textContent = 'Bienvenido';
    sub.textContent = s.tolerancia ? 'Pago reciente detectado.' : 'Membresía al día.';
    botonera.innerHTML = `<button class="cks-btn cks-btn-ok" id="cksConfirmarIngreso">CONFIRMAR INGRESO</button>`;
    document.getElementById('cksConfirmarIngreso').onclick = confirmarIngreso;

  } else if (s.estado === 'por_vencer'){
    icono.textContent = '⚠️';
    mensaje.textContent = s.texto_estado;
    sub.textContent = 'Puede ingresar, pero avisale que renueve pronto.';
    botonera.innerHTML = `<button class="cks-btn cks-btn-ok" id="cksConfirmarIngreso">CONFIRMAR INGRESO</button>`;
    document.getElementById('cksConfirmarIngreso').onclick = confirmarIngreso;

  } else {
    icono.textContent = '❌';
    mensaje.textContent = 'MEMBRESÍA VENCIDA';
    sub.textContent = 'No puede ingresar hasta regularizar el pago.';

    let botones = `<button class="cks-btn cks-btn-pagar" id="cksAbrirPago">💰 RENOVAR / PAGAR AHORA</button>`;
    if (s.puede_gracia){
      botones += `<button class="cks-btn cks-btn-gracia" id="cksGracia">🎟️ Pase de gracia (quedan ${s.pases_restantes})</button>`;
    }
    botonera.innerHTML = botones;
    document.getElementById('cksAbrirPago').onclick = () => abrirPanelPago(data);
    if (s.puede_gracia){
      document.getElementById('cksGracia').onclick = usarPaseGracia;
    }
    sonar('alerta');
  }
}

async function confirmarIngreso(){
  try{
    const r = await fetch('checkin_standalone.php?accion=checkin', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:`csrf_token=${encodeURIComponent(CSRF)}&cliente_id=${socioActual.id}`
    });
    const data = await r.json();
    if (!data.ok){ mostrarError(data.error || 'No se pudo registrar el ingreso.'); return; }
    mostrarBienvenida(data.nombre, data.excede, data.plan);
  }catch(e){ mostrarError('Error de conexión.'); }
}

async function usarPaseGracia(){
  try{
    const r = await fetch('checkin_standalone.php?accion=gracia', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:`csrf_token=${encodeURIComponent(CSRF)}&cliente_id=${socioActual.id}`
    });
    const data = await r.json();
    if (!data.ok){ mostrarError(data.error || 'No se pudo otorgar el pase de gracia.'); return; }

    document.getElementById('cksFbBox').className = 'cks-fb-box cks-fb-warn';
    document.getElementById('cksFbIcono').textContent = '🎟️';
    document.getElementById('cksFbTitulo').textContent = 'Pase de gracia otorgado';
    document.getElementById('cksFbSub').textContent = data.restantes > 0
      ? `¡Bienvenido, ${data.nombre}! Le queda ${data.restantes} pase de gracia más. La próxima vez tiene que abonar.`
      : `¡Bienvenido, ${data.nombre}! Ya no le quedan pases de gracia — la próxima vez tiene que abonar sí o sí.`;
    feedback.classList.add('show');
    sonar('aviso');
    setTimeout(() => { feedback.classList.remove('show'); volverAIdle(); }, 3800);
  }catch(e){ mostrarError('Error de conexión al otorgar el pase de gracia.'); }
}

function mostrarBienvenida(nombre, excede, plan){
  document.getElementById('cksFbBox').className = 'cks-fb-box ' + (excede ? 'cks-fb-warn' : 'cks-fb-ok');
  document.getElementById('cksFbIcono').textContent = excede ? '⚠️' : (plan === 'diario' ? '🎫' : '✅');
  document.getElementById('cksFbTitulo').textContent = excede ? 'Ingreso registrado' : '¡Bienvenido!';

  let sub;
  if (excede){
    sub = `¡Buen entrenamiento, ${nombre}! Excede la frecuencia semanal contratada.`;
  } else if (plan === 'diario'){
    sub = `¡Que disfrutes tu entrenamiento de hoy, ${nombre}! Recordá que tu pase es solo por hoy — mañana tenés que renovar.`;
  } else {
    sub = `¡Buen entrenamiento, ${nombre}! 💪`;
  }
  document.getElementById('cksFbSub').textContent = sub;

  feedback.classList.add('show');
  sonar(excede ? 'aviso' : 'exito');
  setTimeout(() => { feedback.classList.remove('show'); volverAIdle(); }, excede ? 3500 : 2200);
}

let categoriaSeleccionada = null;

function abrirPanelPago(data){
  document.getElementById('cksPago').style.display = 'block';

  const planRow = document.getElementById('cksPlanRow');
  const catBlock = document.getElementById('cksCategoriaBlock');
  const catRow = document.getElementById('cksCategoriaRow');
  planRow.innerHTML = '';

  planSeleccionado = (socioActual.plan === 'diario') ? 'diario' : 'mensual';
  categoriaSeleccionada = (socioActual.categoria in data.categorias) ? socioActual.categoria : 'funcional';

  function pintarCategorias(){
    catRow.innerHTML = '';
    Object.entries(data.categorias).forEach(([key, c]) => {
      const chip = document.createElement('div');
      chip.className = 'cks-chip' + (key === categoriaSeleccionada ? ' sel' : '');
      chip.innerHTML = `${c.label}<div class="p">$ ${Number(c.precio).toLocaleString('es-AR')}</div>`;
      chip.onclick = () => {
        categoriaSeleccionada = key;
        [...catRow.children].forEach(el => el.classList.remove('sel'));
        chip.classList.add('sel');
      };
      catRow.appendChild(chip);
    });
  }

  function pintarPlanes(){
    planRow.innerHTML = '';
    const opciones = [
      { key:'diario', label:'Diario', precio: data.precio_diario },
      { key:'mensual', label:'Mensual', precio: null },
    ];
    opciones.forEach(op => {
      const chip = document.createElement('div');
      chip.className = 'cks-chip' + (op.key === planSeleccionado ? ' sel' : '');
      chip.innerHTML = op.precio !== null
        ? `${op.label}<div class="p">$ ${Number(op.precio).toLocaleString('es-AR')}</div>`
        : `${op.label}<div class="p">según categoría</div>`;
      chip.onclick = () => {
        planSeleccionado = op.key;
        [...planRow.children].forEach(el => el.classList.remove('sel'));
        chip.classList.add('sel');
        catBlock.style.display = planSeleccionado === 'mensual' ? 'block' : 'none';
      };
      planRow.appendChild(chip);
    });
    catBlock.style.display = planSeleccionado === 'mensual' ? 'block' : 'none';
  }

  pintarPlanes();
  pintarCategorias();

  const metodoRow = document.getElementById('cksMetodoRow');
  metodoRow.innerHTML = '';
  metodoSeleccionado = 'efectivo';
  aliasPagoActual = data.alias_pago || '';
  Object.entries(data.metodos).forEach(([key, label]) => {
    const chip = document.createElement('div');
    chip.className = 'cks-chip' + (key === 'efectivo' ? ' sel' : '');
    chip.textContent = label;
    chip.onclick = () => {
      metodoSeleccionado = key;
      [...metodoRow.children].forEach(c => c.classList.remove('sel'));
      chip.classList.add('sel');
      if (key === 'transferencia') mostrarAliasModal();
    };
    metodoRow.appendChild(chip);
  });
}

function mostrarAliasModal(){
  if (!aliasPagoActual){
    mostrarError('No hay un alias de transferencia configurado. Cargalo en Configuración.');
    return;
  }
  document.getElementById('cksAliasValor').textContent = aliasPagoActual;
  document.getElementById('cksAliasModal').classList.add('show');
}
document.getElementById('cksAliasCerrar').addEventListener('click', () => {
  document.getElementById('cksAliasModal').classList.remove('show');
});

document.getElementById('cksCancelarPago').addEventListener('click', () => {
  document.getElementById('cksPago').style.display = 'none';
});

document.getElementById('cksConfirmarPago').addEventListener('click', async () => {
  try{
    const r = await fetch('checkin_standalone.php?accion=pagar', {
      method:'POST',
      headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:`csrf_token=${encodeURIComponent(CSRF)}&cliente_id=${socioActual.id}&plan=${encodeURIComponent(planSeleccionado)}&categoria=${encodeURIComponent(categoriaSeleccionada||'')}&metodo=${encodeURIComponent(metodoSeleccionado)}`
    });
    const data = await r.json();
    if (!data.ok){ mostrarError(data.error || 'No se pudo registrar el pago.'); return; }
    sonar('exito');
    mostrarBienvenida(data.nombre, false, data.plan);
  }catch(e){ mostrarError('Error de conexión al registrar el pago.'); }
});

document.getElementById('cksVolver').addEventListener('click', volverAIdle);

document.addEventListener('click', () => {
  if (vistaIdle.style.display !== 'none') dniInput.focus();
});
dniInput.focus();

if (DNI_INICIAL) buscar();
</script>

</body>
</html>
