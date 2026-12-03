<?php
declare(strict_types=1);
/* Autenticación centralizada para APP Alquileres. */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (
        !is_string($_POST['csrf'] ?? null) || empty($_SESSION['csrf']) ||
        !hash_equals($_SESSION['csrf'], $_POST['csrf'])
    )) {
        http_response_code(419);
        exit('La sesión del formulario ha caducado. Recarga la página e inténtalo de nuevo.');
    }
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
/** Autenticación de cuenta, sin conceder permiso para modificar módulos. */
function require_authenticated(): void {
    global $pdo;
    $user = current_user();
    if (!$user) { header('Location: login.php'); exit; }
    $q = $pdo->prepare('SELECT id,nombre,email,rol,activo FROM usuarios WHERE id=?');
    $q->execute([(int)$user['id']]);
    $fresh = $q->fetch();
    if (!$fresh || (int)$fresh['activo'] !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php'); exit;
    }
    $_SESSION['user'] = $fresh;
    // Identifica al actor de los triggers de auditoría en esta conexión SQL.
    $pdo->exec('SET @app_actor = '.(int)$fresh['id']);
}
function require_login(): void {
    require_authenticated();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array(current_user()['rol'], ['ADMIN','GESTOR'], true)) {
        http_response_code(403);
        exit('Tu cuenta solo tiene permisos de lectura.');
    }
}
function require_admin(): void {
    require_login();
    if ((current_user()['rol'] ?? '') !== 'ADMIN') {
        http_response_code(403);
        exit('No tienes permiso para realizar esta acción.');
    }
}
