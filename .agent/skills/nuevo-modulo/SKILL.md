---
name: nuevo-modulo
description: >-
  Crea nuevos módulos CRUD o de consulta completos en MedicalApp (Laravel 13, PHP 8.3,
  Inertia v3, Vue 3, Wayfinder, Tailwind v4 y Pest v4) aplicando arquitectura por capas
  con principios SOLID, control de acceso por rol activo (EnsureRoleSelection +
  EnsureModuleAccess + Policies), patrones reales de los módulos existentes (users,
  roles, states, municipalities, audit-logs) y cumplimiento estricto de DESIGN.md. Úsala
  cuando el usuario pida crear, generar o diseñar un nuevo módulo o CRUD en el proyecto.
---

# Skill: `nuevo-modulo` — Arquitectura SOLID y Scaffolding para MedicalApp

Esta skill gobierna el diseño y creación de cualquier módulo nuevo en **MedicalApp**, alineando el comando `app/Console/Commands/MakeCrudCommand.php` con los módulos reales ya activos (`users`, `roles`, `permissions`, `modules`, `states`, `municipalities`, `audit-logs`), los principios **SOLID**, la seguridad multi-rol y el sistema de diseño en `DESIGN.md`.

---

## 1. Elegir el Arquetipo del Módulo (antes de generar código)

Identifica a cuál de los 5 arquetipos existentes en MedicalApp pertenece el módulo solicitado y lee la referencia correspondiente:

