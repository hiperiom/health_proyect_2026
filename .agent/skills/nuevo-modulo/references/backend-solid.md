# Referencia Backend SOLID — `nuevo-modulo`

Plantillas base alineadas con PHP 8.3, Laravel 13, Inertia v3 y el control de acceso multi-rol de MedicalApp.

---

## 1. Modelo (`app/Models/{Singular}.php`)

```php
<?php

namespace App\Models;

use Database\Factories\{Singular}Factory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'description', 'is_active'])]
class {Singular} extends Model
{
    /** @use HasFactory<{Singular}Factory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
```

---

## 2. Policy (`app/Policies/{Singular}Policy.php`)

Valida permisos efectivos del **rol activo** (`$user->permissionSlugs()`), que ya resuelve automáticamente el caso `superusuario`:

```php
<?php

namespace App\Policies;

use App\Models\{Singular};
use App\Models\User;

class {Singular}Policy
{
    public function viewAny(User $user): bool
    {
        return in_array('{kebab}.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('{kebab}.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, {Singular} $item): bool
    {
        return in_array('{kebab}.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, {Singular} $item): bool
    {
        return in_array('{kebab}.delete', $user->permissionSlugs(), true);
    }
}
```

---

## 3. Form Requests (`app/Http/Requests/{Singular}/`)

```php
<?php

namespace App\Http\Requests\{Singular};

use App\Models\{Singular};
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class Store{Singular}Request extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', {Singular}::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('{table}', 'name')],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
```

En `Update{Singular}Request`:
- `authorize()` verifica `$this->user()?->can('update', $this->route('item')) ?? false`.
- Reglas únicas usan `Rule::unique('{table}', 'name')->ignore($this->route('item'))`.

---

## 4. Contrato y Servicio (`app/Contracts/` + `app/Services/{Singular}/`)

```php
<?php

namespace App\Contracts;

use App\Models\{Singular};
use Illuminate\Pagination\LengthAwarePaginator;

interface {Singular}ServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, {Singular}>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): {Singular};

    /**
     * @param  array<string, mixed>  $data
     */
    public function update({Singular} $item, array $data): {Singular};

    public function destroy({Singular} $item): bool;
}
```

Implementación en `app/Services/{Singular}/{Singular}Service.php`:
- Acepta `$filters` y aplica `when(...)` para búsqueda y filtros de dominio.
- Valida `per_page` contra `[10, 25, 50, 100]` (por defecto `10`).
- Usa `DB::transaction(...)` cuando `store`, `update` o `destroy` involucren múltiples tablas o relaciones.
- Registrar el binding en `app/Providers/AppServiceProvider.php`:
  ```php
  $this->app->bind({Singular}ServiceInterface::class, {Singular}Service::class);
  ```

---

## 5. Resource (`app/Http/Resources/{Singular}/{Singular}Resource.php`)

```php
<?php

namespace App\Http\Resources\{Singular};

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class {Singular}Resource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
```

---

## 6. Controller Delgado (`app/Http/Controllers/{Plural}/{Plural}Controller.php`)

```php
<?php

namespace App\Http\Controllers\{Plural};

use App\Contracts\{Singular}ServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\{Singular}\Store{Singular}Request;
use App\Http\Requests\{Singular}\Update{Singular}Request;
use App\Http\Resources\{Singular}\{Singular}Resource;
use App\Models\{Singular};
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class {Plural}Controller extends Controller
{
    public function __construct(
        protected {Singular}ServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', {Singular}::class);

        $items = $this->service->getList($request->query())
            ->through(fn ({Singular} $item): array => (new {Singular}Resource($item))->resolve());

        return Inertia::render('{table}/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'per_page']),
        ]);
    }

    public function store(Store{Singular}Request $request): RedirectResponse
    {
        $this->service->store($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('{modelTitleSingular} creado exitosamente.'),
        ]);

        return to_route('{kebab}.index');
    }

    public function edit(Request $request, {Singular} $item): Response
    {
        Gate::authorize('update', $item);

        $items = $this->service->getList($request->query())
            ->through(fn ({Singular} $record): array => (new {Singular}Resource($record))->resolve());

        return Inertia::render('{table}/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'per_page']),
            'item' => fn () => (new {Singular}Resource($item))->resolve(),
        ]);
    }

    public function update(Update{Singular}Request $request, {Singular} $item): RedirectResponse
    {
        $this->service->update($item, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('{modelTitleSingular} actualizado exitosamente.'),
        ]);

        return to_route('{kebab}.index');
    }

    public function destroy({Singular} $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('{modelTitleSingular} eliminado exitosamente.'),
        ]);

        return to_route('{kebab}.index');
    }
}
```

---

## 7. Rutas (`routes/web.php`)

Importar el controlador en la parte superior del archivo y registrar con ambos middlewares de seguridad multi-rol:

```php
Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('{kebab}')
    ->name('{kebab}.')
    ->group(function () {
        Route::get('/', [{Plural}Controller::class, 'index'])->name('index');
        Route::post('/', [{Plural}Controller::class, 'store'])->name('store');
        Route::get('/{item}/edit', [{Plural}Controller::class, 'edit'])->name('edit');
        Route::patch('/{item}', [{Plural}Controller::class, 'update'])->name('update');
        Route::delete('/{item}', [{Plural}Controller::class, 'destroy'])->name('destroy');
    });
```
