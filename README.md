# MedicalApp — Sistema de Gestión Clínica

Aplicación web de gestión médica y hospitalaria construida con **Laravel 13**, **PHP 8.3**, **Inertia.js v3**, **Vue 3**, **Wayfinder**, **Tailwind CSS v4**, **PostgreSQL 14** y **Redis 7**, completamente contenerizada con **Docker Compose**.

---

## Stack Tecnológico

| Capa | Tecnología |
| --- | --- |
| Backend | Laravel 13, PHP 8.3-FPM, Laravel Fortify, Wayfinder, Pest v4, Pint |
| Frontend | Vue 3, TypeScript, Inertia.js v3, Tailwind CSS v4, Reka UI, Vite |
| Base de Datos | PostgreSQL 14 (`postgres:14-alpine`) |
| Caché y Sesiones | Redis 7 (`redis:7-alpine`, extensión `phpredis`) |
| Servidor Web | Nginx 1.27 (`nginx:1.27-alpine`) |
| Administración DB | pgAdmin 4 (`dpage/pgadmin4:latest`) |

---

## Arquitectura Docker

El entorno definido en [`docker-compose.yml`](./docker-compose.yml) levanta **6 servicios** conectados mediante la red interna `medicalapp_net`:

| Servicio | Contenedor | Imagen / Build | Puerto por defecto | Función |
| --- | --- | --- | --- | --- |
| `nginx` | `medicalapp_nginx` | `nginx:1.27-alpine` | `8080 → 80` | Proxy HTTP/FastCGI hacia `app:9000` y archivos estáticos |
| `app` | `medicalapp_app` | `Dockerfile` (`php:8.3-fpm` + Node 22 + Composer 2) | Interno (`9000`) | Aplicación Laravel + PHP-FPM con OPcache y `phpredis` |
| `queue` | `medicalapp_queue` | `Dockerfile` (`medicalapp-php:8.3`) | — | Worker de colas (`php artisan queue:work`) |
| `postgres` | `medicalapp_postgres` | `postgres:14-alpine` | `5432 → 5432` | Base de datos PostgreSQL 14 (zona horaria `America/Caracas`) |
| `redis` | `medicalapp_redis` | `redis:7-alpine` | `6379 → 6379` | Caché (`CACHE_STORE=redis`) y sesiones (`SESSION_DRIVER=redis`) con persistencia AOF |
| `pgadmin` | `medicalapp_pgadmin` | `dpage/pgadmin4:latest` | `5051 → 80` | Panel web de administración de PostgreSQL (servidor preconfigurado) |

### Volúmenes nombrados (rendimiento y persistencia)

- `postgres_data`: persistencia de la base de datos PostgreSQL.
- `redis_data`: persistencia AOF de Redis.
- `pgadmin_data`: configuración y credenciales internas de pgAdmin 4.
- `vendor_data`, `storage_views_data`, `bootstrap_cache_data`: volúmenes nativos de Linux que evitan cuellos de botella de E/S en Windows/WSL2 y aceleran la carga de Laravel.

### Archivos de configuración Docker

- [`Dockerfile`](./Dockerfile): PHP 8.3-FPM, extensiones (`pdo_pgsql`, `pgsql`, `gd`, `zip`, `intl`, `bcmath`, `exif`, `pcntl`, `opcache`, `redis`), Node.js 22 y Composer 2.
- [`docker/php/php.ini`](./docker/php/php.ini): límites de memoria/carga (`512M` / `20M`), zona horaria `America/Caracas`, `realpath_cache` y ajuste de `OPcache`.
- [`docker/php/entrypoint.sh`](./docker/php/entrypoint.sh): crea directorios de `storage/`, ajusta permisos, instala `vendor/` si no existe y enlaza `public/storage`.
- [`docker/nginx/default.conf`](./docker/nginx/default.conf): compresión Gzip, cabeceras de seguridad, servicio de `/storage/` y FastCGI hacia `app:9000`.
- [`docker/pgadmin/servers.json`](./docker/pgadmin/servers.json): registra automáticamente el servidor **MedicalApp PostgreSQL 14** en pgAdmin.

---

## Requisitos Previos

- **Docker Desktop** (Windows/macOS) o **Docker Engine + Docker Compose v2** (Linux).
- **Git**.
- *(Opcional)* **Node.js 22+** en el host si prefieres compilar el frontend fuera del contenedor (también está disponible dentro de `medicalapp_app`).

---

## Instalación y Puesta en Marcha Rápida

### 1. Clonar el repositorio

