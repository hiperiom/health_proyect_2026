---
name: nuevo-modulo
description: >-
  Crea nuevos módulos completos en MedicalApp (Laravel 13, PHP 8.3, Inertia v3, Vue 3,
  Wayfinder, Tailwind v4 / Bootstrap 5.3.8 y Pest v4) en cualquiera de los 6 tipos funcionales oficiales
  de App\Enums\ModuleType (CRUD, Consulta, Registro, Actualización, Búsqueda y Directorio),
  aplicando arquitectura por capas con principios SOLID, seguridad por defecto (Security-by-Default:
  anti-IDOR, XSS, SQLi, throttling, parametrización, auditoría redactada y vigilancia), control de acceso
  por rol activo (EnsureRoleSelection + EnsureModuleAccess + Policies), patrones reales de los módulos
  existentes y cumplimiento estricto de DESIGN.md / clinic-ui. Úsala cuando el usuario pida crear, generar
  o diseñar un nuevo módulo en el proyecto.
---

# Skill: `nuevo-modulo` — Arquitectura SOLID y Scaffolding para MedicalApp

Esta skill gobierna el diseño y creación de cualquier módulo nuevo en **MedicalApp**, alineando el registro oficial de módulos (`App\Enums\ModuleType` + tabla `modules.type`), el comando `app/Console/Commands/MakeCrudCommand.php`, los módulos reales ya activos (`users`, `roles`, `permissions`, `modules`, `states`, `municipalities`, `parishes`, `medical-specialties`, `doctors`, `nurses`, `audit-logs`), los principios **SOLID**, la seguridad multi-rol y el sistema de diseño en `DESIGN.md`.

---

## 1. Elegir el Tipo Funcional (`App\Enums\ModuleType`) y el Arquetipo

Antes de generar código, define **dos decisiones**: el **Tipo funcional** que se registrará en `modules.type` y el **Arquetipo estructural** del módulo.

### 1.1 Tipos Funcionales Oficiales (`App\Enums\ModuleType`)

| Tipo (`modules.type`) | Etiqueta UI | Propósito | Rutas HTTP | Permisos (`permissions.slug`) | Contrato SOLID (ISP) |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **`crud`** | `CRUD` | Ciclo completo de administración (listar, ver detalle, crear, editar, activar/desactivar, eliminar) | `GET /`, `POST /`, `GET /{item}/edit`, `PATCH /{item}`, `DELETE /{item}` (+ `PATCH /{item}/toggle-active` opcional) | `read`, `create`, `update`, `delete` | `{Singular}ServiceInterface` |
| **`consulta`** | `Consulta` | Solo lectura, historiales inmutables, auditoría, bitácoras o reportes | `GET /` (+ `GET /{item}` opcional) | `read` | `{Singular}QueryServiceInterface` |
| **`registro`** | `Registro` | Alta guiada, admisión, recepción o captura rápida de nuevos registros sin edición ni borrado | `GET /`, `POST /` (+ endpoints auxiliares `check-*` / `lookup-*` si aplica) | `read`, `create` | `{Singular}RegistrationServiceInterface` |
| **`actualizacion`** | `Actualización` | Modificación controlada o cambio de estado sobre registros existentes sin crear ni eliminar | `GET /`, `GET /{item}/edit`, `PATCH /{item}` (+ `PATCH /{item}/toggle-active` o transición de estado) | `read`, `update` | `{Singular}UpdateServiceInterface` |
| **`busqueda`** | `Búsqueda` | Motor de búsqueda avanzada multicriterio con facetas, filtros combinados y vista rápida de detalle | `GET /` (+ `GET /suggest` o `GET /lookup` si aplica) | `read` | `{Singular}SearchServiceInterface` |
| **`directorio`** | `Directorio` | Grilla responsiva de tarjetas (3 columnas en desktop) con avatar circular grande, badge de disponibilidad, categoría, metadatos operativos, botones `Ver Perfil` (abre `DetailSheet`) + acción primaria opcional, y barra de filtros horizontal ([frontend-directory.md](./references/frontend-directory.md)) | `GET /` (y opcionalmente `POST`/`PATCH`/`DELETE` si también es administrable) | `read` (+ escritura solo si aplica) | `{Singular}DirectoryServiceInterface` (o `{Singular}ServiceInterface`) |

