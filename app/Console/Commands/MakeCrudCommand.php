<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MakeCrudCommand extends Command
{
    protected $signature = 'make:crud {--timestamp= : Fecha y hora en formato Y_m_d_His}
        {--modelTitle= : Título del modelo en español y plural (ej. Especialidades Médicas)}
        {--modelTitleSingular= : Título del modelo en español y singular (ej. Especialidad Médica)}
        {--modelNameSingular= : Nombre de la clase del modelo en inglés y singular (ej. MedicalSpecialty)}
        {--modelNamePlural= : Nombre del modelo en inglés y plural (ej. MedicalSpecialties)}
        {--modelNameKebabCase= : Nombre del modelo en formato kebab-case (ej. medical-specialties)}
        {--modelNameRoutes= : Nombre del prefijo o grupo de rutas (ej. medical-specialties)}
        {--modelNameController= : Nombre de la clase del controlador (ej. MedicalSpecialtyController)}
        {--modelNameTable= : Nombre en minúscula unido por underscore}
        {--migrate : Run standard migration} 
        {--fresh : Run migrate:fresh --seed automatically without asking} 
        {--rundev : Run composer run dev automatically}
        {--skip-tests : Omitir la ejecucion automatica de test:modules al final}';

    protected $description = 'Generate a full CRUD (backend + frontend Inertia/Vue) following SOLID principles.';

    public function handle(): void
    {

        $config = [];
        $config['timestamp'] = $this->option('timestamp') ?: now()->format('Y_m_d_His');
        $config['modelTitle'] = $this->option('modelTitle');
        $this->warn($config['modelTitle']);
        $config['modelTitleSingular'] = $this->option('modelTitleSingular');
        $this->warn($config['modelTitleSingular']);
        $config['modelNameSingular'] = $this->option('modelNameSingular');
        $this->warn($config['modelNameSingular']);
        $config['modelNamePlural'] = $this->option('modelNamePlural');
        $this->warn($config['modelNamePlural']);
        $config['modelNameKebabCase'] = $this->option('modelNameKebabCase');
        $this->warn($config['modelNameKebabCase']);
        $config['modelNameRoutes'] = $this->option('modelNameRoutes');
        $this->warn($config['modelNameRoutes']);
        $config['modelNameController'] = $this->option('modelNameController');
        $this->warn($config['modelNameController']);
        $config['modelNameTable'] = $this->option('modelNameTable');
        $this->warn($config['modelNameTable']);

        // $this->info("Generating CRUD for: {$model} ({$plural})");
        $nombreRama = $this->option('modelNameTable');

        $this->info("Creando y cambiando a la rama: {$nombreRama}...");

        // Ejecutamos el comando en la raíz del proyecto Laravel
        $result = Process::path(base_path())
            ->run("git checkout -b {$nombreRama}");

        $this->info("🚀 Iniciando scaffolding integral para: {$config['modelNameSingular']}");

        // Backend Generation
        $this->createModel($config);
        $this->createMigration($config);
        $this->createFactory($config);
        $this->createSeeder($config);
        $this->createPolicy($config);
        $this->createRequests($config);

        $this->createResource($config);
        $this->createService($config);
        $this->createController($config);
        $this->updateWebRoutes($config);

        // Frontend Generation
        $this->createTypeScriptTypes($config);
        $this->createWayfinderRoutes($config);
        $this->createIndexPage($config);
        $this->updateTypeScriptIndex($config);
        $this->updateTypeScriptRoutesIndex($config);
        $this->appendToModuleSidebarConfig($config);

        $this->newLine();

        // Persist the new module + CRUD permissions into the seed data
        // files BEFORE `migrate:fresh --seed` runs, so the registry
        // survives any future `migrate:fresh` (the files are read by
        // `DatabaseSeeder::seedModules()` and `seedPermissions()`).
        $this->appendToSeedDataFiles($config);

        $wantsFresh = $this->option('fresh') || true;

        if ($wantsFresh) {
            $this->info('Ejecutando migrate:fresh --seed...');
            $this->call('migrate:fresh', ['--seed' => true]);
        }

        // System registry: register the new module + CRUD permissions so the
        // EnsureModuleAccess middleware and the superuser permission grants
        // know about it right after `migrate:fresh --seed` finishes.
        $this->registerModuleAndPermissions($config);

        $this->info('Regenerating Wayfinder types...');
        $this->call('wayfinder:generate', ['--with-form' => true]);
        $this->info('CRUD generated successfully!');

        $skiptests = $this->option('skip-tests') ? true : false;
        if (! $skiptests) {
            $this->newLine();
            $this->info('Ejecutando auditoria de tests criticos del modulo recien creado...');
            // Invoke test:modules scoped to the module we just generated.
            // We use --module= so only the new module is processed (much
            // faster than running the suite for every registered module).
            $this->call('test:modules', [
                '--module' => [$config['modelNameKebabCase']],
            ]);
        } else {
            $this->newLine();
            $this->warn('Se omitio la ejecucion de test:modules (--skip-tests).');
        }

        $runDev = $this->option('rundev') || true;
        if ($runDev) {
            $this->newLine();
            $this->info('🚀 Iniciando entorno de desarrollo...');
            $this->info('💡 Presiona Ctrl+C en tu teclado para detener los servidores y volver a la terminal.');
            $this->newLine();

            // passthru() ejecuta el comando y deja que su salida (logs de Vite/PHP)
            // se imprima directamente en la terminal, transfiriendo el control al usuario.
            passthru('composer run dev');

            $this->newLine();
            $this->info('Servidor de desarrollo detenido. Comando make:crud finalizado.');
        } else {
            $this->newLine();
            $this->info('✅ ¡Proceso finalizado!');
            $this->line('Puedes iniciar el servidor de desarrollo manualmente ejecutando:');
            $this->line('  <comment>composer run dev</comment>');
            $this->newLine();
        }

    }

    /**
     * Register the freshly generated module in the `modules` table and
     * attach the default CRUD permissions (read, create, update, delete)
     * to the `permissions` table. This method is idempotent: re-running
     * the make:crud command will not duplicate rows. The method is a
     * no-op when the underlying tables do not exist yet (e.g. when the
     * migration files for modules/permissions have not been executed).
     */
    protected function registerModuleAndPermissions(array $config): void
    {
        $moduleKey = $config['modelNameKebabCase'];
        // Use the human-friendly modelTitle so the displayed name matches
        // the one used in moduleSidebarConfig and the Index.vue page.
        $displayName = $config['modelTitle'];
        $description = "Gestión y administración de {$displayName}.";

        // The fresh seed wipes these tables, so we only attempt to seed
        // them when the schema is already in place. Skip silently otherwise.
        if (! Schema::hasTable('modules') || ! Schema::hasTable('permissions')) {
            $this->warn('Las tablas `modules` o `permissions` aún no existen. Se omitirá el registro automático.');

            return;
        }

        $now = now();

        // 1) Upsert module row keyed by the technical `name` (kebab-case).
        $moduleId = DB::table('modules')->where('name', $moduleKey)->value('id');

        if ($moduleId === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => $moduleKey,
                'display_name' => $displayName,
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->info("✔ Módulo registrado: {$moduleKey} (display_name: {$displayName})");
        } else {
            $this->warn("El módulo \"{$moduleKey}\" ya existe (id={$moduleId}). Se omite su creación.");
        }

        // 2) Insert the four default CRUD permissions. They follow the
        //    pattern used by the rest of the seeders:
        //      name:   View | Create | Update | Delete
        //      slug:   {module}.read | .create | .update | .delete
        //      module: matches modules.name so EnsureModuleAccess and the
        //              permissions page can group them correctly.
        $crudActions = [
            ['name' => 'View',   'slug' => "{$moduleKey}.read",   'description' => "View the {$displayName} list and details"],
            ['name' => 'Create', 'slug' => "{$moduleKey}.create", 'description' => "Create new {$displayName}"],
            ['name' => 'Update', 'slug' => "{$moduleKey}.update", 'description' => "Edit existing {$displayName}"],
            ['name' => 'Delete', 'slug' => "{$moduleKey}.delete", 'description' => "Delete {$displayName}"],
        ];

        $inserted = 0;
        foreach ($crudActions as $action) {
            $exists = DB::table('permissions')
                ->where('slug', $action['slug'])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('permissions')->insert([
                'name' => $action['name'],
                'slug' => $action['slug'],
                'module' => $moduleKey,
                'description' => $action['description'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $inserted++;
        }

        if ($inserted > 0) {
            $this->info("✔ {$inserted} permiso(s) CRUD registrado(s) para el módulo \"{$moduleKey}\".");
        } else {
            $this->warn("Los permisos CRUD para \"{$moduleKey}\" ya existían. Se omiten.");
        }
    }

    protected function createModel(array $config): void
    {
        $path = app_path("Models/{$config['modelNameSingular']}.php");
        if (File::exists($path)) {
            return;
        }
        $content = <<<PHP
            <?php
            namespace App\Models;
            use Illuminate\Database\Eloquent\Factories\HasFactory;
            use Illuminate\Database\Eloquent\Model;

            class {$config['modelNameSingular']} extends Model
            {
                use HasFactory;
                protected \$fillable = ['name', 'description', 'value'];
            }
            PHP;
        File::put($path, $content);
    }

    protected function createMigration(array $config): void
    {
        $path = database_path("migrations/{$config['timestamp']}_create_{$config['modelNameTable']}_table.php");
        if (File::exists($path)) {
            return;
        }
        $content = <<<PHP
            <?php
            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration {
                public function up(): void {
                    Schema::create('{$config['modelNameTable']}', function (Blueprint \$table) {
                        \$table->id();
                        \$table->string('name');
                        \$table->text('description')->nullable();
                        \$table->string('value')->nullable();
                        \$table->timestamps();
                    });
                }
                public function down(): void { Schema::dropIfExists('{$config['modelNameTable']}'); }
            };
            PHP;
        File::put($path, $content);
    }

    protected function createFactory(array $config): void
    {
        $path = database_path("factories/{$config['modelNameSingular']}Factory.php");
        if (File::exists($path)) {
            return;
        }
        $content = <<<PHP
            <?php
            namespace Database\Factories;
            use App\Models\\{$config['modelNameSingular']};
            use Illuminate\Database\Eloquent\Factories\Factory;

            class {$config['modelNameSingular']}Factory extends Factory {
                protected \$model = {$config['modelNameSingular']}::class;
                public function definition(): array {
                    return [
                        'name' => \$this->faker->company(),
                        'description' => \$this->faker->sentence(),
                        'value' => \$this->faker->randomFloat(2, 10, 1000),
                    ];
                }
            }
            PHP;
        File::put($path, $content);
    }

    protected function createSeeder(array $config): void
    {
        $path = database_path("seeders/{$config['modelNameSingular']}Seeder.php");
        if (File::exists($path)) {
            return;
        }
        $content = <<<PHP
            <?php
            namespace Database\Seeders;
            use Illuminate\Database\Seeder;
            use App\Models\\{$config['modelNameSingular']};

            class {$config['modelNameSingular']}Seeder extends Seeder {
                public function run(): void {
                    {$config['modelNameSingular']}::factory()->count(50)->create();
                }
            }
            PHP;
        File::put($path, $content);
    }

    protected function createPolicy(array $config): void
    {
        $path = app_path("Policies/{$config['modelNameSingular']}Policy.php");
        if (File::exists($path)) {
            return;
        }
        $content = <<<PHP
            <?php
            namespace App\Policies;
            use App\Models\User;
            use App\Models\\{$config['modelNameSingular']};

            class {$config['modelNameSingular']}Policy {
                public function viewAny(User \$user): bool { return true; }
                public function create(User \$user): bool { return true; }
                public function update(User \$user, {$config['modelNameSingular']} \$model): bool { return true; }
                public function delete(User \$user, {$config['modelNameSingular']} \$model): bool { return true; }
            }
            PHP;
        File::put($path, $content);
    }

    protected function createRequests(array $config): void
    {
        $dir = app_path("Http/Requests/{$config['modelNameSingular']}");
        File::ensureDirectoryExists($dir);

        $storeContent = <<<PHP
            <?php
            namespace App\Http\Requests\\{$config['modelNameSingular']};
            use Illuminate\Foundation\Http\FormRequest;

            class Store{$config['modelNameSingular']}Request extends FormRequest {
                public function rules(): array {
                    return [
                        'name' => ['required', 'string', 'max:255'],
                        'description' => ['nullable', 'string'],
                        'value' => ['nullable', 'string', 'max:255'],
                    ];
                }
            }
            PHP;
        File::put("{$dir}/Store{$config['modelNameSingular']}Request.php", $storeContent);

        $updateContent = <<<PHP
        <?php
        namespace App\Http\Requests\\{$config['modelNameSingular']};
        use Illuminate\Foundation\Http\FormRequest;

        class Update{$config['modelNameSingular']}Request extends FormRequest {
            public function rules(): array {
                return [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string'],
                    'value' => ['nullable', 'string', 'max:255'],
                ];
            }
        }
        PHP;
        File::put("{$dir}/Update{$config['modelNameSingular']}Request.php", $updateContent);
    }

    protected function createResource(array $config): void
    {
        $dir = app_path("Http/Resources/{$config['modelNameSingular']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameSingular']}Resource.php";
        if (File::exists($path)) {
            return;
        }

        $content = <<<PHP
            <?php
            namespace App\Http\Resources\\{$config['modelNameSingular']};
            use Illuminate\Http\Request;
            use Illuminate\Http\Resources\Json\JsonResource;

            class {$config['modelNameSingular']}Resource extends JsonResource {
                public function toArray(Request \$request): array {
                    return [
                        'id' => \$this->id,
                        'name' => \$this->name,
                        'description' => \$this->description,
                        'value' => \$this->value,
                        'createdAt' => \$this->created_at?->toISOString(),
                        'updatedAt' => \$this->updated_at?->toISOString(),
                    ];
                }
            }
            PHP;
        File::put($path, $content);
    }

    protected function createService(array $config): void
    {
        $dir = app_path("Services/{$config['modelNameSingular']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameSingular']}Service.php";
        if (File::exists($path)) {
            return;
        }

        $content = <<<PHP
            <?php
            namespace App\Services\\{$config['modelNameSingular']};
            use App\Models\\{$config['modelNameSingular']};
            use Illuminate\Pagination\LengthAwarePaginator;

            class {$config['modelNameSingular']}Service {
                public function getList(array \$filters): LengthAwarePaginator {
                    \$query = {$config['modelNameSingular']}::query();
                    if (! empty(\$filters['search'])) {
                        \$query->where('name', 'like', '%' . \$filters['search'] . '%');
                    }
                    \$perPage = (int) (\$filters['per_page'] ?? 10);
                    if (! in_array(\$perPage, [10, 25, 50, 100], true)) {
                        \$perPage = 10;
                    }
                    return \$query->latest()->paginate(\$perPage)->withQueryString();
                }
                public function store(array \$data): {$config['modelNameSingular']} { return {$config['modelNameSingular']}::create(\$data); }
                public function update({$config['modelNameSingular']} \$item, array \$data): {$config['modelNameSingular']} { \$item->update(\$data); return \$item; }
                public function destroy({$config['modelNameSingular']} \$item): bool { return \$item->delete(); }
            }
            PHP;
        File::put($path, $content);
    }

    protected function createController(array $config): void
    {
        $dir = app_path("Http/Controllers/{$config['modelNamePlural']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNamePlural']}Controller.php";
        if (File::exists($path)) {
            return;
        }

        $content = <<<PHP
            <?php
            namespace App\Http\Controllers\\{$config['modelNamePlural']};
            use App\Http\Controllers\Controller;
            use App\Http\Requests\\{$config['modelNameSingular']}\\Store{$config['modelNameSingular']}Request;
            use App\Http\Requests\\{$config['modelNameSingular']}\\Update{$config['modelNameSingular']}Request;
            use App\Http\Resources\\{$config['modelNameSingular']}\\{$config['modelNameSingular']}Resource;
            use App\Models\\{$config['modelNameSingular']};
            use App\Services\\{$config['modelNameSingular']}\\{$config['modelNameSingular']}Service;
            use Illuminate\Http\RedirectResponse;
            use Illuminate\Http\Request;
            use Inertia\Inertia;
            use Inertia\Response;

            class {$config['modelNamePlural']}Controller extends Controller {
                public function __construct(protected {$config['modelNameSingular']}Service \$service) {}

                public function index(Request \$request): Response {
                    \$items = \$this->service->getList(\$request->query())
                        ->through(fn ({$config['modelNameSingular']} \$item): array => (new {$config['modelNameSingular']}Resource(\$item))->resolve());

                    return Inertia::render('{$config['modelNameTable']}/Index', [
                        'items' => fn () => \$items,
                        'filters' => \$request->only(['search', 'per_page']),
                    ]);
                }
                public function store(Store{$config['modelNameSingular']}Request \$request): RedirectResponse {
                    \$this->service->store(\$request->validated());
                    Inertia::flash('toast', ['type' => 'success', 'message' => __('{$config['modelTitleSingular']} creado exitosamente.')]);
                    return to_route('{$config['modelNameKebabCase']}.index');
                }
                public function edit(Request \$request, {$config['modelNameSingular']} \$item): Response {
                    \$items = \$this->service->getList(\$request->query())
                        ->through(fn ({$config['modelNameSingular']} \$record): array => (new {$config['modelNameSingular']}Resource(\$record))->resolve());

                    return Inertia::render('{$config['modelNameTable']}/Index', [
                        'items' => fn () => \$items,
                        'filters' => \$request->only(['search', 'per_page']),
                        'item' => fn () => (new {$config['modelNameSingular']}Resource(\$item))->resolve(),
                    ]);
                }
                public function update(Update{$config['modelNameSingular']}Request \$request, {$config['modelNameSingular']} \$item): RedirectResponse {
                    \$this->service->update(\$item, \$request->validated());
                    Inertia::flash('toast', ['type' => 'success', 'message' => __('{$config['modelTitleSingular']} actualizado exitosamente.')]);
                    return to_route('{$config['modelNameKebabCase']}.index');
                }
                public function destroy(Request \$request, {$config['modelNameSingular']} \$item): RedirectResponse {
                    \$this->service->destroy(\$item);
                    Inertia::flash('toast', ['type' => 'success', 'message' => __('{$config['modelTitleSingular']} eliminado exitosamente.')]);
                    return to_route('{$config['modelNameKebabCase']}.index');
                }
            }
            PHP;
        File::put($path, $content);
    }

    protected function updateWebRoutes(array $config): void
    {
        $path = base_path('routes/web.php');
        $content = File::get($path);
        if (Str::contains($content, "'{$config['modelNameKebabCase']}.index'")) {
            return;
        }

        $routeBlock = <<<PHP
        use App\Http\Controllers\\{$config['modelNamePlural']}\\{$config['modelNamePlural']}Controller;
        Route::middleware(['auth', 'verified'])->group(function () {
            Route::get('{$config['modelNameKebabCase']}', [{$config['modelNamePlural']}Controller::class, 'index'])->name('{$config['modelNameKebabCase']}.index');
            Route::post('{$config['modelNameKebabCase']}', [{$config['modelNamePlural']}Controller::class, 'store'])->name('{$config['modelNameKebabCase']}.store');
            Route::get('{$config['modelNameKebabCase']}/{item}/edit', [{$config['modelNamePlural']}Controller::class, 'edit'])->name('{$config['modelNameKebabCase']}.edit');
            Route::patch('{$config['modelNameKebabCase']}/{item}', [{$config['modelNamePlural']}Controller::class, 'update'])->name('{$config['modelNameKebabCase']}.update');
            Route::delete('{$config['modelNameKebabCase']}/{item}', [{$config['modelNamePlural']}Controller::class, 'destroy'])->name('{$config['modelNameKebabCase']}.destroy');
        });
        PHP;
        File::append($path, $routeBlock);
    }

    protected function createTypeScriptTypes(array $config): void
    {
        $dir = resource_path('js/types');
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameTable']}.ts";
        if (File::exists($path)) {
            return;
        }

        $content = <<<TS
            export type {$config['modelNameSingular']} = {
                id: number;
                name: string;
                description: string | null;
                value: string | null;
                createdAt: string;
                updatedAt: string;
            };
            TS;
        File::put($path, $content);
    }

    protected function createWayfinderRoutes(array $config): void
    {
        $dir = resource_path("js/routes/{$config['modelNameTable']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/index.ts";
        if (File::exists($path)) {
            return;
        }

        $content = <<<'TS'
        import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition, applyUrlDefaults } from './../../wayfinder'

        export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({ url: index.url(options), method: 'get' })
        index.definition = { methods: ["get","head"], url: '/{models}' } satisfies RouteDefinition<["get","head"]>
        index.url = (options?: RouteQueryOptions) => index.definition.url + queryParams(options)
        index.form = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({ action: index.url(options), method: 'get' })

        export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({ url: store.url(options), method: 'post' })
        store.definition = { methods: ["post"], url: '/{models}' } satisfies RouteDefinition<["post"]>
        store.url = (options?: RouteQueryOptions) => store.definition.url + queryParams(options)
        store.form = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({ action: store.url(options), method: 'post' })

        export const edit = (args: any, options?: RouteQueryOptions): RouteDefinition<'get'> => ({ url: edit.url(args, options), method: 'get' })
        edit.definition = { methods: ["get","head"], url: '/{models}/{item}' } satisfies RouteDefinition<["get","head"]>
        edit.url = (args: any, options?: RouteQueryOptions) => {
        if (typeof args === 'string' || typeof args === 'number') args = { item: args }
        if (Array.isArray(args)) args = { item: args[0] }
        args = applyUrlDefaults(args)
        return edit.definition.url.replace('{item}', args.item.toString()) + queryParams(options)
        }
        edit.form = (args: any, options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({ action: edit.url(args, options), method: 'get' })

        export const update = (args: any, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({ url: update.url(args, options), method: 'patch' })
        update.definition = { methods: ["patch"], url: '/{models}/{item}' } satisfies RouteDefinition<["patch"]>
        update.url = (args: any, options?: RouteQueryOptions) => {
        if (typeof args === 'string' || typeof args === 'number') args = { item: args }
        if (Array.isArray(args)) args = { item: args[0] }
        args = applyUrlDefaults(args)
        return update.definition.url.replace('{item}', args.item.toString()) + queryParams(options)
        }
        update.form = (args: any, options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({ action: update.url(args, options), method: 'post' })

        export const destroy = (args: any, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({ url: destroy.url(args, options), method: 'delete' })
        destroy.definition = { methods: ["delete"], url: '/{models}/{item}' } satisfies RouteDefinition<["delete"]>
        destroy.url = (args: any, options?: RouteQueryOptions) => {
        if (typeof args === 'string' || typeof args === 'number') args = { item: args }
        if (Array.isArray(args)) args = { item: args[0] }
        args = applyUrlDefaults(args)
        return destroy.definition.url.replace('{item}', args.item.toString()) + queryParams(options)
        }
        destroy.form = (args: any, options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({ action: destroy.url(args, options), method: 'post' })

        const {models} = { index, store, edit, update, destroy }
        export default {models}
        TS;
        $content = str_replace('{models}', $config['modelNameSingular'], $content);
        File::put($path, $content);
    }

    protected function createIndexPage(array $config): void
    {
        $dir = resource_path("js/pages/{$config['modelNameTable']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/Index.vue";
        if (File::exists($path)) {
            return;
        }

        $content = <<<'VUE'
        <script setup lang="ts">
        import { Form, Head, router } from '@inertiajs/vue3';
        import {
            HelpCircle,
            MoreVertical,
            Pencil,
            Plus,
            RefreshCw,
            Search,
            Trash,
        } from '@lucide/vue';
        import { driver } from 'driver.js';
        import 'driver.js/dist/driver.css';
        import { computed, ref, watch } from 'vue';
        import Heading from '@/components/Heading.vue';
        import InputError from '@/components/InputError.vue';
        import { Button } from '@/components/ui/button';
        import {
            Dialog,
            DialogClose,
            DialogContent,
            DialogDescription,
            DialogFooter,
            DialogHeader,
            DialogTitle,
        } from '@/components/ui/dialog';
        import {
            DropdownMenu,
            DropdownMenuContent,
            DropdownMenuItem,
            DropdownMenuTrigger,
        } from '@/components/ui/dropdown-menu';
        import { Input } from '@/components/ui/input';
        import { Label } from '@/components/ui/label';
        import {
            Select,
            SelectContent,
            SelectItem,
            SelectTrigger,
            SelectValue,
        } from '@/components/ui/select';
        import {
            Sheet,
            SheetClose,
            SheetContent,
            SheetDescription,
            SheetFooter,
            SheetHeader,
            SheetTitle,
        } from '@/components/ui/sheet';
        import { destroy, index, store, update } from '@/routes/{modelNameKebabCase}';
        import type { {modelNameSingular} } from '@/types/{modelNameTable}';

        type PaginationMeta = {
            current_page?: number;
            last_page?: number;
            per_page?: number;
            total?: number;
            from?: number | null;
            to?: number | null;
        };

        type Props = {
            items: PaginationMeta & {
                data: {modelNameSingular}[];
                meta?: PaginationMeta;
            };
            item?: {modelNameSingular};
            filters?: { search?: string; per_page?: number };
        };

        const props = withDefaults(defineProps<Props>(), {});

        const pagination = computed(() => {
            const source = props.items?.meta ?? props.items;

            return {
                current_page: Number(source?.current_page ?? 1),
                last_page: Number(source?.last_page ?? 1),
                total: Number(source?.total ?? props.items?.data?.length ?? 0),
                from: source?.from ?? null,
                to: source?.to ?? null,
            };
        });

        const open = ref(Boolean(props.item));
        const editingItem = ref<{modelNameSingular} | null>(props.item ?? null);
        const deleteDialogOpen = ref(false);
        const itemToDelete = ref<{modelNameSingular} | null>(null);
        const isNavigating = ref(false);
        const search = ref<string>(props.filters?.search ?? '');
        const perPage = ref<string>(
            props.filters?.per_page &&
                [10, 25, 50, 100].includes(props.filters.per_page)
                ? String(props.filters.per_page)
                : '10',
        );

        let searchDebounce: ReturnType<typeof setTimeout> | null = null;

        function applyFilters(): void {
            const query: Record<string, string | number> = { page: 1 };

            if (search.value.trim() !== '') {
                query.search = search.value;
            }

            if (perPage.value !== '10') {
                query.per_page = perPage.value;
            }

            router.get(index().url, query, {
                preserveState: true,
                replace: true,
                preserveScroll: true,
                onStart: () => {
                    isNavigating.value = true;
                },
                onFinish: () => {
                    isNavigating.value = false;
                },
            });
        }

        function reloadList(): void {
            router.get(index().url, {}, {
                preserveState: false,
                preserveScroll: true,
                onStart: () => {
                    isNavigating.value = true;
                },
                onFinish: () => {
                    isNavigating.value = false;
                },
            });
        }

        function navigateToPage(pageNumber: number): void {
            router.get(
                index().url,
                { ...props.filters, page: pageNumber },
                {
                    preserveState: true,
                    preserveScroll: true,
                    onStart: () => {
                        isNavigating.value = true;
                    },
                    onFinish: () => {
                        isNavigating.value = false;
                    },
                },
            );
        }

        watch(search, () => {
            if (searchDebounce) {
                clearTimeout(searchDebounce);
            }

            searchDebounce = setTimeout(() => applyFilters(), 300);
        });

        watch(perPage, () => applyFilters());

        watch(open, (isOpen) => {
            if (!isOpen) {
                editingItem.value = null;
            }
        });

        function openCreateSheet(): void {
            editingItem.value = null;
            open.value = true;
        }

        function openEditSheet(item: {modelNameSingular}): void {
            editingItem.value = item;
            open.value = true;
        }

        function confirmDelete(item: {modelNameSingular}): void {
            itemToDelete.value = item;
            deleteDialogOpen.value = true;
        }

        function deleteItem(): void {
            if (!itemToDelete.value) {
                return;
            }

            router.delete(destroy(itemToDelete.value.id), {
                preserveScroll: true,
                onSuccess: () => {
                    deleteDialogOpen.value = false;
                    itemToDelete.value = null;
                },
            });
        }

        function closeSheet(): void {
            open.value = false;
            editingItem.value = null;
        }

        const startTour = () => {
            const driverObj = driver({
                showProgress: true,
                progressText: '{{current}} de {{total}}',
                animate: true,
                allowClose: true,
                overlayOpacity: 0.5,
                nextBtnText: 'Siguiente →',
                prevBtnText: '← Anterior',
                doneBtnText: 'Finalizar',
                steps: [
                    {
                        popover: {
                            title: '¡Bienvenido!',
                            description:
                                'Guía rápida para gestionar el módulo {modelTitle}.',
                        },
                    },
                    {
                        element: '#tour-search',
                        popover: {
                            title: 'Buscar registros',
                            description:
                                'Escribe para filtrar la lista de {modelTitle} en tiempo real.',
                            side: 'left',
                            align: 'start',
                        },
                    },
                    {
                        element: '#tour-new-btn',
                        popover: {
                            title: 'Crear registro',
                            description:
                                'Haz clic aquí para abrir el panel lateral y registrar un nuevo elemento.',
                            side: 'left',
                            align: 'start',
                            onNextClick: () => {
                                editingItem.value = null;
                                open.value = true;
                                setTimeout(() => driverObj.moveNext(), 300);
                            },
                        },
                    },
                    {
                        element: '#tour-form',
                        popover: {
                            title: 'Completa el formulario',
                            description:
                                'Ingresa los datos requeridos. Los campos sin asterisco son opcionales.',
                            side: 'left',
                            align: 'start',
                        },
                    },
                    {
                        element: '#tour-sheet-footer',
                        popover: {
                            title: 'Guardar o cancelar',
                            description:
                                'Guarda los cambios o cierra el panel sin guardar.',
                            side: 'top',
                            align: 'center',
                            onNextClick: () => {
                                open.value = false;
                                setTimeout(() => driverObj.moveNext(), 300);
                            },
                        },
                    },
                    {
                        element: '#tour-table',
                        popover: {
                            title: 'Tabla de registros',
                            description:
                                'Aquí se listan los registros de {modelTitle}.',
                            side: 'top',
                            align: 'start',
                        },
                    },
                    {
                        element: '#tour-actions',
                        popover: {
                            title: 'Acciones por registro',
                            description:
                                'Usa este menú para editar o eliminar un registro específico.',
                            side: 'left',
                            align: 'start',
                        },
                    },
                    {
                        element: '#tour-pagination',
                        popover: {
                            title: 'Paginación y controles',
                            description:
                                'Navega entre páginas y ajusta la cantidad de registros visibles.',
                            side: 'top',
                            align: 'end',
                        },
                    },
                ],
            });

            driverObj.drive();
        };
        </script>

        <template>
            <Head title="{modelTitle}" />

            <div class="flex h-full flex-col gap-6 px-4 pt-6 sm:px-6">
                <div
                    class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between"
                >
                    <Heading
                        variant="page"
                        title="{modelTitle}"
                        description="Gestión y administración de {modelTitle}."
                    />
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="relative w-full sm:w-64" id="tour-search">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                id="{modelNameKebabCase}-search"
                                name="search"
                                v-model="search"
                                type="search"
                                placeholder="Buscar por nombre..."
                                class="bg-card pl-8"
                            />
                        </div>
                        <div class="flex items-center gap-2">
                            <Button
                                variant="outline"
                                size="icon"
                                class="shrink-0 bg-card"
                                @click="reloadList"
                                aria-label="Recargar listado"
                                title="Recargar listado"
                            >
                                <RefreshCw class="h-4 w-4" />
                            </Button>
                            <Button
                                variant="outline"
                                size="icon"
                                class="shrink-0 bg-card"
                                @click="startTour"
                                aria-label="Guía del módulo"
                                title="Guía del módulo"
                            >
                                <HelpCircle class="h-4 w-4" />
                            </Button>
                            <Button
                                id="tour-new-btn"
                                class="shrink-0"
                                @click="openCreateSheet"
                            >
                                <Plus class="h-4 w-4" />
                                <span class="hidden sm:inline"
                                    >Nuevo {modelTitleSingular}</span
                                >
                                <span class="sm:hidden">Nuevo</span>
                            </Button>
                        </div>
                    </div>
                </div>

                <Sheet v-model:open="open">
                    <SheetContent class="overflow-y-auto">
                        <SheetHeader>
                            <SheetTitle
                                >{{ editingItem ? 'Editar' : 'Crear' }}
                                {modelTitleSingular}</SheetTitle
                            >
                            <SheetDescription>
                                {{
                                    editingItem
                                        ? 'Actualiza los datos del registro.'
                                        : 'Registra un nuevo elemento en el sistema.'
                                }}
                            </SheetDescription>
                        </SheetHeader>
                        <Form
                            :key="editingItem?.id ?? 'create'"
                            v-bind="
                                editingItem
                                    ? update.form(editingItem.id)
                                    : store.form()
                            "
                            class="space-y-6 px-4 pt-4"
                            v-slot="{ errors, processing }"
                            @success="closeSheet"
                        >
                            <div id="tour-form" class="space-y-4">
                                <div class="grid gap-2">
                                    <Label for="name"
                                        >Nombre
                                        <span class="text-destructive"
                                            >*</span
                                        ></Label
                                    >
                                    <Input
                                        id="name"
                                        name="name"
                                        :default-value="editingItem?.name"
                                        placeholder="{modelTitleSingular}"
                                        required
                                    />
                                    <InputError :message="errors.name" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="description">Descripción</Label>
                                    <Input
                                        id="description"
                                        name="description"
                                        :default-value="
                                            editingItem?.description
                                        "
                                        placeholder="Descripción"
                                    />
                                    <InputError :message="errors.description" />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="value">Valor</Label>
                                    <Input
                                        id="value"
                                        name="value"
                                        :default-value="editingItem?.value"
                                        placeholder="Valor"
                                    />
                                    <InputError :message="errors.value" />
                                </div>
                            </div>

                            <SheetFooter
                                id="tour-sheet-footer"
                                class="sticky bottom-0 z-10 -mx-4 flex-row justify-end gap-2 border-t border-border bg-background/95 px-4 py-4 backdrop-blur-xs"
                            >
                                <SheetClose as-child>
                                    <Button type="button" variant="outline"
                                        >Cancelar</Button
                                    >
                                </SheetClose>
                                <Button type="submit" :disabled="processing">
                                    {{ editingItem ? 'Actualizar' : 'Guardar' }}
                                </Button>
                            </SheetFooter>
                        </Form>
                    </SheetContent>
                </Sheet>

                <Dialog
                    :open="deleteDialogOpen"
                    @update:open="(v) => (deleteDialogOpen = v)"
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle
                                >Eliminar {modelTitleSingular}</DialogTitle
                            >
                            <DialogDescription>
                                ¿Estás seguro de que quieres eliminar "{{
                                    itemToDelete?.name
                                }}"? Esta acción no se puede deshacer.
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button type="button" variant="outline"
                                    >Cancelar</Button
                                >
                            </DialogClose>
                            <Button variant="destructive" @click="deleteItem"
                                >Eliminar</Button
                            >
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                <div
                    class="min-h-0 flex-1 overflow-auto rounded-lg border border-border bg-card shadow-2xs transition-opacity duration-150"
                    :class="{ 'opacity-60': isNavigating }"
                    id="tour-table"
                >
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border bg-muted/40">
                            <tr>
                                <th
                                    class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Nombre
                                </th>
                                <th
                                    class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Descripción
                                </th>
                                <th
                                    class="px-4 py-3 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Valor
                                </th>
                                <th
                                    class="px-4 py-3 text-right text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                    id="tour-actions"
                                >
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="item in items?.data ?? []"
                                :key="item.id"
                                class="transition-colors hover:bg-muted/40"
                            >
                                <td
                                    class="px-4 py-3 font-medium text-foreground"
                                >
                                    {{ item.name }}
                                </td>
                                <td class="px-4 py-3 text-muted-foreground">
                                    {{ item.description || '—' }}
                                </td>
                                <td class="px-4 py-3 text-muted-foreground">
                                    {{ item.value || '—' }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex items-center justify-end">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    class="size-9"
                                                    aria-label="Acciones"
                                                >
                                                    <MoreVertical
                                                        class="h-4 w-4"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    @click="openEditSheet(item)"
                                                >
                                                    <Pencil
                                                        class="mr-2 h-4 w-4"
                                                    />
                                                    Editar
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    @click="confirmDelete(item)"
                                                >
                                                    <Trash
                                                        class="mr-2 h-4 w-4"
                                                    />
                                                    Eliminar
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!(items?.data?.length)">
                                <td
                                    colspan="4"
                                    class="px-4 py-10 text-center text-muted-foreground"
                                >
                                    No se encontraron registros.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    class="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-border bg-background/95 py-3 backdrop-blur-xs sm:flex-row sm:items-center sm:justify-between"
                    id="tour-pagination"
                >
                    <div class="text-sm text-muted-foreground tabular-nums">
                        <template v-if="pagination.total > 0">
                            Mostrando {{ pagination.from }} a
                            {{ pagination.to }} de
                            {{ pagination.total }} resultados.
                        </template>
                        <template v-else> Mostrando 0 resultados. </template>
                    </div>
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 sm:justify-end"
                    >
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-muted-foreground"
                                >Por página</span
                            >
                            <Select v-model="perPage">
                                <SelectTrigger class="w-20 bg-card">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="10">10</SelectItem>
                                    <SelectItem value="25">25</SelectItem>
                                    <SelectItem value="50">50</SelectItem>
                                    <SelectItem value="100">100</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="flex items-center gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                class="bg-card"
                                :disabled="pagination.current_page <= 1"
                                @click="
                                    navigateToPage(pagination.current_page - 1)
                                "
                            >
                                Anterior
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                class="bg-card"
                                :disabled="
                                    pagination.current_page >=
                                    pagination.last_page
                                "
                                @click="
                                    navigateToPage(pagination.current_page + 1)
                                "
                            >
                                Siguiente
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
        VUE;

        $replacements = [
            '{modelNameTable}' => $config['modelNameTable'],
            '{modelNameSingular}' => $config['modelNameSingular'],
            '{modelTitle}' => $config['modelTitle'],
            '{modelNameKebabCase}' => $config['modelNameKebabCase'],
            '{modelTitleSingular}' => $config['modelTitleSingular'],

        ];
        $content = str_replace(array_keys($replacements), array_values($replacements), $content);
        File::put($path, $content);
    }

    protected function updateTypeScriptIndex(array $config): void
    {
        $path = resource_path('js/types/index.ts');
        if (! File::exists($path)) {
            return;
        }
        $content = File::get($path);
        $line = "export * from './{$config['modelNameTable']}';";
        if (! Str::contains($content, $line)) {
            File::append($path, PHP_EOL.$line);
        }
    }

    protected function updateTypeScriptRoutesIndex(array $config): void
    {
        $path = resource_path('js/routes/index.ts');
        if (! File::exists($path)) {
            return;
        }
        $content = File::get($path);
        $identifier = Str::camel($config['modelNameKebabCase']);
        $line = "import {$identifier} from './{$config['modelNameKebabCase']}';";
        if (! Str::contains($content, $line)) {
            File::append($path, PHP_EOL.$line);
        }
    }

    protected function addSidebarNavigation(array $config): void
    {
        $path = resource_path('js/components/AppSidebar.vue');
        if (! File::exists($path)) {
            $this->warn("AppSidebar.vue not found at {$path}");

            return;
        }

        $content = File::get($path);

        // 1. Verificar si ya fue agregado para evitar duplicados
        if (Str::contains($content, "title: '{$config['modelTitle']}'")) {
            $this->warn("Navigation item for '{$config['modelTitle']}' already exists in AppSidebar.vue");

            return;
        }

        // 2. Agregar el icono si no existe (usando regex para ser flexible con el formato de importación)
        $icon = 'FileText';
        if (! Str::contains($content, $icon)) {
            $content = preg_replace(
                "/(import \{[^}]+) from '@lucide\/vue';/",
                "\$1, {$icon} } from '@lucide/vue';",
                $content
            );
        }

        // 3. Agregar la importación de la ruta si no existe
        $routeImport = "import { index as {$config['modelNameSingular']}Index } from '@/routes/{$config['modelNameKebabCase']}';";
        if (! Str::contains($content, $routeImport)) {
            $content = str_replace(
                "import type { NavItem } from '@/types';",
                "import type { NavItem } from '@/types';\n{$routeImport}",
                $content
            );
        }

        // 4. Inyección segura del nuevo ítem del menú después de 'Dashboard' usando Regex
        // Esto busca el objeto del Dashboard sin importar los espacios o saltos de línea exactos
        $pattern = "/(\{\s*title:\s*['\"]Dashboard['\"],\s*href:\s*dashboardUrl\.value,\s*icon:\s*LayoutGrid,\s*\},)/";
        $replacement = "\$1\n        {\n            title: '{$config['modelTitle']}',\n            href: {$config['modelNameSingular']}Index().url,\n            icon: {$icon},\n        },";

        if (preg_match($pattern, $content)) {
            $content = preg_replace($pattern, $replacement, $content);
            File::put($path, $content);
            $this->info("Updated: {$path}");
        } else {
            $this->warn("Could not find the 'Dashboard' menu item structure to append to. Please add the '{$config['modelNameSingular']}' navigation item manually.");
        }
    }

    /**
     * Persist the sidebar metadata for the freshly generated module
     * into `resources/js/config/modules.ts`. The AppSidebar reads
     * that file at runtime to build its `mainNavItems`, so as soon
     * as the entry is in place the new module shows up in the
     * sidebar for any user that has access to it.
     *
     * Idempotent: if an entry for the same module key already
     * exists, this method does nothing.
     */
    protected function appendToModuleSidebarConfig(array $config): void
    {
        $moduleKey = $config['modelNameKebabCase'];
        $displayName = $config['modelTitle'];
        $iconName = 'FileText';

        $path = resource_path('js/config/modules.ts');
        if (! File::exists($path)) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $this->moduleSidebarConfigTemplate());
        }

        $contents = File::get($path);

        // Idempotency: skip if a key for this module already exists.
        if (preg_match("/['\"]".preg_quote($moduleKey, '/')."['\"]\s*:/", $contents) === 1) {
            $this->warn("La entrada para \"{$moduleKey}\" ya existe en moduleSidebarConfig. Se omite.");

            return;
        }

        $entry = "    '{$moduleKey}': { title: '{$displayName}', icon: {$iconName} },";
        $contents = preg_replace(
            '/(\};)(\s*)$/',
            $entry."\n$1$2",
            $contents,
            1
        );

        File::put($path, $contents);
        $this->info("moduleSidebarConfig actualizado con el módulo \"{$moduleKey}\".");
    }

    /**
     * Return a minimal starting template for the moduleSidebarConfig
     * file in case it does not exist yet.
     */
    protected function moduleSidebarConfigTemplate(): string
    {
        return <<<'TPL'
import { FileText } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';

export type ModuleSidebarConfig = {
    title: string;
    icon: LucideIcon;
    iconFallback?: string;
};

export const moduleSidebarConfig: Record<string, ModuleSidebarConfig> = {
};

export const defaultModuleSidebarEntry: ModuleSidebarConfig = {
    title: '',
    icon: FileText,
};
TPL;
    }

    /**
     * Persist the freshly generated module into the seed data files
     * so that the next `migrate:fresh --seed` rebuilds the same
     * registry automatically.
     *
     * Files updated:
     *   - database/seeders/data/modules.php
     *       Adds the module row (name, display_name, description).
     *   - database/seeders/data/permissions.php
     *       Adds the four CRUD permissions (read, create, update, delete).
     *
     * Both files are read by DatabaseSeeder::seedModules() and
     * DatabaseSeeder::seedPermissions(). This method is idempotent:
     * re-running `make:crud` will not produce duplicate rows.
     *
     * It is invoked BEFORE `migrate:fresh --seed` so the freshly
     * recreated rows are already present in the seed pipeline.
     */
    protected function appendToSeedDataFiles(array $config): void
    {
        $moduleKey = $config['modelNameKebabCase'];
        $tableName = $config['modelNameTable'];
        $displayName = $config['modelTitle'];
        $description = "Gestión y administración de {$displayName}.";

        $this->appendModuleToSeedFile($moduleKey, $displayName, $description);
        $this->appendPermissionsToSeedFile($moduleKey, $tableName, $displayName);

        $this->info("✔ Seeder de modules y permissions actualizado para \"{$moduleKey}\".");
    }

    /**
     * Append a single row to `database/seeders/data/modules.php` for the
     * freshly generated module. Skips silently when the key already
     * exists so the command remains idempotent.
     */
    protected function appendModuleToSeedFile(string $moduleKey, string $displayName, string $description): void
    {
        $path = database_path('seeders/data/modules.php');
        if (! File::exists($path)) {
            $this->warn("No se encontró {$path}. Se omite la actualización del seeder de modules.");

            return;
        }

        $content = File::get($path);

        // Idempotency: bail out if the module is already in the seed data.
        if (Str::contains($content, "'{$moduleKey}'")) {
            $this->warn("El módulo \"{$moduleKey}\" ya está en el seeder de modules. Se omite.");

            return;
        }

        $entry = "    ['name' => '{$moduleKey}', 'display_name' => '{$displayName}', 'description' => '{$description}'],";
        // Inject right before the closing `];` of the returned array.
        $content = preg_replace(
            '/(\s*\];)(\s*)$/',
            PHP_EOL.$entry.PHP_EOL.'$1$2',
            $content,
            1
        );

        File::put($path, $content);
    }

    /**
     * Append the four default CRUD permissions to
     * `database/seeders/data/permissions.php`. Skips silently when
     * the module already has entries, so the command remains idempotent.
     */
    protected function appendPermissionsToSeedFile(string $moduleKey, string $tableName, string $displayName): void
    {
        $path = database_path('seeders/data/permissions.php');
        if (! File::exists($path)) {
            $this->warn("No se encontró {$path}. Se omite la actualización del seeder de permissions.");

            return;
        }

        $content = File::get($path);

        if (Str::contains($content, "'{$moduleKey}.read'")) {
            $this->warn("Los permisos para \"{$moduleKey}\" ya están en el seeder de permissions. Se omite.");

            return;
        }

        $block = <<<PHP

            // {$displayName}
            ['name' => 'View',   'slug' => '{$moduleKey}.read',   'module' => '{$moduleKey}', 'description' => 'View the {$displayName} list and details'],
            ['name' => 'Create', 'slug' => '{$moduleKey}.create', 'module' => '{$moduleKey}', 'description' => 'Create new {$displayName}'],
            ['name' => 'Update', 'slug' => '{$moduleKey}.update', 'module' => '{$moduleKey}', 'description' => 'Edit existing {$displayName}'],
            ['name' => 'Delete', 'slug' => '{$moduleKey}.delete', 'module' => '{$moduleKey}', 'description' => 'Delete {$displayName}'],
        PHP;

        // Inject right before the closing `];` of the returned array.
        $content = preg_replace(
            '/(\s*\];)(\s*)$/',
            $block.'$1$2',
            $content,
            1
        );

        File::put($path, $content);
    }
}