```bash
git clone <url-del-repositorio> app_salud_laravel_13
cd app_salud_laravel_13
```

### 2. Preparar el archivo de entorno (`.env`)

Copia la plantilla preconfigurada para Docker (`.env.docker`) a `.env`:

**PowerShell (Windows):**
```powershell
Copy-Item .env.docker .env
```

**Bash (Linux / macOS / Git Bash):**
```bash
cp .env.docker .env
```

### 3. Construir e iniciar los contenedores

```bash
docker compose up -d --build
```

> El entrypoint de `medicalapp_app` instala automáticamente las dependencias de Composer si el volumen `vendor_data` está vacío y crea el enlace simbólico `public/storage`.

Verifica que los 6 contenedores estén activos (`Up` / `healthy`):

```bash
docker compose ps
```

### 4. Generar `APP_KEY`, migrar y poblar la base de datos

```bash
docker exec -it medicalapp_app php artisan key:generate
docker exec -it medicalapp_app php artisan migrate --seed
```

### 5. Instalar dependencias y compilar el frontend (Vite + Wayfinder)

Puedes ejecutarlo directamente dentro del contenedor `medicalapp_app`:

```bash
docker exec -it medicalapp_app npm install
docker exec -it medicalapp_app npm run build
```

*(Alternativamente, si tienes Node.js 22+ instalado en tu máquina, puedes ejecutar `npm install` y `npm run build` en el host.)*

### 6. Optimizar caché de Laravel

```bash
docker exec -it medicalapp_app php artisan optimize
```

