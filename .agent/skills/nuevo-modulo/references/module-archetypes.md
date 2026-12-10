# Arquetipos y Tipos Funcionales de Módulos en MedicalApp

Patrones probados extraídos directamente de los módulos activos (`states`, `municipalities`, `parishes`, `medical-specialties`, `users`, `roles`, `doctors`, `nurses`, `audit-logs`) y del catálogo oficial `App\Enums\ModuleType`.

---

## 0. Tipos Funcionales de Módulo (`App\Enums\ModuleType`)

Todo módulo registrado en `modules.type` debe pertenecer a uno de los 6 casos de `App\Enums\ModuleType`. Cada tipo determina estrictamente qué rutas, permisos, contratos SOLID e interfaz se construyen (principio **ISP**):

### 0.1 `crud` — CRUD
- **Cuándo usarlo:** Administración completa de una entidad (ej. `users`, `roles`, `states`, `doctors`, `nurses`, `medical-specialties`).
- **Permisos:** `{kebab}.read`, `{kebab}.create`, `{kebab}.update`, `{kebab}.delete`.
- **Rutas:** `GET /`, `POST /`, `GET /{item}/edit`, `PATCH /{item}`, `DELETE /{item}` (+ `PATCH /{item}/toggle-active` si tiene `is_active`).
- **Contrato:** `{Singular}ServiceInterface` (`getList`, `store`, `update`, `destroy`).
- **UI:** Barra de búsqueda + filtros + botón `+ Nuevo`, tabla con skeleton (`TableSkeletonRows`), `Sheet` de creación/edición, `Dialog` de eliminación y opcionalmente `{Singular}DetailSheet.vue` (`Ver detalles`) para módulos ricos.

### 0.2 `consulta` — Consulta
- **Cuándo usarlo:** Visores inmutables, reportes, auditoría o historiales clínicos de solo lectura (ej. `audit-logs`, reportes de actividad).
- **Permisos:** Únicamente `{kebab}.read`.
- **Rutas:** `GET /` (+ `GET /{item}` si requiere detalle remoto).
- **Contrato:** `{Singular}QueryServiceInterface` con `getList(array $filters): LengthAwarePaginator` (sin `store`, `update` ni `destroy`).
- **UI:** Sin botón `+ Nuevo`, sin edición ni eliminación; tabla con filtros por rango/estado y acción `Ver detalles` (`Eye`) que abre `{Singular}DetailSheet.vue` de solo lectura (insignia `Solo lectura`, botón `Cerrar`, sin botón `Editar`).

### 0.3 `registro` — Registro
- **Cuándo usarlo:** Flujos de alta guiada, recepción, admisión o captura rápida (ej. registro de ingresos, triaje inicial, carga de incidencias) donde el operador registra nuevos eventos pero no edita ni elimina registros previos.
- **Permisos:** `{kebab}.read` y `{kebab}.create`.
- **Rutas:** `GET /` y `POST /` (+ endpoints de apoyo como `GET /lookup-*` o `GET /check-*` protegidos con `create`/`viewAny`).
- **Contrato:** `{Singular}RegistrationServiceInterface` (`getList`, `store`).
- **UI:** Botón primario `+ Registrar` o formulario principal de captura + listado histórico reciente de solo lectura con `{Singular}DetailSheet.vue` (sin `Editar` ni `Eliminar`).

### 0.4 `actualizacion` — Actualización
- **Cuándo usarlo:** Pantallas de gestión de estados, validación documental o actualización controlada de registros creados en otro proceso (ej. verificación de títulos, actualización de estatus operativo, aprobación de solicitudes).
- **Permisos:** `{kebab}.read` y `{kebab}.update`.
- **Rutas:** `GET /`, `GET /{item}/edit`, `PATCH /{item}` (+ `PATCH /{item}/toggle-active` o rutas de transición de estado).
- **Contrato:** `{Singular}UpdateServiceInterface` (`getList`, `update`, y acciones de transición específicas).
- **UI:** Sin botón `+ Nuevo` ni acción `Eliminar`; tabla con filtros por estado pendiente/completado, switch o acción `Actualizar` (`Pencil`) en `Sheet` y `Ver detalles`.

