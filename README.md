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

### 5. Reinicio completo desde cero (borra base de datos y volúmenes)
> **Advertencia:** Este comando elimina permanentemente los datos de PostgreSQL, Redis, pgAdmin y `vendor_data`.

```bash
docker compose down -v
docker compose up -d --build
```
