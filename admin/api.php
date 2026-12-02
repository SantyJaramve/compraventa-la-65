<?php
require __DIR__ . '/bootstrap.php';

if (!auth_exists() || !is_logged_in()) {
    json_out(['ok' => false, 'error' => 'Sesión expirada. Inicia sesión de nuevo.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['load'])) {
    $catalogo  = read_json_file(CATALOG_FILE, []);
    $contenido = clean_content(read_json_file(CONTENT_FILE, []));
    json_out([
        'ok'        => true,
        'catalogo'  => is_array($catalogo) ? array_values($catalogo) : [],
        'contenido' => $contenido,
    ]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$isMultipart = stripos($contentType, 'multipart/form-data') !== false;

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
if (!check_csrf($csrf)) {
    json_out(['ok' => false, 'error' => 'Sesión expirada. Recarga la página e intenta de nuevo.'], 419);
}

$body   = [];
$action = '';
if ($isMultipart) {
    $action = (string) ($_POST['action'] ?? '');
} else {
    $raw  = file_get_contents('php://input');
    $data = json_decode((string) $raw, true);
    if (!is_array($data)) {
        json_out(['ok' => false, 'error' => 'Datos inválidos.'], 400);
    }
    $body   = $data;
    $action = (string) ($data['action'] ?? '');
}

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
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, 1600 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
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
            $path = handle_upload($_FILES['photo'] ?? null, (string) ($_POST['ref'] ?? 'moto'));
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
            if (!auth_save((string) $auth['user'], password_hash($new, PASSWORD_DEFAULT))) {
                throw new RuntimeException('No se pudo guardar la nueva contraseña.');
            }
            json_out(['ok' => true]);
            break;

        default:
            json_out(['ok' => false, 'error' => 'Acción no válida.'], 400);
    }
} catch (Throwable $ex) {
    json_out(['ok' => false, 'error' => $ex->getMessage()], 400);
}
