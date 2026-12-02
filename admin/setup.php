<?php
require __DIR__ . '/bootstrap.php';

if (auth_exists()) {
    header('Location: ' . (is_logged_in() ? 'index.php' : 'login.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf($_POST['csrf'] ?? '')) {
        $error = 'Sesión expirada. Recarga la página e intenta de nuevo.';
    } else {
        $user  = trim((string) ($_POST['user'] ?? ''));
        $pass  = (string) ($_POST['pass'] ?? '');
        $pass2 = (string) ($_POST['pass2'] ?? '');

        if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $user)) {
            $error = 'Usuario: de 3 a 40 caracteres (letras, números, punto, guion o guion bajo).';
        } elseif (strlen($pass) < 8) {
            $error = 'La contraseña debe tener al menos 8 caracteres.';
        } elseif ($pass !== $pass2) {
            $error = 'Las contraseñas no coinciden.';
        } else {
            $secDir = dirname(AUTH_FILE);
            if (!is_dir($secDir)) {
                @mkdir($secDir, 0755, true);
            }
            if (!is_dir($secDir) || !is_writable($secDir)) {
                $error = 'No se puede escribir en la carpeta admin/secure. Revisa los permisos del hosting.';
            } elseif (!auth_save($user, password_hash($pass, PASSWORD_DEFAULT))) {
                $error = 'No se pudo guardar el administrador. Revisa permisos de admin/secure.';
            } else {
                session_regenerate_id(true);
                $_SESSION['la65_user'] = $user;
                unset($_SESSION['csrf']);
                header('Location: index.php');
                exit;
            }
        }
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
<title>Crear administrador · Compraventa La 65</title>
<link rel="icon" type="image/png" href="../logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">
<main class="auth-card">
  <div class="auth-brand"><b>65</b><span>Admin</span></div>
  <h1>Crear administrador</h1>
  <p class="muted">Primera vez en este servidor. Define el usuario y la contraseña que usará el cliente para administrar la web.</p>
  <?php if ($error !== ''): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off" novalidate>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label for="user">Usuario</label>
    <input id="user" name="user" required maxlength="40" autocapitalize="none" spellcheck="false" value="<?= e($_POST['user'] ?? '') ?>">
    <label for="pass">Contraseña (mínimo 8 caracteres)</label>
    <input id="pass" type="password" name="pass" required minlength="8" autocomplete="new-password">
    <label for="pass2">Repetir contraseña</label>
    <input id="pass2" type="password" name="pass2" required minlength="8" autocomplete="new-password">
    <button class="btn primary block" type="submit" style="margin-top:18px">Crear y entrar</button>
  </form>
  <p class="hint">Guarda estas credenciales. Las necesitarás para entrar al admin.</p>
</main>
</body>
</html>
