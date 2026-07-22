<?php
/**
 * includes/auth.php
 * ==================
 * Sistema de autenticación y control de roles.
 *
 * Uso en cualquier página protegida (todas excepto login.php):
 *
 *     require_once 'includes/auth.php';
 *     require_once 'includes/db.php';
 *
 * Esto automáticamente:
 *   1. Inicia la sesión
 *   2. Si el usuario no está logueado → redirige a login.php
 *   3. Deja disponible current_user() con sus datos
 *
 * Para páginas SOLO de administrador (ej: configuración, usuarios):
 *
 *     require_role('admin');
 */

require_once __DIR__ . '/functions.php';

/**
 * Verifica que haya una sesión activa.
 * Si no, redirige al login (guardando la URL para volver después).
 */
function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'index.php';
        header('Location: login.php');
        exit;
    }
}

/**
 * Verifica que el usuario tenga uno de los roles permitidos.
 * Ejemplo: require_role('admin');
 *          require_role('admin', 'empleado');
 */
function require_role(string ...$roles_permitidos): void
{
    require_login();

    $rol_actual = $_SESSION['user_rol'] ?? '';

    if (!in_array($rol_actual, $roles_permitidos, true)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">';
        echo '<title>Acceso denegado</title>';
        echo '<link rel="stylesheet" href="css/premium.css"></head>';
        echo '<body style="display:flex;align-items:center;justify-content:center;min-height:100vh">';
        echo '<div class="card" style="max-width:420px;text-align:center">';
        echo '<div style="font-size:2.5rem;margin-bottom:1rem">🚫</div>';
        echo '<h2 style="margin-bottom:.5rem">Acceso denegado</h2>';
        echo '<p class="text-muted text-sm mb-3">No tenés permisos para ver esta sección. Hablá con un administrador si creés que es un error.</p>';
        echo '<a href="index.php" class="btn btn-primary">← Volver al inicio</a>';
        echo '</div></body></html>';
        exit;
    }
}

/**
 * Devuelve los datos del usuario logueado actualmente.
 */
function current_user(): array
{
    return [
        'id'       => $_SESSION['user_id']       ?? null,
        'nombre'   => $_SESSION['user_nombre']   ?? '',
        'username' => $_SESSION['user_username'] ?? '',
        'rol'      => $_SESSION['user_rol']      ?? '',
    ];
}

/** Atajo: ¿el usuario logueado es admin? */
function is_admin(): bool
{
    return ($_SESSION['user_rol'] ?? '') === 'admin';
}

// ── Verificación automática ──────────────────────────────────
// Cualquier archivo que incluya este include queda protegido.
require_login();

// El rol 'recepcion' solo puede usar checkin_standalone.php.
// Si intenta acceder a cualquier otra página, lo redirigimos.
if (($_SESSION['user_rol'] ?? '') === 'recepcion') {
    $pagina_actual = basename($_SERVER['PHP_SELF'] ?? '');
    $permitidas    = ['checkin_standalone.php', 'logout.php'];
    if (!in_array($pagina_actual, $permitidas, true)) {
        header('Location: checkin_standalone.php');
        exit;
    }
}
