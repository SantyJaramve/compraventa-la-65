<?php
/**
 * Admin de Compraventa La 65.
 * Archivo único para hosting PHP (InfinityFree incluido).
 *
 * - No usa sesiones PHP (evita problemas de session.save_path).
 * - No necesita carpetas admin/ ni archivos .htaccess.
 * - La autenticación va en una cookie firmada con HMAC.
 * - Los datos se guardan en data/ y las fotos en assets/motos/.
 */

define('APP_ROOT', __DIR__);
define('DATA_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'data');
define('PHOTOS_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'motos');
define('AUTH_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'admin-auth.php');
define('CATALOG_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'catalogo.json');
define('CONTENT_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'contenido.json');
define('ATTEMPTS_FILE', DATA_DIR . DIRECTORY_SEPARATOR . '.login-attempts.json');
define('AUTH_COOKIE', 'la65admin');
define('CSRF_COOKIE', 'la65csrf');
define('AUTH_TTL', 60 * 60 * 24 * 7);

/* Base del sitio para cuando está en una subcarpeta (ej. /compraventa-la-65). */
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/admin.php'));
$scriptDir  = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
if ($scriptDir === '.' || $scriptDir === '\\') {
    $scriptDir = '';
}
define('SITE_BASE', $scriptDir);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

/* ---------- Utilidades básicas ---------- */
function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_url(): string
{
    return SITE_BASE . '/admin.php';
}

function site_url(): string
{
    return SITE_BASE . '/';
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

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

/* ---------- Cookies ---------- */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}

function set_secure_cookie(string $name, string $value, int $expires): void
{
    setcookie($name, $value, [
        'expires'  => $expires,
        'path'     => SITE_BASE === '' ? '/' : SITE_BASE . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_cookie(string $name): void
{
    set_secure_cookie($name, '', time() - 3600);
    unset($_COOKIE[$name]);
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    $token = isset($_COOKIE[CSRF_COOKIE]) ? (string) $_COOKIE[CSRF_COOKIE] : '';
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        $token = bin2hex(random_bytes(32));
        set_secure_cookie(CSRF_COOKIE, $token, time() + AUTH_TTL);
        $_COOKIE[CSRF_COOKIE] = $token;
    }
    return $token;
}

function check_csrf($token): bool
{
    $cookie = isset($_COOKIE[CSRF_COOKIE]) ? (string) $_COOKIE[CSRF_COOKIE] : '';
    return is_string($token)
        && $token !== ''
        && $cookie !== ''
        && hash_equals($cookie, $token);
}

/* ---------- Autenticación sin sesiones ---------- */
function b64url_encode(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function b64url_decode(string $s): string
{
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) {
        $s .= str_repeat('=', 4 - $pad);
    }
    $out = base64_decode($s, true);
    return $out === false ? '' : $out;
}

function auth_load(): ?array
{
    if (!is_file(AUTH_FILE)) {
        return null;
    }
    $data = @include AUTH_FILE;
    if (!is_array($data)
        || empty($data['user'])
        || empty($data['hash'])
        || empty($data['secret'])) {
        return null;
    }
    return $data;
}

function auth_save(string $user, string $hash, string $secret): bool
{
    if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0755, true)) {
        return false;
    }
    $data = [
        'user'    => $user,
        'hash'    => $hash,
        'secret'  => $secret,
        'updated' => date('c'),
    ];
    $guard = "if (realpath(\$_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }";
    $php = "<?php\n// Archivo privado del admin. No compartir.\n" . $guard . "\nreturn "
        . var_export($data, true) . ";\n";
    $tmp = AUTH_FILE . '.tmp';
    if (@file_put_contents($tmp, $php, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, AUTH_FILE)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function auth_token_create(array $auth, string $user): string
{
    $payload = b64url_encode($user . '|' . (time() + AUTH_TTL));
    return $payload . '.' . hash_hmac('sha256', $payload, (string) $auth['secret']);
}

function current_user(): ?string
{
    $auth = auth_load();
    if (!$auth) {
        return null;
    }
    $raw = isset($_COOKIE[AUTH_COOKIE]) ? (string) $_COOKIE[AUTH_COOKIE] : '';
    if ($raw === '' || strpos($raw, '.') === false) {
        return null;
    }
    $parts   = explode('.', $raw, 2);
    $payload = $parts[0];
    $sig     = $parts[1];
    $calc    = hash_hmac('sha256', $payload, (string) $auth['secret']);
    if (!hash_equals($calc, $sig)) {
        return null;
    }
    $decoded = b64url_decode($payload);
    if ($decoded === '' || strpos($decoded, '|') === false) {
        return null;
    }
    $bits = explode('|', $decoded, 2);
    if (count($bits) !== 2) {
        return null;
    }
    if ((int) $bits[1] < time()) {
        return null;
    }
    if (!hash_equals((string) $auth['user'], $bits[0])) {
        return null;
    }
    return $bits[0];
}

function login_user(array $auth): void
{
    set_secure_cookie(AUTH_COOKIE, auth_token_create($auth, (string) $auth['user']), time() + AUTH_TTL);
}

/* ---------- Límite de intentos (archivo, sin sesiones) ---------- */
function client_key(): string
{
    return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function read_attempts(): array
{
    if (!is_file(ATTEMPTS_FILE)) {
        return [];
    }
    $raw  = @file_get_contents(ATTEMPTS_FILE);
    $data = $raw === false ? null : json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function write_attempts(array $data): void
{
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }
    @file_put_contents(ATTEMPTS_FILE, json_encode($data), LOCK_EX);
}

function login_locked(): bool
{
    $row = read_attempts()[client_key()] ?? null;
    return is_array($row)
        && (int) ($row[0] ?? 0) >= 5
        && (int) ($row[1] ?? 0) > time();
}

function register_failed_login(): void
{
    $data = read_attempts();
    $key  = client_key();
    $row  = $data[$key] ?? [0, 0];
    $n    = (int) ($row[0] ?? 0) + 1;
    $until = (int) ($row[1] ?? 0);
    if ($n >= 5) {
        $n     = 0;
        $until = time() + 300;
    }
    $data[$key] = [$n, $until];
    $now = time();
    foreach ($data as $k => $v) {
        if ($k !== $key && is_array($v) && (int) ($v[1] ?? 0) < $now - 86400) {
            unset($data[$k]);
        }
    }
    write_attempts($data);
}

function clear_login_attempts(): void
{
    $data = read_attempts();
    unset($data[client_key()]);
    write_attempts($data);
}

/* ---------- Lectura / escritura de datos ---------- */
function read_json_file(string $path, $fallback)
{
    if (!is_file($path)) {
        return $fallback;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return $fallback;
    }
    $data = json_decode($raw, true);
    return $data === null ? $fallback : $data;
}

function write_json_file(string $path, $data): bool
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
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

/* ---------- Limpieza de datos ---------- */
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

/* ---------- Subida de fotos ---------- */
function handle_upload($file, string $ref): string
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('No se recibió ninguna imagen.');
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Error al subir la imagen (código ' . (int) $file['error'] . ').');
    }
    if (($file['size'] ?? 0) > 8 * 1024 * 1024) {
        throw new RuntimeException('La imagen supera los 8 MB.');
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Archivo no válido.');
    }

    $info = @getimagesize($tmp);
    if (!$info) {
        throw new RuntimeException('El archivo no es una imagen válida.');
    }
    $type    = (int) $info[2];
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!isset($allowed[$type])) {
        throw new RuntimeException('Formato no permitido. Usa JPG, PNG o WebP.');
    }

    if (!is_dir(PHOTOS_DIR)) {
        @mkdir(PHOTOS_DIR, 0755, true);
    }
    if (!is_dir(PHOTOS_DIR) || !is_writable(PHOTOS_DIR)) {
        throw new RuntimeException('No se puede escribir en assets/motos. Revisa los permisos del hosting.');
    }

    $base = slugify($ref) . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));

    /* Intentar optimizar con GD */
    $src = null;
    if ($type === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
        $src = @imagecreatefromjpeg($tmp);
    } elseif ($type === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
        $src = @imagecreatefrompng($tmp);
    } elseif ($type === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
        $src = @imagecreatefromwebp($tmp);
    }

    if ($src) {
        $w     = imagesx($src);
        $h     = imagesy($src);
        $scale = min(1, 1600 / max($w, $h));
        $nw    = max(1, (int) round($w * $scale));
        $nh    = max(1, (int) round($h * $scale));
        $dst   = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefill($dst, 0, 0, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $name = $base . '.jpg';
        $dest = PHOTOS_DIR . DIRECTORY_SEPARATOR . $name;
        $ok   = function_exists('imagejpeg') ? imagejpeg($dst, $dest, 82) : false;
        imagedestroy($dst);
        imagedestroy($src);
        if ($ok) {
            return 'assets/motos/' . $name;
        }
    }

    /* Respaldo: guardar el original */
    $name = $base . '.' . $allowed[$type];
    $dest = PHOTOS_DIR . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('No se pudo guardar la imagen.');
    }
    return 'assets/motos/' . $name;
}

/* ---------- API ---------- */
function handle_api(string $action, array $body): void
{
    try {
        switch ($action) {
            case 'save_catalog':
                $catalogo = clean_catalog($body['catalogo'] ?? []);
                if (!write_json_file(CATALOG_FILE, $catalogo)) {
                    throw new RuntimeException('No se pudo guardar el catálogo. Revisa permisos de la carpeta data.');
                }
                json_out(['ok' => true, 'catalogo' => $catalogo]);
                break;

            case 'save_content':
                $contenido = clean_content($body['contenido'] ?? []);
                if (!write_json_file(CONTENT_FILE, $contenido)) {
                    throw new RuntimeException('No se pudo guardar el contenido. Revisa permisos de la carpeta data.');
                }
                json_out(['ok' => true, 'contenido' => $contenido]);
                break;

            case 'upload':
                $path = handle_upload($_FILES['photo'] ?? null, (string) ($body['ref'] ?? 'moto'));
                json_out(['ok' => true, 'path' => $path]);
                break;

            case 'change_password':
                $auth = auth_load();
                if (!$auth) {
                    throw new RuntimeException('No hay administrador configurado.');
                }
                $current = (string) ($body['current'] ?? '');
                $new     = (string) ($body['new'] ?? '');
                if (!password_verify($current, (string) $auth['hash'])) {
                    throw new RuntimeException('La contraseña actual no es correcta.');
                }
                if (strlen($new) < 8) {
                    throw new RuntimeException('La nueva contraseña debe tener al menos 8 caracteres.');
                }
                $secret = bin2hex(random_bytes(32));
                if (!auth_save((string) $auth['user'], password_hash($new, PASSWORD_DEFAULT), $secret)) {
                    throw new RuntimeException('No se pudo guardar la nueva contraseña.');
                }
                $fresh = auth_load();
                if ($fresh) {
                    login_user($fresh);
                }
                json_out(['ok' => true]);
                break;

            default:
                json_out(['ok' => false, 'error' => 'Acción no válida.'], 400);
        }
    } catch (Throwable $ex) {
        json_out(['ok' => false, 'error' => $ex->getMessage()], 400);
    }
}

/* ---------- CSS compartido ---------- */
function admin_css(): string
{
    return <<<'CSS'
:root{--bg:#07090d;--s1:#0e131b;--s2:#161d28;--line:#222c3b;--ink:#eaf0f8;--mut:#8793a5;--b:#2f6bff;--ice:#8fc2ff;--ok:#25c281;--warn:#f0b429;--err:#ff5a5f;--hd:"Big Shoulders Display","Arial Narrow",Impact,sans-serif;color-scheme:dark}
*,*::before,*::after{box-sizing:border-box}
[hidden]{display:none!important}
html,body{margin:0}
body{background:radial-gradient(900px 500px at 100% -10%,rgba(47,107,255,.14),transparent 60%),var(--bg);color:var(--ink);font-family:"Instrument Sans",system-ui,-apple-system,Segoe UI,sans-serif;line-height:1.5;min-height:100vh;padding-bottom:calc(24px + env(safe-area-inset-bottom))}
a{color:var(--ice)}
.wrap{width:min(960px,calc(100% - 28px));margin:0 auto}
.top{position:sticky;top:0;z-index:20;background:rgba(7,9,13,.88);backdrop-filter:blur(14px);border-bottom:1px solid var(--line)}
.top .wrap{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 0;flex-wrap:wrap}
.brand{display:flex;align-items:center;gap:10px;font-weight:700;letter-spacing:.01em}
.brand b{font-family:var(--hd);font-weight:900;font-size:1.7rem;line-height:1;color:var(--ice);text-shadow:0 0 18px rgba(143,194,255,.35)}
.top .right{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.top .right a{font-size:.82rem;text-decoration:none;color:var(--mut);border:1px solid var(--line);padding:7px 12px;border-radius:100px;white-space:nowrap}
.top .right a:hover{color:var(--ink);border-color:var(--b)}
.pill{font-size:.72rem;font-weight:600;padding:5px 10px;border-radius:100px;border:1px solid var(--line);color:var(--mut);white-space:nowrap;max-width:180px;overflow:hidden;text-overflow:ellipsis}
.pill.on{color:var(--ok);border-color:rgba(37,194,129,.4);background:rgba(37,194,129,.08)}
h1,h2,h3{font-family:var(--hd);font-weight:900;letter-spacing:.01em;margin:0 0 6px;line-height:1}
h1{font-size:1.9rem}h2{font-size:1.7rem}h3{font-size:1.35rem}
p{margin:0 0 10px}
.muted{color:var(--mut);font-size:.9rem}
code{background:rgba(255,255,255,.06);padding:1px 6px;border-radius:6px;font-size:.85em}
.card{background:linear-gradient(160deg,var(--s2),var(--s1));border:1px solid var(--line);border-radius:18px;padding:20px}
label{display:block;font-size:.78rem;font-weight:600;color:var(--mut);margin:12px 0 5px;letter-spacing:.01em}
input,select,textarea{width:100%;padding:12px;border-radius:11px;border:1px solid var(--line);background:var(--bg);color:var(--ink);font:inherit;font-size:16px;transition:border-color .2s,box-shadow .2s}
textarea{resize:vertical;min-height:92px}
input:focus,select:focus,textarea:focus{outline:none;border-color:var(--b);box-shadow:0 0 0 3px rgba(47,107,255,.22)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:0 18px;border-radius:100px;border:1px solid var(--line);background:var(--s2);color:var(--ink);font:inherit;font-weight:600;cursor:pointer;text-decoration:none;transition:background .2s,border-color .2s,transform .1s}
.btn:active{transform:scale(.98)}
.btn.primary{background:var(--b);border-color:var(--b);color:#fff;box-shadow:0 8px 24px rgba(47,107,255,.28)}
.btn.primary:hover{background:#3b76ff}
.btn.ghost{background:transparent}
.btn.ghost:hover{border-color:var(--b)}
.btn.danger{color:var(--err);border-color:rgba(255,90,95,.35);background:transparent}
.btn.sm{min-height:34px;padding:0 12px;font-size:.82rem;border-radius:9px}
.btn:disabled{opacity:.5;pointer-events:none}
.btn.block{width:100%}
.row{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}
@media(max-width:520px){.two{grid-template-columns:1fr}}
.tabs{display:flex;gap:6px;padding:12px 0;position:sticky;top:57px;z-index:15;background:rgba(7,9,13,.85);backdrop-filter:blur(12px)}
.tabs button{flex:1;min-height:42px;border-radius:100px;border:1px solid var(--line);background:transparent;color:var(--mut);font:inherit;font-weight:600;cursor:pointer;font-size:.9rem}
.tabs button.on{background:var(--s2);color:var(--ink);border-color:var(--b)}
.tab{display:none;padding-bottom:20px;animation:fade .25s ease}
.tab.on{display:block}
@keyframes fade{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
.toolbar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.toolbar .grow{flex:1;min-width:140px}
.toolbar .search{position:relative}
.toolbar .search input{padding-left:36px}
.toolbar .search::before{content:"⌕";position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--mut);font-size:1.1rem}
.count{font-size:.82rem;color:var(--mut);white-space:nowrap}
.list{display:flex;flex-direction:column;gap:10px}
.item{display:grid;grid-template-columns:64px 1fr;gap:12px;padding:12px;background:var(--s1);border:1px solid var(--line);border-radius:14px;transition:border-color .2s}
.item:hover{border-color:#33415a}
.thumb{width:64px;height:64px;border-radius:10px;overflow:hidden;background:var(--bg);border:1px solid var(--line);display:grid;place-items:center;flex:none}
.thumb img{width:100%;height:100%;object-fit:cover}
.thumb span{font:900 2rem/1 var(--hd);color:transparent;-webkit-text-stroke:1.5px #2a3a52}
.info{min-width:0;display:flex;flex-direction:column;gap:1px;justify-content:center}
.info b{font-size:1rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.info>span{font-size:.82rem;color:var(--mut);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.info .pr{font-family:var(--hd);font-weight:900;font-size:1.1rem;color:var(--ink);margin-top:2px}
.st{font-size:.72rem!important;font-weight:700;text-transform:uppercase;letter-spacing:.05em}
.st.ok{color:var(--ok)!important}
.st.warn{color:var(--warn)!important}
.st.off{color:var(--mut)!important}
.ops{grid-column:1/-1;display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end;border-top:1px solid var(--line);padding-top:10px}
.ops .btn{flex:none}
@media(min-width:600px){.item{grid-template-columns:72px 1fr auto;align-items:center}.thumb{width:72px;height:72px}.ops{grid-column:3;border:0;padding:0;flex-wrap:nowrap}}
.empty{text-align:center;color:var(--mut);padding:34px 16px;border:1px dashed var(--line);border-radius:14px}
.hint{font-size:.78rem;color:var(--mut);margin-top:6px}
.alert{padding:12px 14px;border-radius:11px;font-size:.88rem;margin:12px 0;border:1px solid var(--line)}
.alert.err{color:#ffd7d8;border-color:rgba(255,90,95,.5);background:rgba(255,90,95,.08)}
.links{display:flex;gap:14px;flex-wrap:wrap;margin-top:8px;font-size:.85rem}
.modal{position:fixed;inset:0;z-index:50;display:flex;align-items:flex-end;justify-content:center;background:rgba(0,0,0,.62);backdrop-filter:blur(4px);padding:0}
.sheet{width:100%;max-width:580px;max-height:93vh;overflow:auto;background:var(--s1);border:1px solid var(--line);border-radius:20px 20px 0 0;padding:20px;padding-bottom:calc(20px + env(safe-area-inset-bottom));animation:up .28s ease}
@keyframes up{from{transform:translateY(30px);opacity:.6}to{transform:none;opacity:1}}
@media(min-width:600px){.modal{align-items:center;padding:20px}.sheet{border-radius:18px;max-height:88vh}}
.preview{width:100%;aspect-ratio:16/10;border:1px dashed var(--line);border-radius:12px;display:grid;place-items:center;overflow:hidden;background:var(--bg);color:var(--mut);font-size:.85rem;margin-top:4px}
.preview img{width:100%;height:100%;object-fit:contain}
.photo-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.toast{position:fixed;left:50%;bottom:calc(18px + env(safe-area-inset-bottom));transform:translate(-50%,20px);background:#101826;border:1px solid var(--line);color:var(--ink);padding:12px 16px;border-radius:12px;z-index:80;opacity:0;pointer-events:none;transition:opacity .25s,transform .25s;max-width:92vw;box-shadow:0 14px 44px rgba(0,0,0,.55);font-size:.9rem;text-align:center}
.toast.show{opacity:1;transform:translate(-50%,0)}
.toast.err{border-color:rgba(255,90,95,.6);color:#ffd7d8}
.toast.ok{border-color:rgba(37,194,129,.5)}
.loading{position:fixed;inset:0;z-index:70;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;background:rgba(7,9,13,.72);backdrop-filter:blur(6px);font-weight:600}
.spinner{width:36px;height:36px;border-radius:50%;border:3px solid rgba(255,255,255,.15);border-top-color:var(--b);animation:sp .8s linear infinite}
@keyframes sp{to{transform:rotate(360deg)}}
.foot{color:var(--mut);font-size:.78rem;text-align:center;margin:26px 0 10px}
/* Login / setup */
.auth-page{display:grid;place-items:center;min-height:100vh;padding:20px;padding-bottom:calc(20px + env(safe-area-inset-bottom))}
.auth-card{width:100%;max-width:420px;background:linear-gradient(160deg,var(--s2),var(--s1));border:1px solid var(--line);border-radius:20px;padding:26px;box-shadow:0 24px 70px rgba(0,0,0,.45)}
.auth-brand{display:flex;align-items:baseline;gap:8px;font-weight:700;margin-bottom:18px}
.auth-brand b{font-family:var(--hd);font-weight:900;font-size:2.2rem;line-height:1;color:var(--ice);text-shadow:0 0 20px rgba(143,194,255,.4)}
.auth-card h1{margin-bottom:8px}
.auth-card .hint{margin-top:16px;text-align:center}
.auth-card .hint a{color:var(--mut);text-decoration:none}
.auth-card .hint a:hover{color:var(--ice)}
CSS;
}

/* ---------- Pantallas de login / setup ---------- */
function render_auth(string $mode, string $error = '', string $postUser = ''): void
{
    $csrf    = csrf_token();
    $isSetup = $mode === 'setup';
    $isBroken = $mode === 'broken';
    $title   = $isSetup ? 'Crear administrador' : ($isBroken ? 'Admin no disponible' : 'Entrar');
    header('Content-Type: text/html; charset=utf-8');
    ?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#07090d">
<title><?= e($title) ?> · Compraventa La 65</title>
<link rel="icon" type="image/png" href="<?= e(SITE_BASE) ?>/logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style><?= admin_css() ?></style>
</head>
<body class="auth-page">
<main class="auth-card">
  <div class="auth-brand"><b>65</b><span>Admin</span></div>
<?php if ($isBroken): ?>
  <h1>Admin no disponible</h1>
  <div class="alert err"><?= e($error) ?></div>
  <p class="muted">Restaura el archivo <code>data/admin-auth.php</code> desde un respaldo. Si no tienes respaldo, bórralo por FTP y vuelve a abrir <code>admin.php</code> para crear el administrador de nuevo.</p>
  <p class="hint"><a href="<?= e(site_url()) ?>">← Volver a la web</a></p>
<?php else: ?>
  <h1><?= $isSetup ? 'Crear administrador' : 'Administrar la web' ?></h1>
  <p class="muted"><?= $isSetup
      ? 'Primera vez en este servidor. Define el usuario y la contraseña que usará el cliente para administrar la web.'
      : 'Ingresa con el usuario y la contraseña del administrador.' ?></p>
  <?php if ($error !== ''): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(admin_url()) ?>" autocomplete="off"<?= $isSetup ? ' novalidate' : '' ?>>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <label for="user">Usuario</label>
    <input id="user" name="user" required maxlength="40" autocapitalize="none" spellcheck="false" value="<?= e($postUser) ?>"<?= $isSetup ? '' : ' autofocus' ?>>
    <label for="pass"><?= $isSetup ? 'Contraseña (mínimo 8 caracteres)' : 'Contraseña' ?></label>
    <input id="pass" type="password" name="pass" required<?= $isSetup ? ' minlength="8"' : '' ?> autocomplete="<?= $isSetup ? 'new-password' : 'current-password' ?>">
<?php if ($isSetup): ?>
    <label for="pass2">Repetir contraseña</label>
    <input id="pass2" type="password" name="pass2" required minlength="8" autocomplete="new-password">
<?php endif; ?>
    <button class="btn primary block" type="submit" style="margin-top:18px"><?= $isSetup ? 'Crear y entrar' : 'Entrar' ?></button>
  </form>
  <p class="hint"><?= $isSetup ? 'Guarda estas credenciales. Las necesitarás para entrar al admin.<br>' : '' ?><a href="<?= e(site_url()) ?>">← Volver a la web</a></p>
<?php endif; ?>
</main>
</body>
</html>
<?php
}

/* ---------- Panel ---------- */
function render_dashboard(string $user): void
{
    $catalogo  = clean_catalog(read_json_file(CATALOG_FILE, []));
    $contenido = clean_content(read_json_file(CONTENT_FILE, []));
    $csrf      = csrf_token();
    $boot      = [
        'base'      => SITE_BASE,
        'user'      => $user,
        'csrf'      => $csrf,
        'catalogo'  => array_values($catalogo),
        'contenido' => $contenido,
    ];
    $jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    header('Content-Type: text/html; charset=utf-8');
    ?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#07090d">
<title>Admin · Compraventa La 65</title>
<link rel="icon" type="image/png" href="<?= e(SITE_BASE) ?>/logo.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;900&family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style><?= admin_css() ?></style>
</head>
<body>
<header class="top"><div class="wrap">
  <div class="brand"><b>65</b><span>Admin</span></div>
  <div class="right">
    <span class="pill on" id="userPill"><?= e($user) ?></span>
    <a href="<?= e(site_url()) ?>" target="_blank" rel="noopener">Ver sitio ↗</a>
    <a href="?action=logout">Salir</a>
  </div>
</div></header>

<main class="wrap">
  <nav class="tabs" role="tablist">
    <button type="button" class="on" data-tab="cat">Catálogo</button>
    <button type="button" data-tab="cont">Contenido</button>
    <button type="button" data-tab="cfg">Cuenta</button>
  </nav>

  <!-- ================= CATÁLOGO ================= -->
  <section id="tab-cat" class="tab on">
    <div class="toolbar">
      <button class="btn primary" id="addBtn" type="button">+ Agregar moto</button>
      <div class="grow search"><input id="search" type="search" placeholder="Buscar por marca o modelo"></div>
      <span class="count" id="count">0 motos</span>
    </div>
    <div class="list" id="list"></div>
    <p class="hint">Los cambios se publican al instante en la web. Las fotos se optimizan solas al subirlas.</p>
  </section>

  <!-- ================= CONTENIDO ================= -->
  <section id="tab-cont" class="tab">
    <div class="card">
      <h2>Datos del negocio</h2>
      <label for="c_wa">WhatsApp (solo números, con indicativo)</label>
      <input id="c_wa" inputmode="numeric" placeholder="573011961332">
      <div class="two">
        <div><label for="c_tel">Teléfono visible</label><input id="c_tel" placeholder="+57 301 196 1332"></div>
        <div><label for="c_fb">Facebook (URL)</label><input id="c_fb" placeholder="https://facebook.com/..."></div>
      </div>
      <label for="c_dir">Texto de atención / ubicación</label>
      <input id="c_dir" placeholder="Atención nacional · Recogida 24/7 en toda Colombia">

      <h2 style="margin-top:24px">Portada</h2>
      <label for="c_seguidores">Seguidores (texto)</label>
      <input id="c_seguidores" placeholder="+38.000">
      <div class="two">
        <div><label for="c_titulo1">Título · línea 1</label><input id="c_titulo1" placeholder="Compramos tu moto"></div>
        <div><label for="c_titulo2">Título · línea 2 (resaltada)</label><input id="c_titulo2" placeholder="hoy mismo"></div>
      </div>
      <label for="c_heroTexto">Párrafo de portada</label>
      <textarea id="c_heroTexto" placeholder="Compra inmediata de motocicletas..."></textarea>
      <label for="c_slogan">Eslogan</label>
      <input id="c_slogan" placeholder="ñervos benditos ñervos">

      <div class="row"><button class="btn primary block" id="saveCont" type="button">Guardar y publicar</button></div>
    </div>
  </section>

  <!-- ================= CUENTA ================= -->
  <section id="tab-cfg" class="tab">
    <div class="card">
      <h2>Cambiar contraseña</h2>
      <p class="muted">Usuario actual: <b><?= e($user) ?></b></p>
      <label for="p_current">Contraseña actual</label>
      <input id="p_current" type="password" autocomplete="current-password">
      <div class="two">
        <div><label for="p_new">Nueva contraseña</label><input id="p_new" type="password" autocomplete="new-password"></div>
        <div><label for="p_new2">Repetir nueva</label><input id="p_new2" type="password" autocomplete="new-password"></div>
      </div>
      <div class="row"><button class="btn primary block" id="savePass" type="button">Cambiar contraseña</button></div>
    </div>
    <div class="card" style="margin-top:12px">
      <h2>Respaldo</h2>
      <p class="muted">Descarga una copia del catálogo actual. Guárdala antes de hacer cambios grandes.</p>
      <div class="row"><button class="btn ghost" id="backupBtn" type="button">Descargar catálogo (JSON)</button></div>
    </div>
    <div class="card" style="margin-top:12px">
      <h2>¿Cómo funciona?</h2>
      <p class="muted">Todo el panel vive en <code>admin.php</code>. El catálogo se guarda en <code>data/catalogo.json</code>, el contenido en <code>data/contenido.json</code> y las fotos en <code>assets/motos/</code>. No usa GitHub ni sesiones PHP.</p>
      <p class="muted">De vez en cuando descarga por FTP las carpetas <code>data/</code> y <code>assets/motos/</code> como respaldo.</p>
    </div>
  </section>

  <p class="foot">Compraventa La 65 · Panel privado</p>
</main>

<!-- ================= EDITOR ================= -->
<div class="modal" id="modal" hidden>
  <div class="sheet" role="dialog" aria-modal="true" aria-labelledby="edTitle">
    <h3 id="edTitle">Agregar moto</h3>
    <form id="editor">
      <div class="preview" id="preview"><span id="previewEmpty">Sin foto</span><img id="previewImg" alt="" hidden></div>
      <div class="photo-actions">
        <button class="btn ghost sm" id="pickPhoto" type="button">Elegir foto</button>
        <button class="btn ghost sm" id="clearPhoto" type="button">Quitar foto</button>
        <input type="file" id="file" accept="image/*" hidden>
      </div>
      <p class="hint">La foto se reduce y optimiza automáticamente antes de subirla.</p>

      <label for="fRef">Marca y referencia *</label>
      <input id="fRef" required placeholder="Yamaha FZ 2.0" autocomplete="off">
      <div class="two">
        <div><label for="fModelo">Modelo</label><input id="fModelo" placeholder="FZ 2.0" autocomplete="off"></div>
        <div><label for="fAnio">Año *</label><input id="fAnio" type="number" inputmode="numeric" min="1980" max="2100" required placeholder="2021"></div>
      </div>
      <div class="two">
        <div><label for="fPrecio">Precio (COP) *</label><input id="fPrecio" type="number" inputmode="numeric" min="0" step="1000" required placeholder="9800000"></div>
        <div><label for="fEstado">Estado</label><select id="fEstado">
          <option>Disponible</option><option>Reservada</option><option>Vendida</option><option>Próximamente</option>
        </select></div>
      </div>
      <div class="two">
        <div><label for="fKm">Kilometraje</label><input id="fKm" type="number" inputmode="numeric" min="0" placeholder="18000"></div>
        <div><label for="fCiudad">Ciudad</label><input id="fCiudad" placeholder="Medellín" autocomplete="off"></div>
      </div>

      <div class="row">
        <button class="btn ghost" id="cancelEdit" type="button">Cancelar</button>
        <button class="btn primary" id="saveMoto" type="submit" style="flex:1">Guardar y publicar</button>
      </div>
    </form>
  </div>
</div>

<div class="loading" id="loading" hidden><div class="spinner"></div><span id="loadingMsg">Guardando…</span></div>
<div class="toast" id="toast"></div>

<script>window.LA65 = <?= json_encode($boot, $jsonFlags) ?>;</script>
<script>
(() => {
  "use strict";
  const boot = window.LA65 || {};
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => [...document.querySelectorAll(s)];
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const cop = (n) => "$" + Math.round(Number(n) || 0).toLocaleString("es-CO");
  const BASE = (boot.base || "").replace(/\/$/, "");
  const CSRF = boot.csrf || "";
  const API = "admin.php";

  let catalogo = Array.isArray(boot.catalogo) ? boot.catalogo : [];
  let contenido = boot.contenido || {};
  let editingId = null;
  let pendingFile = null;
  let photoCleared = false;
  let saving = false;

  /* ---------- helpers ---------- */
  const mediaUrl = (m) => (!m ? "" : (/^https?:\/\//i.test(m) ? m : BASE + "/" + m.replace(/^\//, "")));

  let toastTimer = 0;
  function toast(msg, kind) {
    const t = $("#toast");
    t.textContent = msg;
    t.className = "toast show" + (kind ? " " + kind : "");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { t.className = "toast"; }, 4200);
  }
  function setSaving(on, msg) {
    saving = on;
    if (msg) $("#loadingMsg").textContent = msg;
    $("#loading").hidden = !on;
  }
  function estClass(e) {
    return e === "Vendida" ? "off" : e === "Reservada" ? "warn" : "ok";
  }

  async function api(payload) {
    const res = await fetch(API, {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
      body: JSON.stringify(payload),
    });
    if (res.status === 401) {
      location.href = "admin.php";
      throw new Error("Sesión expirada.");
    }
    let data = null;
    try { data = await res.json(); } catch (e) {}
    if (!res.ok || !data || !data.ok) {
      throw new Error((data && data.error) || "No se pudo guardar (" + res.status + ").");
    }
    return data;
  }

  /* ---------- catálogo ---------- */
  function renderList() {
    const q = ($("#search").value || "").toLowerCase().trim();
    const rows = catalogo
      .map((m, i) => ({ m, i }))
      .filter(({ m }) => !q || ((m.ref || "") + " " + (m.modelo || "") + " " + (m.ciudad || "")).toLowerCase().includes(q));

    $("#count").textContent = catalogo.length + " moto" + (catalogo.length === 1 ? "" : "s");

    if (!rows.length) {
      $("#list").innerHTML = '<div class="empty">' +
        (catalogo.length ? "Sin resultados para esa búsqueda." : "Aún no hay motos. Agrega la primera con “+ Agregar moto”.") +
        "</div>";
      return;
    }

    $("#list").innerHTML = rows.map(({ m }) => {
      const sub = [m.modelo, m.anio, m.km ? m.km + " km" : null, m.ciudad].filter(Boolean).map(esc).join(" · ");
      return '<div class="item" data-id="' + esc(m.id) + '">' +
        '<div class="thumb">' + (m.media
          ? '<img src="' + esc(mediaUrl(m.media)) + '" alt="" loading="lazy" onerror="this.style.display=\'none\'">'
          : '<span>65</span>') + "</div>" +
        '<div class="info">' +
          "<b>" + esc(m.ref || "Sin nombre") + "</b>" +
          "<span>" + sub + "</span>" +
          '<span class="st ' + estClass(m.estado) + '">' + esc(m.estado || "Disponible") + "</span>" +
          '<span class="pr">' + (m.precio ? cop(m.precio) : "Consultar") + "</span>" +
        "</div>" +
        '<div class="ops">' +
          '<button class="btn ghost sm" data-act="up" title="Subir">↑</button>' +
          '<button class="btn ghost sm" data-act="down" title="Bajar">↓</button>' +
          '<button class="btn ghost sm" data-act="edit">Editar</button>' +
          '<button class="btn danger sm" data-act="del">Borrar</button>' +
        "</div>" +
      "</div>";
    }).join("");
  }

  async function persistCatalog(message) {
    const data = await api({ action: "save_catalog", catalogo });
    catalogo = Array.isArray(data.catalogo) ? data.catalogo : catalogo;
    renderList();
    toast(message || "Catálogo publicado.", "ok");
  }

  async function moveItem(from, to) {
    const [x] = catalogo.splice(from, 1);
    catalogo.splice(to, 0, x);
    renderList();
    setSaving(true, "Guardando orden…");
    try { await persistCatalog("Orden guardado."); }
    catch (e) { toast(e.message, "err"); await reloadCatalog(); }
    finally { setSaving(false); }
  }

  async function deleteItem(idx) {
    const m = catalogo[idx];
    if (!m) return;
    if (!confirm('¿Eliminar "' + (m.ref || "esta moto") + '" del catálogo?')) return;
    const backup = [...catalogo];
    catalogo.splice(idx, 1);
    renderList();
    setSaving(true, "Eliminando…");
    try { await persistCatalog("Moto eliminada y publicada."); }
    catch (e) { catalogo = backup; renderList(); toast(e.message, "err"); }
    finally { setSaving(false); }
  }

  async function reloadCatalog() {
    try {
      const r = await fetch("admin.php?load=1", { cache: "no-store" });
      if (r.status === 401) { location.href = "admin.php"; return; }
      if (r.ok) {
        const j = await r.json();
        if (j && j.ok && Array.isArray(j.catalogo)) { catalogo = j.catalogo; renderList(); }
      }
    } catch (e) {}
  }

  /* ---------- editor ---------- */
  function showPreview(src) {
    const img = $("#previewImg"), empty = $("#previewEmpty");
    if (src) { img.src = src; img.hidden = false; empty.hidden = true; }
    else { img.removeAttribute("src"); img.hidden = true; empty.hidden = false; }
  }
  function openEditor(m) {
    editingId = m ? m.id : null;
    pendingFile = null;
    photoCleared = false;
    $("#edTitle").textContent = m ? "Editar moto" : "Agregar moto";
    $("#fRef").value = m ? m.ref || "" : "";
    $("#fModelo").value = m ? m.modelo || "" : "";
    $("#fAnio").value = m && m.anio ? m.anio : "";
    $("#fPrecio").value = m && m.precio ? m.precio : "";
    $("#fEstado").value = m && m.estado ? m.estado : "Disponible";
    $("#fKm").value = m && m.km ? m.km : "";
    $("#fCiudad").value = m ? m.ciudad || "" : "";
    showPreview(m && m.media ? mediaUrl(m.media) : "");
    $("#modal").hidden = false;
    document.body.style.overflow = "hidden";
    setTimeout(() => $("#fRef").focus(), 60);
  }
  function closeEditor() {
    $("#modal").hidden = true;
    document.body.style.overflow = "";
    editingId = null;
    pendingFile = null;
    photoCleared = false;
    $("#file").value = "";
  }

  function compressImage(file) {
    return new Promise((resolve) => {
      if (!file || !/^image\//.test(file.type)) return resolve(file);
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => {
        const max = 1600;
        const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
        const w = Math.max(1, Math.round(img.naturalWidth * scale));
        const h = Math.max(1, Math.round(img.naturalHeight * scale));
        const c = document.createElement("canvas");
        c.width = w;
        c.height = h;
        const ctx = c.getContext("2d");
        ctx.fillStyle = "#fff";
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(img, 0, 0, w, h);
        URL.revokeObjectURL(url);
        c.toBlob((blob) => resolve(blob || file), "image/jpeg", 0.85);
      };
      img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  async function uploadPhoto(file, ref) {
    const fd = new FormData();
    fd.append("action", "upload");
    fd.append("ref", ref);
    fd.append("photo", file, file.name || "moto.jpg");
    const res = await fetch(API, {
      method: "POST",
      headers: { "X-CSRF-Token": CSRF },
      body: fd,
    });
    if (res.status === 401) { location.href = "admin.php"; throw new Error("Sesión expirada."); }
    let data = null;
    try { data = await res.json(); } catch (e) {}
    if (!res.ok || !data || !data.ok) throw new Error((data && data.error) || "No se pudo subir la foto.");
    return data.path;
  }

  /* ---------- contenido ---------- */
  const CONT_FIELDS = [
    ["c_wa", "wa"], ["c_tel", "tel"], ["c_fb", "fb"], ["c_dir", "dir"],
    ["c_seguidores", "seguidores"], ["c_titulo1", "titulo1"], ["c_titulo2", "titulo2"],
    ["c_heroTexto", "heroTexto"], ["c_slogan", "slogan"],
  ];
  function fillContent() {
    CONT_FIELDS.forEach(([id, k]) => {
      const el = $("#" + id);
      if (el) el.value = contenido[k] != null ? contenido[k] : "";
    });
  }
  async function saveContent() {
    const c = {};
    CONT_FIELDS.forEach(([id, k]) => { c[k] = $("#" + id).value.trim(); });
    c.wa = c.wa.replace(/\D/g, "");
    if (!c.wa) { toast("El WhatsApp no puede quedar vacío.", "err"); return; }
    setSaving(true, "Publicando contenido…");
    try {
      const data = await api({ action: "save_content", contenido: c });
      contenido = data.contenido || c;
      fillContent();
      toast("Contenido publicado. Ya se ve en la web.", "ok");
    } catch (e) { toast(e.message, "err"); }
    finally { setSaving(false); }
  }

  /* ---------- cuenta ---------- */
  async function savePassword() {
    const current = $("#p_current").value;
    const n1 = $("#p_new").value;
    const n2 = $("#p_new2").value;
    if (!current) return toast("Escribe la contraseña actual.", "err");
    if (n1.length < 8) return toast("La nueva contraseña debe tener al menos 8 caracteres.", "err");
    if (n1 !== n2) return toast("Las contraseñas nuevas no coinciden.", "err");
    setSaving(true, "Cambiando contraseña…");
    try {
      await api({ action: "change_password", current, new: n1 });
      $("#p_current").value = $("#p_new").value = $("#p_new2").value = "";
      toast("Contraseña actualizada.", "ok");
    } catch (e) { toast(e.message, "err"); }
    finally { setSaving(false); }
  }

  /* ---------- eventos ---------- */
  $$(".tabs button").forEach((b) => b.addEventListener("click", () => {
    $$(".tabs button").forEach((x) => x.classList.toggle("on", x === b));
    $$(".tab").forEach((t) => t.classList.toggle("on", t.id === "tab-" + b.dataset.tab));
  }));

  $("#search").addEventListener("input", renderList);
  $("#addBtn").addEventListener("click", () => openEditor(null));
  $("#saveCont").addEventListener("click", saveContent);
  $("#savePass").addEventListener("click", savePassword);

  $("#backupBtn").addEventListener("click", () => {
    const blob = new Blob([JSON.stringify(catalogo, null, 2)], { type: "application/json" });
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = "catalogo.json";
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1500);
  });

  $("#list").addEventListener("click", async (e) => {
    const btn = e.target.closest("button[data-act]");
    if (!btn || saving) return;
    const wrap = btn.closest(".item");
    if (!wrap) return;
    const idx = catalogo.findIndex((m) => String(m.id) === wrap.dataset.id);
    if (idx < 0) return;
    const act = btn.dataset.act;
    if (act === "edit") openEditor(catalogo[idx]);
    else if (act === "del") await deleteItem(idx);
    else if (act === "up" && idx > 0) await moveItem(idx, idx - 1);
    else if (act === "down" && idx < catalogo.length - 1) await moveItem(idx, idx + 1);
  });

  $("#pickPhoto").addEventListener("click", () => $("#file").click());
  $("#clearPhoto").addEventListener("click", () => {
    pendingFile = null;
    photoCleared = true;
    showPreview("");
    $("#file").value = "";
  });
  $("#file").addEventListener("change", (e) => {
    const f = e.target.files && e.target.files[0];
    if (!f) return;
    pendingFile = f;
    photoCleared = false;
    showPreview(URL.createObjectURL(f));
    toast("Foto lista para subir.", "ok");
    e.target.value = "";
  });

  $("#cancelEdit").addEventListener("click", closeEditor);
  $("#modal").addEventListener("click", (e) => { if (e.target === $("#modal")) closeEditor(); });
  addEventListener("keydown", (e) => { if (e.key === "Escape" && !$("#modal").hidden) closeEditor(); });

  $("#editor").addEventListener("submit", async (e) => {
    e.preventDefault();
    if (saving) return;
    const existing = editingId ? catalogo.find((x) => x.id === editingId) : null;
    const m = {
      id: editingId || ("m_" + Date.now()),
      ref: $("#fRef").value.trim(),
      modelo: $("#fModelo").value.trim(),
      anio: Number($("#fAnio").value) || "",
      precio: Number($("#fPrecio").value) || 0,
      estado: $("#fEstado").value || "Disponible",
      media: photoCleared ? "" : (existing && existing.media) || "",
      km: $("#fKm").value.trim(),
      ciudad: $("#fCiudad").value.trim(),
    };
    if (!m.ref) { toast("Falta la marca y referencia.", "err"); return; }

    if (pendingFile) {
      setSaving(true, "Optimizando foto…");
      try {
        const blob = await compressImage(pendingFile);
        $("#loadingMsg").textContent = "Subiendo foto…";
        m.media = await uploadPhoto(blob, m.ref);
      }
      catch (err) { setSaving(false); toast(err.message, "err"); return; }
    }

    if (editingId) {
      const i = catalogo.findIndex((x) => x.id === editingId);
      if (i >= 0) catalogo[i] = m; else catalogo.push(m);
    } else {
      catalogo.push(m);
    }
    renderList();
    setSaving(true, "Publicando catálogo…");
    try {
      await persistCatalog((editingId ? "Moto actualizada" : "Moto agregada") + " y publicada.");
      closeEditor();
    } catch (err) {
      toast(err.message, "err");
      await reloadCatalog();
    }
    finally { setSaving(false); }
  });

  /* ---------- init ---------- */
  renderList();
  fillContent();
})();
</script>
</body>
</html>
<?php
}

/* =====================================================================
   ROUTING
   ===================================================================== */

$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = '';
$body   = [];

if ($method === 'POST') {
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (stripos($contentType, 'application/json') !== false) {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        $body    = is_array($decoded) ? $decoded : [];
        $action  = (string) ($body['action'] ?? '');
    } else {
        $body   = $_POST;
        $action = (string) ($_POST['action'] ?? '');
    }
}

/* Cerrar sesión */
if ($method !== 'POST' && (string) ($_GET['action'] ?? '') === 'logout') {
    clear_cookie(AUTH_COOKIE);
    clear_cookie(CSRF_COOKIE);
    header('Location: ' . admin_url());
    exit;
}

/* API del panel */
if ($method === 'POST' && $action !== '') {
    if (!current_user()) {
        json_out(['ok' => false, 'error' => 'Sesión expirada. Inicia sesión de nuevo.'], 401);
    }
    $csrf = isset($_SERVER['HTTP_X_CSRF_TOKEN'])
        ? (string) $_SERVER['HTTP_X_CSRF_TOKEN']
        : (string) ($body['csrf'] ?? '');
    if (!check_csrf($csrf)) {
        json_out(['ok' => false, 'error' => 'Sesión expirada. Recarga la página e intenta de nuevo.'], 419);
    }
    handle_api($action, $body);
}

/* Recarga de datos para el panel */
if ($method === 'GET' && isset($_GET['load'])) {
    if (!current_user()) {
        json_out(['ok' => false, 'error' => 'Sesión expirada.'], 401);
    }
    json_out([
        'ok'        => true,
        'catalogo'  => array_values(clean_catalog(read_json_file(CATALOG_FILE, []))),
        'contenido' => clean_content(read_json_file(CONTENT_FILE, [])),
    ]);
}

$configured = is_file(AUTH_FILE);
$auth       = $configured ? auth_load() : null;

/* Primera configuración */
if (!$configured) {
    $error = '';
    if ($method === 'POST') {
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
                $secret = bin2hex(random_bytes(32));
                if (!auth_save($user, password_hash($pass, PASSWORD_DEFAULT), $secret)) {
                    $error = 'No se pudo guardar el administrador. Revisa que la carpeta data/ exista y tenga permisos de escritura.';
                } else {
                    $fresh = auth_load();
                    if ($fresh) {
                        login_user($fresh);
                    }
                    clear_cookie(CSRF_COOKIE);
                    header('Location: ' . admin_url());
                    exit;
                }
            }
        }
    }
    render_auth('setup', $error, (string) ($_POST['user'] ?? ''));
    exit;
}

/* Archivo de configuración dañado */
if (!$auth) {
    render_auth('broken', 'El archivo data/admin-auth.php existe pero no es válido.');
    exit;
}

/* Inicio de sesión */
$user = current_user();
if (!$user) {
    $error = '';
    if ($method === 'POST') {
        if (!check_csrf($_POST['csrf'] ?? '')) {
            $error = 'Sesión expirada. Recarga la página e intenta de nuevo.';
        } elseif (login_locked()) {
            $error = 'Demasiados intentos fallidos. Espera 5 minutos.';
        } else {
            $loginUser = trim((string) ($_POST['user'] ?? ''));
            $pass      = (string) ($_POST['pass'] ?? '');
            if (hash_equals((string) $auth['user'], $loginUser)
                && password_verify($pass, (string) $auth['hash'])) {
                login_user($auth);
                clear_login_attempts();
                clear_cookie(CSRF_COOKIE);
                header('Location: ' . admin_url());
                exit;
            }
            register_failed_login();
            usleep(350000);
            $error = 'Usuario o contraseña incorrectos.';
        }
    }
    render_auth('login', $error, (string) ($_POST['user'] ?? ''));
    exit;
}

/* Panel */
render_dashboard($user);
