<?php
/**
 * perfil_socio.php
 * ================
 * Ficha individual de un socio:
 *  - Editar datos personales
 *  - Renovar membresía (recalcula vencimiento automáticamente)
 *  - Ver historial de avisos enviados
 *  - Eliminar socio (solo admin)
 *
 * Todas las acciones validan CSRF y usan prepared statements.
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
$stmt->execute([$id]);
$cliente = $stmt->fetch();

if (!$cliente) {
    flash_set('error', 'El socio que buscás no existe o fue eliminado.');
    header('Location: clientes.php');
    exit;
}

$config = obtener_configuracion($pdo);
$wa_link_renovacion = null;

// ── ACCIONES POST ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $accion = $_POST['accion'] ?? '';

    // ── Eliminar socio (solo admin) ──────────────────────────
    if ($accion === 'eliminar') {
        require_role('admin');
        $pdo->prepare('DELETE FROM clientes WHERE id = ?')->execute([$id]);
        flash_set('success', "Socio \"{$cliente['nombre']}\" eliminado correctamente.");
        header('Location: clientes.php');
        exit;
    }

    // ── Actualizar datos personales ──────────────────────────
    if ($accion === 'actualizar') {
        $nombre   = trim($_POST['nombre'] ?? '');
        $dni      = preg_replace('/\D/', '', trim($_POST['dni'] ?? ''));
        $telefono = trim($_POST['telefono'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $dia_pago = $_POST['dia_pago'] ?? '';
        $notas    = trim($_POST['notas'] ?? '');
        $dias_asiste_sel = $_POST['dias_asiste'] ?? [];

        $errores = [];
        if ($nombre === '' || mb_strlen($nombre) < 2) $errores[] = 'El nombre es obligatorio.';
        if (!preg_match('/^\d{6,10}$/', $dni)) {
            $errores[] = 'El DNI debe tener entre 6 y 10 dígitos.';
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM clientes WHERE dni = ? AND id != ?');
            $stmt->execute([$dni, $id]);
            if ((int) $stmt->fetchColumn() > 0) $errores[] = 'Ya existe otro socio con ese DNI.';
        }
        if (!preg_match('/^[0-9]{8,15}$/', limpiar_telefono($telefono))) $errores[] = 'El teléfono no es válido.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errores[] = 'El email no es válido.';

        if (empty($errores)) {
            $dias_asiste_txt = !empty($dias_asiste_sel) ? implode(', ', $dias_asiste_sel) : null;
            $pdo->prepare("
                UPDATE clientes
                SET nombre=?, dni=?, telefono=?, email=?, dia_pago=?, dias_asiste=?, notas=?
                WHERE id=?
            ")->execute([
                $nombre,
                $dni,
                limpiar_telefono($telefono),
                $email ?: null,
                $dia_pago !== '' ? (int)$dia_pago : null,
                $dias_asiste_txt,
                $notas ?: null,
                $id,
            ]);
            flash_set('success', '✅ Datos actualizados correctamente.');
            header("Location: perfil_socio.php?id={$id}");
            exit;
        } else {
            flash_set('error', implode(' ', $errores));
        }
    }

    // ── Renovar membresía ─────────────────────────────────────
    if ($accion === 'renovar') {
        $plan = $_POST['plan'] ?? $cliente['plan'];
        if (!array_key_exists($plan, PLAN_DIAS)) {
            $plan = $cliente['plan'];
        }

        $categoria = $_POST['categoria'] ?? $cliente['categoria'] ?? null;
        if ($plan === 'mensual' && !array_key_exists($categoria, CATEGORIAS_MENSUAL)) {
            $categoria = 'funcional';
        }
        if ($plan !== 'mensual') {
            $categoria = null;
        }

        $metodo_pago = $_POST['metodo_pago'] ?? 'efectivo';
        if (!array_key_exists($metodo_pago, METODOS_PAGO)) $metodo_pago = 'efectivo';

        $nueva_fecha = calcular_vencimiento($plan, date('Y-m-d'));

        $pdo->prepare("
            UPDATE clientes
            SET plan=?, categoria=?, max_asistencias_semana=?, fecha_inicio=CURDATE(), fecha_vencimiento=?,
                estado='activo', ultimo_aviso=NULL, aviso_conteo=0
            WHERE id=?
        ")->execute([$plan, $categoria, max_asistencias_por_categoria($categoria), $nueva_fecha, $id]);

        registrar_pago($pdo, $id, 'renovacion', $plan, $config, $metodo_pago, $categoria);

        $msg_renovacion = render_mensaje(
            $config['msg_renovacion'] ?? '✅ Hola {nombre}! Tu membresía fue renovada hasta el {fecha}. ¡A entrenar! 💪',
            $cliente['nombre'],
            $nueva_fecha
        );

        $pdo->prepare("
            INSERT INTO avisos_log (cliente_id, tipo_aviso, mensaje)
            VALUES (?, 'renovacion', ?)
        ")->execute([$id, $msg_renovacion]);

        $wa_link_renovacion = wa_link($cliente['telefono'], $msg_renovacion);

        flash_set('success', "✅ Membresía renovada — {$plan}, vence el " . fecha_es($nueva_fecha) . '.');

        // Refrescar datos del cliente para mostrar los nuevos valores
        $stmt = $pdo->prepare('SELECT * FROM clientes WHERE id = ?');
        $stmt->execute([$id]);
        $cliente = $stmt->fetch();
    }
}

// ── Historial de avisos ─────────────────────────────────────
$stmt = $pdo->prepare('SELECT * FROM avisos_log WHERE cliente_id = ? ORDER BY fecha_envio DESC LIMIT 15');
$stmt->execute([$id]);
$historial = $stmt->fetchAll();

// ── Cálculos de estado para mostrar ─────────────────────────
$dias_diff = dias_entre($cliente['fecha_vencimiento'], date('Y-m-d')); // positivo = vencido hace X días
switch ($cliente['estado']) {
    case 'vencido':
        $badge = 'badge-red';
        $estado_txt = $dias_diff === 0 ? 'Venció hoy' : "Vencido hace {$dias_diff} día(s)";
        $border = 'red';
        break;
    case 'por_vencer':
        $badge = 'badge-yellow';
        $estado_txt = 'Vence en ' . abs($dias_diff) . ' día(s)';
        $border = 'yellow';
        break;
    default:
        $badge = 'badge-green';
        $estado_txt = abs($dias_diff) . ' día(s) restantes';
        $border = 'green';
}

$dias_semana = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
$dias_asiste_actuales = $cliente['dias_asiste'] ? explode(', ', $cliente['dias_asiste']) : [];

// Mensaje de contacto rápido según estado
if ($cliente['estado'] === 'vencido') {
    $msg_contacto = render_mensaje($config['msg_vencido'] ?? '', $cliente['nombre']);
} elseif ($cliente['estado'] === 'por_vencer') {
    $msg_contacto = render_mensaje($config['msg_por_vencer'] ?? '', $cliente['nombre']);
} else {
    $msg_contacto = "Hola " . primer_nombre($cliente['nombre']) . " 👋 ¿Cómo va todo? Cualquier cosa que necesites, escribinos. 💪";
}
$wa_link_contacto = wa_link($cliente['telefono'], $msg_contacto);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — <?= e($cliente['nombre']) ?></title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('clientes'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">👤 <?= e($cliente['nombre']) ?></div>
        <div class="topbar-sub"><a href="clientes.php" style="color:var(--muted)">← Volver al listado</a></div>
      </div>
      <div class="topbar-right">
        <span class="badge <?= $badge ?>"><span class="badge-dot"></span><?= $estado_txt ?></span>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <?php if ($wa_link_renovacion): ?>
        <div class="alert alert-success" style="justify-content:space-between">
          <span>✅ Membresía renovada correctamente.</span>
          <a href="<?= $wa_link_renovacion ?>" target="_blank" class="btn btn-wa btn-sm">📲 Avisar por WhatsApp</a>
        </div>
      <?php endif; ?>

      <div class="grid-2-wide mb-3">

        <!-- COLUMNA IZQUIERDA -->
        <div style="display:flex;flex-direction:column;gap:1.25rem">

          <!-- DATOS PERSONALES -->
          <div class="card">
            <div class="card-title">✏️ Datos del socio</div>
            <form method="POST">
              <?= csrf_field() ?>
              <input type="hidden" name="accion" value="actualizar">

              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label">Nombre completo</label>
                  <input class="form-input" type="text" name="nombre" required value="<?= e($cliente['nombre']) ?>">
                </div>
                <div class="form-group">
                  <label class="form-label">DNI</label>
                  <input class="form-input" type="text" name="dni" required inputmode="numeric" value="<?= e($cliente['dni'] ?? '') ?>">
                </div>
              </div>

              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label">Teléfono (WhatsApp)</label>
                  <input class="form-input" type="text" name="telefono" required value="<?= e($cliente['telefono']) ?>">
                </div>
                <div class="form-group">
                  <label class="form-label">Email</label>
                  <input class="form-input" type="email" name="email" value="<?= e($cliente['email'] ?? '') ?>">
                </div>
              </div>

              <div class="form-grid">
                <div class="form-group">
                  <label class="form-label">Día de pago habitual</label>
                  <input class="form-input" type="number" name="dia_pago" min="1" max="31" value="<?= e((string)($cliente['dia_pago'] ?? '')) ?>">
                </div>
              </div>

              <div class="form-group">
                <label class="form-label">Días que asiste</label>
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                  <?php foreach ($dias_semana as $d): ?>
                    <label style="display:flex;align-items:center;gap:.35rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.45rem .75rem;cursor:pointer;font-size:.78rem">
                      <input type="checkbox" name="dias_asiste[]" value="<?= $d ?>"
                             <?= in_array($d, $dias_asiste_actuales, true) ? 'checked' : '' ?>>
                      <?= $d ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <div class="form-group">
                <label class="form-label">Notas</label>
                <textarea class="form-input" name="notas" rows="3"><?= e($cliente['notas'] ?? '') ?></textarea>
              </div>

              <button class="btn btn-primary" type="submit">💾 Guardar cambios</button>
            </form>
          </div>

          <!-- HISTORIAL DE AVISOS -->
          <div class="card">
            <div class="card-title">📋 Historial de avisos</div>
            <?php if (empty($historial)): ?>
              <div class="empty-state" style="padding:1.5rem">
                <div class="icon">📭</div>
                <div class="text-sm">Todavía no se enviaron avisos a este socio.</div>
              </div>
            <?php else: ?>
              <table>
                <thead><tr><th>Tipo</th><th>Mensaje</th><th>Fecha</th></tr></thead>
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
                    <td><span class="badge <?= $tipo_badge ?>"><span class="badge-dot"></span><?= $tipo_label ?></span></td>
                    <td style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($h['mensaje']) ?></td>
                    <td><?= fecha_es($h['fecha_envio'], 'd/m/Y H:i') ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>

        </div>

        <!-- COLUMNA DERECHA -->
        <div style="display:flex;flex-direction:column;gap:1.25rem">

          <!-- ESTADO DE MEMBRESÍA -->
          <div class="card">
            <div class="card-title">📦 Membresía</div>
            <div class="socio-row border-<?= $border ?>" style="margin-bottom:1rem">
              <div class="avatar-circle" style="width:46px;height:46px;font-size:1.1rem"><?= e(mb_substr($cliente['nombre'],0,1)) ?></div>
              <div style="flex:1">
                <div style="font-weight:700"><?= ucfirst($cliente['plan']) ?><?= $cliente['plan']==='mensual' ? ' — ' . (CATEGORIAS_MENSUAL[$cliente['categoria']] ?? 'Sin categoría') : '' ?></div>
                <div class="text-xs text-muted">Vence el <?= fecha_es($cliente['fecha_vencimiento']) ?></div>
              </div>
            </div>
            <div class="text-xs text-muted mb-1">DNI: <?= e($cliente['dni'] ?? '—') ?></div>
            <div class="text-xs text-muted mb-1">Inicio: <?= fecha_es($cliente['fecha_inicio']) ?></div>
            <div class="text-xs text-muted mb-2">Registrado: <?= fecha_es($cliente['fecha_registro'], 'd/m/Y H:i') ?></div>

            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
              <a href="<?= $wa_link_contacto ?>" target="_blank" class="btn btn-wa" style="flex:1">📲 WhatsApp</a>
              <a href="checkin_standalone.php?dni=<?= e($cliente['dni'] ?? '') ?>" class="btn btn-outline" style="flex:1">🚪 Check-in</a>
            </div>
            <div style="margin-top:.5rem">
              <a href="rutinas.php?cliente_id=<?= (int) $id ?>" class="btn btn-outline" style="width:100%">🏋️ Ver rutinas de este socio</a>
            </div>
          </div>

          <!-- RENOVAR -->
          <div class="card">
            <div class="card-title">🔄 Renovar membresía</div>
            <p class="text-sm text-muted mb-2">La nueva fecha se calcula desde hoy, según el plan elegido.</p>
            <form method="POST">
              <?= csrf_field() ?>
              <input type="hidden" name="accion" value="renovar">
              <div class="form-group">
                <select class="form-input" name="plan" id="renovarPlan">
                  <?php foreach (PLAN_LABELS as $key => $label): ?>
                    <option value="<?= $key ?>" <?= $cliente['plan']===$key?'selected':'' ?>><?= $label ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group" id="renovarCategoriaWrap" style="<?= $cliente['plan']!=='mensual'?'display:none':'' ?>">
                <label class="form-label">Categoría</label>
                <select class="form-input" name="categoria">
                  <?php foreach (CATEGORIAS_MENSUAL as $key => $label): ?>
                    <option value="<?= $key ?>" <?= ($cliente['categoria']??'')===$key?'selected':'' ?>><?= $label ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Método de pago</label>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                  <?php foreach (METODOS_PAGO as $key => $label): ?>
                    <label style="flex:1;min-width:90px;display:flex;align-items:center;justify-content:center;gap:.35rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.5rem;cursor:pointer;font-size:.75rem;text-align:center">
                      <input type="radio" name="metodo_pago" value="<?= $key ?>" <?= $key==='efectivo'?'checked':'' ?>>
                      <?= $label ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
              <button class="btn btn-primary btn-full" type="submit">🔄 Renovar ahora</button>
            </form>
            <script>
              document.getElementById('renovarPlan').addEventListener('change', function() {
                document.getElementById('renovarCategoriaWrap').style.display = this.value === 'mensual' ? '' : 'none';
              });
            </script>
          </div>

          <?php if (is_admin()): ?>
          <!-- ZONA PELIGROSA -->
          <div class="card" style="border-color:rgba(255,68,88,.25)">
            <div class="card-title" style="color:var(--red)">⚠️ Zona de peligro</div>
            <p class="text-sm text-muted mb-2">Eliminar este socio borra también su historial de avisos. No se puede deshacer.</p>
            <button type="button" class="btn btn-danger btn-full" onclick="document.getElementById('modalEliminar').classList.add('open')">
              🗑 Eliminar socio
            </button>
          </div>
          <?php endif; ?>

        </div>
      </div>

    </div>
  </div>
</div>

<?php if (is_admin()): ?>
<!-- MODAL: confirmar eliminación -->
<div class="modal-overlay" id="modalEliminar">
  <div class="modal-box">
    <div class="modal-icon">🗑️</div>
    <div class="modal-title">¿Eliminar a <?= e($cliente['nombre']) ?>?</div>
    <div class="modal-text">Esta acción no se puede deshacer y borra también su historial de avisos.</div>
    <div class="modal-actions">
      <button class="btn btn-outline" onclick="document.getElementById('modalEliminar').classList.remove('open')">Cancelar</button>
      <form method="POST" style="display:inline">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="eliminar">
        <button type="submit" class="btn btn-danger">Sí, eliminar</button>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>
</body>
</html>
