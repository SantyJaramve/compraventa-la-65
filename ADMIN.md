# Admin · Compraventa La 65

Panel privado para administrar el catálogo de motos y el contenido de la web.
Es **un solo archivo** (`admin.php`) que funciona en hosting con PHP, incluido
**InfinityFree**. No usa GitHub, no usa sesiones PHP y no necesita carpetas
especiales.

## 1. Qué archivos subir

Sube estos archivos a la carpeta **`htdocs`** de InfinityFree:

```
htdocs/
├── admin.php
├── index.html
├── logo.png
├── imgma.png
├── robots.txt
├── sitemap.xml
├── data/
│   ├── catalogo.json
│   └── contenido.json
└── assets/
    └── motos/          (puede quedar vacía)
```

> El ZIP `compraventa-la-65-hosting.zip` ya trae esta estructura.
> **No** subas `data/admin-auth.php`: ese archivo se crea solo en el servidor
> la primera vez que configuras el admin.

## 2. Cómo subirlo en InfinityFree

El administrador de archivos de InfinityFree suele fallar con varios archivos.
Usa **FileZilla** (FTP):

1. Entra al panel de InfinityFree y busca los datos **FTP** (host, usuario y contraseña).
2. Abre FileZilla y conéctate.
3. Entra a la carpeta **`htdocs`**.
4. Arrastra los archivos y carpetas del ZIP ya descomprimido.
5. Si `data/` o `assets/motos/` no existen, créalas con clic derecho → *Create directory*.

No hace falta cambiar permisos (CHMOD): en InfinityFree el PHP ya escribe como
el usuario de la cuenta. Los límites del hosting son 1 MB para archivos PHP y
10 MB para los demás; `admin.php` pesa mucho menos.

## 3. Crear el administrador (solo la primera vez)

1. Abre `https://tudominio.com/admin.php`.
2. Aparece **Crear administrador**.
3. Elige usuario y contraseña (mínimo 8 caracteres) y pulsa **Crear y entrar**.
4. Guarda esas credenciales. Esa pantalla solo sale una vez.

La contraseña queda cifrada en `data/admin-auth.php`, un archivo privado que no
se puede leer desde el navegador y que **no** se sube desde tu computador.

## 4. Entrar al panel

El admin no aparece en el menú de la web. Se abre así:

- **5 toques seguidos** sobre el logo de la web (arriba a la izquierda), o
- **Ctrl + Alt + A** en el computador, o
- directo a `https://tudominio.com/admin.php` (guárdalo en favoritos).

## 5. Qué se puede hacer

**Catálogo**
- Agregar, editar y borrar motos.
- Precio, año, estado (Disponible / Reservada / Vendida / Próximamente),
  kilometraje y ciudad.
- Subir foto: se reduce y optimiza sola (máximo 1600 px, JPG).
- Reordenar con ↑ / ↓ para elegir en qué orden aparecen.
- Buscar por marca o modelo.
- Descargar un respaldo del catálogo.

**Contenido**
- WhatsApp, teléfono visible, Facebook y texto de atención.
- Seguidores de Facebook.
- Título de portada (2 líneas), párrafo y eslogan.

**Cuenta**
- Cambiar la contraseña.
- Descargar respaldo del catálogo.

Los cambios se ven **al instante** en la web: no hay que esperar despliegues.

## 6. Dónde quedan los datos

- Catálogo: `data/catalogo.json`
- Contenido: `data/contenido.json`
- Fotos: `assets/motos/`
- Usuario, contraseña cifrada y clave de la cookie: `data/admin-auth.php`
- Intentos de login: `data/.login-attempts.json` (se puede borrar)

Todo queda en tu hosting. Nada pasa por GitHub.

## 7. Respaldos

Por FTP, descarga de vez en cuando:

- la carpeta `data/`
- la carpeta `assets/motos/`

Con eso puedes restaurar el catálogo y las fotos si algo pasa.

## 8. Seguridad incluida

- Login con contraseña cifrada (`password_hash`).
- Cookie de sesión firmada con HMAC (sin sesiones PHP).
- Token CSRF en cada acción.
- Límite de 5 intentos fallidos (bloqueo de 5 minutos).
- Validación de imágenes reales con `getimagesize`.
- El panel no se indexa (`noindex` y `robots.txt`).
- El archivo privado `data/admin-auth.php` no se puede abrir desde el navegador.

## 9. Si olvidas la contraseña

1. Por FTP, borra `data/admin-auth.php`.
2. Abre `admin.php`: volverá a pedir **Crear administrador**.
3. Crea el usuario y la contraseña nuevos de inmediato.

Esto no borra el catálogo ni las fotos.

## 10. Problemas comunes

- **Sale 404 al abrir `admin.php`**: el archivo no está en `htdocs`, o estás
  usando otro dominio/subdominio.
- **“No se pudo guardar…”**: falta la carpeta `data/` o no tiene permisos de
  escritura. Créala por FTP dentro de `htdocs`.
- **“No se puede escribir en assets/motos”**: crea la carpeta `assets/motos/`
  dentro de `htdocs`.
- **La foto no sube**: usa JPG, PNG o WebP de menos de 8 MB.
- **El login se queda cargando o vuelve a pedir contraseña**: entra siempre con
  el mismo dominio (con o sin `www`) y permite cookies para el sitio.
- **Pantalla en blanco o error 500**: revisa que el hosting tenga PHP 7.4 o
  superior (InfinityFree usa PHP 8) y mira el registro de errores del panel.

## Nota sobre GitHub Pages

GitHub Pages **no ejecuta PHP**. El admin solo funciona en el hosting final
(InfinityFree u otro hosting con PHP). En la demo de GitHub Pages, `admin.php`
se descarga o da error: es normal. La web pública sí funciona en ambos.
