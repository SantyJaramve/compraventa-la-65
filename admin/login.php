<?php
require __DIR__ . '/bootstrap.php';

if (!auth_exists()) {
    header('Location: setup.php');
    exit;
}
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf($_POST['csrf'] ?? '')) {
        $error = 'Sesión expirada. Recarga la página e intenta de nuevo.';
    } elseif (login_locked()) {
        $error = 'Demasiados intentos fallidos. Espera 5 minutos.';
    } else {
        $user = trim((string) ($_POST['user'] ?? ''));
        $pass = (string) ($_POST['pass'] ?? '');
        $auth = auth_load();

        if ($auth && hash_equals((string) $auth['user'], $user) && password_verify($pass, (string) $auth['hash'])) {
            session_regenerate_id(true);
            $_SESSION['la65_user'] = $auth['user'];
            unset($_SESSION['csrf']);
            clear_login_attempts();
            header('Location: index.php');
            exit;
        }

        register_failed_login();
        usleep(350000);
        $error = 'Usuario o contraseña incorrectos.';
    }
}

$csrf = csrf_token();
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#07090d">
<title>Entrar · Compraventa La 65</title>
<link rel="icon" type="image/png" href="../logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">
<main class="auth-card">
  <div class="auth-brand"><b>65</b><span>Admin</span></div>
  <h1>Administrar la web</h1>
  <p class="muted">Ingresa con el usuario y la contraseña del administrador.</p>
  <?php if ($error !== ''): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label for="user">Usuario</label>
    <input id="user" name="user" required maxlength="40" autocapitalize="none" spellcheck="false" autofocus>
    <label for="pass">Contraseña</label>
    <input id="pass" type="password" name="pass" required autocomplete="current-password">
    <button class="btn primary block" type="submit" style="margin-top:18px">Entrar</button>
  </form>
  <p class="hint"><a href="../">← Volver a la web</a></p>
</main>
</body>
</html>