¡Listo! La aplicación ya está disponible en **[http://localhost:8080](http://localhost:8080)**.

---

## Accesos y Credenciales por Defecto

### Servicios Web

| Servicio | URL | Usuario / Correo | Contraseña |
| --- | --- | --- | --- |
| **MedicalApp** | `http://localhost:8080` | Ver cuentas de prueba abajo | `12345678` |
| **pgAdmin 4** | `http://localhost:5051` | `admin@medicalapp.com` | `admin1234` |
| **PostgreSQL 14** | `localhost:5432` (interno: `postgres:5432`) | `medicalapp` (DB: `medicalapp`) | `secret` |
| **Redis 7** | `localhost:6379` (interno: `redis:6379`) | Sin usuario | Sin contraseña |

> En **pgAdmin 4**, el servidor **MedicalApp PostgreSQL 14** ya aparece preconfigurado (`Host: postgres`, `Port: 5432`, `Username: medicalapp`). Al abrirlo por primera vez, ingresa la contraseña de PostgreSQL (`secret`).

### Usuarios de Prueba (creados con `db:seed`)

Todas las cuentas de prueba usan la contraseña **`12345678`**:

| Rol | Correo electrónico | Contraseña |
| --- | --- | --- |
| Superusuario | `superusuario@test.com` | `12345678` |
| Administrador | `admin@test.com` | `12345678` |
| Doctor | `doctor@test.com` | `12345678` |
| Personal de Enfermería | `enfermeria@test.com` | `12345678` |
| Personal Asistencial | `asistencial@test.com` | `12345678` |
| Paciente | `paciente@test.com` | `12345678` |

---

## Variables de Entorno Personalizables (Docker)

Puedes sobreescribir puertos y credenciales desde `.env` antes de levantar Docker:

```env
# Puertos expuestos en el host
APP_PORT=8080
DB_EXTERNAL_PORT=5432
PGADMIN_PORT=5051
REDIS_EXTERNAL_PORT=6379

# Base de datos PostgreSQL en Docker
DOCKER_DB_DATABASE=medicalapp
DOCKER_DB_USERNAME=medicalapp
DOCKER_DB_PASSWORD=secret

# pgAdmin 4
PGADMIN_DEFAULT_EMAIL=admin@medicalapp.com
PGADMIN_DEFAULT_PASSWORD=admin1234

# Caché y sesiones en Redis
DOCKER_CACHE_STORE=redis
DOCKER_SESSION_DRIVER=redis

# OpenVidu — Videollamadas clínicas (opcional; sin configurar usa vista previa WebRTC local)
OPENVIDU_URL=
OPENVIDU_SECRET=
OPENVIDU_VERIFY_SSL=true
OPENVIDU_TIMEOUT=8
```

---

## Módulo de Videollamada (Telemedicina con OpenVidu)

MedicalApp incluye un módulo completo de **Telemedicina** (`/telemedicine`) construido alrededor del componente [`TelemedicineVideoStage.vue`](./resources/js/components/telemedicine/TelemedicineVideoStage.vue), el cliente WebRTC/WebSocket [`openviduClient.ts`](./resources/js/lib/openviduClient.ts) y el servicio backend [`OpenViduService.php`](./app/Services/Telemedicine/OpenViduService.php).

### Modos de Operación

El componente funciona en **dos modos automáticos** sin necesidad de compilaciones separadas:

1. **Modo OpenVidu Server (`mode: "openvidu"`):** cuando `OPENVIDU_URL` y `OPENVIDU_SECRET` están configurados en `.env`, Laravel crea o reutiliza la sala vía REST (`POST /openvidu/api/sessions`), genera un token WebRTC seguro por participante (`POST /openvidu/api/sessions/{sessionId}/connection`) con autenticación Basic (`OPENVIDUAPP`) y el cliente Vue abre el canal de señalización WebSocket (`wss://`) con latidos (`ping`) cada 5 segundos.
2. **Modo Vista Previa WebRTC Local (`mode: "local_preview"`):** si las variables `OPENVIDU_*` no están configuradas o el servidor OpenVidu no responde, el componente degrada automáticamente a vista previa local (`getUserMedia` / `getDisplayMedia`) manteniendo 100% operativo el panel clínico en tiempo real.

### Arquitectura de Archivos

| Capa | Archivo | Responsabilidad |
| --- | --- | --- |
| Configuración | [`config/services.php`](./config/services.php) | Lee `OPENVIDU_URL`, `OPENVIDU_SECRET`, `OPENVIDU_VERIFY_SSL` y `OPENVIDU_TIMEOUT` |
| Backend OpenVidu | [`app/Services/Telemedicine/OpenViduService.php`](./app/Services/Telemedicine/OpenViduService.php) | Crea salas, emite tokens WebRTC y cierra sesiones en OpenVidu Server |
| Backend Clínico | [`app/Services/Telemedicine/TelemedicineService.php`](./app/Services/Telemedicine/TelemedicineService.php) | Gestiona sesiones, notas evolutivas, récipes, órdenes de laboratorio y constancias |
| Controlador | [`app/Http/Controllers/Telemedicine/TelemedicineController.php`](./app/Http/Controllers/Telemedicine/TelemedicineController.php) | Expone la vista Inertia y endpoints JSON CSRF-protegidos sin recargar el video |
| Autorización | [`app/Policies/TelemedicineSessionPolicy.php`](./app/Policies/TelemedicineSessionPolicy.php) | Restringe acceso por rol activo (`telemedicine.read` / `telemedicine.create`) y participación |
| Cliente WebRTC | [`resources/js/lib/openviduClient.ts`](./resources/js/lib/openviduClient.ts) | Wrapper `fetch` con CSRF, captura de cámara/micrófono/pantalla, manejo de errores y señalización WS |
| Escenario de Video | [`resources/js/components/telemedicine/TelemedicineVideoStage.vue`](./resources/js/components/telemedicine/TelemedicineVideoStage.vue) | Controles de llamada, PiP, compartir pantalla, temporizador y cierre de sesión |
| Panel Clínico | [`resources/js/components/telemedicine/TelemedicineClinicalPanel.vue`](./resources/js/components/telemedicine/TelemedicineClinicalPanel.vue) | Pestañas en vivo: Historia/Evolución, Récipes, Laboratorio y Constancias |
| Vista Principal | [`resources/js/pages/telemedicine/Index.vue`](./resources/js/pages/telemedicine/Index.vue) | Orquesta selector de consulta, escenario de video, panel lateral y vista previa de documentos |

### 1. Configuración de OpenVidu

Agrega las siguientes variables a tu archivo `.env`:

```env
# URL base del servidor OpenVidu (sin barra final)
OPENVIDU_URL=https://openvidu.tudominio.com:4443
OPENVIDU_SECRET=TU_SECRETO_OPENVIDU

# true en producción con certificado válido; false solo en desarrollo local autofirmado
OPENVIDU_VERIFY_SSL=true

# Timeout HTTP en segundos para peticiones REST hacia OpenVidu (mínimo interno: 2)
OPENVIDU_TIMEOUT=8
```

#### Levantar OpenVidu rápidamente en local para pruebas (Docker)

Si deseas probar la señalización real en desarrollo local con `openvidu-dev`:

```bash
docker run -d --name medicalapp_openvidu -p 4443:4443 \
  -e OPENVIDU_SECRET=MY_SECRET \
  openvidu/openvidu-dev:2.30.0
```

Luego configura `.env` apuntando desde el contenedor `medicalapp_app` al host local:

```env
OPENVIDU_URL=http://host.docker.internal:4443
OPENVIDU_SECRET=MY_SECRET
OPENVIDU_VERIFY_SSL=false
OPENVIDU_TIMEOUT=8
```

Aplica los cambios limpiando la caché de configuración de Laravel y reiniciando PHP-FPM:

```bash
docker exec medicalapp_app php artisan optimize:clear
docker exec medicalapp_app php artisan optimize
docker compose restart app
```

> **Requisito HTTPS en navegadores:** Las APIs `navigator.mediaDevices.getUserMedia` y `getDisplayMedia` requieren un contexto seguro (**HTTPS**). Solo funcionan sobre HTTP en `localhost` o `127.0.0.1`. En servidores remotos o red LAN debes publicar MedicalApp detrás de HTTPS con un certificado válido.

### 2. Migración, Roles y Permisos

La migración [`2026_12_10_014000_create_telemedicine_sessions_table.php`](./database/migrations/2026_12_10_014000_create_telemedicine_sessions_table.php) crea la tabla `telemedicine_sessions`, registra el módulo `telemedicine` (tipo `registro`), crea los permisos `telemedicine.read` y `telemedicine.create` y siembra una sesión demo (`TLM-2026-001`) cuando existen los usuarios `doctor@test.com` y `paciente@test.com`.

```bash
docker exec -it medicalapp_app php artisan migrate
```

| Rol activo | Permisos asignados | Capacidades en `/telemedicine` |
| --- | --- | --- |
| `superusuario` | `telemedicine.read`, `telemedicine.create` | Acceso total a sesiones, videollamada, edición clínica y cierre |
| `administrador` | `telemedicine.read`, `telemedicine.create` | Acceso a sesiones asignadas y permisos de registro |
| `doctor` | `telemedicine.read`, `telemedicine.create` | Unirse a sus consultas asignadas, documentar notas, emitir récipes/órdenes/constancias y finalizar la consulta |
| `paciente` | `telemedicine.read` | Ver y unirse únicamente a sus propias videoconsultas asignadas (solo lectura en el panel clínico) |

> Por seguridad, [`AuditLogMiddleware.php`](./app/Http/Middleware/AuditLogMiddleware.php) excluye automáticamente los campos `token` y `openvidu_token` de los registros de auditoría.

### 3. Cómo Usar el Módulo de Videollamada

1. Inicia sesión en MedicalApp (por ejemplo como `doctor@test.com`, `paciente@test.com` o `superusuario@test.com`) y abre **Vistas de Usuario → Telemedicina** (`/telemedicine`).
2. Si tienes más de una sesión asignada, elige la consulta en el selector superior.
3. Al ingresar a una sesión activa o programada, `TelemedicineVideoStage` solicita acceso a cámara (`1280×720`) y micrófono con cancelación de eco/ruido, pide el token a `POST /telemedicine/{session}/token` y arranca el temporizador de llamada.
4. **Controles disponibles en la barra de video:**
   - **Micrófono / Cámara:** silenciar audio o apagar video sin desconectar la sesión.
   - **Compartir pantalla:** captura pantalla o ventana mediante `getDisplayMedia` (ideal para mostrar estudios o imágenes clínicas).
   - **Miniatura PiP:** permite minimizar o restaurar la vista previa local.
   - **Panel clínico lateral:** botón para mostrar/ocultar el panel sin interrumpir el flujo de video.
   - **Modo sin cámara / Reintentar dispositivos:** si el navegador bloquea el permiso o no hay cámara conectada, puedes continuar en modo solo audio o sin cámara manteniendo el panel clínico 100% operativo.
   - **Finalizar consulta:** solicita confirmación, libera las pistas locales, cierra la sala en OpenVidu (`DELETE /openvidu/api/sessions/{sessionId}`) y marca la sesión como `completed`.
5. **Documentación en tiempo real sin cortar la llamada:** todas las acciones del panel lateral (guardar notas evolutivas, emitir/eliminar récipes, órdenes de laboratorio y constancias/reposos con vista previa imprimible) usan `telemedicineJsonRequest` (`fetch` JSON con CSRF), evitando navegaciones Inertia o recargas que interrumpan el `MediaStream`.

### 4. Reutilización del Componente `TelemedicineVideoStage.vue`

Si necesitas incrustar el escenario de videollamada en otra vista Vue 3 de MedicalApp:

```vue
<script setup lang="ts">
import { ref } from 'vue';
import TelemedicineVideoStage from '@/components/telemedicine/TelemedicineVideoStage.vue';
import type { TelemedicineSessionDto } from '@/types/telemedicine';

defineProps<{ session: TelemedicineSessionDto }>();
const panelOpen = ref(true);
</script>

<template>
    <TelemedicineVideoStage
        :session="session"
        :panel-open="panelOpen"
        @toggle-panel="panelOpen = !panelOpen"
        @session-ended="(payload) => console.log('Finalizada:', payload)"
        @notify="({ title, message }) => console.log(title, message)"
    />
</template>
```

| Prop / Evento | Tipo | Descripción |
| --- | --- | --- |
| Prop `session` | `TelemedicineSessionDto` | Datos de la consulta (`id`, `code`, `openvidu_session_id`, `status`, `doctor`, `patient`, `can_manage_clinical_data`) |
| Prop `panelOpen` | `boolean` | Estado visual del botón de alternancia del panel clínico lateral |
| Evento `toggle-panel` | `[]` | Emitido cuando el usuario abre o colapsa el panel lateral |
| Evento `session-ended` | `{ status: string; ended_at: string \| null }` | Emitido tras cerrar la consulta desde el diálogo de confirmación |
| Evento `notify` | `{ title: string; message: string }` | Notificaciones operativas (errores de señalización, pantalla compartida, dispositivos listos) |

### 5. Endpoints del Módulo (`/telemedicine`)

Todas las rutas están protegidas por `auth`, `verified`, `EnsureRoleSelection` y `EnsureModuleAccess`:

| Método | Ruta | Nombre | Propósito |
| --- | --- | --- | --- |
| `GET` | `/telemedicine` | `telemedicine.index` | Renderiza la vista Inertia con sesiones accesibles y estado `openviduConfigured` |
| `POST` | `/telemedicine/{telemedicineSession}/token` | `telemedicine.token` | Emite token WebRTC de OpenVidu (o payload `local_preview`) y pasa la sesión de `scheduled` a `active` |
| `PATCH` | `/telemedicine/{telemedicineSession}/notes` | `telemedicine.notes.update` | Guarda notas evolutivas clínicas en tiempo real |
| `POST` | `/telemedicine/{telemedicineSession}/prescriptions` | `telemedicine.prescriptions.store` | Agrega un récipe médico estructurado |
| `DELETE` | `/telemedicine/{telemedicineSession}/prescriptions/{prescriptionId}` | `telemedicine.prescriptions.destroy` | Elimina un récipe de la sesión |
| `POST` | `/telemedicine/{telemedicineSession}/lab-orders` | `telemedicine.lab-orders.store` | Crea una orden de laboratorio o imágenes |
| `DELETE` | `/telemedicine/{telemedicineSession}/lab-orders/{orderId}` | `telemedicine.lab-orders.destroy` | Elimina una orden de laboratorio |
| `POST` | `/telemedicine/{telemedicineSession}/certificates` | `telemedicine.certificates.store` | Emite una constancia de asistencia o reposo médico |
| `DELETE` | `/telemedicine/{telemedicineSession}/certificates/{certificateId}` | `telemedicine.certificates.destroy` | Elimina una constancia emitida |
| `POST` | `/telemedicine/{telemedicineSession}/end` | `telemedicine.end` | Finaliza la consulta y cierra la sala en OpenVidu Server |

### 6. Pruebas del Módulo de Videollamada

```bash
docker exec -it medicalapp_app php artisan test --compact tests/Feature/Telemedicine/TelemedicineTest.php
```

---

## Comandos Útiles del Día a Día

### Gestión de Contenedores

```bash
# Iniciar servicios en segundo plano
docker compose up -d

# Detener servicios (conserva datos y volúmenes)
docker compose down

# Reiniciar solo el contenedor PHP-FPM (útil tras cambios de configuración)
docker compose restart app

# Ver logs en tiempo real
docker compose logs -f app nginx queue

# Abrir una consola interactiva dentro del contenedor PHP
docker exec -it medicalapp_app bash
```

### Artisan, Migraciones y Caché

```bash
# Ejecutar nuevas migraciones
docker exec -it medicalapp_app php artisan migrate

# Reiniciar base de datos desde cero con seeders
docker exec -it medicalapp_app php artisan migrate:fresh --seed

# Limpiar y regenerar cachés de configuración, rutas y vistas
docker exec -it medicalapp_app php artisan optimize:clear
docker exec -it medicalapp_app php artisan optimize

# Regenerar rutas TypeScript con Wayfinder
docker exec -it medicalapp_app php artisan wayfinder:generate --with-form

# Crear enlace simbólico de almacenamiento
docker exec -it medicalapp_app php artisan storage:link
```

### Composer y Frontend

```bash
# Instalar o actualizar dependencias PHP (dentro del volumen vendor_data)
docker exec -it medicalapp_app composer install

# Compilar assets para producción
docker exec -it medicalapp_app npm run build

# Verificar tipos TypeScript (Vue)
docker exec -it medicalapp_app npm run types:check

# Verificar estilo ESLint / Prettier
docker exec -it medicalapp_app npm run lint:check
```

### Pruebas (Pest) y Formato de Código (Pint)

```bash
# Ejecutar toda la suite de pruebas Pest
docker exec -it medicalapp_app php artisan test --compact

# Ejecutar una prueba específica
docker exec -it medicalapp_app php artisan test --compact tests/Feature/WaitingRoom/WaitingRoomTest.php

# Formatear archivos PHP modificados con Laravel Pint
docker exec -it medicalapp_app ./vendor/bin/pint --dirty
```

### Inspección de Redis y PostgreSQL

```bash
# Probar conexión a Redis
docker exec -it medicalapp_redis redis-cli ping

# Listar claves cacheadas en Redis (ej. estados, municipios, parroquias)
docker exec -it medicalapp_redis redis-cli keys "*"

# Vaciar caché de Redis
docker exec -it medicalapp_redis redis-cli flushdb

# Consola SQL de PostgreSQL 14
docker exec -it medicalapp_postgres psql -U medicalapp -d medicalapp
```

---

## Solución de Problemas Frecuentes

### 1. Cambios en PHP o `.env` no se reflejan inmediatamente
OPcache está configurado con `opcache.revalidate_freq = 60` para máximo rendimiento en Docker. Para aplicar cambios al instante:

```bash
docker exec medicalapp_app php artisan optimize:clear
docker exec medicalapp_app php artisan optimize
docker compose restart app
```

### 2. Error `ViteException: Unable to locate file in Vite manifest`
Significa que los assets del frontend no han sido compilados todavía o se agregaron páginas Vue nuevas:

```bash
docker exec -it medicalapp_app npm run build
```

### 3. Error de credenciales en pgAdmin 4 tras modificar `PGADMIN_DEFAULT_*`
pgAdmin guarda su base de datos interna en el volumen `pgadmin_data` en el primer arranque. Si cambias `PGADMIN_DEFAULT_EMAIL` o `PGADMIN_DEFAULT_PASSWORD`, recrea únicamente ese volumen:

```bash
docker compose stop pgadmin
docker compose rm -f pgadmin
docker volume rm app_salud_laravel_13_pgadmin_data
docker compose up -d pgadmin
```

### 4. Conflictos de puertos (`8080`, `5432`, `5051` o `6379` ocupados)
Edita `APP_PORT`, `DB_EXTERNAL_PORT`, `PGADMIN_PORT` o `REDIS_EXTERNAL_PORT` en `.env` y vuelve a ejecutar `docker compose up -d`.

### 5. Problemas con cámara, micrófono o conexión OpenVidu en Telemedicina
- **`Se requiere conexión segura (HTTPS)` (`SecurityError`):** fuera de `localhost`/`127.0.0.1`, el navegador bloquea cámara y micrófono sobre HTTP. Publica la app mediante HTTPS válido.
- **`Permiso denegado` (`NotAllowedError`):** habilita Cámara y Micrófono en el icono de candado de la barra de direcciones y pulsa **Reintentar dispositivos**.
- **`Dispositivo en uso` (`NotReadableError`):** cierra otras pestañas o apps (Zoom, Meet, Teams) que estén usando la cámara/micrófono y reintenta.
- **OpenVidu cae en `Vista previa local`:** verifica `OPENVIDU_URL` (accesible desde el contenedor `medicalapp_app`), `OPENVIDU_SECRET`, revisa los logs con `docker compose logs -f app` y, si usas certificado autofirmado en desarrollo, establece `OPENVIDU_VERIFY_SSL=false` seguido de `php artisan optimize:clear`.

### 6. Reinicio completo desde cero (borra base de datos y volúmenes)
> **Advertencia:** Este comando elimina permanentemente los datos de PostgreSQL, Redis, pgAdmin y `vendor_data`.

```bash
docker compose down -v
docker compose up -d --build
```
