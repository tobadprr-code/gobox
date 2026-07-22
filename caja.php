<?php
/**
 * caja.php
 * ========
 * Control de caja diario:
 *  - Apertura (saldo inicial)
 *  - Ingresos automáticos (altas/renovaciones desde "pagos")
 *  - Egresos e ingresos manuales (ventas, gastos)
 *  - Desglose por método de pago (efectivo/transferencia/tarjeta)
 *  - Cierre con conteo físico y diferencia
 *
 * Las acciones (abrir/agregar/cerrar/eliminar) solo se permiten
 * sobre el día de HOY. Días anteriores se ven en modo solo lectura
 * navegando con ?fecha=YYYY-MM-DD.
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$user = current_user();
$hoy  = date('Y-m-d');

// ── Fecha a visualizar ────────────────────────────────────────
$fecha = $_GET['fecha'] ?? $hoy;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || strtotime($fecha) === false) {
    $fecha = $hoy;
}
$es_hoy = ($fecha === $hoy);

// ── ACCIONES (solo sobre el día de hoy) ──────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'abrir') {
        if (caja_obtener($pdo, $hoy) === null) {
            $saldo_inicial = (float) str_replace(',', '.', $_POST['saldo_inicial'] ?? '0');
            caja_abrir($pdo, $hoy, $saldo_inicial, (int) $user['id']);
            flash_set('success', '✅ Caja abierta con saldo inicial de ' . formato_dinero($saldo_inicial) . '.');
        }
        header('Location: caja.php');
        exit;
    }

    if ($accion === 'agregar_movimiento') {
        $caja_hoy = caja_obtener($pdo, $hoy);
        if ($caja_hoy === null || $caja_hoy['estado'] !== 'abierta') {
            flash_set('error', '⚠ Tenés que abrir la caja antes de registrar movimientos.');
        } else {
            $tipo = $_POST['tipo'] ?? 'egreso';
            if (!in_array($tipo, ['ingreso', 'egreso'], true)) $tipo = 'egreso';

            $concepto = trim($_POST['concepto'] ?? '');
            $monto    = (float) str_replace(',', '.', $_POST['monto'] ?? '0');

            $metodo = $_POST['metodo_pago'] ?? 'efectivo';
            if (!array_key_exists($metodo, METODOS_PAGO)) $metodo = 'efectivo';

            if ($concepto === '' || $monto <= 0) {
                flash_set('error', '⚠ Completá el concepto y un monto mayor a 0.');
            } else {
                $pdo->prepare("INSERT INTO caja_movimientos (tipo, concepto, monto, metodo_pago, usuario_id) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$tipo, $concepto, $monto, $metodo, (int) $user['id']]);

                $emoji = $tipo === 'ingreso' ? '🟢' : '🔴';
                flash_set('success', "{$emoji} Movimiento registrado: " . e($concepto) . ' — ' . formato_dinero($monto));
            }
        }
        header('Location: caja.php');
        exit;
    }

    if ($accion === 'eliminar_movimiento') {
        $caja_hoy = caja_obtener($pdo, $hoy);
        if ($caja_hoy && $caja_hoy['estado'] === 'abierta') {
            $mov_id = (int) ($_POST['mov_id'] ?? 0);
            $pdo->prepare("DELETE FROM caja_movimientos WHERE id = ? AND DATE(fecha) = ?")
                ->execute([$mov_id, $hoy]);
            flash_set('success', '🗑 Movimiento eliminado.');
        }
        header('Location: caja.php');
        exit;
    }

    if ($accion === 'cerrar') {
        $caja_hoy = caja_obtener($pdo, $hoy);
        if ($caja_hoy && $caja_hoy['estado'] === 'abierta') {
            $resumen = caja_resumen_dia($pdo, $hoy);
            $saldo_esperado = (float) $caja_hoy['saldo_inicial']
                + $resumen['ingresos']['efectivo']
                - $resumen['egresos']['efectivo'];

            $saldo_final_real = (float) str_replace(',', '.', $_POST['saldo_final_real'] ?? '0');
            $notas = trim($_POST['notas'] ?? '');

            caja_cerrar($pdo, (int) $caja_hoy['id'], $saldo_esperado, $saldo_final_real, (int) $user['id'], $notas ?: null);

            $diferencia = round($saldo_final_real - $saldo_esperado, 2);
            if (abs($diferencia) < 0.01) {
                flash_set('success', '✅ Caja cerrada — ¡cuadra perfecto!');
            } elseif ($diferencia > 0) {
                flash_set('warning', '⚠ Caja cerrada — sobran ' . formato_dinero($diferencia) . ' respecto a lo esperado.');
            } else {
                flash_set('warning', '⚠ Caja cerrada — faltan ' . formato_dinero(abs($diferencia)) . ' respecto a lo esperado.');
            }
        }
        header('Location: caja.php');
        exit;
    }
}

// ── Datos para mostrar ────────────────────────────────────────
$caja_dia = caja_obtener($pdo, $fecha);
$resumen  = caja_resumen_dia($pdo, $fecha);

$saldo_esperado_efectivo = null;
if ($caja_dia !== null) {
    $saldo_esperado_efectivo = (float) $caja_dia['saldo_inicial']
        + $resumen['ingresos']['efectivo']
        - $resumen['egresos']['efectivo'];
}

$saldo_sugerido    = caja_saldo_sugerido($pdo);
$fecha_anterior    = date('Y-m-d', strtotime($fecha . ' -1 day'));
$fecha_siguiente   = date('Y-m-d', strtotime($fecha . ' +1 day'));
$ingresos_no_efvo  = $resumen['ingresos']['transferencia'] + $resumen['ingresos']['tarjeta'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Caja</title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('caja'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">💰 Control de Caja</div>
        <div class="topbar-sub">
          <?= $es_hoy ? 'Hoy · ' : '' ?><?= ucfirst(date('l', strtotime($fecha))) ?> <?= fecha_es($fecha) ?>
          <?php if ($caja_dia): ?>
            · <span class="badge <?= $caja_dia['estado']==='abierta' ? 'badge-green' : 'badge-purple' ?>">
                <span class="badge-dot"></span><?= $caja_dia['estado']==='abierta' ? 'Abierta' : 'Cerrada' ?>
              </span>
          <?php else: ?>
            · <span class="badge badge-yellow"><span class="badge-dot"></span>Sin abrir</span>
          <?php endif; ?>
        </div>
      </div>
      <div class="topbar-right">
        <a href="caja.php?fecha=<?= $fecha_anterior ?>" class="btn btn-outline btn-sm">‹ Día anterior</a>
        <?php if (!$es_hoy): ?>
          <a href="caja.php?fecha=<?= $fecha_siguiente ?>" class="btn btn-outline btn-sm">Día siguiente ›</a>
          <a href="caja.php" class="btn btn-primary btn-sm">Hoy</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <!-- STATS -->
      <div class="stats-grid mb-4">
        <div class="stat-card white">
          <div class="stat-icon">🏦</div>
          <div class="stat-num" style="font-size:1.5rem"><?= $caja_dia ? formato_dinero((float)$caja_dia['saldo_inicial']) : '—' ?></div>
          <div class="stat-label">Saldo inicial</div>
        </div>
        <div class="stat-card green">
          <div class="stat-icon">💵</div>
          <div class="stat-num" style="font-size:1.5rem"><?= formato_dinero($resumen['ingresos']['efectivo']) ?></div>
          <div class="stat-label">Ingresos efectivo</div>
        </div>
        <div class="stat-card purple">
          <div class="stat-icon">🏦</div>
          <div class="stat-num" style="font-size:1.5rem"><?= formato_dinero($ingresos_no_efvo) ?></div>
          <div class="stat-label">Transferencia + Tarjeta</div>
        </div>
        <div class="stat-card red">
          <div class="stat-icon">📤</div>
          <div class="stat-num" style="font-size:1.5rem"><?= formato_dinero($resumen['egresos_total']) ?></div>
          <div class="stat-label">Egresos</div>
        </div>
      </div>

      <?php if ($caja_dia === null): ?>

        <!-- ═══ SIN ABRIR ═══ -->
        <?php if ($es_hoy): ?>
        <div class="card" style="max-width:480px">
          <div class="card-title">🔓 Abrir caja de hoy</div>
          <p class="text-sm text-muted mb-2">
            Ingresá el efectivo con el que arrancás el día (normalmente, lo que quedó ayer al cerrar).
          </p>
          <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="abrir">
            <div class="form-group">
              <label class="form-label">Saldo inicial en efectivo</label>
              <input class="form-input" type="text" name="saldo_inicial" value="<?= number_format($saldo_sugerido, 2, '.', '') ?>" placeholder="0.00">
              <div class="form-help">Sugerido según el último cierre: <?= formato_dinero($saldo_sugerido) ?></div>
            </div>
            <button class="btn btn-primary btn-full btn-lg" type="submit">🔓 Abrir caja</button>
          </form>
        </div>
        <?php else: ?>
        <div class="card empty-state">
          <div class="icon">📭</div>
          <div class="title">No hay registro de caja para este día</div>
          <div class="text-sm">No se abrió formalmente la caja, pero podés ver los movimientos automáticos de abajo.</div>
        </div>
        <?php endif; ?>

      <?php else: ?>

        <!-- ═══ SALDO ESPERADO ═══ -->
        <div class="card mb-3" style="border-left:3px solid var(--primary)">
          <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem">
            <div>
              <div class="text-xs text-muted" style="text-transform:uppercase;letter-spacing:1px">Saldo esperado en efectivo</div>
              <div style="font-size:1.8rem;font-weight:900;color:var(--primary)"><?= formato_dinero($saldo_esperado_efectivo) ?></div>
              <div class="text-xs text-muted">Inicial + ingresos efectivo − egresos efectivo</div>
            </div>
            <?php if ($caja_dia['estado'] === 'cerrada'): ?>
              <?php
                $dif = (float) $caja_dia['diferencia'];
                if (abs($dif) < 0.01) { $dif_cls='badge-green'; $dif_txt='✅ Cuadra perfecto'; }
                elseif ($dif > 0)     { $dif_cls='badge-yellow'; $dif_txt='Sobran ' . formato_dinero($dif); }
                else                  { $dif_cls='badge-red'; $dif_txt='Faltan ' . formato_dinero(abs($dif)); }
              ?>
              <div style="text-align:right">
                <div class="text-xs text-muted" style="text-transform:uppercase;letter-spacing:1px">Cierre real</div>
                <div style="font-size:1.4rem;font-weight:800"><?= formato_dinero((float)$caja_dia['saldo_final_real']) ?></div>
                <span class="badge <?= $dif_cls ?>"><span class="badge-dot"></span><?= $dif_txt ?></span>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($caja_dia['estado'] === 'abierta' && $es_hoy): ?>
        <div class="grid-2 mb-3">

          <!-- AGREGAR MOVIMIENTO -->
          <div class="card">
            <div class="card-title">➕ Registrar movimiento manual</div>
            <form method="POST">
              <?= csrf_field() ?>
              <input type="hidden" name="accion" value="agregar_movimiento">

              <div class="form-group">
                <div style="display:flex;gap:.5rem">
                  <label style="flex:1;display:flex;align-items:center;justify-content:center;gap:.4rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.6rem;cursor:pointer;font-size:.82rem">
                    <input type="radio" name="tipo" value="ingreso" checked> 🟢 Ingreso
                  </label>
                  <label style="flex:1;display:flex;align-items:center;justify-content:center;gap:.4rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.6rem;cursor:pointer;font-size:.82rem">
                    <input type="radio" name="tipo" value="egreso"> 🔴 Egreso
                  </label>
                </div>
              </div>

              <div class="form-group">
                <label class="form-label">Concepto</label>
                <input class="form-input" type="text" name="concepto" placeholder="Ej: Venta de proteína / Pago de luz" required>
              </div>

              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label">Monto</label>
                  <input class="form-input" type="text" name="monto" placeholder="0.00" required>
                </div>
                <div class="form-group">
                  <label class="form-label">Método</label>
                  <select class="form-input" name="metodo_pago">
                    <?php foreach (METODOS_PAGO as $key => $label): ?>
                      <option value="<?= $key ?>"><?= $label ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>

              <button class="btn btn-primary btn-full" type="submit">💾 Registrar movimiento</button>
            </form>
          </div>

          <!-- CERRAR CAJA -->
          <div class="card">
            <div class="card-title">🔒 Cerrar caja del día</div>
            <p class="text-sm text-muted mb-2">
              Contá el efectivo físico en la caja y escribí el total. El sistema calcula
              la diferencia contra lo esperado (<?= formato_dinero($saldo_esperado_efectivo) ?>).
            </p>
            <form method="POST">
              <?= csrf_field() ?>
              <input type="hidden" name="accion" value="cerrar">
              <div class="form-group">
                <label class="form-label">Efectivo contado al cierre</label>
                <input class="form-input" type="text" name="saldo_final_real" placeholder="0.00" required>
              </div>
              <div class="form-group">
                <label class="form-label">Notas (opcional)</label>
                <textarea class="form-input" name="notas" rows="2" placeholder="Ej: faltante por vuelto, etc."></textarea>
              </div>
              <button class="btn btn-danger btn-full btn-lg" type="submit"
                      onclick="return confirm('¿Confirmás el cierre de caja? No vas a poder agregar más movimientos hoy.')">
                🔒 Cerrar caja
              </button>
            </form>
          </div>

        </div>
        <?php elseif ($caja_dia['estado'] === 'cerrada'): ?>
          <div class="alert alert-info mb-3">
            🔒 Esta caja ya está cerrada<?= $caja_dia['notas'] ? ' — Notas: ' . e($caja_dia['notas']) : '' ?>.
            <?php if ($caja_dia['fecha_cierre']): ?>
              Cerrada el <?= fecha_es($caja_dia['fecha_cierre'], 'd/m/Y H:i') ?>.
            <?php endif; ?>
          </div>
        <?php endif; ?>

      <?php endif; ?>

      <!-- DESGLOSE POR MÉTODO -->
      <div class="card mb-3">
        <div class="card-title">📊 Desglose por método de pago</div>
        <table>
          <thead><tr><th>Método</th><th>Ingresos</th><th>Egresos</th><th>Neto</th></tr></thead>
          <tbody>
          <?php foreach (METODOS_PAGO_LISTA as $m): ?>
            <tr>
              <td style="font-weight:600;color:var(--text)"><?= METODOS_PAGO[$m] ?></td>
              <td style="color:var(--primary)"><?= formato_dinero($resumen['ingresos'][$m]) ?></td>
              <td style="color:var(--red)"><?= formato_dinero($resumen['egresos'][$m]) ?></td>
              <td style="font-weight:700"><?= formato_dinero($resumen['ingresos'][$m] - $resumen['egresos'][$m]) ?></td>
            </tr>
          <?php endforeach; ?>
          <tr style="border-top:2px solid var(--border)">
            <td style="font-weight:800;color:var(--text)">Total</td>
            <td style="font-weight:800;color:var(--primary)"><?= formato_dinero($resumen['ingresos_total']) ?></td>
            <td style="font-weight:800;color:var(--red)"><?= formato_dinero($resumen['egresos_total']) ?></td>
            <td style="font-weight:800"><?= formato_dinero($resumen['ingresos_total'] - $resumen['egresos_total']) ?></td>
          </tr>
          </tbody>
        </table>
      </div>

      <!-- MOVIMIENTOS DEL DÍA -->
      <div class="table-wrap">
        <div class="table-header">
          <div class="card-title" style="margin-bottom:0">📋 Movimientos del día (<?= count($resumen['movimientos']) ?>)</div>
        </div>

        <?php if (empty($resumen['movimientos'])): ?>
          <div class="empty-state">
            <div class="icon">📭</div>
            <div class="text-sm">Todavía no hay movimientos registrados este día.</div>
          </div>
        <?php else: ?>
        <table>
          <thead><tr><th>Hora</th><th>Tipo</th><th>Concepto</th><th>Método</th><th>Monto</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($resumen['movimientos'] as $m): ?>
            <tr>
              <td><?= fecha_es($m['fecha'], 'H:i') ?></td>
              <td>
                <span class="badge <?= $m['tipo']==='ingreso' ? 'badge-green' : 'badge-red' ?>">
                  <span class="badge-dot"></span><?= $m['tipo']==='ingreso' ? 'Ingreso' : 'Egreso' ?>
                </span>
              </td>
              <td style="color:var(--text)">
                <?php if (!empty($m['cliente_id'])): ?>
                  <a href="perfil_socio.php?id=<?= $m['cliente_id'] ?>"><?= e($m['concepto']) ?></a>
                <?php else: ?>
                  <?= e($m['concepto']) ?>
                <?php endif; ?>
              </td>
              <td><?= METODOS_PAGO[$m['metodo_pago']] ?? $m['metodo_pago'] ?></td>
              <td style="font-weight:700;color:<?= $m['tipo']==='ingreso' ? 'var(--primary)' : 'var(--red)' ?>">
                <?= $m['tipo']==='ingreso' ? '+' : '-' ?> <?= formato_dinero((float)$m['monto']) ?>
              </td>
              <td>
                <?php if (empty($m['cliente_id']) && $es_hoy && $caja_dia && $caja_dia['estado']==='abierta'): ?>
                  <form method="POST" onsubmit="return confirm('¿Eliminar este movimiento?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="accion" value="eliminar_movimiento">
                    <input type="hidden" name="mov_id" value="<?= $m['id'] ?? '' ?>">
                    <button class="btn btn-ghost btn-sm" type="submit">🗑</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>

    </div>
  </div>
</div>
</body>
</html>
