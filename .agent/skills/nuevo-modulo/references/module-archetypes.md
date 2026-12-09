# Arquetipos de Módulos Reales en MedicalApp

Patrones probados extraídos directamente de los módulos activos (`states`, `municipalities`, `users`, `roles`, `audit-logs`).

---

## 1. Arquetipo B: Catálogo con Toggle `is_active` (estilo `states` / `municipalities`)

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

      $this->service->toggleActive($item);
      Inertia::flash('toast', [
          'type' => 'success',
          'message' => __('{modelTitleSingular} actualizado exitosamente.'),
      ]);

      return to_route('{kebab}.index');
  }
  ```
- **Ruta (`routes/web.php`):**
  ```php
  Route::patch('/{item}/toggle-active', [{Plural}Controller::class, 'toggleActive'])
      ->name('toggleActive');
  ```

### Frontend (`Index.vue`)
Usar las clases centralizadas `.status-switch` y `.status-switch-thumb` de `resources/css/app.css` (nunca interruptores verdes neón — *The One Voice Rule* de `DESIGN.md`):

```vue
<button
    type="button"
    role="switch"
    :aria-checked="item.is_active"
    :aria-label="`Cambiar estado de ${item.name}`"
    class="status-switch"
    :class="item.is_active ? 'bg-primary' : 'bg-input'"
    @click="toggleStatus(item)"
>
    <span
        class="status-switch-thumb"
        :class="item.is_active ? 'translate-x-5' : 'translate-x-0'"
    />
</button>
```

---

## 2. Arquetipo C: Relación Padre-Hijo y `Select` Dependiente (estilo `states → municipalities` / `users`)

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
- **Regla anti-regresión en selectores en cascada (lección de `UserFormSheet`):**
  Al cambiar el padre en un `watch(selectedParentId, ...)`, **no** limpiar el valor del hijo cuando el cambio proviene de inicializar `editingItem` al abrir el `Sheet` de edición; usar una bandera `isHydrating` o limpiar únicamente si el hijo actual ya no pertenece al nuevo padre.

---

## 3. Arquetipo D: Módulo Complejo con Componentes Separados (estilo `users` / `roles`)

Cuando la vista supere ~350 líneas o tenga más de 6 campos / múltiples acciones secundarias:
- Dividir la UI en:
  - `resources/js/pages/{table}/Index.vue` — orquestador (cabecera, filtros, paginación y coordinación de modales).
  - `resources/js/components/{Singular}Table.vue` — tabla tipada con eventos `@edit`, `@delete`, etc.
  - `resources/js/components/{Singular}FormSheet.vue` — formulario en `Sheet` con validaciones reactivas y pie `.crud-sheet-footer`.
- En el **Service**, envolver escrituras multi-tabla (ej. modelo principal + relaciones `sync()`) en `DB::transaction(fn () => ...)`.
- Si existen badges con color dinámico en BD, resolver siempre su variante modo oscuro (como `resolveRoleBadgeClasses()` en `resources/js/lib/roleBadge.ts`) — *The Dark-Mode Parity Rule*.

---

## 4. Arquetipo E: Módulo de Solo Lectura — ISP (estilo `audit-logs`)

Para visores de auditoría, bitácoras o reportes inmutables:
- **Contrato segregado:** `app/Contracts/{Singular}QueryServiceInterface.php` con únicamente `getList(array $filters): LengthAwarePaginator` (sin `store`, `update` ni `destroy`).
- **Permiso único:** solo `{kebab}.read` en `database/seeders/data/permissions.php`.
- **Policy:** solo `viewAny(User $user): bool`.
- **Ruta:** únicamente `Route::get('/', [{Plural}Controller::class, 'index'])->name('index');`.
- **Frontend (`Index.vue`):** sin botón `Nuevo` ni `Dialog` de eliminación; usar botón de ícono `Eye` (`aria-label="Ver detalle"`) que abre un `Sheet` de solo lectura con los metadatos y bloque `<pre class="... font-mono text-xs bg-muted/60">` si hay JSON/payload.

---

## 5. Migración Idempotente de Registro de Módulo y Permisos

Crear junto a la migración de tabla para que entornos existentes reciban el módulo con `php artisan migrate` (sin exigir `migrate:fresh`):

```php
<?php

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
            $moduleId = DB::table('modules')->insertGetId([
                'name' => '{kebab}',
                'display_name' => '{modelTitle}',
                'description' => 'Gestión y administración de {modelTitle}.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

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
2. **Qué NO cachear:** listados paginados con búsqueda libre (`?search=...&page=...`).
3. **Consumo de geografía:** si el módulo necesita Estados, Municipios o Parroquias, inyectar `App\Contracts\GeoCatalogCacheInterface` en el Service/Controller (nunca hacer `State::query()` / `Municipality::query()` repetidos).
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

