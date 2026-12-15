# familyhold-web

## Publicación en Ferozo

Generá el paquete de producción con `node hosting/build.mjs build/ferozo`.
Comprimí el contenido de la carpeta, incluido `.htaccess`, con las rutas relativas a la raíz del ZIP. Extraelo en `public_html` y verificá el sitio en `https://www.familyhold.com.ar/`. GitHub Pages sigue publicando la versión estática de `dist/`.

El formulario de producción requiere PHP con cURL, sesiones y salida SMTP al puerto 465. Guardá una copia de `hosting/contact-config.example.php` como `familyhold-contact.php` en la raíz de la cuenta, **fuera de `public_html`**, con permisos privados. Completá allí la contraseña de `consultas@familyhold.com.ar` y las claves de reCAPTCHA v2 de casilla para `familyhold.com.ar`. Si falta la configuración, la página conserva los canales de contacto directos. Antes de dar el formulario por activo, verificá el desafío y la recepción de un envío de prueba en el buzón.
Nueva web de Family Hold: sitio de terapia de pareja y familiar, preparado para trabajar con Codex.