### 0.5 `busqueda` — Búsqueda
- **Cuándo usarlo:** Buscadores avanzados multicriterio transversales (ej. búsqueda de pacientes por DNI/historia/ubicación, buscador de disponibilidad de especialistas o catálogo de medicamentos).
- **Permisos:** Únicamente `{kebab}.read`.
- **Rutas:** `GET /` (+ `GET /suggest` opcional para autocompletado JSON).
- **Contrato:** `{Singular}SearchServiceInterface` (`search(array $filters): LengthAwarePaginator` y opcionalmente `getFilterOptions(): array`).
- **UI:** Foco en barra de búsqueda prominente + panel/barra de facetas (filtros combinables con botón `Limpiar filtros`), contador `tabular-nums` de coincidencias, tabla o tarjetas de resultado con `TableSkeletonRows` y `DetailSheet` de solo lectura.

### 0.6 `directorio` — Directorio
- **Cuándo usarlo:** Directorios consultables de personas, especialistas, sedes o servicios (ej. Directorio Médico, directorio de enfermería, laboratorios o centros clínicos).
- **Permisos:** `{kebab}.read` (agregar `create`/`update`/`delete` solo si el usuario solicita que el directorio también sea administrable desde la misma vista).
- **Rutas:** `GET /` (y escritura opcional solo si es administrable).
- **Contrato:** `{Singular}DirectoryServiceInterface` (`getList` con paginación en múltiplos de 3: `9`, `12`, `24`, `48`; más `getFilterOptions`).
- **UI (obligatorio seguir [frontend-directory.md](./frontend-directory.md)):**
  - **NO usa tabla HTML**, sino **grilla responsiva de tarjetas** (`grid-cols-1 sm:grid-cols-2 xl:grid-cols-3`).
  - **Barra horizontal superior:** input de búsqueda + 2–3 selectores de facetas (categoría/especialidad, disponibilidad/turno, valoración/ubicación) + botón primario `Buscar`.
  - **Cada tarjeta (`{Singular}Card.vue`):** badge de estado en esquina superior derecha (`● Disponible`), avatar circular grande centrado (`size-24`, foto o SVG de `App\Support\AvatarCatalog`), nombre, badge(s) de especialidad/categoría, valoración (solo si existe en BD), 2–3 líneas de metadatos con íconos Lucide (`CalendarDays`, `Clock`, `MapPin`) y pie con botón `outline` **Ver Perfil** (abre `{Singular}DetailSheet.vue` de solo lectura) + botón primario contextual si aplica (ej. **Agendar Cita**).
  - **Carga:** skeleton de tarjetas en el mismo grid de 3 columnas (en lugar de `TableSkeletonRows`).

---

## 1. Arquetipo B: Catálogo con Toggle `is_active` (estilo `states` / `municipalities` / `parishes`)

### Backend
- **Migración:** `$table->boolean('is_active')->default(true)->index();`
- **Modelo:** `'is_active' => 'boolean'` en `casts()`.
- **Contrato (`{Singular}ServiceInterface`):** agregar `public function toggleActive({Singular} $item): {Singular};`
- **Servicio:**
  ```php
  public function toggleActive({Singular} $item): {Singular}
  {
      $item->update(['is_active' => ! $item->is_active]);

      return $item;
  }
  ```
- **Controller:**
  ```php
  public function toggleActive({Singular} $item): RedirectResponse
  {
      Gate::authorize('update', $item);

      $updated = $this->service->toggleActive($item);
      Inertia::flash('toast', [
          'type' => 'success',
          'message' => $updated->is_active
              ? __('{modelTitleSingular} activado exitosamente.')
              : __('{modelTitleSingular} desactivado exitosamente.'),
      ]);

      return str_contains(url()->previous(), '/edit')
          ? to_route('{kebab}.index')
          : back(fallback: route('{kebab}.index'));
  }
  ```
- **Ruta (`routes/web.php`):**
  ```php
  Route::patch('/{item}/toggle-active', [{Plural}Controller::class, 'toggleActive'])
      ->name('toggleActive');
  ```

### Frontend (`Index.vue`)
- Incluir filtro `status` (`all` / `active` / `inactive`) en la barra superior para poder localizar y reactivar registros desactivados.
- Usar las clases centralizadas `.status-switch` y `.status-switch-thumb` de `resources/css/app.css` (nunca interruptores verdes neón — *The One Voice Rule* de `DESIGN.md`):

