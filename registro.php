<?php
/**
 * registro.php
 * ============
 * Alta de un nuevo socio.
 *
 * - Valida los datos en el servidor (nunca confiar solo en el HTML)
 * - Calcula automáticamente la fecha de vencimiento según el plan
 * - Usa prepared statements para el INSERT
 * - Protección CSRF
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

$config = obtener_configuracion($pdo);
$precios = obtener_precios_planes($config);

$errores = [];
$datos = [
    'nombre'       => '',
    'dni'          => '',
    'telefono'     => '',
    'email'        => '',
    'plan'         => 'mensual',
    'categoria'    => 'funcional',
    'dia_pago'     => '',
    'fecha_inicio' => date('Y-m-d'),
    'notas'        => '',
    'metodo_pago'  => 'efectivo',
];
$dias_asiste_sel = [];

$dias_semana = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $datos['nombre']       = trim($_POST['nombre'] ?? '');
    $datos['dni']          = preg_replace('/\D/', '', trim($_POST['dni'] ?? ''));
    $datos['telefono']     = trim($_POST['telefono'] ?? '');
    $datos['email']        = trim($_POST['email'] ?? '');
    $datos['plan']         = $_POST['plan'] ?? 'mensual';
    $datos['categoria']    = $_POST['categoria'] ?? '';
    $datos['dia_pago']     = $_POST['dia_pago'] ?? '';
    $datos['fecha_inicio'] = $_POST['fecha_inicio'] ?? date('Y-m-d');
    $datos['notas']        = trim($_POST['notas'] ?? '');
    $datos['metodo_pago']  = $_POST['metodo_pago'] ?? 'efectivo';
    $dias_asiste_sel       = $_POST['dias_asiste'] ?? [];

    if (!array_key_exists($datos['metodo_pago'], METODOS_PAGO)) {
        $datos['metodo_pago'] = 'efectivo';
    }

    // ── Validaciones ──────────────────────────────────────────
    if ($datos['nombre'] === '' || mb_strlen($datos['nombre']) < 2) {
        $errores['nombre'] = 'Ingresá el nombre completo del socio.';
    }

    if (!preg_match('/^\d{6,10}$/', $datos['dni'])) {
        $errores['dni'] = 'Ingresá un DNI válido (solo números, entre 6 y 10 dígitos).';
    } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM clientes WHERE dni = ?');
        $stmt->execute([$datos['dni']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errores['dni'] = 'Ya existe un socio registrado con ese DNI.';
        }
    }

    if ($datos['telefono'] === '' || !preg_match('/^[0-9]{8,15}$/', limpiar_telefono($datos['telefono']))) {
        $errores['telefono'] = 'Ingresá un teléfono válido (solo números, con código de país, ej: 5493764123456).';
    }

    if ($datos['email'] !== '' && !filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
        $errores['email'] = 'El email no tiene un formato válido.';
    }

    if (!array_key_exists($datos['plan'], PLAN_DIAS)) {
        $errores['plan'] = 'Seleccioná un plan válido.';
    }

    if ($datos['plan'] === 'mensual' && !array_key_exists($datos['categoria'], CATEGORIAS_MENSUAL)) {
        $errores['categoria'] = 'Seleccioná una categoría para el plan mensual.';
    }
    if ($datos['plan'] !== 'mensual') {
        $datos['categoria'] = null;
    }

    if ($datos['dia_pago'] !== '' && (!ctype_digit((string)$datos['dia_pago']) || $datos['dia_pago'] < 1 || $datos['dia_pago'] > 31)) {
        $errores['dia_pago'] = 'El día de pago debe ser un número entre 1 y 31.';
    }

    $fecha_inicio_ts = strtotime($datos['fecha_inicio']);
    if ($fecha_inicio_ts === false) {
        $errores['fecha_inicio'] = 'La fecha de inicio no es válida.';
    }

    // ── Si todo OK, insertar ─────────────────────────────────
    if (empty($errores)) {
        $fecha_vencimiento = calcular_vencimiento($datos['plan'], $datos['fecha_inicio']);
        $dias_asiste_txt   = !empty($dias_asiste_sel) ? implode(', ', $dias_asiste_sel) : null;

        $stmt = $pdo->prepare("
            INSERT INTO clientes
                (nombre, dni, telefono, email, plan, categoria, dias_asiste, dia_pago, max_asistencias_semana,
                 fecha_inicio, fecha_vencimiento, estado, notas, fecha_registro)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activo', ?, NOW())
        ");
        $stmt->execute([
            $datos['nombre'],
            $datos['dni'],
            limpiar_telefono($datos['telefono']),
            $datos['email'] ?: null,
            $datos['plan'],
            $datos['categoria'],
            $dias_asiste_txt,
            $datos['dia_pago'] !== '' ? (int)$datos['dia_pago'] : null,
            max_asistencias_por_categoria($datos['categoria']),
            $datos['fecha_inicio'],
            $fecha_vencimiento,
            $datos['notas'] ?: null,
        ]);

        $nuevo_id = $pdo->lastInsertId();

        registrar_pago($pdo, (int) $nuevo_id, 'alta', $datos['plan'], $config, $datos['metodo_pago'], $datos['categoria']);

        flash_set('success', "✅ Socio \"{$datos['nombre']}\" registrado correctamente. Vence el " . fecha_es($fecha_vencimiento) . '.');
        header("Location: perfil_socio.php?id={$nuevo_id}");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Nuevo Socio</title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('registro'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">➕ Nuevo socio</div>
        <div class="topbar-sub">La fecha de vencimiento se calcula automáticamente según el plan</div>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <?php if (!empty($errores)): ?>
        <div class="alert alert-error">⚠ Revisá los campos marcados en rojo.</div>
      <?php endif; ?>

      <form method="POST">
        <?= csrf_field() ?>

        <div class="grid-2-wide">

          <!-- DATOS PERSONALES -->
          <div class="card">
            <div class="card-title">👤 Datos del socio</div>

            <div class="form-grid">
              <div class="form-group">
                <label class="form-label">Nombre completo *</label>
                <input class="form-input" type="text" name="nombre" required
                       placeholder="Ej: Juan Pérez" value="<?= e($datos['nombre']) ?>">
                <?php if (isset($errores['nombre'])): ?><div class="form-error"><?= e($errores['nombre']) ?></div><?php endif; ?>
              </div>
              <div class="form-group">
                <label class="form-label">DNI *</label>
                <input class="form-input" type="text" name="dni" required inputmode="numeric"
                       placeholder="30123456" value="<?= e($datos['dni']) ?>">
                <div class="form-help">Se usa para buscar al socio en Check-in.</div>
                <?php if (isset($errores['dni'])): ?><div class="form-error"><?= e($errores['dni']) ?></div><?php endif; ?>
              </div>
            </div>

            <div class="form-grid">
              <div class="form-group">
                <label class="form-label">Teléfono (WhatsApp) *</label>
                <input class="form-input" type="text" name="telefono" required
                       placeholder="5493764123456" value="<?= e($datos['telefono']) ?>">
                <div class="form-help">Código de país + área + número, sin espacios ni guiones.</div>
                <?php if (isset($errores['telefono'])): ?><div class="form-error"><?= e($errores['telefono']) ?></div><?php endif; ?>
              </div>
              <div class="form-group">
                <label class="form-label">Email (opcional)</label>
                <input class="form-input" type="email" name="email"
                       placeholder="socio@email.com" value="<?= e($datos['email']) ?>">
                <?php if (isset($errores['email'])): ?><div class="form-error"><?= e($errores['email']) ?></div><?php endif; ?>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Días que asiste (opcional)</label>
              <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                <?php foreach ($dias_semana as $d): ?>
                  <label style="display:flex;align-items:center;gap:.35rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.45rem .75rem;cursor:pointer;font-size:.78rem">
                    <input type="checkbox" name="dias_asiste[]" value="<?= $d ?>"
                           <?= in_array($d, $dias_asiste_sel, true) ? 'checked' : '' ?>>
                    <?= $d ?>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Notas (opcional)</label>
              <textarea class="form-input" name="notas" rows="3" placeholder="Ej: lesión en rodilla, objetivo, etc."><?= e($datos['notas']) ?></textarea>
            </div>
          </div>

          <!-- PLAN Y MEMBRESÍA -->
          <div class="card">
            <div class="card-title">📦 Plan y membresía</div>

            <div class="form-group">
              <label class="form-label">Plan *</label>
              <select class="form-input" name="plan" id="selectPlan">
                <?php foreach (PLAN_LABELS as $key => $label): ?>
                  <option value="<?= $key ?>" <?= $datos['plan']===$key?'selected':'' ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errores['plan'])): ?><div class="form-error"><?= e($errores['plan']) ?></div><?php endif; ?>
            </div>

            <div class="form-group" id="categoriaWrap" style="<?= $datos['plan']!=='mensual'?'display:none':'' ?>">
              <label class="form-label">Categoría (plan mensual) *</label>
              <select class="form-input" name="categoria" id="selectCategoria">
                <?php foreach (CATEGORIAS_MENSUAL as $key => $label): ?>
                  <option value="<?= $key ?>" <?= ($datos['categoria']??'')===$key?'selected':'' ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errores['categoria'])): ?><div class="form-error"><?= e($errores['categoria']) ?></div><?php endif; ?>
              <div class="form-help">Precio: <strong id="precioPlan" style="color:var(--primary)"><?= e(formato_dinero($precios[$datos['categoria'] ?: 'funcional'] ?? 0)) ?></strong></div>
            </div>
            <div class="form-help" id="precioDiarioHelp" style="<?= $datos['plan']==='mensual'?'display:none':'';?>margin:-.75rem 0 1.25rem">Precio: <strong style="color:var(--primary)"><?= e(formato_dinero($precios['diario'] ?? 0)) ?></strong></div>

            <div class="form-group">
              <label class="form-label">Método de pago *</label>
              <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <?php foreach (METODOS_PAGO as $key => $label): ?>
                  <label style="flex:1;min-width:100px;display:flex;align-items:center;justify-content:center;gap:.4rem;background:var(--surface2);border:1px solid var(--border);border-radius:8px;padding:.55rem .5rem;cursor:pointer;font-size:.78rem;text-align:center">
                    <input type="radio" name="metodo_pago" value="<?= $key ?>" <?= $datos['metodo_pago']===$key?'checked':'' ?>>
                    <?= $label ?>
                  </label>
                <?php endforeach; ?>
              </div>
              <div class="form-help">Esto se registra en Caja como un ingreso del día.</div>
            </div>

            <div class="form-group">
              <label class="form-label">Fecha de inicio *</label>
              <input class="form-input" type="date" name="fecha_inicio" required
                     value="<?= e($datos['fecha_inicio']) ?>">
              <div class="form-help">El vencimiento se calcula sumando la duración del plan a esta fecha.</div>
              <?php if (isset($errores['fecha_inicio'])): ?><div class="form-error"><?= e($errores['fecha_inicio']) ?></div><?php endif; ?>
            </div>

            <div class="form-group">
              <label class="form-label">Día de pago habitual (opcional)</label>
              <input class="form-input" type="number" name="dia_pago" min="1" max="31"
                     placeholder="Ej: 5" value="<?= e((string)$datos['dia_pago']) ?>">
              <div class="form-help">Día del mes en que el socio suele abonar.</div>
              <?php if (isset($errores['dia_pago'])): ?><div class="form-error"><?= e($errores['dia_pago']) ?></div><?php endif; ?>
            </div>

            <div class="alert alert-info" style="margin-top:1.5rem">
              💡 El socio queda registrado con estado <strong>"Activo"</strong>. El motor de
              automatización se encargará de actualizar su estado cuando se acerque el vencimiento.
            </div>

            <button class="btn btn-primary btn-full btn-lg mt-2" type="submit">
              ✅ Registrar socio
            </button>
          </div>

        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Actualiza el precio mostrado y muestra/oculta la categoría según el plan
const PRECIOS_PLAN = <?= json_encode($precios) ?>;
const selectPlan = document.getElementById('selectPlan');
const selectCategoria = document.getElementById('selectCategoria');
const categoriaWrap = document.getElementById('categoriaWrap');
const precioDiarioHelp = document.getElementById('precioDiarioHelp');

function actualizarPrecio() {
  if (selectPlan.value === 'mensual') {
    categoriaWrap.style.display = '';
    precioDiarioHelp.style.display = 'none';
    const precio = PRECIOS_PLAN[selectCategoria.value] ?? 0;
    document.getElementById('precioPlan').textContent =
      '$ ' + precio.toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  } else {
    categoriaWrap.style.display = 'none';
    precioDiarioHelp.style.display = '';
  }
}
selectPlan.addEventListener('change', actualizarPrecio);
selectCategoria.addEventListener('change', actualizarPrecio);

</script>
</body>
</html>