| Arquetipo | Referencia real en el proyecto | Cuándo usarlo | Referencia |
| :--- | :--- | :--- | :--- |
| **A. Catálogo CRUD estándar** | `permissions`, `modules`, base `make:crud` | Entidades planas con crear, buscar, editar y eliminar | [backend-solid.md](./references/backend-solid.md) + [frontend-crud.md](./references/frontend-crud.md) |
| **B. Catálogo con estado activo/inactivo** | `states`, `municipalities` | Entidades activables/desactivables con `is_active` y `.status-switch` | [module-archetypes.md](./references/module-archetypes.md#1-arquetipo-b-catálogo-con-toggle-is_active) |
| **C. Relación Padre-Hijo / Dependiente** | `states → municipalities`, `users → users_profiles` | Entidades con FK a otro catálogo, eager loading y filtro/selector dependiente | [module-archetypes.md](./references/module-archetypes.md#2-arquetipo-c-relación-padre-hijo-y-select-dependiente) |
| **D. Gestión compleja (componentes divididos + N:M)** | `users`, `roles` | Formularios > 6 campos, múltiples relaciones o diálogos secundarios (`{Singular}Table.vue` + `{Singular}FormSheet.vue`) | [module-archetypes.md](./references/module-archetypes.md#3-arquetipo-d-módulo-complejo-con-componentes-separados) |
| **E. Solo lectura / Trazabilidad (ISP)** | `audit-logs` | Visores de logs, historiales inmutables o reportes (`ReadOnly` + `Sheet` de detalle) | [module-archetypes.md](./references/module-archetypes.md#4-arquetipo-e-módulo-de-solo-lectura-isp) |

---

## 2. Matriz de Nomenclatura (obligatoria)

Define y valida las 8 claves antes de crear cualquier archivo (ejemplo: *Especialidades Médicas*):

| Clave | Convención | Ejemplo |
| :--- | :--- | :--- |
| `modelTitle` | Español, plural, Title Case (UI / Sidebar / `modules.display_name`) | `Especialidades Médicas` |
| `modelTitleSingular` | Español, singular (Botones / Sheet / Toasts) | `Especialidad Médica` |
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
| **O — Open/Closed** | Nuevos filtros, ordenamientos o acciones del dominio (`toggleActive`, `assign...`) se agregan como métodos/scopes componibles en el **Service** sin romper el flujo CRUD base. |
| **L — Liskov Substitution** | Toda implementación de `{Singular}ServiceInterface` respeta estrictamente las firmas, `LengthAwarePaginator` y tipos de retorno declarados en el contrato. |
| **I — Interface Segregation** | En módulos solo lectura (Arquetipo E), definir una interfaz solo de consulta (`getList` / `find`) sin métodos vacíos `store`/`update`/`destroy` y registrar únicamente el permiso `{kebab}.read`. |
| **D — Dependency Inversion** | El Controller inyecta `App\Contracts\{Singular}ServiceInterface` por constructor (vinculado en `AppServiceProvider::register()`), nunca consulta Eloquent directamente ni instancia servicios con `new`. |

---

## 4. Cuándo usar `php artisan make:crud` como acelerador

El comando `app/Console/Commands/MakeCrudCommand.php` genera la arquitectura SOLID completa con soporte nativo para campos dinámicos (`--fields`), borrado lógico (`--soft-deletes`), imágenes (`--with-image`), toggle de estado (`--with-active`), jerarquía auto-referencial (`parent_id:foreignId:nullable`), ícono Lucide (`--icon`), migración idempotente de registro, `DatabaseSeeder`, `AppSidebar.vue`, `Dashboard.vue` y test Pest base:

- **Para Arquetipos A, B o C:** Puedes arrancar directamente con el generador en modo seguro (sin borrar BD ni levantar dev server):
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
- **Para Arquetipos D o E (módulos muy complejos con componentes divididos o solo lectura):** Crear los archivos directamente siguiendo las referencias para evitar generar métodos `store`/`update`/`destroy` innecesarios.

---

## 5. Integración Obligatoria con el Ecosistema MedicalApp

Todo módulo nuevo debe integrarse limpiamente en los siguientes 6 puntos del sistema:

1. **Seguridad Multi-Rol (`routes/web.php` + `Policy`):**
   - Grupo de rutas protegido con `['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class]`, prefijo `{kebab}` y nombre `{kebab}.`.
   - `Policy` valida contra `$user->permissionSlugs()` (permisos efectivos del **rol activo** en sesión, nunca la unión de todos los roles del usuario).
2. **Registro Persistente de Módulo y Permisos:**
   - Agregar entrada en `database/seeders/data/modules.php` y permisos en `database/seeders/data/permissions.php`.
   - Crear una **migración idempotente de registro** (como `2026_08_05_000000_register_audit_logs_module_and_permission.php`) para que `php artisan migrate` registre el módulo y lo asigne a `superusuario` (y `administrador` si aplica) sin necesidad de `migrate:fresh`.
3. **Auditoría Automática (`AuditLogMiddleware`):**
   - No duplicar lógica de auditoría en el servicio; `AuditLogMiddleware` ya registra `INSERT`/`UPDATE`/`DELETE`/`SELECT` con `user_id`, `target_resource`, `target_id` e `ip_address`.
   - Si el módulo introduce campos secretos nuevos (ej. tokens o claves clínicas), añadirlos a la lista `except(...)` en `AuditLogMiddleware`.
4. **Sidebar y Dashboard:**
   - `AppSidebar.vue`: registrar un ícono semántico de `@lucide/vue` en `MODULE_ICON_MAP` (no editar `resources/js/config/modules.ts`, que está obsoleto).
   - `Dashboard.vue`: agregar el ícono en `MODULE_ICONS` y descripción en `MODULE_DESCRIPTIONS`. Si el módulo aporta métricas reales al Dashboard, respetar la segmentación por `dashboardMode` (`admin` / `clinical` / `patient`) y **nunca exponer datos de terceros al rol `paciente`**.
5. **Caché con Redis (`CACHE_STORE=redis`):**
   - Si el nuevo módulo consume catálogos geográficos (`states`, `municipalities`, `parishes`), **inyectar siempre `App\Contracts\GeoCatalogCacheInterface`** en lugar de consultar `State::query()` / `Municipality::query()` / `Parish::query()` directamente.
   - Si el nuevo módulo es un **catálogo de alta lectura y baja escritura** que se reutiliza en selectores de otros módulos (Arquetipos A, B o C), encapsular la lectura cacheada con `Cache::remember(...)` en el Service o en un contrato `*CatalogCacheInterface` e invalidar automáticamente mediante un **Observer** registrado con `#[ObservedBy(...)]` en `saved`, `deleted` y `restored` (ver [module-archetypes.md](./references/module-archetypes.md#6-caché-de-catálogos-con-redis-e-invalidación-por-observer)).
   - **Nunca** cachear tablas paginadas con búsqueda libre (`?search=...&page=...`); cachear únicamente opciones de selectores, árboles/jerarquías y conteos agregados.
6. **Cumplimiento Estricto de `DESIGN.md` y `AGENTS.md`:**
   - Un único elemento raíz en cada `.vue` (`<Head>` dentro de `<div class="crud-page">`).
   - `defineOptions({ layout: () => ({ breadcrumbs: [...] }) })` obligatorio para el `Header.vue`.
   - Un solo `<h1>` vía `<Heading variant="page">`.
   - Clases centralizadas `.crud-*`, `.status-switch`, `.role-badge` de `resources/css/app.css`.
   - Cero literales `bg-white`, `bg-slate-*`, `bg-neutral-*`, `bg-teal-*`, cero `transition-all`, cero estilos inline; usar `tabular-nums` en todas las cifras/contadores, `w-full` en `SelectTrigger` de formularios y `aria-label` en español en botones de ícono.
   - En Inertia v3 usar `Inertia::flash('toast', ...)` en backend y `page.flash` (nunca `page.props.flash`) si se consumen flashes en cliente.
7. **Testing y Calidad:**
   - Suite Pest v4 en `tests/Feature/{Plural}/{Singular}ManagementTest.php` cubriendo: redirección a `/login` para invitados, `403` para rol sin módulo/permiso, listado/búsqueda/paginación, creación + validación, edición (`/edit` devolviendo `items` + `item`), actualización y eliminación (y `toggleActive` / invalidación de caché si aplica).
   - Opcionalmente validar con `php artisan test:modules --module={kebab}`.

---

## 6. Procedimiento Ordenado de Ejecución

1. **Definir alcance y arquetipo** (campos, tipos, FKs, unicidad, arquetipo A–E, roles con acceso inicial).
2. **Leer referencias relevantes:** `DESIGN.md`, [references/backend-solid.md](./references/backend-solid.md), [references/frontend-crud.md](./references/frontend-crud.md) y [references/module-archetypes.md](./references/module-archetypes.md).
3. **Generar/escribir Backend SOLID:** Model → Migration → Factory → Seeder → Policy → FormRequests → Resource → ServiceInterface + Service + binding en `AppServiceProvider` → Controller → Rutas → Seed data + migración de registro.
4. **Aplicar BD y Wayfinder:**
   - `php artisan migrate --no-interaction`
   - `php artisan wayfinder:generate --with-form`
   - `php artisan optimize:clear`
5. **Implementar Frontend:** `types/{table}.ts` + export en `types/index.ts` → `pages/{table}/Index.vue` (y subcomponentes si Arquetipo D) → íconos en `AppSidebar.vue` y `Dashboard.vue`.
6. **Escribir pruebas Pest v4** cubriendo autorización, validación y flujo completo.
7. **Verificación obligatoria antes de entregar:**
   - `php vendor/bin/pint --dirty --format agent`
   - `php artisan test --compact --filter={Singular}`
   - `npm run build`