```vue
<button
    type="button"
    role="switch"
    :aria-checked="item.is_active"
    :aria-label="`Cambiar estado de ${item.name}`"
    class="status-switch"
    :class="item.is_active ? 'bg-primary' : 'bg-muted-foreground/30'"
    @click="toggleStatus(item)"
>
    <span
        class="status-switch-thumb"
        :class="item.is_active ? 'translate-x-4' : 'translate-x-0.5'"
    />
</button>
```

---

## 2. Arquetipo C: Relación Padre-Hijo y `Select` Dependiente (estilo `states → municipalities → parishes` / `users`)

### Backend
- **Service:** aplicar eager loading (`->with(['parent:id,name'])`) y filtro opcional `parent_id`:
  ```php
  $query = {Singular}::query()->with(['parent:id,name']);

  if (! empty($filters['parent_id'])) {
      $query->where('parent_id', (int) $filters['parent_id']);
  }
  ```
- **Controller:** pasar el catálogo padre (`availableParents`) tanto en `index()` como en `edit()`.
- **Requests:** validar `['required', 'integer', Rule::exists('parents', 'id')]` (o `'nullable'` si es opcional; normalizar `""` → `null` antes de persistir).

### Frontend
- Todo `<SelectTrigger>` dentro de un formulario lleva `class="w-full"`.
- En Reka UI / shadcn-vue `<SelectItem>` **nunca** pasar `value=""`; usar un valor centinela como `'__none__'` y normalizarlo a `''` antes de enviar.
- **Regla anti-regresión en selectores en cascada (lección de `UserFormSheet`):**
  Al cambiar el padre en un `watch(selectedParentId, ...)`, **no** limpiar el valor del hijo cuando el cambio proviene de inicializar `editingItem` al abrir el `Sheet` de edición; usar una bandera `isHydrating` o limpiar únicamente si el hijo actual ya no pertenece al nuevo padre.

---

## 3. Arquetipo D: Módulo Complejo con Componentes Separados (estilo `users` / `roles` / `doctors` / `nurses`)

Cuando la vista supere ~350 líneas o tenga más de 6 campos / múltiples acciones secundarias:
- Dividir la UI en:
  - `resources/js/pages/{table}/Index.vue` — orquestador (cabecera, filtros, paginación y coordinación de paneles/modales).
  - `resources/js/components/{table}/{Singular}Table.vue` — tabla tipada con `<TableSkeletonRows>` y eventos `@view`, `@edit`, `@toggleActive`, `@delete`.
  - `resources/js/components/{table}/{Singular}FormSheet.vue` — formulario en `Sheet` con validaciones reactivas, secciones colapsables y pie `.crud-sheet-footer`.
  - `resources/js/components/{table}/{Singular}DetailSheet.vue` — panel lateral de solo lectura (`Solo lectura`) accesible desde **Ver detalles** (`Eye`) en el dropdown de acciones, con cierre y transición directa a `Editar`.
- Para módulos de personas con fotografía estandarizada 512×512 y avatares SVG opcionales, reutilizar `DoctorPhotoCropper.vue` y registrar los presets en `App\Support\AvatarCatalog`.
- En el **Service**, envolver escrituras multi-tabla (ej. modelo principal + `User` + `UsersProfile` + relaciones `sync()`) en `DB::transaction(fn () => ...)`.
- Si existen badges con color dinámico en BD, resolver siempre su variante modo oscuro (como `resolveRoleBadgeClasses()` en `resources/js/lib/roleBadge.ts`) — *The Dark-Mode Parity Rule*.

---

## 4. Arquetipo E: Módulo de Solo Lectura — ISP (estilo `audit-logs`)

Para visores de auditoría, bitácoras, consultas o búsquedas sin escritura (`consulta`, `busqueda`, `directorio` solo lectura):
- **Contrato segregado:** `app/Contracts/{Singular}QueryServiceInterface.php` (o `Search`/`Directory`) con únicamente métodos de lectura (sin `store`, `update` ni `destroy`).
- **Permiso único:** solo `{kebab}.read` en `database/seeders/data/permissions.php`.
- **Policy:** solo `viewAny(User $user): bool` (y `view(User $user, {Singular} $item): bool` si aplica).
- **Ruta:** únicamente `Route::get('/', [{Plural}Controller::class, 'index'])->name('index');`.
- **Frontend (`Index.vue`):** sin botón `Nuevo` ni `Dialog` de eliminación; usar acción `Ver detalles` (`Eye`, `aria-label="Ver detalles"`) que abre un `Sheet` de solo lectura con la insignia `Solo lectura`, los metadatos estructurados y bloque `<pre class="... font-mono text-xs bg-muted/60">` si hay JSON/payload.

