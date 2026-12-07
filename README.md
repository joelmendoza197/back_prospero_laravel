# Próspero · API (backend)

API REST de **Próspero**, una plataforma para organizar las finanzas de un hogar: ingresos, presupuestos por categorías, gastos, ahorros, metas y deudas.

Este repositorio es el **backend** (Laravel). El frontend (React) está en
[front_prospero_laravel_react](https://github.com/joelmendoza197/front_prospero_laravel_react).

## Funcionalidades

- **Cuentas**: registro con confirmación de correo, inicio de sesión con tokens (Sanctum), recuperación de contraseña, cambio de correo con confirmación, foto de perfil.
- **Ingresos** del mes, incluidos los retiros de ahorro y el saldo que pasa de un mes cerrado.
- **Presupuestos** mensuales por categorías, con plantillas (por porcentaje o por montos fijos), categoría fija de Ahorros, ahorros adicionales y categorías de pago de deuda.
- **Gastos** que se descuentan del saldo de cada categoría; los de una categoría de deuda registran automáticamente el pago de la cuota.
- **Ahorros** con depósitos asignables a metas y retiros que vuelven como saldo para presupuestar.
- **Metas** con aporte mensual fijo o porcentual y predicción de avance.
- **Deudas** con tabla de amortización (sin interés, francés o alemán) y bloqueo de pagos cuando la deuda está saldada.
- **Cierre de mes**: lo que sobró pasa al mes siguiente o a ahorros, y el mes queda bloqueado.
- **Inicio (dashboard)** con indicadores y series para gráficas.
- **Privacidad**: registro del consentimiento, exportación de los datos en JSON y eliminación de la cuenta.

## Requisitos

- PHP 8.0 o superior con las extensiones `pdo_pgsql`, `mbstring`, `fileinfo` y `openssl`
- Composer 2
- PostgreSQL 13 o superior

## Instalación

```bash
git clone https://github.com/joelmendoza197/app_prospero_react.git
cd app_prospero_react

composer install
cp .env.example .env
php artisan key:generate
```

Crea la base de datos y completa en `.env` los datos de conexión (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). Luego:

```bash
php artisan migrate
php artisan storage:link   # para servir las fotos de perfil
php artisan serve          # http://127.0.0.1:8000
```

### Variables de entorno principales

| Variable | Para qué sirve |
|---|---|
| `FRONTEND_URL` | Dirección del frontend. Los enlaces de los correos apuntan aquí y CORS solo acepta este origen. |
| `DB_*` | Conexión a PostgreSQL (`DB_CONNECTION=pgsql`). |
| `MAIL_*` | Envío de correos. Con `MAIL_MAILER=log` se escriben en `storage/logs/` (útil en desarrollo). Con Gmail usa una *contraseña de aplicación*, entre comillas si tiene espacios. |
| `SANCTUM_EXPIRATION` | Minutos de vida de una sesión (por defecto 720). |
| `LEGAL_VERSION` | Versión vigente de los Términos y la Política de Privacidad. Si cambia, cada usuario debe aceptarla otra vez. |

Para comprobar el correo: `php artisan correo:prueba tu@correo.com`.

### Tareas programadas

Limpian a diario las sesiones vencidas y los enlaces de verificación y recuperación vencidos. En el servidor agrega este cron:

```
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

## Endpoints

Todas las rutas empiezan con `/api` y responden JSON. Salvo las públicas, requieren el encabezado `Authorization: Bearer <token>`.

**Públicas**

| Método | Ruta | Descripción |
|---|---|---|
| POST | `/register` | Crear cuenta (requiere `acepta_terminos`) |
| POST | `/login` | Iniciar sesión |
| POST | `/verificar-correo` | Confirmar el correo con el token del enlace |
| POST | `/reenviar-verificacion` | Reenviar el enlace de confirmación |
| POST | `/olvide-contrasena` | Pedir el enlace para restablecer la contraseña |
| POST | `/restablecer-contrasena/validar` | Comprobar un enlace de recuperación |
| POST | `/restablecer-contrasena` | Guardar la nueva contraseña |

**Con sesión**

| Recurso | Rutas |
|---|---|
| Sesión | `POST /logout` |
| Perfil | `GET·PUT·DELETE /perfil`, `PUT /perfil/password`, `POST·DELETE /perfil/avatar`, `POST /perfil/aceptar-terminos`, `GET /perfil/exportar`, `POST /perfil/correo-pendiente/reenviar`, `DELETE /perfil/correo-pendiente` |
| Inicio | `GET /dashboard?mes=YYYY-MM` |
| Ingresos | `GET·POST /ingresos`, `PUT·DELETE /ingresos/{id}` |
| Presupuestos | `GET /presupuestos?mes=YYYY-MM`, `POST /presupuestos`, `PUT·DELETE /presupuestos/{id}`, `POST /presupuestos/{id}/items`, `PUT·DELETE /presupuestos/{id}/items/{item}` |
| Plantillas | `GET /plantillas`, `POST /presupuestos/{id}/plantilla`, `DELETE /plantillas/{id}` |
| Cierre de mes | `GET /cierres`, `GET /cierres/{mes}`, `POST /cierres`, `DELETE /cierres/{mes}` |
| Gastos | `GET /gastos?mes=YYYY-MM`, `POST /gastos`, `PUT·DELETE /gastos/{id}` |
| Ahorros | `GET·POST /ahorros`, `PUT·DELETE /ahorros/{id}`, `POST /ahorros/retirar` |
| Metas | `GET·POST /metas`, `PUT·DELETE /metas/{id}` |
| Deudas | `GET·POST /deudas`, `PUT·DELETE /deudas/{id}`, `POST /deudas/{id}/pagos`, `DELETE /deudas/{id}/pagos/{cuota}` |

## Seguridad

- Contraseñas con bcrypt y requisitos mínimos (8 caracteres, letras y números).
- Límite de intentos en inicio de sesión, registro y envío de correos.
- Cada usuario solo accede a sus propios datos.
- Enlaces de un solo uso y con vencimiento; en la base se guarda solo su hash.
- Cabeceras de seguridad en todas las respuestas y `Cache-Control: no-store` en la API.

Antes de publicar en producción revisa **[SEGURIDAD.md](SEGURIDAD.md)**: `APP_DEBUG=false`, HTTPS, el cron y los pendientes conocidos (Laravel 8 ya no recibe parches de seguridad; se recomienda migrar a Laravel 11/12).

## Tecnologías

Laravel 8 · PHP 8 · PostgreSQL · Laravel Sanctum
