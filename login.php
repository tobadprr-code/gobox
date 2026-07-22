<?php
/**
 * login.php
 * =========
 * Login real contra la tabla "usuarios" con contraseñas hasheadas
 * (bcrypt vía password_hash / password_verify).
 *
 * Mejoras vs el original:
 *  - Sin usuario/contraseña hardcodeados ni expuestos en el HTML
 *  - Verificación con password_verify (hash seguro, no texto plano)
 *  - Protección CSRF en el formulario
 *  - Freno anti fuerza-bruta (bloqueo temporal tras varios intentos)
 *  - Mensaje de error genérico (no revela si el usuario existe o no)
 */

require_once 'includes/functions.php';
require_once 'includes/db.php';

// Si ya está logueado, lo mandamos directo al dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

// ── Freno anti fuerza-bruta ──────────────────────────────────
// Tras 5 intentos fallidos, bloquea el login por 60 segundos.
$intentos = $_SESSION['login_intentos'] ?? 0;
$bloqueado_hasta = $_SESSION['login_bloqueado_hasta'] ?? 0;
$ahora = time();

if ($bloqueado_hasta > $ahora) {
    $espera = $bloqueado_hasta - $ahora;
    $error = "Demasiados intentos fallidos. Esperá {$espera} segundos antes de volver a intentar.";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_verify();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Completá usuario y contraseña.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE username = ? AND activo = 1 LIMIT 1');
        $stmt->execute([$username]);
        $usuario = $stmt->fetch();

        if ($usuario && password_verify($password, $usuario['password_hash'])) {
            // ── Login correcto ──
            session_regenerate_id(true);   // Previene "session fixation"

            $_SESSION['user_id']       = $usuario['id'];
            $_SESSION['user_nombre']   = $usuario['nombre'];
            $_SESSION['user_username'] = $usuario['username'];
            $_SESSION['user_rol']      = $usuario['rol'];

            unset($_SESSION['login_intentos'], $_SESSION['login_bloqueado_hasta']);

            $pdo->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?')
                ->execute([$usuario['id']]);

            // Si venía de una página protegida, lo mandamos ahí. Si no, al dashboard.
            $destino = $_SESSION['redirect_after_login'] ?? 'index.php';
            unset($_SESSION['redirect_after_login']);
            header('Location: ' . $destino);
            exit;
        }

        // ── Login incorrecto ──
        $_SESSION['login_intentos'] = $intentos + 1;
        if ($_SESSION['login_intentos'] >= 5) {
            $_SESSION['login_bloqueado_hasta'] = $ahora + 60;
            $_SESSION['login_intentos'] = 0;
            $error = 'Demasiados intentos fallidos. Esperá 60 segundos antes de volver a intentar.';
        } else {
            $error = 'Usuario o contraseña incorrectos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GO Fitness Box — Ingresar</title>
<link rel="stylesheet" href="css/premium.css">
<style>
body {
  min-height:100vh; display:flex; align-items:center; justify-content:center;
  background:var(--bg);
  background-image:
    radial-gradient(ellipse 60% 50% at 30% 20%, rgba(245,248,106,.05), transparent),
    radial-gradient(ellipse 50% 40% at 70% 80%, rgba(124,111,205,.04), transparent);
}
.login-card {
  background:var(--surface); border:1px solid var(--border); border-radius:20px;
  padding:2.5rem; width:100%; max-width:400px;
  position:relative; overflow:hidden; box-shadow:0 25px 60px rgba(0,0,0,.4);
}
.login-card::before {
  content:''; position:absolute; top:0; left:0; right:0; height:2px;
  background:linear-gradient(90deg, var(--primary), var(--accent));
}
.login-logo { text-align:center; margin-bottom:1.75rem; }
.login-logo img { width:140px; height:auto; display:block; margin:0 auto .5rem; filter:drop-shadow(0 0 18px rgba(245,248,106,.25)); }
.login-logo p { color:var(--muted); font-size:.78rem; letter-spacing:.5px; }
</style>
</head>
<body>
<div class="login-card">

  <div class="login-logo">
    <img src="img/logo.png" alt="GO Fitness Box">
    <p>Sistema de Gestión Inteligente</p>
  </div>

  <?php if ($error): ?>
    <div class="alert alert-error">⚠ <?= e($error) ?></div>
  <?php endif; ?>

  <?php flash_render(); ?>

  <form method="POST" novalidate>
    <?= csrf_field() ?>

    <div class="form-group">
      <label class="form-label">Usuario</label>
      <div class="input-wrapper">
        <span class="input-icon">👤</span>
        <input class="form-input input-with-icon" type="text" name="username"
               placeholder="Ingresá tu usuario" autofocus required
               value="<?= e($_POST['username'] ?? '') ?>">
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Contraseña</label>
      <div class="input-wrapper">
        <span class="input-icon">🔒</span>
        <input class="form-input input-with-icon" type="password"
               name="password" id="passInput" placeholder="••••••••" required>
        <button type="button" class="toggle-pass" onclick="togglePass()">👁</button>
      </div>
    </div>

    <button class="btn btn-primary btn-full btn-lg" type="submit" style="margin-top:.5rem">
      Ingresar →
    </button>
  </form>

  <div style="text-align:center;margin-top:1.75rem">
    <span style="font-size:.68rem;color:var(--muted)">GO Fitness Box · © 2026</span>
  </div>
</div>

<script>
function togglePass() {
  const i = document.getElementById('passInput');
  i.type = i.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>
