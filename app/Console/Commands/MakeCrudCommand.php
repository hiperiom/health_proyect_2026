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
        {--modelNameController= : Nombre de la clase del controlador (ej. MedicalSpecialtiesController)}
        {--modelNameTable= : Nombre en minúscula unido por underscore}
        {--fields= : Definición de campos separada por comas (ej. name:string:required:unique,description:text:nullable,image:image:nullable,parent_id:foreignId:nullable)}
        {--soft-deletes : Habilitar SoftDeletes en migración, modelo, unicidad y servicio}
        {--with-image : Habilitar carga, vista previa y limpieza de imagen en disco public}
        {--with-active : Habilitar columna is_active con endpoint toggleActive y .status-switch}
        {--icon=FileText : Nombre del ícono de @lucide/vue para Sidebar y Dashboard (ej. Stethoscope)}
        {--branch : Crear una rama Git aislada antes de generar archivos}
        {--migrate : Ejecutar php artisan migrate al finalizar}
        {--fresh : Ejecutar migrate:fresh --seed automáticamente}
        {--rundev : Iniciar composer run dev al finalizar}
        {--skip-tests : Omitir la ejecución automática de test:modules al final}';

    protected $description = 'Generate a full CRUD (backend + frontend Inertia/Vue) following SOLID principles.';

    private const SUPPORTED_FIELD_TYPES = [
        'string',
        'text',
        'integer',
        'decimal',
        'boolean',
        'date',
        'datetime',
        'image',
        'foreignId',
    ];

    public function handle(): int
    {
        $config = $this->resolveConfig();

        if ($config === null) {
            return self::FAILURE;
        }

        if ($this->option('branch')) {
            $branchName = 'feature/'.$config['modelNameKebabCase'];
            $this->info("Creando y cambiando a la rama: {$branchName}...");
            $result = Process::path(base_path())->run("git checkout -b {$branchName}");

            if ($result->failed()) {
                $this->warn("No se pudo crear la rama {$branchName}: ".trim($result->errorOutput()));
            }
        }

        $this->info("🚀 Iniciando scaffolding SOLID para: {$config['modelNameSingular']}");

        // Backend Generation (SOLID layered architecture)
        $this->createModel($config);
        $this->createMigration($config);
        $this->createModuleRegistrationMigration($config);
        $this->createFactory($config);
        $this->createSeeder($config);
        $this->registerSeederInDatabaseSeeder($config);
        $this->createPolicy($config);
        $this->createRequests($config);
        $this->createResource($config);
        $this->createServiceContract($config);
        $this->createService($config);
        $this->registerServiceBinding($config);
        $this->createController($config);
        $this->updateWebRoutes($config);
        $this->createFeatureTest($config);

        // Frontend Generation (DESIGN.md + Inertia v3)
        $this->createTypeScriptTypes($config);
        $this->createIndexPage($config);
        $this->updateTypeScriptIndex($config);
        $this->registerSidebarModuleIcon($config);
        $this->registerDashboardModuleMetadata($config);

        $this->newLine();

        // Persist module + CRUD permissions in seed data files before migrations run.
        $this->appendToSeedDataFiles($config);

        if ($this->option('fresh')) {
            $this->info('Ejecutando migrate:fresh --seed...');
            $this->call('migrate:fresh', ['--seed' => true]);
        } elseif ($this->option('migrate')) {
            $this->info('Ejecutando migrate...');
            $this->call('migrate', ['--no-interaction' => true]);
        }

        // System registry: register module + CRUD permissions + superuser/admin association.
        $this->registerModuleAndPermissions($config);

        $this->info('Regenerando rutas y formularios Wayfinder...');
        $this->call('wayfinder:generate', ['--with-form' => true]);
        $this->call('optimize:clear');
        $this->info('CRUD generado exitosamente.');

        if (! $this->option('skip-tests')) {
            $this->newLine();
            $this->info('Ejecutando auditoría de tests críticos del módulo recién creado...');
            $this->call('test:modules', [
                '--module' => [$config['modelNameKebabCase']],
            ]);
        } else {
            $this->newLine();
            $this->warn('Se omitió la ejecución de test:modules (--skip-tests).');
        }

        if ($this->option('rundev')) {
            $this->newLine();
            $this->info('🚀 Iniciando entorno de desarrollo...');
            $this->info('💡 Presiona Ctrl+C en tu teclado para detener los servidores y volver a la terminal.');
            $this->newLine();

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

        return self::SUCCESS;
    }

    /**
     * Normalize and validate the naming matrix and domain capabilities required by the scaffolder.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveConfig(): ?array
    {
        $singular = trim((string) $this->option('modelNameSingular'));

        if ($singular === '') {
            $this->error('La opción --modelNameSingular es obligatoria (ej. MedicalSpecialty).');

            return null;
        }

        $singular = Str::studly($singular);
        $plural = trim((string) $this->option('modelNamePlural')) ?: Str::pluralStudly($singular);
        $kebab = trim((string) $this->option('modelNameKebabCase')) ?: Str::kebab($plural);
        $table = trim((string) $this->option('modelNameTable')) ?: Str::snake($plural);
        $routes = trim((string) $this->option('modelNameRoutes')) ?: $kebab;
        $controller = trim((string) $this->option('modelNameController')) ?: "{$plural}Controller";
        $title = trim((string) $this->option('modelTitle')) ?: Str::headline($plural);
        $titleSingular = trim((string) $this->option('modelTitleSingular')) ?: Str::headline($singular);
        $icon = preg_replace('/[^A-Za-z0-9]/', '', trim((string) $this->option('icon'))) ?: 'FileText';

        $softDeletes = (bool) $this->option('soft-deletes');
        $withImage = (bool) $this->option('with-image');
        $withActive = (bool) $this->option('with-active');
        $fields = $this->parseFields((string) $this->option('fields'), $withImage, $withActive, $table);

        return $this->enrichConfig([
            'timestamp' => trim((string) $this->option('timestamp')) ?: now()->format('Y_m_d_His'),
            'modelTitle' => $title,
            'modelTitleSingular' => $titleSingular,
            'modelNameSingular' => $singular,
            'modelNamePlural' => $plural,
            'modelNameKebabCase' => $kebab,
            'modelNameRoutes' => $routes,
            'modelNameController' => $controller,
            'modelNameTable' => $table,
            'icon' => $icon,
            'softDeletes' => $softDeletes,
            'fields' => $fields,
        ]);
    }

    /**
     * Fill derived flags (`fields`, `hasImage`, `hasSelfParent`, `hasToggleActive`, `softDeletes`, `icon`)
     * so unit tests or direct method calls passing a minimal `$config` array work seamlessly.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    protected function enrichConfig(array $config): array
    {
        $table = (string) ($config['modelNameTable'] ?? Str::snake((string) ($config['modelNamePlural'] ?? 'items')));
        $softDeletes = (bool) ($config['softDeletes'] ?? false);
        $withImage = (bool) ($config['withImage'] ?? false);
        $withActive = (bool) ($config['withActive'] ?? false);

        if (! isset($config['fields']) || ! is_array($config['fields']) || $config['fields'] === []) {
            $rawFields = is_string($config['fields'] ?? null) ? $config['fields'] : '';
            $config['fields'] = $this->parseFields($rawFields, $withImage, $withActive, $table);
        }

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];

        $config['softDeletes'] = $softDeletes;
        $config['icon'] = (string) ($config['icon'] ?? 'FileText');
        $config['hasImage'] = $withImage || collect($fields)->contains(fn (array $f): bool => $f['type'] === 'image');
        $config['hasToggleActive'] = $withActive || collect($fields)->contains(fn (array $f): bool => $f['name'] === 'is_active' && $f['type'] === 'boolean');
        $config['hasSelfParent'] = collect($fields)->contains(fn (array $f): bool => (bool) ($f['isSelfParent'] ?? false));

        return $config;
    }

    /**
     * Parse `--fields="name:string:required:unique,description:text:nullable,image:image:nullable,parent_id:foreignId:nullable"`
     * into normalized field descriptors.
     *
     * @return list<array<string, mixed>>
     */
    protected function parseFields(string $fieldsOption, bool $withImage, bool $withActive, string $tableName): array
    {
        $raw = trim($fieldsOption);

        if ($raw === '') {
            $raw = 'name:string:required,description:text:nullable,value:string:nullable';
        }

        $parsed = [];
        $seen = [];

        foreach (explode(',', $raw) as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            $parts = array_map('trim', explode(':', $token));
            $name = Str::snake($parts[0]);

            if ($name === '' || in_array($name, ['id', 'created_at', 'updated_at', 'deleted_at'], true) || isset($seen[$name])) {
                continue;
            }

            $type = $parts[1] ?? ($name === 'parent_id' ? 'foreignId' : ($name === 'image' ? 'image' : 'string'));
            if (! in_array($type, self::SUPPORTED_FIELD_TYPES, true)) {
                $type = 'string';
            }

            $modifiers = array_slice($parts, 2);
            $required = in_array('required', $modifiers, true);
            $nullable = in_array('nullable', $modifiers, true);
            $unique = in_array('unique', $modifiers, true);
            $index = in_array('index', $modifiers, true);

            if (! $required && ! $nullable) {
                $required = $name === 'name';
                $nullable = ! $required && $type !== 'boolean';
            }

            $fkTable = null;
            if ($type === 'foreignId') {
                foreach ($modifiers as $mod) {
                    if (str_starts_with($mod, 'fk=')) {
                        $fkTable = trim(substr($mod, 3));
                    }
                }

                if ($fkTable === null || $fkTable === '') {
                    $fkTable = $name === 'parent_id'
                        ? $tableName
                        : Str::plural(Str::beforeLast($name, '_id'));
                }
            }

            $parsed[] = [
                'name' => $name,
                'label' => $this->resolveFieldLabel($name),
                'type' => $type,
                'required' => $required,
                'nullable' => $nullable,
                'unique' => $unique,
                'index' => $index,
                'fkTable' => $fkTable,
                'isSelfParent' => $type === 'foreignId' && $name === 'parent_id' && $fkTable === $tableName,
            ];
            $seen[$name] = true;
        }

        if ($withImage && ! isset($seen['image'])) {
            $parsed[] = [
                'name' => 'image',
                'label' => 'Imagen',
                'type' => 'image',
                'required' => false,
                'nullable' => true,
                'unique' => false,
                'index' => false,
                'fkTable' => null,
                'isSelfParent' => false,
            ];
            $seen['image'] = true;
        }

        if ($withActive && ! isset($seen['is_active'])) {
            $parsed[] = [
                'name' => 'is_active',
                'label' => 'Activo',
                'type' => 'boolean',
                'required' => false,
                'nullable' => false,
                'unique' => false,
                'index' => true,
                'fkTable' => null,
                'isSelfParent' => false,
            ];
        }

        return $parsed;
    }

    protected function resolveFieldLabel(string $fieldName): string
    {
        return match ($fieldName) {
            'name' => 'Nombre',
            'description' => 'Descripción',
            'value' => 'Valor',
            'code' => 'Código',
            'image' => 'Imagen',
            'parent_id' => 'Registro padre',
            'is_active' => 'Estado',
            'email' => 'Correo electrónico',
            'phone' => 'Teléfono',
            'address' => 'Dirección',
            'notes' => 'Notas',
            default => Str::headline(Str::beforeLast($fieldName, '_id')),
        };
    }

    /**
     * Register the freshly generated module in the `modules` table and
     * attach the default CRUD permissions (read, create, update, delete)
     * to `permissions`, `superusuario`, and `administrador`.
     *
     * @param  array<string, mixed>  $config
     */
    protected function registerModuleAndPermissions(array $config): void
    {
        $moduleKey = $config['modelNameKebabCase'];
        $displayName = $config['modelTitle'];
        $description = "Gestión y administración de {$displayName}.";

        if (! Schema::hasTable('modules') || ! Schema::hasTable('permissions')) {
            $this->warn('Las tablas `modules` o `permissions` aún no existen. Se omitirá el registro automático.');

            return;
        }

        $now = now();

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

        $crudActions = [
            ['name' => 'View',   'slug' => "{$moduleKey}.read",   'description' => "View the {$displayName} list and details"],
            ['name' => 'Create', 'slug' => "{$moduleKey}.create", 'description' => "Create new {$displayName}"],
            ['name' => 'Update', 'slug' => "{$moduleKey}.update", 'description' => "Edit existing {$displayName}"],
            ['name' => 'Delete', 'slug' => "{$moduleKey}.delete", 'description' => "Delete {$displayName}"],
        ];

        $inserted = 0;
        $permissionIds = [];

        foreach ($crudActions as $action) {
            $existingId = DB::table('permissions')
                ->where('slug', $action['slug'])
                ->value('id');

            if ($existingId !== null) {
                $permissionIds[] = (int) $existingId;

                continue;
            }

            $permissionIds[] = (int) DB::table('permissions')->insertGetId([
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

        if (
            Schema::hasTable('roles') &&
            Schema::hasTable('roles_modules') &&
            Schema::hasTable('roles_modules_permissions')
        ) {
            $roles = DB::table('roles')->whereIn('slug', ['superusuario', 'administrador'])->get(['id']);

            foreach ($roles as $role) {
                $hasModule = DB::table('roles_modules')
                    ->where('role_id', $role->id)
                    ->where('module_id', $moduleId)
                    ->exists();

                if (! $hasModule) {
                    DB::table('roles_modules')->insert([
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                foreach ($permissionIds as $permissionId) {
                    $hasPerm = DB::table('roles_modules_permissions')
                        ->where('role_id', $role->id)
                        ->where('module_id', $moduleId)
                        ->where('permission_id', $permissionId)
                        ->exists();

                    if (! $hasPerm) {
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
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createModel(array $config): void
    {
        $config = $this->enrichConfig($config);
        $path = app_path("Models/{$config['modelNameSingular']}.php");
        if (File::exists($path)) {
            return;
        }

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $fillableList = implode(', ', array_map(fn (array $f): string => "'{$f['name']}'", $fields));

        $imports = [
            "use Database\\Factories\\{$config['modelNameSingular']}Factory;",
            'use Illuminate\\Database\\Eloquent\\Attributes\\Fillable;',
            'use Illuminate\\Database\\Eloquent\\Factories\\HasFactory;',
            'use Illuminate\\Database\\Eloquent\\Model;',
        ];

        $traits = ['HasFactory'];
        if ($config['softDeletes']) {
            $imports[] = 'use Illuminate\\Database\\Eloquent\\SoftDeletes;';
            $traits[] = 'SoftDeletes';
        }

        if ($config['hasSelfParent']) {
            $imports[] = 'use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;';
            $imports[] = 'use Illuminate\\Database\\Eloquent\\Relations\\HasMany;';
        }

        if ($config['hasImage']) {
            $imports[] = 'use Illuminate\\Database\\Eloquent\\Casts\\Attribute;';
            $imports[] = 'use Illuminate\\Support\\Facades\\Storage;';
        }

        sort($imports);
        $importsBlock = implode("\n", $imports);
        $traitsLine = implode(', ', $traits);

        $castLines = [];
        foreach ($fields as $field) {
            $cast = match ($field['type']) {
                'boolean' => 'boolean',
                'integer', 'foreignId' => 'integer',
                'decimal' => 'decimal:2',
                'date' => 'date',
                'datetime' => 'datetime',
                default => null,
            };

            if ($cast !== null) {
                $castLines[] = "            '{$field['name']}' => '{$cast}',";
            }
        }

        $castsBody = $castLines === []
            ? 'return [];'
            : "return [\n".implode("\n", $castLines)."\n        ];";

        $extraMethods = '';

        if ($config['hasSelfParent']) {
            $extraMethods .= <<<'PHP'


    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
PHP;
        }

        if ($config['hasImage']) {
            $extraMethods .= <<<'PHP'


    /**
     * @return Attribute<string|null, string|null>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->image) {
                return null;
            }

            if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://') || str_starts_with($this->image, '/')) {
                return $this->image;
            }

            return Storage::url($this->image);
        });
    }
PHP;
        }

        $content = <<<PHP
<?php

namespace App\Models;

{$importsBlock}

#[Fillable([{$fillableList}])]
class {$config['modelNameSingular']} extends Model
{
    /** @use HasFactory<{$config['modelNameSingular']}Factory> */
    use {$traitsLine};

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        {$castsBody}
    }{$extraMethods}
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createMigration(array $config): void
    {
        $config = $this->enrichConfig($config);
        $path = database_path("migrations/{$config['timestamp']}_create_{$config['modelNameTable']}_table.php");
        if (File::exists($path)) {
            return;
        }

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $columnLines = ['            $table->id();'];

        foreach ($fields as $field) {
            $line = match ($field['type']) {
                'text' => "\$table->text('{$field['name']}')",
                'integer' => "\$table->integer('{$field['name']}')",
                'decimal' => "\$table->decimal('{$field['name']}', 12, 2)",
                'boolean' => "\$table->boolean('{$field['name']}')->default(true)",
                'date' => "\$table->date('{$field['name']}')",
                'datetime' => "\$table->dateTime('{$field['name']}')",
                'foreignId' => "\$table->foreignId('{$field['name']}')",
                default => "\$table->string('{$field['name']}')",
            };

            if ($field['nullable'] && $field['type'] !== 'boolean') {
                $line .= '->nullable()';
            }

            if ($field['type'] === 'foreignId' && ! empty($field['fkTable'])) {
                $line .= "->constrained('{$field['fkTable']}')->nullOnDelete()";
            }

            if ($field['unique'] && ! $config['softDeletes']) {
                $line .= '->unique()';
            } elseif ($field['index'] || ($field['unique'] && $config['softDeletes'])) {
                $line .= '->index()';
            }

            $columnLines[] = "            {$line};";
        }

        $columnLines[] = '            $table->timestamps();';
        if ($config['softDeletes']) {
            $columnLines[] = '            $table->softDeletes();';
        }

        $columnsBlock = implode("\n", $columnLines);

        $content = <<<PHP
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('{$config['modelNameTable']}')) {
            return;
        }

        Schema::create('{$config['modelNameTable']}', function (Blueprint \$table) {
{$columnsBlock}
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$config['modelNameTable']}');
    }
};

PHP;
        File::put($path, $content);
    }

    /**
     * Create an idempotent migration that registers the module, its 4 CRUD permissions,
     * and assigns them to `superusuario` and `administrador` without requiring `migrate:fresh`.
     *
     * @param  array<string, mixed>  $config
     */
    protected function createModuleRegistrationMigration(array $config): void
    {
        $config = $this->enrichConfig($config);
        $timestamp = $this->incrementMigrationTimestamp((string) $config['timestamp']);
        $path = database_path("migrations/{$timestamp}_register_{$config['modelNameTable']}_module_and_permission.php");
        if (File::exists($path)) {
            return;
        }

        $kebab = $config['modelNameKebabCase'];
        $displayName = $config['modelTitle'];

        $content = <<<PHP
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

        \$now = now();
        \$moduleId = DB::table('modules')->where('name', '{$kebab}')->value('id');

        if (\$moduleId === null) {
            \$moduleId = DB::table('modules')->insertGetId([
                'name' => '{$kebab}',
                'display_name' => '{$displayName}',
                'description' => 'Gestión y administración de {$displayName}.',
                'created_at' => \$now,
                'updated_at' => \$now,
            ]);
        }

        \$actions = [
            ['name' => 'View',   'slug' => '{$kebab}.read',   'description' => 'View the {$displayName} list and details'],
            ['name' => 'Create', 'slug' => '{$kebab}.create', 'description' => 'Create new {$displayName}'],
            ['name' => 'Update', 'slug' => '{$kebab}.update', 'description' => 'Edit existing {$displayName}'],
            ['name' => 'Delete', 'slug' => '{$kebab}.delete', 'description' => 'Delete {$displayName}'],
        ];

        \$permissionIds = [];
        foreach (\$actions as \$action) {
            \$existingId = DB::table('permissions')->where('slug', \$action['slug'])->value('id');
            \$permissionIds[] = \$existingId ?? DB::table('permissions')->insertGetId([
                ...\$action,
                'module' => '{$kebab}',
                'created_at' => \$now,
                'updated_at' => \$now,
            ]);
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_modules') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        \$roles = DB::table('roles')
            ->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])
            ->get(['id']);

        foreach (\$roles as \$role) {
            if (! DB::table('roles_modules')->where('role_id', \$role->id)->where('module_id', \$moduleId)->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => \$role->id,
                    'module_id' => \$moduleId,
                    'created_at' => \$now,
                    'updated_at' => \$now,
                ]);
            }

            foreach (\$permissionIds as \$permissionId) {
                if (! DB::table('roles_modules_permissions')
                    ->where('role_id', \$role->id)
                    ->where('module_id', \$moduleId)
                    ->where('permission_id', \$permissionId)
                    ->exists()) {
                    DB::table('roles_modules_permissions')->insert([
                        'role_id' => \$role->id,
                        'module_id' => \$moduleId,
                        'permission_id' => \$permissionId,
                        'created_at' => \$now,
                        'updated_at' => \$now,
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

        \$moduleId = DB::table('modules')->where('name', '{$kebab}')->value('id');

        if (\$moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', \$moduleId)->delete();
            }

            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', \$moduleId)->delete();
            }

            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', '{$kebab}')->delete();
            }

            DB::table('modules')->where('id', \$moduleId)->delete();
        }
    }
};

PHP;
        File::put($path, $content);
    }

    protected function incrementMigrationTimestamp(string $timestamp): string
    {
        if (preg_match('/^(\d{4}_\d{2}_\d{2}_)(\d{6})$/', $timestamp, $matches) === 1) {
            $next = str_pad((string) (((int) $matches[2]) + 1), 6, '0', STR_PAD_LEFT);

            return $matches[1].$next;
        }

        return now()->addSecond()->format('Y_m_d_His');
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createFactory(array $config): void
    {
        $config = $this->enrichConfig($config);
        $path = database_path("factories/{$config['modelNameSingular']}Factory.php");
        if (File::exists($path)) {
            return;
        }

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $defLines = [];

        foreach ($fields as $field) {
            $expr = match ($field['type']) {
                'text' => '$this->faker->sentence(12)',
                'integer' => '$this->faker->numberBetween(1, 100)',
                'decimal' => '$this->faker->randomFloat(2, 10, 1000)',
                'boolean' => 'true',
                'date' => "\$this->faker->date('Y-m-d')",
                'datetime' => '$this->faker->dateTime()',
                'image', 'foreignId' => 'null',
                default => $field['unique']
                    ? '$this->faker->unique()->words(2, true)'
                    : ($field['name'] === 'name' ? '$this->faker->company()' : '$this->faker->words(2, true)'),
            };

            $defLines[] = "            '{$field['name']}' => {$expr},";
        }

        $defBlock = implode("\n", $defLines);
        $extraStates = '';

        if ($config['hasSelfParent']) {
            $extraStates .= <<<PHP


    public function withParent({$config['modelNameSingular']} \$parent): static
    {
        return \$this->state(fn (): array => [
            'parent_id' => \$parent->id,
        ]);
    }
PHP;
        }

        $content = <<<PHP
<?php

namespace Database\Factories;

use App\Models\\{$config['modelNameSingular']};
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<{$config['modelNameSingular']}>
 */
class {$config['modelNameSingular']}Factory extends Factory
{
    protected \$model = {$config['modelNameSingular']}::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
{$defBlock}
        ];
    }{$extraStates}
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createSeeder(array $config): void
    {
        $path = database_path("seeders/{$config['modelNameSingular']}Seeder.php");
        if (File::exists($path)) {
            return;
        }

        $content = <<<PHP
<?php

namespace Database\Seeders;

use App\Models\\{$config['modelNameSingular']};
use Illuminate\Database\Seeder;

class {$config['modelNameSingular']}Seeder extends Seeder
{
    public function run(): void
    {
        if ({$config['modelNameSingular']}::query()->exists()) {
            return;
        }

        {$config['modelNameSingular']}::factory()->count(10)->create();
    }
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function registerSeederInDatabaseSeeder(array $config): void
    {
        $path = database_path('seeders/DatabaseSeeder.php');
        if (! File::exists($path)) {
            return;
        }

        $seederCall = "\$this->call({$config['modelNameSingular']}Seeder::class);";
        $content = File::get($path);

        if (Str::contains($content, "{$config['modelNameSingular']}Seeder::class")) {
            return;
        }

        $updated = preg_replace(
            '/(\$this->call\([^;]+;\s*\r?\n)(\s*\})/',
            "$1        {$seederCall}\n$2",
            $content,
            1
        );

        if ($updated !== null && $updated !== $content) {
            File::put($path, $updated);
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createPolicy(array $config): void
    {
        $path = app_path("Policies/{$config['modelNameSingular']}Policy.php");
        if (File::exists($path)) {
            return;
        }
        $kebab = $config['modelNameKebabCase'];
        $content = <<<PHP
<?php

namespace App\Policies;

use App\Models\\{$config['modelNameSingular']};
use App\Models\User;

class {$config['modelNameSingular']}Policy
{
    public function viewAny(User \$user): bool
    {
        return in_array('{$kebab}.read', \$user->permissionSlugs(), true);
    }

    public function create(User \$user): bool
    {
        return in_array('{$kebab}.create', \$user->permissionSlugs(), true);
    }

    public function update(User \$user, {$config['modelNameSingular']} \$model): bool
    {
        return in_array('{$kebab}.update', \$user->permissionSlugs(), true);
    }

    public function delete(User \$user, {$config['modelNameSingular']} \$model): bool
    {
        return in_array('{$kebab}.delete', \$user->permissionSlugs(), true);
    }
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createRequests(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = app_path("Http/Requests/{$config['modelNameSingular']}");
        File::ensureDirectoryExists($dir);

        $storeRules = $this->buildValidationRules($config, false);
        $updateRules = $this->buildValidationRules($config, true);

        $needsRule = Str::contains($storeRules.$updateRules, 'Rule::');
        $prepareMethod = $config['hasSelfParent']
            ? <<<'PHP'

    protected function prepareForValidation(): void
    {
        if ($this->input('parent_id') === '' || $this->input('parent_id') === 'none') {
            $this->merge(['parent_id' => null]);
        }
    }
PHP
            : '';

        $storeImports = [
            "use App\\Models\\{$config['modelNameSingular']};",
            'use Illuminate\\Foundation\\Http\\FormRequest;',
        ];
        if ($needsRule) {
            $storeImports[] = 'use Illuminate\\Validation\\Rule;';
        }
        sort($storeImports);
        $storeImportsBlock = implode("\n", $storeImports);

        $storeContent = <<<PHP
<?php

namespace App\Http\Requests\\{$config['modelNameSingular']};

{$storeImportsBlock}

class Store{$config['modelNameSingular']}Request extends FormRequest
{
    public function authorize(): bool
    {
        return \$this->user()?->can('create', {$config['modelNameSingular']}::class) ?? false;
    }{$prepareMethod}

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
{$storeRules}
        ];
    }
}

PHP;
        File::put("{$dir}/Store{$config['modelNameSingular']}Request.php", $storeContent);

        $updateImports = ['use Illuminate\\Foundation\\Http\\FormRequest;'];
        if ($needsRule) {
            $updateImports[] = 'use Illuminate\\Validation\\Rule;';
        }
        if ($config['hasSelfParent']) {
            $updateImports[] = "use App\\Contracts\\{$config['modelNameSingular']}ServiceInterface;";
            $updateImports[] = "use App\\Models\\{$config['modelNameSingular']};";
        }
        sort($updateImports);
        $updateImportsBlock = implode("\n", $updateImports);

        $rulesSignature = $config['hasSelfParent']
            ? "public function rules({$config['modelNameSingular']}ServiceInterface \$service): array"
            : 'public function rules(): array';

        $updateRulesPreamble = '';
        if ($config['hasSelfParent']) {
            $updateRulesPreamble = <<<PHP
        /** @var {$config['modelNameSingular']} \$item */
        \$item = \$this->route('item');
        \$disallowedParentIds = \$service->getDescendantIds(\$item->id);
        \$disallowedParentIds[] = \$item->id;

PHP;
        } elseif ($needsRule && Str::contains($updateRules, '$item->id')) {
            $updateRulesPreamble = <<<'PHP'
        $item = $this->route('item');

PHP;
        }

        $updateContent = <<<PHP
<?php

namespace App\Http\Requests\\{$config['modelNameSingular']};

{$updateImportsBlock}

class Update{$config['modelNameSingular']}Request extends FormRequest
{
    public function authorize(): bool
    {
        \$item = \$this->route('item');

        return \$item !== null && (\$this->user()?->can('update', \$item) ?? false);
    }{$prepareMethod}

    /**
     * @return array<string, array<int, mixed>>
     */
    {$rulesSignature}
    {
{$updateRulesPreamble}        return [
{$updateRules}
        ];
    }
}

PHP;
        File::put("{$dir}/Update{$config['modelNameSingular']}Request.php", $updateContent);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function buildValidationRules(array $config, bool $isUpdate): string
    {
        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $table = $config['modelNameTable'];
        $softDeletes = (bool) $config['softDeletes'];
        $lines = [];

        foreach ($fields as $field) {
            $rules = [$field['required'] ? "'required'" : "'nullable'"];

            switch ($field['type']) {
                case 'text':
                    $rules[] = "'string'";
                    $rules[] = "'max:2000'";
                    break;
                case 'integer':
                    $rules[] = "'integer'";
                    break;
                case 'decimal':
                    $rules[] = "'numeric'";
                    break;
                case 'boolean':
                    $rules = ["'sometimes'", "'boolean'"];
                    break;
                case 'date':
                case 'datetime':
                    $rules[] = "'date'";
                    break;
                case 'image':
                    $rules = ["'nullable'", "'image'", "'mimes:jpg,jpeg,png,webp'", "'max:2048'"];
                    break;
                case 'foreignId':
                    $rules[] = "'integer'";
                    if (! empty($field['fkTable'])) {
                        $existsExpr = "Rule::exists('{$field['fkTable']}', 'id')";
                        if ($field['isSelfParent'] && $softDeletes) {
                            $existsExpr .= "->whereNull('deleted_at')";
                        }
                        $rules[] = $existsExpr;
                    }
                    if ($field['isSelfParent'] && $isUpdate) {
                        $rules[] = 'Rule::notIn($disallowedParentIds)';
                    }
                    break;
                default:
                    $rules[] = "'string'";
                    $rules[] = "'max:255'";
                    break;
            }

            if ($field['unique']) {
                $uniqueExpr = "Rule::unique('{$table}', '{$field['name']}')";
                if ($isUpdate) {
                    $uniqueExpr .= '->ignore($item->id)';
                }
                if ($softDeletes) {
                    $uniqueExpr .= "->whereNull('deleted_at')";
                }
                $rules[] = $uniqueExpr;
            }

            $lines[] = "            '{$field['name']}' => [".implode(', ', $rules).'],';
        }

        if ($isUpdate && $config['hasImage']) {
            $lines[] = "            'remove_image' => ['nullable', 'boolean'],";
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createResource(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = app_path("Http/Resources/{$config['modelNameSingular']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameSingular']}Resource.php";
        if (File::exists($path)) {
            return;
        }

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $lines = ["            'id' => \$this->id,"];

        foreach ($fields as $field) {
            $lines[] = "            '{$field['name']}' => \$this->{$field['name']},";
            if ($field['type'] === 'image') {
                $lines[] = "            'imageUrl' => \$this->image_url,";
            }
        }

        if ($config['hasSelfParent']) {
            $lines[] = "            'parent' => \$this->relationLoaded('parent') && \$this->parent !== null ? [";
            $lines[] = "                'id' => \$this->parent->id,";
            $lines[] = "                'name' => \$this->parent->name,";
            $lines[] = '            ] : null,';
            $lines[] = "            'childrenCount' => isset(\$this->children_count) ? (int) \$this->children_count : 0,";
        }

        $lines[] = "            'createdAt' => \$this->created_at?->toISOString(),";
        $lines[] = "            'updatedAt' => \$this->updated_at?->toISOString(),";
        $body = implode("\n", $lines);

        $content = <<<PHP
<?php

namespace App\Http\Resources\\{$config['modelNameSingular']};

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class {$config['modelNameSingular']}Resource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request \$request): array
    {
        return [
{$body}
        ];
    }
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createServiceContract(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = app_path('Contracts');
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameSingular']}ServiceInterface.php";
        if (File::exists($path)) {
            return;
        }

        $imports = [
            "use App\\Models\\{$config['modelNameSingular']};",
            'use Illuminate\\Pagination\\LengthAwarePaginator;',
        ];
        if ($config['hasImage']) {
            $imports[] = 'use Illuminate\\Http\\UploadedFile;';
        }
        sort($imports);
        $importsBlock = implode("\n", $imports);

        $extraMethods = '';
        if ($config['hasSelfParent']) {
            $extraMethods .= <<<'PHP'


    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getParentOptions(): array;

    /**
     * @return list<int>
     */
    public function getDescendantIds(int $itemId): array;
PHP;
        }

        $storeSignature = $config['hasImage']
            ? "public function store(array \$data, ?UploadedFile \$image = null): {$config['modelNameSingular']};"
            : "public function store(array \$data): {$config['modelNameSingular']};";

        $updateSignature = $config['hasImage']
            ? "public function update({$config['modelNameSingular']} \$item, array \$data, ?UploadedFile \$image = null, bool \$removeImage = false): {$config['modelNameSingular']};"
            : "public function update({$config['modelNameSingular']} \$item, array \$data): {$config['modelNameSingular']};";

        $toggleMethod = $config['hasToggleActive']
            ? "\n\n    public function toggleActive({$config['modelNameSingular']} \$item): {$config['modelNameSingular']};"
            : '';

        $content = <<<PHP
<?php

namespace App\Contracts;

{$importsBlock}

interface {$config['modelNameSingular']}ServiceInterface
{
    /**
     * @param  array<string, mixed>  \$filters
     * @return LengthAwarePaginator<int, {$config['modelNameSingular']}>
     */
    public function getList(array \$filters): LengthAwarePaginator;{$extraMethods}

    /**
     * @param  array<string, mixed>  \$data
     */
    {$storeSignature}

    /**
     * @param  array<string, mixed>  \$data
     */
    {$updateSignature}{$toggleMethod}

    public function destroy({$config['modelNameSingular']} \$item): bool;
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createService(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = app_path("Services/{$config['modelNameSingular']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameSingular']}Service.php";
        if (File::exists($path)) {
            return;
        }

        $singular = $config['modelNameSingular'];
        $kebab = $config['modelNameKebabCase'];

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $searchableFields = collect($fields)
            ->filter(fn (array $f): bool => in_array($f['type'], ['string', 'text'], true))
            ->pluck('name')
            ->take(2)
            ->values()
            ->all();

        if ($searchableFields === []) {
            $searchableFields = ['id'];
        }

        $imports = [
            "use App\\Contracts\\{$singular}ServiceInterface;",
            "use App\\Models\\{$singular};",
            'use Illuminate\\Pagination\\LengthAwarePaginator;',
        ];
        if ($config['hasImage']) {
            $imports[] = 'use Illuminate\\Http\\UploadedFile;';
            $imports[] = 'use Illuminate\\Support\\Facades\\DB;';
            $imports[] = 'use Illuminate\\Support\\Facades\\Storage;';
        } elseif ($config['hasSelfParent']) {
            $imports[] = 'use Illuminate\\Support\\Facades\\DB;';
        }
        sort($imports);
        $importsBlock = implode("\n", $imports);

        $queryInit = $config['hasSelfParent']
            ? "\$query = {$singular}::query()->with(['parent:id,name'])->withCount('children');"
            : "\$query = {$singular}::query();";

        $searchConditions = [];
        foreach ($searchableFields as $idx => $col) {
            $method = $idx === 0 ? 'where' : 'orWhere';
            $searchConditions[] = "                ->{$method}('{$col}', 'like', \"%{\$search}%\")";
        }
        if ($config['hasSelfParent']) {
            $searchConditions[] = "                ->orWhereHas('parent', fn (\$pq) => \$pq->where('name', 'like', \"%{\$search}%\"))";
        }
        $searchBlock = implode("\n", $searchConditions).';';

        $parentFilterBlock = $config['hasSelfParent']
            ? <<<'PHP'

        if (isset($filters['parent_id']) && $filters['parent_id'] !== '' && $filters['parent_id'] !== 'all') {
            if ($filters['parent_id'] === 'root') {
                $query->whereNull('parent_id');
            } elseif (ctype_digit((string) $filters['parent_id'])) {
                $query->where('parent_id', (int) $filters['parent_id']);
            }
        }
PHP
            : '';

        $parentHelpers = $config['hasSelfParent']
            ? <<<PHP


    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getParentOptions(): array
    {
        return {$singular}::query()
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->map(fn ({$singular} \$record): array => [
                'id' => \$record->id,
                'name' => \$record->name,
                'parent_id' => \$record->parent_id,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function getDescendantIds(int \$itemId): array
    {
        \$rows = {$singular}::query()->get(['id', 'parent_id']);
        \$childrenByParent = [];

        foreach (\$rows as \$row) {
            if (\$row->parent_id !== null) {
                \$childrenByParent[\$row->parent_id][] = \$row->id;
            }
        }

        \$descendants = [];
        \$queue = \$childrenByParent[\$itemId] ?? [];

        while (\$queue !== []) {
            \$currentId = array_shift(\$queue);
            if (in_array(\$currentId, \$descendants, true)) {
                continue;
            }
            \$descendants[] = \$currentId;
            foreach (\$childrenByParent[\$currentId] ?? [] as \$childId) {
                \$queue[] = \$childId;
            }
        }

        return \$descendants;
    }
PHP
            : '';

        if ($config['hasImage']) {
            $storeBody = <<<PHP
    /**
     * @param  array<string, mixed>  \$data
     */
    public function store(array \$data, ?UploadedFile \$image = null): {$singular}
    {
        return DB::transaction(function () use (\$data, \$image): {$singular} {
            \$data['image'] = \$image !== null
                ? \$image->store('{$kebab}', 'public')
                : null;

            return {$singular}::query()->create(\$data);
        });
    }

    /**
     * @param  array<string, mixed>  \$data
     */
    public function update({$singular} \$item, array \$data, ?UploadedFile \$image = null, bool \$removeImage = false): {$singular}
    {
        return DB::transaction(function () use (\$item, \$data, \$image, \$removeImage): {$singular} {
            \$previousImage = \$item->image;
            \$nextImage = \$previousImage;

            if (\$image !== null) {
                \$nextImage = \$image->store('{$kebab}', 'public');
            } elseif (\$removeImage) {
                \$nextImage = null;
            }

            unset(\$data['remove_image']);
            \$data['image'] = \$nextImage;
            \$item->update(\$data);

            if (\$previousImage !== null && \$previousImage !== \$nextImage && ! str_starts_with(\$previousImage, 'http')) {
                Storage::disk('public')->delete(\$previousImage);
            }

            return \$item->refresh();
        });
    }
PHP;
        } else {
            $storeBody = <<<PHP
    /**
     * @param  array<string, mixed>  \$data
     */
    public function store(array \$data): {$singular}
    {
        return {$singular}::query()->create(\$data);
    }

    /**
     * @param  array<string, mixed>  \$data
     */
    public function update({$singular} \$item, array \$data): {$singular}
    {
        \$item->update(\$data);

        return \$item;
    }
PHP;
        }

        $toggleBody = $config['hasToggleActive']
            ? <<<PHP


    public function toggleActive({$singular} \$item): {$singular}
    {
        \$item->update(['is_active' => ! \$item->is_active]);

        return \$item;
    }
PHP
            : '';

        $destroyBody = $config['hasSelfParent']
            ? <<<PHP
    public function destroy({$singular} \$item): bool
    {
        return DB::transaction(function () use (\$item): bool {
            \$item->children()->update(['parent_id' => null]);

            return (bool) \$item->delete();
        });
    }
PHP
            : <<<PHP
    public function destroy({$singular} \$item): bool
    {
        return (bool) \$item->delete();
    }
PHP;

        $content = <<<PHP
<?php

namespace App\Services\\{$singular};

{$importsBlock}

class {$singular}Service implements {$singular}ServiceInterface
{
    /**
     * @param  array<string, mixed>  \$filters
     * @return LengthAwarePaginator<int, {$singular}>
     */
    public function getList(array \$filters): LengthAwarePaginator
    {
        {$queryInit}

        if (! empty(\$filters['search'])) {
            \$search = trim((string) \$filters['search']);
            \$query->where(function (\$builder) use (\$search): void {
                \$builder
{$searchBlock}
            });
        }{$parentFilterBlock}

        \$perPage = (int) (\$filters['per_page'] ?? 10);
        if (! in_array(\$perPage, [10, 25, 50, 100], true)) {
            \$perPage = 10;
        }

        return \$query->latest()->orderByDesc('id')->paginate(\$perPage)->withQueryString();
    }{$parentHelpers}

{$storeBody}{$toggleBody}

{$destroyBody}
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function registerServiceBinding(array $config): void
    {
        $path = app_path('Providers/AppServiceProvider.php');
        if (! File::exists($path)) {
            return;
        }

        $content = File::get($path);
        $interfaceImport = "use App\\Contracts\\{$config['modelNameSingular']}ServiceInterface;";
        $serviceImport = "use App\\Services\\{$config['modelNameSingular']}\\{$config['modelNameSingular']}Service;";
        $bindingLine = "        \$this->app->bind({$config['modelNameSingular']}ServiceInterface::class, {$config['modelNameSingular']}Service::class);";

        if (Str::contains($content, "{$config['modelNameSingular']}ServiceInterface::class")) {
            return;
        }

        $importsToAdd = [];
        if (! Str::contains($content, $interfaceImport)) {
            $importsToAdd[] = $interfaceImport;
        }
        if (! Str::contains($content, $serviceImport)) {
            $importsToAdd[] = $serviceImport;
        }

        if ($importsToAdd !== []) {
            $content = preg_replace(
                '/^(use\s+[^;]+;\s*\r?\n)/m',
                implode(PHP_EOL, $importsToAdd).PHP_EOL.'$1',
                $content,
                1
            ) ?? $content;
        }

        $content = preg_replace(
            '/(public function register\(\): void\s*\{\s*)/',
            '$1'.$bindingLine.PHP_EOL,
            $content,
            1
        ) ?? $content;

        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createController(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = app_path("Http/Controllers/{$config['modelNamePlural']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNamePlural']}Controller.php";
        if (File::exists($path)) {
            return;
        }

        $singular = $config['modelNameSingular'];
        $plural = $config['modelNamePlural'];
        $kebab = $config['modelNameKebabCase'];
        $table = $config['modelNameTable'];
        $titleSingular = $config['modelTitleSingular'];

        $filterKeys = $config['hasSelfParent']
            ? "['search', 'parent_id', 'per_page']"
            : "['search', 'per_page']";

        $parentsProp = $config['hasSelfParent']
            ? "\n            'availableParents' => fn () => \$this->service->getParentOptions(),"
            : '';

        $editLoad = $config['hasSelfParent']
            ? "\n        \$item->load(['parent:id,name'])->loadCount('children');\n"
            : '';

        $storeCall = $config['hasImage']
            ? "\$this->service->store(\$request->validated(), \$request->file('image'));"
            : '$this->service->store($request->validated());';

        $updateCall = $config['hasImage']
            ? "\$this->service->update(\$item, \$request->validated(), \$request->file('image'), \$request->boolean('remove_image'));"
            : '$this->service->update($item, $request->validated());';

        $toggleAction = $config['hasToggleActive']
            ? <<<PHP


    public function toggleActive({$singular} \$item): RedirectResponse
    {
        Gate::authorize('update', \$item);

        \$this->service->toggleActive(\$item);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('{$titleSingular} actualizado exitosamente.')]);

        return back(fallback: route('{$kebab}.index'));
    }
PHP
            : '';

        $content = <<<PHP
<?php

namespace App\Http\Controllers\\{$plural};

use App\Contracts\\{$singular}ServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\\{$singular}\\Store{$singular}Request;
use App\Http\Requests\\{$singular}\\Update{$singular}Request;
use App\Http\Resources\\{$singular}\\{$singular}Resource;
use App\Models\\{$singular};
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class {$plural}Controller extends Controller
{
    public function __construct(protected {$singular}ServiceInterface \$service) {}

    public function index(Request \$request): Response
    {
        Gate::authorize('viewAny', {$singular}::class);

        \$items = \$this->service->getList(\$request->query())
            ->through(fn ({$singular} \$item): array => (new {$singular}Resource(\$item))->resolve());

        return Inertia::render('{$table}/Index', [
            'items' => fn () => \$items,{$parentsProp}
            'filters' => \$request->only({$filterKeys}),
        ]);
    }

    public function store(Store{$singular}Request \$request): RedirectResponse
    {
        {$storeCall}
        Inertia::flash('toast', ['type' => 'success', 'message' => __('{$titleSingular} creado exitosamente.')]);

        return to_route('{$kebab}.index');
    }

    public function edit(Request \$request, {$singular} \$item): Response
    {
        Gate::authorize('update', \$item);
{$editLoad}
        \$items = \$this->service->getList(\$request->query())
            ->through(fn ({$singular} \$record): array => (new {$singular}Resource(\$record))->resolve());

        return Inertia::render('{$table}/Index', [
            'items' => fn () => \$items,{$parentsProp}
            'filters' => \$request->only({$filterKeys}),
            'item' => fn () => (new {$singular}Resource(\$item))->resolve(),
        ]);
    }

    public function update(Update{$singular}Request \$request, {$singular} \$item): RedirectResponse
    {
        {$updateCall}
        Inertia::flash('toast', ['type' => 'success', 'message' => __('{$titleSingular} actualizado exitosamente.')]);

        return to_route('{$kebab}.index');
    }{$toggleAction}

    public function destroy({$singular} \$item): RedirectResponse
    {
        Gate::authorize('delete', \$item);

        \$this->service->destroy(\$item);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('{$titleSingular} eliminado exitosamente.')]);

        return to_route('{$kebab}.index');
    }
}

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function updateWebRoutes(array $config): void
    {
        $config = $this->enrichConfig($config);
        $path = base_path('routes/web.php');
        $content = File::get($path);
        if (Str::contains($content, "->name('{$config['modelNameKebabCase']}.')") || Str::contains($content, "'{$config['modelNameKebabCase']}.index'")) {
            return;
        }

        $controllerImport = "use App\\Http\\Controllers\\{$config['modelNamePlural']}\\{$config['modelNamePlural']}Controller;";
        if (! Str::contains($content, $controllerImport)) {
            $content = preg_replace(
                '/^(use\s+[^;]+;\s*\r?\n)/m',
                $controllerImport.PHP_EOL.'$1',
                $content,
                1
            ) ?? $content;
        }

        $toggleRoute = $config['hasToggleActive']
            ? "\n        Route::patch('/{item}/toggle-active', [{$config['modelNamePlural']}Controller::class, 'toggleActive'])->name('toggleActive');"
            : '';

        $routeBlock = <<<PHP


Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])
    ->prefix('{$config['modelNameKebabCase']}')
    ->name('{$config['modelNameKebabCase']}.')
    ->group(function () {
        Route::get('/', [{$config['modelNamePlural']}Controller::class, 'index'])->name('index');
        Route::post('/', [{$config['modelNamePlural']}Controller::class, 'store'])->name('store');
        Route::get('/{item}/edit', [{$config['modelNamePlural']}Controller::class, 'edit'])->name('edit');
        Route::patch('/{item}', [{$config['modelNamePlural']}Controller::class, 'update'])->name('update');{$toggleRoute}
        Route::delete('/{item}', [{$config['modelNamePlural']}Controller::class, 'destroy'])->name('destroy');
    });
PHP;

        File::put($path, rtrim($content).$routeBlock.PHP_EOL);
    }

    /**
     * Generate a Pest v4 feature test suite for the newly created module.
     *
     * @param  array<string, mixed>  $config
     */
    protected function createFeatureTest(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = base_path("tests/Feature/{$config['modelNamePlural']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameSingular']}ManagementTest.php";
        if (File::exists($path)) {
            return;
        }

        $singular = $config['modelNameSingular'];
        $kebab = $config['modelNameKebabCase'];
        $table = $config['modelNameTable'];
        $title = $config['modelTitle'];
        $deleteAssertion = $config['softDeletes']
            ? "\$this->assertSoftDeleted('{$table}', ['id' => \$existing->id]);"
            : "\$this->assertDatabaseMissing('{$table}', ['id' => \$existing->id]);";

        $toggleTest = $config['hasToggleActive']
            ? <<<PHP

    \$this->actingAs(\$user)
        ->patch("/{$kebab}/{\$created->id}/toggle-active")
        ->assertRedirect('/{$kebab}');

    expect(\$created->fresh()->is_active)->toBeFalse();
PHP
            : '';

        $content = <<<PHP
<?php

use App\Models\\{$singular};
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createAuthorized{$singular}Superuser(): User
{
    \$superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    \$user = User::factory()->create(['active_role_id' => \$superRole->id]);
    \$user->roles()->sync([\$superRole->id]);

    return \$user;
}

it('redirects guests away from {$kebab}', function (): void {
    \$this->get('/{$kebab}')->assertRedirect('/login');
});

it('forbids users whose active role lacks {$kebab} module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => '{$kebab}'],
        ['display_name' => '{$title}']
    );

    \$patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    \$user = User::factory()->create(['active_role_id' => \$patientRole->id]);
    \$user->roles()->sync([\$patientRole->id]);

    \$this->actingAs(\$user)
        ->get('/{$kebab}')
        ->assertForbidden();
});

it('lists, searches, creates, updates, and deletes {$kebab}', function (): void {
    \$user = createAuthorized{$singular}Superuser();

    \$existing = {$singular}::factory()->create(['name' => 'Registro Inicial']);

    \$this->actingAs(\$user)
        ->get('/{$kebab}?search=Inicial')
        ->assertOk()
        ->assertInertia(fn (Assert \$page) => \$page
            ->component('{$table}/Index')
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Registro Inicial')
        );

    \$this->actingAs(\$user)
        ->post('/{$kebab}', ['name' => 'Registro Nuevo'])
        ->assertRedirect('/{$kebab}');

    \$created = {$singular}::query()->where('name', 'Registro Nuevo')->firstOrFail();

    \$this->actingAs(\$user)
        ->patch("/{$kebab}/{\$created->id}", ['name' => 'Registro Actualizado'])
        ->assertRedirect('/{$kebab}');

    expect(\$created->fresh()->name)->toBe('Registro Actualizado');{$toggleTest}

    \$this->actingAs(\$user)
        ->delete("/{$kebab}/{\$existing->id}")
        ->assertRedirect('/{$kebab}');

    {$deleteAssertion}
});

PHP;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createTypeScriptTypes(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = resource_path('js/types');
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$config['modelNameTable']}.ts";
        if (File::exists($path)) {
            return;
        }

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $propLines = ['    id: number;'];

        foreach ($fields as $field) {
            $tsType = match ($field['type']) {
                'integer', 'decimal', 'foreignId' => 'number',
                'boolean' => 'boolean',
                default => 'string',
            };
            if ($field['nullable'] && $field['type'] !== 'boolean') {
                $tsType .= ' | null';
            }
            $propLines[] = "    {$field['name']}: {$tsType};";

            if ($field['type'] === 'image') {
                $propLines[] = '    imageUrl: string | null;';
            }
        }

        if ($config['hasSelfParent']) {
            $propLines[] = '    parent: { id: number; name: string } | null;';
            $propLines[] = '    childrenCount: number;';
        }

        $propLines[] = '    createdAt: string | null;';
        $propLines[] = '    updatedAt: string | null;';

        $parentOptionType = $config['hasSelfParent']
            ? <<<TS
export type {$config['modelNameSingular']}ParentOption = {
    id: number;
    name: string;
    parent_id: number | null;
};

TS
            : '';

        $propsBlock = implode("\n", $propLines);

        $content = <<<TS
{$parentOptionType}export type {$config['modelNameSingular']} = {
{$propsBlock}
};

TS;
        File::put($path, $content);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function createIndexPage(array $config): void
    {
        $config = $this->enrichConfig($config);
        $dir = resource_path("js/pages/{$config['modelNameTable']}");
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/Index.vue";
        if (File::exists($path)) {
            return;
        }

        if ($config['hasImage'] || $config['hasSelfParent'] || $config['hasToggleActive'] || $this->hasCustomFields($config)) {
            File::put($path, $this->buildDynamicIndexPage($config));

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
        import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
        import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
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
        import { dashboard } from '@/routes';
        import { destroy, index, store, update } from '@/routes/{modelNameKebabCase}';
        import type { {modelNameSingular} } from '@/types/{modelNameTable}';

        defineOptions({
            layout: () => ({
                breadcrumbs: [
                    { title: 'Panel Principal', href: dashboard().url },
                    { title: '{modelTitle}', href: index().url },
                ],
            }),
        });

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

        const skeletonColumns: TableSkeletonColumn[] = [
            { variant: 'text', widthClass: 'w-32' },
            { variant: 'text' },
            { variant: 'text', widthClass: 'w-20' },
            { variant: 'actions', align: 'right' },
        ];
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
            <div class="crud-page">
                <Head title="{modelTitle}" />
                <div class="crud-header">
                    <Heading
                        variant="page"
                        title="{modelTitle}"
                        description="Gestión y administración de {modelTitle}."
                    />
                    <div class="crud-toolbar">
                        <div class="crud-search-input" id="tour-search">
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
                                :disabled="isNavigating"
                                @click="reloadList"
                                aria-label="Recargar listado"
                                title="Recargar listado"
                            >
                                <RefreshCw
                                    class="h-4 w-4"
                                    :class="{ 'animate-spin': isNavigating }"
                                />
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
                                class="crud-sheet-footer"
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
                    class="crud-table-card"
                    :aria-busy="isNavigating"
                    id="tour-table"
                >
                    <table class="crud-table">
                        <thead class="crud-table-head">
                            <tr>
                                <th class="crud-table-th">Nombre</th>
                                <th class="crud-table-th">Descripción</th>
                                <th class="crud-table-th">Valor</th>
                                <th
                                    class="crud-table-th text-right"
                                    id="tour-actions"
                                >
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <TableSkeletonRows
                            v-if="isNavigating"
                            :columns="skeletonColumns"
                            :rows="items?.data?.length || 6"
                            label="Cargando registros..."
                        />
                        <tbody v-else class="crud-table-body">
                            <tr
                                v-for="item in items?.data ?? []"
                                :key="item.id"
                                class="crud-table-row"
                            >
                                <td
                                    class="crud-table-cell font-medium text-foreground"
                                >
                                    {{ item.name }}
                                </td>
                                <td class="crud-table-cell text-muted-foreground">
                                    {{ item.description || '—' }}
                                </td>
                                <td class="crud-table-cell text-muted-foreground">
                                    {{ item.value || '—' }}
                                </td>
                                <td class="crud-table-cell text-right">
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
                                                    class="text-destructive focus:text-destructive"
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
                                <td colspan="4" class="crud-table-empty">
                                    No se encontraron registros.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="crud-pagination" id="tour-pagination">
                    <div class="text-sm text-muted-foreground tabular-nums">
                        <template v-if="pagination.total > 0">
                            Mostrando {{ pagination.from }} a
                            {{ pagination.to }} de
                            {{ pagination.total }} resultados.
                        </template>
                        <template v-else> Mostrando 0 resultados. </template>
                    </div>
                    <div class="crud-pagination-controls">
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
                                :disabled="
                                    isNavigating || pagination.current_page <= 1
                                "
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
                                    isNavigating ||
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

    /**
     * @param  array<string, mixed>  $config
     */
    protected function hasCustomFields(array $config): bool
    {
        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $names = array_map(fn (array $f): string => $f['name'], $fields);

        return $names !== ['name', 'description', 'value'];
    }

    /**
     * Build a dynamic `Index.vue` supporting custom `--fields`, `--with-image`,
     * self-referencing `parent_id`, and `--with-active` (`.status-switch`).
     *
     * @param  array<string, mixed>  $config
     */
    protected function buildDynamicIndexPage(array $config): string
    {
        $singular = $config['modelNameSingular'];
        $table = $config['modelNameTable'];
        $kebab = $config['modelNameKebabCase'];
        $title = $config['modelTitle'];
        $titleSingular = $config['modelTitleSingular'];
        $hasImage = (bool) $config['hasImage'];
        $hasSelfParent = (bool) $config['hasSelfParent'];
        $hasToggleActive = (bool) $config['hasToggleActive'];

        /** @var list<array<string, mixed>> $fields */
        $fields = $config['fields'];
        $displayFields = array_values(array_filter(
            $fields,
            fn (array $f): bool => $f['type'] !== 'image' && ! ($hasToggleActive && $f['name'] === 'is_active') && ! ($hasSelfParent && $f['name'] === 'parent_id')
        ));

        $lucideImports = ['HelpCircle', 'MoreVertical', 'Pencil', 'Plus', 'RefreshCw', 'Search', 'Trash'];
        if ($hasImage) {
            $lucideImports[] = 'ImagePlus';
            $lucideImports[] = 'X';
        }
        sort($lucideImports);
        $lucideBlock = implode(",\n    ", $lucideImports);

        $routeImports = ['destroy', 'index', 'store', 'update'];
        if ($hasToggleActive) {
            $routeImports[] = 'toggleActive as toggleActiveRoute';
        }
        $routeImportsLine = implode(', ', $routeImports);

        $typeImports = $hasSelfParent
            ? "import type { {$singular}, {$singular}ParentOption } from '@/types/{$table}';"
            : "import type { {$singular} } from '@/types/{$table}';";

        $formTypeLines = [];
        $formDefaultLines = [];
        $populateLines = [];
        foreach ($fields as $field) {
            if ($field['type'] === 'image') {
                $formTypeLines[] = '    image: File | null;';
                $formDefaultLines[] = '    image: null,';
                $populateLines[] = '    form.image = null;';
            } elseif ($field['isSelfParent']) {
                $formTypeLines[] = '    parent_id: string;';
                $formDefaultLines[] = "    parent_id: props.item?.parent_id ? String(props.item.parent_id) : 'none',";
                $populateLines[] = "    form.parent_id = record?.parent_id ? String(record.parent_id) : 'none';";
            } elseif ($field['type'] === 'boolean') {
                $formTypeLines[] = "    {$field['name']}: boolean;";
                $formDefaultLines[] = "    {$field['name']}: props.item?.{$field['name']} ?? true,";
                $populateLines[] = "    form.{$field['name']} = record?.{$field['name']} ?? true;";
            } else {
                $formTypeLines[] = "    {$field['name']}: string;";
                $formDefaultLines[] = "    {$field['name']}: props.item?.{$field['name']} !== undefined && props.item?.{$field['name']} !== null ? String(props.item.{$field['name']}) : '',";
                $populateLines[] = "    form.{$field['name']} = record?.{$field['name']} !== undefined && record?.{$field['name']} !== null ? String(record.{$field['name']}) : '';";
            }
        }
        if ($hasImage) {
            $formTypeLines[] = '    remove_image: boolean;';
            $formDefaultLines[] = '    remove_image: false,';
            $populateLines[] = '    form.remove_image = false;';
        }

        $formTypeBlock = implode("\n", $formTypeLines);
        $formDefaultBlock = implode("\n", $formDefaultLines);
        $populateBlock = implode("\n", $populateLines);

        $imageHelpers = $hasImage
            ? <<<'TS'
const fileInputRef = ref<HTMLInputElement | null>(null);
const localPreviewUrl = ref<string | null>(null);

function revokeLocalPreview(): void {
    if (localPreviewUrl.value) {
        URL.revokeObjectURL(localPreviewUrl.value);
        localPreviewUrl.value = null;
    }
}

onBeforeUnmount(() => revokeLocalPreview());

const previewImageUrl = computed<string | null>(() => {
    if (localPreviewUrl.value) {
        return localPreviewUrl.value;
    }

    if (form.remove_image) {
        return null;
    }

    return editingItem.value?.imageUrl ?? null;
});

function onImageSelected(event: Event): void {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;

    revokeLocalPreview();

    if (file) {
        form.image = file;
        form.remove_image = false;
        localPreviewUrl.value = URL.createObjectURL(file);
    }
}

function clearImage(): void {
    revokeLocalPreview();
    form.image = null;
    form.remove_image = true;

    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}
TS
            : '';

        $parentScriptHelpers = $hasSelfParent
            ? <<<TS
const parentFilter = ref<string>(
    props.filters?.parent_id && props.filters.parent_id !== ''
        ? String(props.filters.parent_id)
        : 'all',
);

const selectableParents = computed<{$singular}ParentOption[]>(() => {
    const currentId = editingItem.value?.id;
    if (!currentId) {
        return props.availableParents;
    }

    const excluded = new Set<number>([currentId]);
    const queue = [currentId];

    while (queue.length > 0) {
        const parentId = queue.shift();
        for (const candidate of props.availableParents) {
            if (candidate.parent_id === parentId && !excluded.has(candidate.id)) {
                excluded.add(candidate.id);
                queue.push(candidate.id);
            }
        }
    }

    return props.availableParents.filter((opt) => !excluded.has(opt.id));
});

const filterParentOptions = computed<{$singular}ParentOption[]>(() =>
    props.availableParents.filter((opt) => opt.parent_id === null),
);
TS
            : '';

        $toggleScriptHelper = $hasToggleActive
            ? <<<TS

function toggleStatus(item: {$singular}): void {
    router.patch(toggleActiveRoute(item.id).url, {}, { preserveScroll: true });
}
TS
            : '';

        $formFieldTemplates = [];
        foreach ($fields as $field) {
            $reqMark = $field['required'] ? ' <span class="text-destructive">*</span>' : '';
            $reqAttr = $field['required'] ? ' required' : '';

            if ($field['type'] === 'image') {
                $formFieldTemplates[] = <<<'VUE'
                        <div class="grid gap-2">
                            <Label for="field-image">Imagen</Label>
                            <div class="flex items-center gap-4 rounded-lg border border-border bg-muted/30 p-3">
                                <div class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-card">
                                    <img
                                        v-if="previewImageUrl"
                                        :src="previewImageUrl"
                                        alt="Vista previa"
                                        class="size-full object-cover"
                                    />
                                    <ImagePlus v-else class="size-5 text-muted-foreground" />
                                </div>
                                <div class="flex min-w-0 flex-1 flex-col gap-2">
                                    <input
                                        ref="fileInputRef"
                                        id="field-image"
                                        name="image"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="sr-only"
                                        @change="onImageSelected"
                                    />
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Button type="button" variant="outline" size="sm" class="bg-card" @click="fileInputRef?.click()">
                                            <ImagePlus class="size-4" />
                                            {{ previewImageUrl ? 'Cambiar imagen' : 'Subir imagen' }}
                                        </Button>
                                        <Button v-if="previewImageUrl" type="button" variant="ghost" size="sm" class="text-destructive hover:text-destructive" @click="clearImage">
                                            <X class="size-4" />
                                            Quitar
                                        </Button>
                                    </div>
                                    <p class="text-xs text-muted-foreground">JPG, PNG o WebP. Máximo 2 MB.</p>
                                </div>
                            </div>
                            <InputError :message="form.errors.image" />
                        </div>
VUE;
            } elseif ($field['isSelfParent']) {
                $formFieldTemplates[] = <<<'VUE'
                        <div class="grid gap-2">
                            <Label for="field-parent_id">Registro padre</Label>
                            <Select v-model="form.parent_id">
                                <SelectTrigger id="field-parent_id" class="w-full">
                                    <SelectValue placeholder="Ninguno (principal)" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Ninguno (principal)</SelectItem>
                                    <SelectItem v-for="option in selectableParents" :key="option.id" :value="String(option.id)">
                                        {{ option.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError :message="form.errors.parent_id" />
                        </div>
VUE;
            } elseif ($field['type'] === 'text') {
                $formFieldTemplates[] = <<<VUE
                        <div class="grid gap-2">
                            <Label for="field-{$field['name']}">{$field['label']}{$reqMark}</Label>
                            <textarea
                                id="field-{$field['name']}"
                                name="{$field['name']}"
                                v-model="form.{$field['name']}"
                                placeholder="{$field['label']}"
                                class="crud-textarea"{$reqAttr}
                            />
                            <InputError :message="form.errors.{$field['name']}" />
                        </div>
VUE;
            } elseif ($field['type'] === 'boolean') {
                $formFieldTemplates[] = <<<VUE
                        <div class="flex items-center justify-between rounded-lg border border-border p-3">
                            <Label for="field-{$field['name']}">{$field['label']}</Label>
                            <button
                                id="field-{$field['name']}"
                                type="button"
                                role="switch"
                                :aria-checked="form.{$field['name']}"
                                aria-label="Alternar {$field['label']}"
                                class="status-switch"
                                :class="form.{$field['name']} ? 'bg-primary' : 'bg-input'"
                                @click="form.{$field['name']} = !form.{$field['name']}"
                            >
                                <span class="status-switch-thumb" :class="form.{$field['name']} ? 'translate-x-5' : 'translate-x-0'" />
                            </button>
                        </div>
VUE;
            } else {
                $inputType = match ($field['type']) {
                    'integer', 'decimal', 'foreignId' => 'number',
                    'date' => 'date',
                    'datetime' => 'datetime-local',
                    default => 'text',
                };
                $formFieldTemplates[] = <<<VUE
                        <div class="grid gap-2">
                            <Label for="field-{$field['name']}">{$field['label']}{$reqMark}</Label>
                            <Input
                                id="field-{$field['name']}"
                                name="{$field['name']}"
                                type="{$inputType}"
                                v-model="form.{$field['name']}"
                                placeholder="{$field['label']}"{$reqAttr}
                            />
                            <InputError :message="form.errors.{$field['name']}" />
                        </div>
VUE;
            }
        }
        $formFieldsHtml = implode("\n", $formFieldTemplates);

        $thLines = [];
        $tdLines = [];
        $skeletonColLines = [];
        $colCount = 1; // Actions column

        foreach ($displayFields as $idx => $field) {
            $colCount++;
            $thLines[] = "                        <th class=\"crud-table-th\">{$field['label']}</th>";
            if ($idx === 0 && $hasImage) {
                $skeletonColLines[] = "    { variant: 'media', widthClass: 'w-36' },";
                $tdLines[] = <<<VUE
                        <td class="crud-table-cell">
                            <div class="flex items-center gap-3">
                                <div class="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-primary/10 text-primary">
                                    <img v-if="item.imageUrl" :src="item.imageUrl" :alt="String(item.{$field['name']} ?? '')" class="size-full object-cover" loading="lazy" />
                                    <ImagePlus v-else class="size-4" />
                                </div>
                                <span class="font-medium text-foreground">{{ item.{$field['name']} ?? '—' }}</span>
                            </div>
                        </td>
VUE;
            } elseif ($idx === 0) {
                $skeletonColLines[] = "    { variant: 'text', widthClass: 'w-32' },";
                $tdLines[] = "                        <td class=\"crud-table-cell font-medium text-foreground\">{{ item.{$field['name']} ?? '—' }}</td>";
            } else {
                $skeletonColLines[] = "    { variant: 'text' },";
                $tdLines[] = "                        <td class=\"crud-table-cell text-muted-foreground\">{{ item.{$field['name']} ?? '—' }}</td>";
            }
        }

        if ($hasSelfParent) {
            $colCount++;
            $skeletonColLines[] = "    { variant: 'badge', widthClass: 'w-24' },";
            $thLines[] = '                        <th class="crud-table-th">Padre</th>';
            $tdLines[] = <<<'VUE'
                        <td class="crud-table-cell">
                            <span v-if="item.parent" class="inline-flex items-center rounded-full border border-border bg-muted px-2.5 py-0.5 text-xs font-medium text-foreground">
                                {{ item.parent.name }}
                            </span>
                            <span v-else class="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary">
                                Principal
                            </span>
                        </td>
VUE;
        }

        if ($hasToggleActive) {
            $colCount++;
            $skeletonColLines[] = "    { variant: 'switch' },";
            $thLines[] = '                        <th class="crud-table-th">Estado</th>';
            $tdLines[] = <<<'VUE'
                        <td class="crud-table-cell">
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="item.is_active"
                                aria-label="Cambiar estado"
                                class="status-switch"
                                :class="item.is_active ? 'bg-primary' : 'bg-input'"
                                @click="toggleStatus(item)"
                            >
                                <span class="status-switch-thumb" :class="item.is_active ? 'translate-x-5' : 'translate-x-0'" />
                            </button>
                        </td>
VUE;
        }

        $skeletonColLines[] = "    { variant: 'actions', align: 'right' },";
        $skeletonColsBlock = implode("\n", $skeletonColLines);

        $thBlock = implode("\n", $thLines);
        $tdBlock = implode("\n", $tdLines);

        $parentFilterSelect = $hasSelfParent
            ? <<<'VUE'
                    <Select v-model="parentFilter">
                        <SelectTrigger class="w-44 bg-card" aria-label="Filtrar por jerarquía">
                            <SelectValue placeholder="Todas las jerarquías" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todas las jerarquías</SelectItem>
                            <SelectItem value="root">Solo principales</SelectItem>
                            <SelectItem v-for="parent in filterParentOptions" :key="parent.id" :value="String(parent.id)">
                                {{ parent.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
VUE
            : '';

        $vueLifecycleImport = $hasImage ? 'computed, onBeforeUnmount, ref, watch' : 'computed, ref, watch';
        $parentPropsDecl = $hasSelfParent ? "\n    availableParents?: {$singular}ParentOption[];" : '';
        $parentPropsDefault = $hasSelfParent ? "\n    availableParents: () => []," : '';
        $parentFilterQuery = $hasSelfParent
            ? "\n    if (parentFilter.value !== 'all') {\n        query.parent_id = parentFilter.value;\n    }"
            : '';
        $parentFilterWatch = $hasSelfParent ? "\nwatch(parentFilter, () => applyFilters());" : '';
        $parentTransform = $hasSelfParent ? "parent_id: data.parent_id === 'none' ? null : data.parent_id,\n            " : '';
        $revokeCall = $hasImage ? "\n    revokeLocalPreview();" : '';
        $fileInputReset = $hasImage ? "\n    if (fileInputRef.value) {\n        fileInputRef.value.value = '';\n    }" : '';
        $forceFormData = $hasImage ? "\n            forceFormData: true," : '';

        return <<<VUE
<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    {$lucideBlock},
} from '@lucide/vue';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { {$vueLifecycleImport} } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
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
import { dashboard } from '@/routes';
import { {$routeImportsLine} } from '@/routes/{$kebab}';
{$typeImports}

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: '{$title}', href: index().url },
        ],
    }),
});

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
        data: {$singular}[];
        meta?: PaginationMeta;
    };
    item?: {$singular};{$parentPropsDecl}
    filters?: { search?: string; parent_id?: string; per_page?: number };
};

const props = withDefaults(defineProps<Props>(), {{$parentPropsDefault}
});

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
const editingItem = ref<{$singular} | null>(props.item ?? null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<{$singular} | null>(null);
const isNavigating = ref(false);
const search = ref<string>(props.filters?.search ?? '');

const skeletonColumns: TableSkeletonColumn[] = [
{$skeletonColsBlock}
];
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

const form = useForm<{
{$formTypeBlock}
}>({
{$formDefaultBlock}
});

{$imageHelpers}
{$parentScriptHelpers}
{$toggleScriptHelper}

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }{$parentFilterQuery}

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    return query;
}

function applyFilters(): void {
    router.get(index().url, buildQuery(1), {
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
    router.get(index().url, buildQuery(pageNumber), {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 300);
});
{$parentFilterWatch}
watch(perPage, () => applyFilters());

watch(open, (isOpen) => {
    if (!isOpen) {
        editingItem.value = null;{$revokeCall}
        form.clearErrors();
    }
});

function populateForm(record: {$singular} | null): void {{$revokeCall}
    form.clearErrors();
{$populateBlock}{$fileInputReset}
}

function openCreateSheet(): void {
    editingItem.value = null;
    populateForm(null);
    open.value = true;
}

function openEditSheet(item: {$singular}): void {
    editingItem.value = item;
    populateForm(item);
    open.value = true;
}

function closeSheet(): void {
    open.value = false;
    editingItem.value = null;{$revokeCall}
}

function submitForm(): void {
    if (editingItem.value) {
        form.transform((data) => ({
            ...data,
            {$parentTransform}_method: 'patch',
        })).post(update(editingItem.value.id).url, {{$forceFormData}
            preserveScroll: true,
            onSuccess: () => closeSheet(),
        });

        return;
    }

    form.transform((data) => ({
        ...data,
        {$parentTransform}
    })).post(store().url, {{$forceFormData}
        preserveScroll: true,
        onSuccess: () => closeSheet(),
    });
}

function confirmDelete(item: {$singular}): void {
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
            { popover: { title: '¡Bienvenido!', description: 'Guía rápida para gestionar {$title}.' } },
            { element: '#tour-search', popover: { title: 'Buscar registros', description: 'Filtra el listado en tiempo real.', side: 'left', align: 'start' } },
            {
                element: '#tour-new-btn',
                popover: {
                    title: 'Crear registro',
                    description: 'Abre el panel lateral para registrar un nuevo elemento.',
                    side: 'left',
                    align: 'start',
                    onNextClick: () => {
                        openCreateSheet();
                        setTimeout(() => driverObj.moveNext(), 300);
                    },
                },
            },
            { element: '#tour-form', popover: { title: 'Completa el formulario', description: 'Ingresa los campos requeridos.', side: 'left', align: 'start' } },
            {
                element: '#tour-sheet-footer',
                popover: {
                    title: 'Guardar o cancelar',
                    description: 'Guarda los cambios o cierra el panel.',
                    side: 'top',
                    align: 'center',
                    onNextClick: () => {
                        closeSheet();
                        setTimeout(() => driverObj.moveNext(), 300);
                    },
                },
            },
            { element: '#tour-table', popover: { title: 'Tabla de registros', description: 'Consulta y gestiona {$title}.', side: 'top', align: 'start' } },
            { element: '#tour-actions', popover: { title: 'Acciones', description: 'Edita o elimina un registro desde este menú.', side: 'left', align: 'start' } },
            { element: '#tour-pagination', popover: { title: 'Paginación', description: 'Navega entre páginas y ajusta el límite por página.', side: 'top', align: 'end' } },
        ],
    });

    driverObj.drive();
};
</script>

<template>
    <div class="crud-page">
        <Head title="{$title}" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="{$title}"
                description="Gestión y administración de {$title}."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        id="{$kebab}-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar..."
                        class="bg-card pl-8"
                    />
                </div>
                <div class="flex flex-wrap items-center gap-2">
{$parentFilterSelect}
                    <Button type="button" variant="outline" size="icon" class="shrink-0 bg-card" aria-label="Recargar listado" title="Recargar listado" :disabled="isNavigating" @click="reloadList">
                        <RefreshCw class="size-4" :class="{ 'animate-spin': isNavigating }" />
                    </Button>
                    <Button type="button" variant="outline" size="icon" class="shrink-0 bg-card" aria-label="Guía del módulo" title="Guía del módulo" @click="startTour">
                        <HelpCircle class="size-4" />
                    </Button>
                    <Button id="tour-new-btn" type="button" class="shrink-0" @click="openCreateSheet">
                        <Plus class="size-4" />
                        <span class="hidden sm:inline">Nuevo {$titleSingular}</span>
                        <span class="sm:hidden">Nuevo</span>
                    </Button>
                </div>
            </div>
        </div>

        <Sheet v-model:open="open">
            <SheetContent class="overflow-y-auto">
                <SheetHeader>
                    <SheetTitle>{{ editingItem ? 'Editar' : 'Crear' }} {$titleSingular}</SheetTitle>
                    <SheetDescription>
                        {{ editingItem ? 'Actualiza los datos del registro.' : 'Registra un nuevo elemento en el sistema.' }}
                    </SheetDescription>
                </SheetHeader>
                <form class="space-y-6 px-4 pt-4" @submit.prevent="submitForm">
                    <div id="tour-form" class="space-y-4">
{$formFieldsHtml}
                    </div>
                    <SheetFooter id="tour-sheet-footer" class="crud-sheet-footer">
                        <SheetClose as-child>
                            <Button type="button" variant="outline">Cancelar</Button>
                        </SheetClose>
                        <Button type="submit" :disabled="form.processing">
                            {{ editingItem ? 'Actualizar' : 'Guardar' }}
                        </Button>
                    </SheetFooter>
                </form>
            </SheetContent>
        </Sheet>

        <Dialog :open="deleteDialogOpen" @update:open="(v) => (deleteDialogOpen = v)">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar {$titleSingular}</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar este registro? Esta acción no se puede deshacer.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancelar</Button>
                    </DialogClose>
                    <Button type="button" variant="destructive" @click="deleteItem">Eliminar</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <div class="crud-table-card" :aria-busy="isNavigating" id="tour-table">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
{$thBlock}
                        <th class="crud-table-th text-right" id="tour-actions">Acciones</th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="isNavigating"
                    :columns="skeletonColumns"
                    :rows="items?.data?.length || 6"
                    label="Cargando registros..."
                />
                <tbody v-else class="crud-table-body">
                    <tr v-for="item in items?.data ?? []" :key="item.id" class="crud-table-row">
{$tdBlock}
                        <td class="crud-table-cell text-right">
                            <div class="flex items-center justify-end">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button variant="ghost" size="icon" class="size-9" aria-label="Acciones">
                                            <MoreVertical class="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem @click="openEditSheet(item)">
                                            <Pencil class="mr-2 size-4" />
                                            Editar
                                        </DropdownMenuItem>
                                        <DropdownMenuItem class="text-destructive focus:text-destructive" @click="confirmDelete(item)">
                                            <Trash class="mr-2 size-4" />
                                            Eliminar
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!(items?.data?.length)">
                        <td colspan="{$colCount}" class="crud-table-empty">
                            No se encontraron registros.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="crud-pagination" id="tour-pagination">
            <div class="text-sm text-muted-foreground tabular-nums">
                <template v-if="pagination.total > 0">
                    Mostrando {{ pagination.from }} a {{ pagination.to }} de {{ pagination.total }} resultados.
                </template>
                <template v-else>Mostrando 0 resultados.</template>
            </div>
            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted-foreground">Por página</span>
                    <Select v-model="perPage">
                        <SelectTrigger class="w-20 bg-card"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="10">10</SelectItem>
                            <SelectItem value="25">25</SelectItem>
                            <SelectItem value="50">50</SelectItem>
                            <SelectItem value="100">100</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="flex items-center gap-2">
                    <Button variant="outline" size="sm" class="bg-card" :disabled="isNavigating || pagination.current_page <= 1" @click="navigateToPage(pagination.current_page - 1)">
                        Anterior
                    </Button>
                    <Button variant="outline" size="sm" class="bg-card" :disabled="isNavigating || pagination.current_page >= pagination.last_page" @click="navigateToPage(pagination.current_page + 1)">
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>

VUE;
    }

    /**
     * @param  array<string, mixed>  $config
     */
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

    /**
     * Register a sidebar icon mapping in `AppSidebar.vue` (`MODULE_ICON_MAP`),
     * importing the requested Lucide icon if not already imported.
     *
     * @param  array<string, mixed>  $config
     */
    protected function registerSidebarModuleIcon(array $config): void
    {
        $config = $this->enrichConfig($config);
        $path = resource_path('js/components/AppSidebar.vue');
        if (! File::exists($path)) {
            return;
        }

        $moduleKey = $config['modelNameKebabCase'];
        $icon = $config['icon'];
        $contents = File::get($path);

        if (preg_match("/['\"]?".preg_quote($moduleKey, '/')."['\"]?\s*:/", $contents) === 1) {
            return;
        }

        $contents = $this->ensureLucideIconImported($contents, $icon);

        $entry = "    '{$moduleKey}': {$icon},";
        $updated = preg_replace(
            '/(const MODULE_ICON_MAP:\s*Record<string,\s*Component>\s*=\s*\{[\s\S]*?)(\};)/',
            "$1{$entry}\n$2",
            $contents,
            1
        );

        if ($updated !== null && $updated !== $contents) {
            File::put($path, $updated);
            $this->info("AppSidebar.vue actualizado con el ícono {$icon} para \"{$moduleKey}\".");
        }
    }

    /**
     * Register module icon and description in `Dashboard.vue` quick-access maps.
     *
     * @param  array<string, mixed>  $config
     */
    protected function registerDashboardModuleMetadata(array $config): void
    {
        $config = $this->enrichConfig($config);
        $path = resource_path('js/pages/Dashboard.vue');
        if (! File::exists($path)) {
            return;
        }

        $moduleKey = $config['modelNameKebabCase'];
        $displayName = $config['modelTitle'];
        $icon = $config['icon'];
        $contents = File::get($path);

        if (Str::contains($contents, "'{$moduleKey}':")) {
            return;
        }

        $contents = $this->ensureLucideIconImported($contents, $icon);

        $contents = preg_replace(
            '/(const MODULE_ICONS:\s*Record<string,\s*Component>\s*=\s*\{[\s\S]*?)(\};)/',
            "$1    '{$moduleKey}': {$icon},\n$2",
            $contents,
            1
        ) ?? $contents;

        $contents = preg_replace(
            '/(const MODULE_DESCRIPTIONS:\s*Record<string,\s*string>\s*=\s*\{[\s\S]*?)(\};)/',
            "$1    '{$moduleKey}': 'Gestión y administración de {$displayName}',\n$2",
            $contents,
            1
        ) ?? $contents;

        File::put($path, $contents);
        $this->info("Dashboard.vue actualizado con accesos rápidos para \"{$moduleKey}\".");
    }

    protected function ensureLucideIconImported(string $contents, string $icon): string
    {
        if (preg_match('/import\s*\{[\s\S]*?\b'.preg_quote($icon, '/').'\b[\s\S]*?\}\s*from\s*[\'"]@lucide\/vue[\'"]/', $contents) === 1) {
            return $contents;
        }

        return preg_replace(
            '/(import\s*\{[\s\S]*?)(\}\s*from\s*[\'"]@lucide\/vue[\'"]\s*;)/',
            "$1    {$icon},\n$2",
            $contents,
            1
        ) ?? $contents;
    }

    /**
     * @param  array<string, mixed>  $config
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

    protected function appendModuleToSeedFile(string $moduleKey, string $displayName, string $description): void
    {
        $path = database_path('seeders/data/modules.php');
        if (! File::exists($path)) {
            $this->warn("No se encontró {$path}. Se omite la actualización del seeder de modules.");

            return;
        }

        $content = File::get($path);

        if (Str::contains($content, "'{$moduleKey}'")) {
            $this->warn("El módulo \"{$moduleKey}\" ya está en el seeder de modules. Se omite.");

            return;
        }

        $entry = "    ['name' => '{$moduleKey}', 'display_name' => '{$displayName}', 'description' => '{$description}'],";
        $content = preg_replace(
            '/(\s*\];)(\s*)$/',
            PHP_EOL.$entry.PHP_EOL.'$1$2',
            $content,
            1
        );

        File::put($path, $content);
    }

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

        $content = preg_replace(
            '/(\s*\];)(\s*)$/',
            $block.PHP_EOL.'$1$2',
            $content,
            1
        );

        File::put($path, $content);
    }
}
