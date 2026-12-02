# Admin · Compraventa La 65

Panel privado para administrar el catálogo de motos y el contenido de la web.
Funciona con **PHP** en la misma carpeta del sitio. No usa GitHub ni servicios externos.

## 1. Subir la web al hosting

Sube toda la carpeta del proyecto al hosting (cPanel → Administrador de archivos, o por FTP).
Debe quedar algo así:

```
public_html/
├── index.html
├── logo.png
├── imgma.png
├── data/
│   ├── catalogo.json
│   └── contenido.json
├── assets/
│   └── motos/
└── admin/
    ├── index.php
    ├── api.php
    ├── login.php
    └── ...
```

## 2. Permisos (muy importante)

El admin necesita **escribir** en dos lugares:

- `data/` → permisos **755** (o 775 si el hosting lo pide)
- `assets/motos/` → permisos **755** (o 775)
- `admin/secure/` → permisos **755**

Desde cPanel: clic derecho en la carpeta → *Change Permissions*.
Si al guardar sale un error de permisos, es casi siempre esto.

## 3. Crear el administrador

1. Abre `https://tudominio.com/admin/`.
2. La primera vez aparece **Crear administrador**.
3. Elige usuario y contraseña (mínimo 8 caracteres) y pulsa **Crear y entrar**.
4. Esa pantalla solo aparece una vez. Guarda las credenciales.

> La contraseña se guarda cifrada en `admin/secure/auth.php`, un archivo privado
> que no se puede abrir desde el navegador. No se versiona en git.

## 4. Entrar al panel (acceso oculto)

El admin **no** aparece en el menú de la web. Se abre así:

- **5 toques seguidos** sobre el logo de la web (arriba a la izquierda), o
- **Ctrl + Shift + A** en el computador.

También puedes entrar directo a `https://tudominio.com/admin/` y guardarlo en favoritos.

## 5. Qué se puede hacer

**Catálogo**
- Agregar, editar y borrar motos.
- Precio, año, estado (Disponible / Reservada / Vendida / Próximamente), kilometraje y ciudad.
- Subir foto: se reduce y optimiza sola (máx. 1600 px, JPG).
- Reordenar con ↑ / ↓ para elegir en qué orden aparecen.
- Buscar por marca o modelo.
- Descargar un respaldo del catálogo.

**Contenido**
- WhatsApp, teléfono visible, Facebook y texto de atención.
- Seguidores de Facebook.
- Título de portada (2 líneas), párrafo y eslogan.

**Cuenta**
- Cambiar la contraseña.
- Descargar respaldo.

Los cambios se ven **al instante** en la web (no hay que esperar despliegues).

## 6. Dónde quedan los datos

- Catálogo: `data/catalogo.json`
- Contenido: `data/contenido.json`
- Fotos: `assets/motos/`
- Usuario y contraseña cifrada: `admin/secure/auth.php`

## 7. Respaldos

Desde cPanel, descarga de vez en cuando:

- la carpeta `data/`
- la carpeta `assets/motos/`

Con eso puedes restaurar el catálogo y las fotos si algo pasa.

## 8. Seguridad incluida

- Login con contraseña cifrada (`password_hash`).
- Sesiones PHP con cookies `HttpOnly` y `SameSite`.
- Token CSRF en cada acción.
- Límite de 5 intentos fallidos (bloqueo de 5 minutos).
- Validación de imágenes reales con `getimagesize`.
- Bloqueo de ejecución de scripts en `assets/motos/`.
- `admin/secure/` cerrado por `.htaccess`.
- El panel no se indexa (`noindex` + `robots.txt`).

## Nota sobre GitHub Pages

GitHub Pages **no ejecuta PHP**. El admin solo funciona en el hosting final
(PHP 7.4 o superior; recomendado PHP 8). En la demo de GitHub Pages el enlace
`/admin/` dará error 404: es normal.
