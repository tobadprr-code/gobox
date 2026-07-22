<?php
/**
 * setup_admin.php
 * ===============
 * ⚠️ SCRIPT DE UN SOLO USO ⚠️
 *
 * Crea el primer usuario administrador del sistema.
 * Generá tu contraseña acá (se guarda hasheada con bcrypt, nunca en texto plano).
 *
 * 🔒 IMPORTANTE: Una vez que crees tu usuario admin, BORRÁ este archivo
 *    del servidor. Si alguien más lo encuentra, podría crear su propio
 *    usuario administrador.
 */

require_once 'includes/functions.php';
require_once 'includes/db.php';

// Si ya existe al menos un admin activo, no permitir usar este script de nuevo
$ya_existe = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol='admin' AND activo=1")->fetchColumn();

$mensaje = '';
$tipo    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$ya_existe) {
    csrf_verify();

    $nombre   = trim($_POST['nombre'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    if ($nombre === '' || $username === '' || $password === '') {
        $mensaje = 'Completá todos los campos.';
        $tipo = 'error';
    } elseif (strlen($password) < 8) {
        $mensaje = 'La contraseña debe tener al menos 8 caracteres.';
        $tipo = 'error';
    } elseif ($password !== $password2) {
        $mensaje = 'Las contraseñas no coinciden.';
        $tipo = 'error';
    } else {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (nombre, username, password_hash, rol, activo) VALUES (?, ?, ?, "admin", 1)'
        );
        $stmt->execute([$nombre, $username, $hash]);

        $mensaje = '✅ Usuario administrador creado correctamente. Ya podés borrar este archivo (setup_admin.php) y entrar al sistema.';
        $tipo = 'success';
        $ya_existe = true;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Configuración inicial</title>
<link rel="stylesheet" href="css/premium.css">
<style>
body { min-height:100vh; display:flex; align-items:center; justify-content:center; background:var(--bg); padding:1rem; }
.setup-card { background:var(--surface); border:1px solid var(--border); border-radius:20px; padding:2.5rem; width:100%; max-width:440px; }
</style>
</head>
<body>
<div class="setup-card">
  <div style="text-align:center;margin-bottom:1.5rem">
    <img src="img/logo.png" alt="GO Fitness Box" style="width:90px;height:auto;display:block;margin:0 auto">
    <p style="color:var(--muted);font-size:.78rem;margin-top:.25rem">Configuración inicial · Crear administrador</p>
  </div>

  <?php if ($mensaje): ?>
    <div class="alert alert-<?= $tipo === 'success' ? 'success' : 'error' ?>"><?= e($mensaje) ?></div>
  <?php endif; ?>

  <?php if ($ya_existe): ?>
    <div class="alert alert-warning">
      Ya existe un usuario administrador en el sistema. Por seguridad, este script ya no permite crear más.
    </div>
    <a href="login.php" class="btn btn-primary btn-full btn-lg">Ir al login →</a>
    <div class="alert alert-warning mt-2" style="margin-top:1rem">
      🗑️ Recordá <strong>borrar el archivo <code>setup_admin.php</code></strong> de tu proyecto.
    </div>
  <?php else: ?>

    <form method="POST">
      <?= csrf_field() ?>

      <div class="form-group">
        <label class="form-label">Tu nombre</label>
        <input class="form-input" type="text" name="nombre" placeholder="Ej: Tomás Bademian" required
               value="<?= e($_POST['nombre'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label class="form-label">Usuario (para iniciar sesión)</label>
        <input class="form-input" type="text" name="username" placeholder="admin" required
               value="<?= e($_POST['username'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label class="form-label">Contraseña</label>
        <input class="form-input" type="password" name="password" placeholder="Mínimo 8 caracteres" required minlength="8">
      </div>

      <div class="form-group">
        <label class="form-label">Repetir contraseña</label>
        <input class="form-input" type="password" name="password2" placeholder="Repetí la contraseña" required minlength="8">
      </div>

      <button class="btn btn-primary btn-full btn-lg" type="submit">Crear administrador →</button>
    </form>

  <?php endif; ?>
</div>
</body>
</html>
