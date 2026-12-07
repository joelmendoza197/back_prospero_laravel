# Seguridad y privacidad de Próspero

## Antes de publicar en producción

1. **`.env` de producción**
   - `APP_ENV=production` y `APP_DEBUG=false` (con `true` los errores muestran rutas, consultas y trazas internas).
   - `APP_URL` y `FRONTEND_URL` con las direcciones públicas **https://**. CORS solo acepta `FRONTEND_URL`.
   - `LOG_LEVEL=warning`.
   - `MAIL_MAILER=smtp` (nunca `log`: escribiría en el log los enlaces de confirmación y recuperación).
   - Contraseña de aplicación de Gmail **nueva** (la anterior quedó expuesta durante el desarrollo) y entre comillas.
2. **HTTPS obligatorio** en el frontend y en la API (certificado TLS, p. ej. Let's Encrypt). La API envía HSTS automáticamente cuando recibe peticiones por HTTPS.
3. **Programador de tareas** (limpia tokens vencidos, enlaces de verificación y de recuperación):
   ```
   * * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
   ```
4. `php artisan config:cache` y `php artisan route:cache` tras cada despliegue.
5. `php artisan storage:link` para servir las fotos de perfil.
6. Cabeceras del servidor web del **frontend** (Nginx/Apache):
   - `Content-Security-Policy: default-src 'self'; img-src 'self' data: https://API; connect-src 'self' https://API; style-src 'self' 'unsafe-inline'; script-src 'self' 'sha256-…'` (calcular el hash del script de tema de `index.html`), `frame-ancestors 'none'`.
   - `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `Strict-Transport-Security`.
7. Completar los datos del responsable en `src/pages/Legal/legal.js` y hacer revisar los textos legales por un abogado.

## Pendiente de fondo

- **Laravel 8 ya no recibe parches de seguridad** (`composer audit`: 28 avisos en `laravel/framework`, incluidos críticos, y 1 en `league/flysystem` 1.x, que Laravel 8 exige). Solución: migrar a Laravel 11/12 (PHP 8.2+). Requiere cambios en el código y pruebas completas.
- **El frontend usa `react-scripts` (Create React App), abandonado.** Sus avisos de `npm audit` son de las herramientas de compilación, no del código que llega al navegador. Solución: migrar a Vite.
- **Token de sesión en `localStorage`**: un XSS podría leerlo. Mitigado (React escapa todo el contenido, no hay HTML sin escapar, CSP recomendada arriba). Alternativa más robusta: sesión con cookie `HttpOnly` de Sanctum (cambia el flujo de autenticación).

## Versión de los documentos legales

Al cambiar los Términos o la Política, actualizar `LEGAL_VERSION` en `.env` y `LEGAL_VERSION` en `src/pages/Legal/legal.js`. Cada usuario deberá aceptar la nueva versión al ingresar.
