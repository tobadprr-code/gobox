<?php
/**
 * configuracion.php
 * =================
 * Configuración general del gimnasio: nombre, teléfono del dueño,
 * días de anticipación para avisos y plantillas de mensajes.
 *
 * Solo accesible para usuarios con rol "admin".
 */

require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/nav.php';

require_role('admin');

// ── Guardar configuración ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // Whitelist de claves permitidas — nunca insertamos claves arbitrarias
    $claves_permitidas = [
        'nombre_gym', 'telefono_dueno', 'dias_aviso', 'dias_gracia',
        'msg_vencido', 'msg_por_vencer', 'msg_renovacion',
        'precio_diario', 'precio_funcional', 'precio_musculacion_5', 'precio_musculacion_3', 'precio_combo',
        'alias_pago',
    ];

    $stmt = $pdo->prepare("
        INSERT INTO configuracion (clave, valor) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE valor = VALUES(valor)
    ");

    $precios_keys = ['precio_diario', 'precio_funcional', 'precio_musculacion_5', 'precio_musculacion_3', 'precio_combo'];

    foreach ($claves_permitidas as $clave) {
        if (isset($_POST[$clave])) {
            $valor = trim($_POST[$clave]);
            if (in_array($clave, $precios_keys, true)) {
                // Acepta "25000" o "25.000,50" → lo normaliza a "25000.50"
                $valor = str_replace('.', '', $valor);
                $valor = str_replace(',', '.', $valor);
                $valor = is_numeric($valor) ? number_format((float)$valor, 2, '.', '') : '0.00';
            }
            $stmt->execute([$clave, $valor]);
        }
    }

    flash_set('success', '✅ Configuración guardada correctamente.');
    header('Location: configuracion.php');
    exit;
}

$config = obtener_configuracion($pdo);
function cfg(string $key, array $config, string $default = ''): string
{
    return e($config[$key] ?? $default);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Configuración</title>
<link rel="stylesheet" href="css/premium.css">
</head>
<body>
<button class="mobile-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
<div class="app-layout">
  <?php navBar('config'); ?>

  <div class="main-content">
    <div class="topbar">
      <div class="topbar-left">
        <div class="topbar-title">⚙️ Configuración</div>
        <div class="topbar-sub">Personalizá el sistema para tu gimnasio</div>
      </div>
    </div>

    <div class="page">
      <?php flash_render(); ?>

      <form method="POST">
        <?= csrf_field() ?>
        <div class="grid-2 mb-3">

          <!-- INFO DEL GYM -->
          <div class="card">
            <div class="card-title">🏋️ Información del gym</div>

            <div class="form-group">
              <label class="form-label">Nombre del gimnasio</label>
              <input class="form-input" type="text" name="nombre_gym" value="<?= cfg('nombre_gym',$config) ?>" placeholder="PowerGym">
            </div>

            <div class="form-group">
              <label class="form-label">Teléfono del dueño (con código de país)</label>
              <input class="form-input" type="text" name="telefono_dueno" value="<?= cfg('telefono_dueno',$config) ?>" placeholder="5493764000000">
              <div class="form-help">Formato: 549 + código de área + número. Ej: 5493764123456</div>
            </div>

            <div class="form-group">
              <label class="form-label">Días de anticipación para avisar</label>
              <select class="form-input" name="dias_aviso">
                <?php foreach ([1,2,3,4,5,7] as $d): ?>
                  <option value="<?= $d ?>" <?= ($config['dias_aviso']??'3')==$d?'selected':'' ?>><?= $d ?> día<?= $d>1?'s':'' ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Días de gracia (pase sin pagar si está recién vencido)</label>
              <select class="form-input" name="dias_gracia">
                <?php foreach ([0,1,2,3,4,5] as $d): ?>
                  <option value="<?= $d ?>" <?= ($config['dias_gracia']??'3')==$d?'selected':'' ?>><?= $d ?> día<?= $d==1?'':'s' ?></option>
                <?php endforeach; ?>
              </select>
              <div class="form-help">En Check-in se permite hasta 2 pases de gracia por socio dentro de esta ventana.</div>
            </div>
          </div>

          <!-- PRECIOS -->
          <div class="card">
            <div class="card-title">💰 Precios por plan</div>
            <div class="text-xs text-muted mb-2">Se usan para calcular ingresos estimados, el resumen por período y la Caja.</div>
            <div class="form-group">
              <label class="form-label">Plan diario (1 día)</label>
              <input class="form-input" type="text" name="precio_diario" value="<?= cfg('precio_diario',$config,'0') ?>" placeholder="3000">
            </div>
            <div class="text-xs text-muted mb-2" style="margin-top:1.25rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em">Plan mensual — por categoría</div>
            <div class="form-group">
              <label class="form-label">🔥 Funcional</label>
              <input class="form-input" type="text" name="precio_funcional" value="<?= cfg('precio_funcional',$config,'0') ?>" placeholder="25000">
            </div>
            <div class="form-group">
              <label class="form-label">💪 Musculación (5 días)</label>
              <input class="form-input" type="text" name="precio_musculacion_5" value="<?= cfg('precio_musculacion_5',$config,'0') ?>" placeholder="28000">
            </div>
            <div class="form-group">
              <label class="form-label">🏋️ Musculación (3 días)</label>
              <input class="form-input" type="text" name="precio_musculacion_3" value="<?= cfg('precio_musculacion_3',$config,'0') ?>" placeholder="22000">
            </div>
            <div class="form-group">
              <label class="form-label">🎯 Combo (Funcional + Musculación)</label>
              <input class="form-input" type="text" name="precio_combo" value="<?= cfg('precio_combo',$config,'0') ?>" placeholder="35000">
            </div>

            <hr style="border:none;border-top:1px solid var(--border);margin:1.25rem 0">
            <div class="card-title" style="margin-bottom:.75rem">📲 Transferencia / Mercado Pago</div>
            <div class="form-group" style="margin-bottom:0">
              <label class="form-label">Alias o CBU</label>
              <input class="form-input" type="text" name="alias_pago" value="<?= cfg('alias_pago',$config,'') ?>" placeholder="migym.mp">
              <div class="form-help">Se muestra en Check-in cuando el socio paga por transferencia o Mercado Pago.</div>
            </div>
          </div>

          <!-- MENSAJES -->
          <div class="card" style="grid-column: span 2">
            <div class="card-title">💬 Mensajes automáticos</div>
            <div class="text-xs text-muted mb-2">
              Usá <strong style="color:var(--primary)">{nombre}</strong> para el nombre del socio
              y <strong style="color:var(--primary)">{fecha}</strong> para la fecha de vencimiento.
            </div>

            <div class="form-grid">
              <div class="form-group">
                <label class="form-label">Mensaje — membresía vencida</label>
                <textarea class="form-input" name="msg_vencido" rows="3"><?= cfg('msg_vencido',$config) ?></textarea>
              </div>
              <div class="form-group">
                <label class="form-label">Mensaje — por vencer</label>
                <textarea class="form-input" name="msg_por_vencer" rows="3"><?= cfg('msg_por_vencer',$config) ?></textarea>
              </div>
              <div class="form-group">
                <label class="form-label">Mensaje — confirmación de renovación</label>
                <textarea class="form-input" name="msg_renovacion" rows="3"><?= cfg('msg_renovacion',$config) ?></textarea>
              </div>
            </div>
          </div>
        </div>

        <button class="btn btn-primary btn-lg" type="submit">💾 Guardar configuración</button>
      </form>
    </div>
  </div>
</div>
</body>
</html>
