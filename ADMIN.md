# Admin · Compraventa La 65

Panel para administrar el catálogo y el contenido de la web sin tocar código.

## Abrir el panel

https://santyjaramve.github.io/compraventa-la-65/admin.html

Guárdalo como marcador o agrégalo a la pantalla de inicio del celular.
El panel no aparece en Google y no puede publicar nada sin un token.

## Configurar por primera vez

1. Abre el enlace del admin.
2. Entra a **github.com/settings/personal-access-tokens/new** (el panel tiene el enlace).
3. Nombre: `La 65 Admin`.
4. **Repository access** → **Only select repositories** → `compraventa-la-65`.
5. **Permissions** → **Contents** → **Read and write**.
6. Genera el token, cópialo y pégalo en el panel. Pulsa **Conectar**.

El token se guarda solo en ese navegador. Si cambias de celular o navegador, pega el token de nuevo.

## Catálogo

- **Agregar moto**: llena marca/referencia, año, precio, estado y (opcional) foto, km y ciudad.
- **Editar**: cambia cualquier dato.
- **↑ / ↓**: cambia el orden en que aparecen.
- **Borrar**: elimina la moto.
- **Foto**: se optimiza automáticamente antes de subirla (no necesitas editarla antes).

Cada acción se publica al instante haciendo un commit en el repositorio.
La web tarda **~1 minuto** en mostrar los cambios (GitHub Pages).

## Contenido

Permite cambiar:

- WhatsApp, teléfono visible, Facebook y texto de atención.
- Seguidores de Facebook (texto).
- Título de portada (línea 1 y 2), párrafo y eslogan.

Pulsa **Publicar contenido** y espera ~1 minuto.

## Dónde quedan los datos

- Catálogo: `data/catalogo.json`
- Contenido: `data/contenido.json`
- Fotos: `assets/motos/`

Puedes descargar un respaldo del catálogo desde el botón **Descargar respaldo (JSON)**.