---

## 5. Migración Idempotente de Registro de Módulo y Permisos

Crear junto a la migración de tabla para que entornos existentes reciban el módulo con su `type` (`App\Enums\ModuleType`) y sus permisos exactos al ejecutar `php artisan migrate` (sin exigir `migrate:fresh`):

```php
<?php

use App\Enums\ModuleType;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modules') || ! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $moduleId = DB::table('modules')->where('name', '{kebab}')->value('id');

        if ($moduleId === null) {
            $payload = [
                'name' => '{kebab}',
                'display_name' => '{modelTitle}',
                'description' => 'Gestión y administración de {modelTitle}.',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Schema::hasColumn('modules', 'type')) {
                $payload['type'] = ModuleType::Crud->value; // Ajustar al ModuleType del módulo
            }

            $moduleId = DB::table('modules')->insertGetId($payload);
        }

        // Ajustar $actions según ModuleType (ISP):
        // - crud: read, create, update, delete
        // - consulta / busqueda / directorio (solo lectura): read
        // - registro: read, create
        // - actualizacion: read, update
        $actions = [
            ['name' => 'View',   'slug' => '{kebab}.read',   'description' => 'View {modelTitle}'],
            ['name' => 'Create', 'slug' => '{kebab}.create', 'description' => 'Create {modelTitle}'],
            ['name' => 'Update', 'slug' => '{kebab}.update', 'description' => 'Update {modelTitle}'],
            ['name' => 'Delete', 'slug' => '{kebab}.delete', 'description' => 'Delete {modelTitle}'],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $id = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $id ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => '{kebab}',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_modules') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        $roles = DB::table('roles')->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])->get(['id']);

        foreach ($roles as $role) {
            if (! DB::table('roles_modules')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($permissionIds as $permissionId) {
                if (! DB::table('roles_modules_permissions')
                    ->where('role_id', $role->id)
                    ->where('module_id', $moduleId)
                    ->where('permission_id', $permissionId)
                    ->exists()) {
                    DB::table('roles_modules_permissions')->insert([
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $moduleId = DB::table('modules')->where('name', '{kebab}')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', '{kebab}')->delete();
            }
            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
```

---

## 6. Caché de Catálogos con Redis e Invalidación por Observer (estilo `GeoCatalogCache`)

Cuando un módulo sea un catálogo de alta lectura y baja escritura (ej. estados, municipios, parroquias, especialidades) usado en selectores o KPIs:

### Reglas
1. **Qué sí cachear:** listas de selectores (`all*`, `active*`, `byParent*`) y conteos agregados (`counts`).
2. **Qué NO cachear sin versionado:** listados paginados con búsqueda libre (`?search=...&page=...`), salvo catálogos acotados con clave versionada como `GeoCatalogCache::rememberTablePage()`.
3. **Consumo de geografía:** si el módulo necesita Estados, Municipios o Parroquias, inyectar `App\Contracts\GeoCatalogCacheInterface` en el Service/Controller (nunca hacer `State::query()` / `Municipality::query()` / `Parish::query()` repetidos).
4. **Invalidación automática (SOLID):** registrar un Observer en el modelo con `#[ObservedBy(...)]` (Laravel 13) que limpie las claves en `saved`, `deleted` y `restored` — incluyendo la clave del padre anterior (`$model->getOriginal('parent_id')`) cuando cambie una llave foránea.

### Ejemplo de prueba Pest para verificar caché e invalidación
```php
DB::flushQueryLog();
DB::enableQueryLog();
$cache->allStates(); // 1 query (miss)
$firstQueries = count(DB::getQueryLog());

DB::flushQueryLog();
$cache->allStates(); // 0 queries (hit)
expect(count(DB::getQueryLog()))->toBe(0);

State::factory()->create(['name' => 'Nuevo Estado']); // Observer invalida
expect($cache->allStates())->toHaveCount($firstCount + 1);
```