> **Regla ISP obligatoria:** Nunca crees rutas, permisos ni métodos vacíos en el contrato o controlador que no correspondan al `ModuleType` seleccionado. Ver detalles por tipo en [module-archetypes.md](./references/module-archetypes.md#0-tipos-funcionales-de-módulo-appenumsmoduletype).

### 1.2 Arquetipos Estructurales Reales en MedicalApp

| Arquetipo | Referencia real en el proyecto | Cuándo usarlo | Referencia |
| :--- | :--- | :--- | :--- |
| **A. Catálogo CRUD estándar** | `permissions`, `modules`, `medical-specialties` | Entidades planas o jerárquicas con crear, buscar, editar y eliminar | [backend-solid.md](./references/backend-solid.md) + [frontend-crud.md](./references/frontend-crud.md) |
| **B. Catálogo con estado activo/inactivo** | `states`, `municipalities`, `parishes` | Entidades activables/desactivables con `is_active`, filtro de estatus (`all`/`active`/`inactive`) y `.status-switch` | [module-archetypes.md](./references/module-archetypes.md#1-arquetipo-b-catálogo-con-toggle-is_active) |
| **C. Relación Padre-Hijo / Dependiente** | `states → municipalities → parishes`, `users → users_profiles` | Entidades con FK a otro catálogo, eager loading, caché Redis y filtro/selector dependiente | [module-archetypes.md](./references/module-archetypes.md#2-arquetipo-c-relación-padre-hijo-y-select-dependiente) |
| **D. Gestión compleja (componentes divididos + N:M + ficha)** | `users`, `roles`, `doctors`, `nurses` | Formularios > 6 campos, múltiples relaciones, carga de medios/avatares SVG y componentes separados (`{Singular}Table.vue` + `{Singular}FormSheet.vue` + `{Singular}DetailSheet.vue`) | [module-archetypes.md](./references/module-archetypes.md#3-arquetipo-d-módulo-complejo-con-componentes-separados) |
| **E. Solo lectura / Consulta / Búsqueda / Directorio (ISP)** | `audit-logs`, [frontend-directory.md](./references/frontend-directory.md) | Módulos `consulta`/`busqueda` (tabla + filtros + `DetailSheet`) o `directorio` (grilla de tarjetas con avatar grande + barra de filtros + `DetailSheet`) sin mutaciones | [module-archetypes.md](./references/module-archetypes.md#4-arquetipo-e-módulo-de-solo-lectura-isp) + [frontend-directory.md](./references/frontend-directory.md) |

---

## 2. Matriz de Nomenclatura (obligatoria)

Define y valida las **9 claves** antes de crear cualquier archivo (ejemplo: *Especialidades Médicas*):

| Clave | Convención | Ejemplo |
| :--- | :--- | :--- |
| `modelTitle` | Español, plural, Title Case (UI / Sidebar / `modules.display_name`) | `Especialidades Médicas` |
| `modelTitleSingular` | Español, singular (Botones / Sheet / Toasts) | `Especialidad Médica` |
| `moduleType` | Valor de `App\Enums\ModuleType` (`crud`, `consulta`, `registro`, `actualizacion`, `busqueda`, `directorio`) | `crud` |
| `modelNameSingular` | Inglés, singular, `PascalCase` (Model, Policy, Requests, Resource, Service, Interface, Factory) | `MedicalSpecialty` |
| `modelNamePlural` | Inglés, plural, `PascalCase` (Carpeta y clase Controller, carpeta tests) | `MedicalSpecialties` |
| `modelNameKebabCase` | Inglés, plural, `kebab-case` (URL, nombre de ruta, `modules.name`, slug permisos) | `medical-specialties` |
| `modelNameTable` | Inglés, plural, `snake_case` (Tabla BD, carpeta `pages/`, archivo `types/`) | `medical_specialties` |
| `modelNameController` | `{modelNamePlural}Controller` | `MedicalSpecialtiesController` |
| `timestamp` | `Y_m_d_His` actual para migraciones | `2026_12_09_123500` |

> **Regla de idioma:** Código, clases, columnas, rutas, permisos y tests en **inglés**; UI, etiquetas, placeholders, errores de usuario, tours y toasts en **español**.

---

## 3. Principios SOLID en la Arquitectura por Capas

| Principio | Implementación obligatoria |
| :--- | :--- |
| **S — Single Responsibility** | **Controller** solo coordina HTTP/Inertia y delega autorización (`Gate::authorize`). **FormRequests** validan y autorizan escrituras. **Policy** evalúa permisos del rol activo. **Service** concentra consultas, filtros, reglas de negocio y transacciones. **Resource** transforma el modelo para la vista. |
| **O — Open/Closed** | Nuevos filtros, ordenamientos o acciones del dominio (`toggleActive`, `assign...`, `lookupUser`) se agregan como métodos/scopes componibles en el **Service** sin romper el flujo base. |
| **L — Liskov Substitution** | Toda implementación de `{Singular}*ServiceInterface` respeta estrictamente las firmas, `LengthAwarePaginator` y tipos de retorno declarados en el contrato. |
| **I — Interface Segregation** | Segregar el contrato, la `Policy`, las rutas y los permisos exactamente según el `ModuleType`: `consulta`/`busqueda` solo exponen lectura (`read`); `registro` solo lectura+alta (`read`, `create`); `actualizacion` solo lectura+edición (`read`, `update`); `directorio` expone consulta enriquecida (`read`) y solo agrega escritura si el usuario lo requiere. |
| **D — Dependency Inversion** | El Controller inyecta el contrato `App\Contracts\{Singular}*ServiceInterface` por constructor (vinculado en `AppServiceProvider::register()`), nunca consulta Eloquent directamente ni instancia servicios con `new`. |

---

## 4. Cuándo usar `php artisan make:crud` como acelerador

El comando `app/Console/Commands/MakeCrudCommand.php` genera la arquitectura SOLID completa con soporte nativo para campos dinámicos (`--fields`), borrado lógico (`--soft-deletes`), imágenes (`--with-image`), toggle de estado (`--with-active`), jerarquía auto-referencial (`parent_id:foreignId:nullable`), ícono Lucide (`--icon`), migración idempotente de registro, `DatabaseSeeder`, `AppSidebar.vue`, `Dashboard.vue` y test Pest base:

- **Para módulos `crud` de Arquetipos A, B o C:** Puedes arrancar directamente con el generador en modo seguro (sin borrar BD ni levantar dev server):
  ```bash
  php artisan make:crud \
    --modelNameSingular=MedicalSpecialty \
    --modelTitle="Especialidades Médicas" \
    --modelTitleSingular="Especialidad Médica" \
    --fields="name:string:required:unique,description:text:nullable,parent_id:foreignId:nullable" \
    --soft-deletes \
    --with-image \
    --icon=Stethoscope \
    --migrate \
    --skip-tests
  ```
  Sintaxis de `--fields`: `columna:tipo[:modificador...]` (tipos: `string`, `text`, `integer`, `decimal`, `boolean`, `date`, `datetime`, `image`, `foreignId`; modificadores: `required`, `nullable`, `unique`, `index`, `fk=tabla`).
- **Para módulos `consulta`, `registro`, `actualizacion`, `busqueda`, `directorio` o Arquetipo D complejo:** Crear los archivos directamente siguiendo las referencias para respetar ISP y evitar generar métodos, rutas o permisos innecesarios.

---

## 5. Integración Obligatoria con el Ecosistema MedicalApp

Todo módulo nuevo debe integrarse limpiamente en los siguientes 7 puntos del sistema:

1. **Seguridad Multi-Rol, Anti-IDOR y Blindaje de Rutas (`routes/web.php`, `routes/api.php`, `Policy`):**
   - Grupo web protegido con `['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class]` (añadir `'throttle:admin'` en módulos administrativos/configuración y `'throttle:lookup'` en endpoints `check-*` / `lookup-*`).
   - En endpoints JSON de `routes/api.php`, incluir siempre `['web', 'auth', 'verified']`, un limitador `throttle:*` y **autorización explícita en `FormRequest::authorize()` + `Gate::authorize(...)` en el Controller** (nunca basta `$this->user() !== null`, ya que `EnsureModuleAccess` no cubre `routes/api.php`).
   - `Policy` valida contra `$user->permissionSlugs()` (permisos efectivos del **rol activo** en sesión, nunca la unión de roles), verifica propiedad del registro cuando sea por usuario/paciente (`$record->user_id === $user->id`) y declara únicamente los métodos de su `ModuleType`.
   - Registrar cualquier nuevo parámetro entero de ruta en `AppServiceProvider::configureSecurityHardening()` (`Route::pattern(..., '[0-9]+')`) o usar `->whereNumber(...)` / `->where(...)` en rutas.
2. **Registro Persistente de Módulo (`modules.type`) y Permisos:**
   - Agregar entrada en `database/seeders/data/modules.php` incluyendo explícitamente `'type' => '{moduleType}'` (uno de los casos de `App\Enums\ModuleType`) y permisos correspondientes en `database/seeders/data/permissions.php`.
   - Crear una **migración idempotente de registro** (ver plantilla en [module-archetypes.md](./references/module-archetypes.md#5-migración-idempotente-de-registro-de-módulo-y-permisos)) para que `php artisan migrate --force` registre el módulo con su `type` correcto y lo asigne a `superusuario` (y `administrador` si aplica) sin necesidad de `migrate:fresh`.
3. **Auditoría Redactada y Vigilancia (`AuditLogMiddleware` + canal `security`):**
   - No duplicar lógica de auditoría en el servicio; `AuditLogMiddleware` ya registra `INSERT`/`UPDATE`/`DELETE`/`SELECT` con `user_id`, `target_resource`, `target_id`, `status` e `ip_address`, redacta recursivamente claves sensibles en `body` y `query` (`SENSITIVE_KEY_FRAGMENTS`) y registra respuestas sospechosas (`401`, `403`, `429`) en `Log::channel('security')`.
   - Si el módulo introduce campos secretos con nombres nuevos, añadir el fragmento correspondiente a `AuditLogMiddleware::SENSITIVE_KEY_FRAGMENTS`.
4. **Seguridad por Defecto (`Security-by-Default`) — Ver [security-checklist.md](./references/security-checklist.md):**
   - **Validación y BD:** usar `FormRequest` + `$request->validated()` (prohibido `$request->all()`), `#[Fillable([...])]` explícito y bindings `?` en cualquier consulta SQL cruda (cero interpolación de variables).
   - **Anti-XSS y archivos:** prohibido usar `v-html` o `{!! !!}` sobre datos dinámicos o paginación; si se admiten SVGs, validar con `App\Support\SvgSanitizer::isSafeOrEmpty()` y sanear con `SvgSanitizer::sanitize()`. Archivos subidos van en disco privado (`local`) servidos por controlador autorizado.
   - **Secretos, HTTPS, CORS y cabeceras:** cero `env()` fuera de `config/` y cero secretos con prefijo `VITE_`; claves externas solo vía `config/services.php` + `.env.example`; respetar `config/cors.php`, `SecurityHeadersMiddleware` y no commitear archivos temporales (`storage/framework/testing/`, `.env`, claves).
5. **Sidebar y Dashboard:**
   - `AppSidebar.vue`: registrar un ícono semántico de `@lucide/vue` en `MODULE_ICON_MAP` (no editar `resources/js/config/modules.ts`, que está obsoleto). Si pertenece a un grupo existente (como **Equipo de salud** o **Ubicación Geográfica**), agruparlo allí.
   - `Dashboard.vue`: agregar el ícono en `MODULE_ICONS` y descripción en `MODULE_DESCRIPTIONS`. Si el módulo aporta métricas reales al Dashboard, respetar la segmentación por `dashboardMode` (`admin` / `clinical` / `patient`) y **nunca exponer datos de terceros al rol `paciente`**.
6. **Caché con Redis (`CACHE_STORE=redis`):**
   - Si el nuevo módulo consume catálogos geográficos (`states`, `municipalities`, `parishes`), **inyectar siempre `App\Contracts\GeoCatalogCacheInterface`** en lugar de consultar `State::query()` / `Municipality::query()` / `Parish::query()` directamente.
   - Si el nuevo módulo es un **catálogo de alta lectura y baja escritura** que se reutiliza en selectores de otros módulos (Arquetipos A, B o C), encapsular la lectura cacheada con `Cache::remember(...)` en el Service o en un contrato `*CatalogCacheInterface` e invalidar automáticamente mediante un **Observer** registrado con `#[ObservedBy(...)]` en `saved`, `deleted` y `restored` (ver [module-archetypes.md](./references/module-archetypes.md#6-caché-de-catálogos-con-redis-e-invalidación-por-observer)).
   - **Nunca** cachear tablas paginadas con búsqueda libre sin versionado explícito; cachear principalmente opciones de selectores, árboles/jerarquías y conteos agregados.
7. **Cumplimiento Estricto de `DESIGN.md`, `clinic-ui` y `AGENTS.md`:**
   - Un único elemento raíz en cada `.vue` (`<Head>` dentro de `<div class="crud-page">`).
   - `defineOptions({ layout: () => ({ breadcrumbs: [...] }) })` obligatorio para el `Header.vue`.
   - Un solo `<h1>` vía `<Heading variant="page">`.
   - Clases centralizadas `.crud-*`, `.status-switch`, `.role-badge` de `resources/css/app.css`.
   - Toda tabla debe incluir estado de carga con `TableSkeletonRows.vue` y `:aria-busy`.
   - En módulos con ficha de consulta (`consulta`, `busqueda`, `directorio` y `crud` de Arquetipo D como `doctors` / `nurses`), ofrecer **Ver detalles** (`Eye`) abriendo un `{Singular}DetailSheet.vue` de solo lectura (insignia `Solo lectura`, secciones claras, edad calculada, y botón `Editar` si el tipo permite edición).
   - Cero literales `bg-white`, `bg-slate-*`, `bg-neutral-*`, `bg-teal-*`, cero `transition-all`, cero estilos inline; usar `tabular-nums` en todas las cifras/contadores, `w-full` en `SelectTrigger` de formularios y `aria-label` en español en botones de ícono.
   - En Inertia v3 usar `Inertia::flash('toast', ...)` en backend y `page.flash` (nunca `page.props.flash`) si se consumen flashes en cliente.
8. **Testing, Análisis Estático y Calidad:**
   - Suite Pest v4 en `tests/Feature/{Plural}/{Singular}ManagementTest.php` cubriendo: redirección a `/login` (o `401` API) para invitados, `403` para rol sin módulo/permiso o recurso ajeno (anti-IDOR), `404` ante parámetro de ruta inválido, validación/rechazo XSS (`422`), `429` si aplica throttle, listado/búsqueda/filtros/paginación y las operaciones habilitadas según el `ModuleType`.
   - Ejecutar `php artisan test` siempre aislado en `medicalapp_testing`; nunca ejecutar `migrate:fresh` en `medicalapp`.
   - Opcionalmente validar con `php artisan test:modules --module={kebab}`.

---

## 6. Procedimiento Ordenado de Ejecución

1. **Definir alcance, `ModuleType` (`crud` | `consulta` | `registro` | `actualizacion` | `busqueda` | `directorio`) y arquetipo A–E** (campos, tipos, FKs, unicidad, roles con acceso inicial y límites de peticiones).
2. **Leer referencias relevantes:** `DESIGN.md`, `clinic-ui`, [references/security-checklist.md](./references/security-checklist.md), [references/backend-solid.md](./references/backend-solid.md), [references/frontend-crud.md](./references/frontend-crud.md), [references/frontend-directory.md](./references/frontend-directory.md) (obligatorio si `moduleType === 'directorio'`) y [references/module-archetypes.md](./references/module-archetypes.md).
3. **Generar/escribir Backend SOLID seguro:** Model (`#[Fillable]`) → Migration → Factory → Seeder → Policy (anti-IDOR) → FormRequests (reglas + autorización + `SvgSanitizer` si aplica) → Resource → ServiceInterface (segregada según `ModuleType`) + Service + binding en `AppServiceProvider` (incluyendo `Route::pattern` / `RateLimiter` si introduce nuevos) → Controller → Rutas (`verified`, `throttle:*`, `where*`) → Seed data (`modules.php` con `type` + `permissions.php`) + migración idempotente de registro.
4. **Aplicar BD y Wayfinder (sin destruir datos):**
   - `php artisan migrate --force --no-interaction` (en Docker: `docker exec medicalapp_app sh -c "php artisan migrate --force --no-interaction && php artisan optimize:clear && php artisan optimize"`)
   - `php artisan wayfinder:generate --with-form`
   - `php artisan optimize:clear`
5. **Implementar Frontend sin XSS ni Tailwind nuevo:** `types/{table}.ts` + export en `types/index.ts` → `pages/{table}/Index.vue` (cero `v-html` sobre datos dinámicos; en `directorio`: grilla de tarjetas `{Singular}Card.vue` + skeleton de tarjetas + `{Singular}DetailSheet.vue` según [frontend-directory.md](./references/frontend-directory.md); en tablas CRUD/Consulta: `{Singular}Table.vue`, `{Singular}FormSheet.vue`, `{Singular}DetailSheet.vue`) → íconos en `AppSidebar.vue` y `Dashboard.vue`.
6. **Escribir pruebas Pest v4** cubriendo autorización/IDOR, parametrización, validación, rate limiting (si aplica) y flujo completo del tipo elegido.
7. **Verificación obligatoria antes de entregar:**
   - `vendor/bin/pint --dirty --format agent`
   - `vendor/bin/phpstan analyse` sobre los archivos PHP nuevos o modificados
   - `php artisan test --compact --filter={Singular}` (confirmando aislamiento en `medicalapp_testing`)
   - `npx eslint` sobre los archivos `.vue`/`.ts` tocados y `npm run build`
