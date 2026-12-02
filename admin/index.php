<?php
require __DIR__ . '/bootstrap.php';
require_login();

$catalogo  = clean_catalog(read_json_file(CATALOG_FILE, []));
$contenido = clean_content(read_json_file(CONTENT_FILE, []));

$boot = [
    'base'     => SITE_BASE,
    'user'     => current_user(),
    'csrf'     => csrf_token(),
    'catalogo' => array_values($catalogo),
    'contenido'=> $contenido,
];
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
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
<link rel="stylesheet" href="style.css">
</head>
<body>
<header class="top"><div class="wrap">
  <div class="brand"><b>65</b><span>Admin</span></div>
  <div class="right">
    <span class="pill on" id="userPill"><?= e(current_user()) ?></span>
    <a href="<?= e(SITE_BASE) ?>/" target="_blank" rel="noopener">Ver sitio ↗</a>
    <a href="logout.php">Salir</a>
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
      <p class="muted">Usuario actual: <b><?= e(current_user()) ?></b></p>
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
      <p class="muted">El catálogo vive en <code>data/catalogo.json</code> y el contenido en <code>data/contenido.json</code>. Las fotos se guardan en <code>assets/motos/</code>. Todo queda en este hosting, sin GitHub.</p>
      <p class="muted">Recuerda respaldar las carpetas <code>data/</code> y <code>assets/motos/</code> desde cPanel de vez en cuando.</p>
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
<script src="app.js"></script>
</body>
</html>
