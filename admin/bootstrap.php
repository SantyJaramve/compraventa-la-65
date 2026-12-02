<?php
/**
 * Núcleo del admin. No se accede directamente.
 * Compatible con PHP 7.4+ (recomendado PHP 8).
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Acceso denegado');
}

define('APP_ROOT', dirname(__DIR__));
define('ADMIN_DIR', __DIR__);
define('DATA_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'data');
define('PHOTOS_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'motos');
define('AUTH_FILE', ADMIN_DIR . DIRECTORY_SEPARATOR . 'secure' . DIRECTORY_SEPARATOR . 'auth.php');
define('CATALOG_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'catalogo.json');
define('CONTENT_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'contenido.json');

/* Base del sitio para cuando está en una subcarpeta (ej. /la65) */
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/admin/index.php');
$scriptDir  = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
$siteBase   = preg_replace('#/admin$#', '', $scriptDir);
if ($siteBase === '/' || $siteBase === '.' || $siteBase === '\\') {
    $siteBase = '';
}
define('SITE_BASE', $siteBase);

/* Cabeceras de seguridad para el panel */
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

/* Sesión */
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    session_name('LA65ADMIN');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => SITE_BASE === '' ? '/' : SITE_BASE . '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ---------- Contenido por defecto ---------- */
function content_defaults(): array
{
    return [
        'wa'         => '573011961332',
        'tel'        => '+57 301 196 1332',
        'dir'        => 'Atención nacional · Recogida 24/7 en toda Colombia',
        'fb'         => 'https://www.facebook.com/',
        'seguidores' => '+38.000',
        'titulo1'    => 'Compramos tu moto',
        'titulo2'    => 'hoy mismo',
        'heroTexto'  => 'Compra inmediata de motocicletas en Medellín y toda Colombia. Recogemos 24/7 en cualquier ciudad o municipio. Con o sin traspaso, siempre 100% legal.',
        'slogan'     => 'ñervos benditos ñervos',
    ];
}

/* ---------- Autenticación ---------- */
function auth_exists(): bool
{
    return is_file(AUTH_FILE);
}

function auth_load(): ?array
{
    if (!auth_exists()) {
        return null;
    }
    $data = include AUTH_FILE;
    return is_array($data) && isset($data['user'], $data['hash']) ? $data : null;
}

function auth_save(string $user, string $hash): bool
{
    $dir = dirname(AUTH_FILE);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    $data = [
        'user'    => $user,
        'hash'    => $hash,
        'updated' => date('c'),
    ];
    $php = "<?php\n// Archivo privado del admin. No compartir.\nreturn "
        . var_export($data, true) . ";\n";
    return @file_put_contents(AUTH_FILE, $php, LOCK_EX) !== false;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['la65_user']);
}

function current_user(): string
{
    return (string) ($_SESSION['la65_user'] ?? '');
}

function require_login(): void
{
    if (!auth_exists()) {
        header('Location: setup.php');
        exit;
    }
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function check_csrf(?string $token): bool
{
    return !empty($_SESSION['csrf'])
        && is_string($token)
        && hash_equals($_SESSION['csrf'], $token);
}

/* ---------- Límite de intentos de login ---------- */
function login_locked(): bool
{
    return (int) ($_SESSION['la65_lock_until'] ?? 0) > time();
}

function register_failed_login(): void
{
    $_SESSION['la65_attempts'] = (int) ($_SESSION['la65_attempts'] ?? 0) + 1;
    if ($_SESSION['la65_attempts'] >= 5) {
        $_SESSION['la65_lock_until'] = time() + 300;
        $_SESSION['la65_attempts']    = 0;
    }
}

function clear_login_attempts(): void
{
    unset($_SESSION['la65_attempts'], $_SESSION['la65_lock_until']);
}

/* ---------- Utilidades ---------- */
function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_file(string $path, $fallback)
{
    if (!is_file($path)) {
        return $fallback;
    }
    $raw  = @file_get_contents($path);
    if ($raw === false) {
        return $fallback;
    }
    $data = json_decode($raw, true);
    return $data === null ? $fallback : $data;
}

function write_json_file(string $path, $data): bool
{
    $json = json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
    );
    if ($json === false) {
        return false;
    }
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    $tmp = $path . '.tmp';
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function sanitize_text($value, int $max): string
{
    $s = trim(strip_tags((string) $value));
    if (function_exists('mb_substr')) {
        $s = mb_substr($s, 0, $max, 'UTF-8');
    } else {
        $s = substr($s, 0, $max);
    }
    return $s;
}

function slugify(string $s): string
{
    $s = trim($s);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false) {
            $s = $t;
        }
    }
    $s = strtolower($s);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string) $s, '-');
    return $s === '' ? 'moto' : substr($s, 0, 40);
}

function valid_media(string $media): bool
{
    if ($media === '') {
        return true;
    }
    if (strpos($media, '..') !== false || strpos($media, "\0") !== false) {
        return false;
    }
    return (bool) preg_match('#^(assets/motos/[A-Za-z0-9._-]+|imgma\.png)$#', $media);
}

function clean_catalog($items): array
{
    if (!is_array($items)) {
        return [];
    }
    $allowed = ['Disponible', 'Reservada', 'Vendida', 'Próximamente'];
    $out     = [];
    $seen    = [];
    foreach (array_slice($items, 0, 500) as $it) {
        if (!is_array($it)) {
            continue;
        }
        $ref = sanitize_text($it['ref'] ?? '', 120);
        if ($ref === '') {
            continue;
        }
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($it['id'] ?? ''));
        if ($id === '' || isset($seen[$id])) {
            $id = 'm_' . bin2hex(random_bytes(6));
        }
        $seen[$id] = true;

        $anio = (int) ($it['anio'] ?? 0);
        if ($anio < 1900 || $anio > 2100) {
            $anio = '';
        }
        $precio = (int) ($it['precio'] ?? 0);
        if ($precio < 0) {
            $precio = 0;
        }
        $estado = (string) ($it['estado'] ?? '');
        if (!in_array($estado, $allowed, true)) {
            $estado = 'Disponible';
        }
        $media = (string) ($it['media'] ?? '');
        if (!valid_media($media)) {
            $media = '';
        }

        $out[] = [
            'id'     => $id,
            'ref'    => $ref,
            'modelo' => sanitize_text($it['modelo'] ?? '', 120),
            'anio'   => $anio,
            'precio' => $precio,
            'estado' => $estado,
            'media'  => $media,
            'km'     => sanitize_text($it['km'] ?? '', 20),
            'ciudad' => sanitize_text($it['ciudad'] ?? '', 80),
        ];
    }
    return $out;
}

function clean_content($content): array
{
    if (!is_array($content)) {
        return content_defaults();
    }
    $limits = [
        'wa'         => 20,
        'tel'        => 40,
        'dir'        => 160,
        'fb'         => 200,
        'seguidores' => 30,
        'titulo1'    => 120,
        'titulo2'    => 120,
        'heroTexto'  => 600,
        'slogan'     => 120,
    ];
    $out = content_defaults();
    foreach ($limits as $key => $max) {
        if (!array_key_exists($key, $content)) {
            continue;
        }
        $val = sanitize_text($content[$key], $max);
        if ($key === 'wa') {
            $val = preg_replace('/\D/', '', $val);
        }
        if ($key === 'fb' && $val !== '' && !preg_match('#^https?://#i', $val)) {
            $val = '';
        }
        $out[$key] = $val;
    }
    return $out;
}
