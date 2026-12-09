<?php

use App\Console\Commands\MakeCrudCommand;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class);

test('make:crud generates SOLID, secure, and DESIGN.md-standardized module files', function (): void {
    $command = new class extends MakeCrudCommand
    {
        public function runCreateModel(array $config): void
        {
            $this->createModel($config);
        }

        public function runCreatePolicy(array $config): void
        {
            $this->createPolicy($config);
        }

        public function runCreateRequests(array $config): void
        {
            $this->createRequests($config);
        }

        public function runCreateServiceContract(array $config): void
        {
            $this->createServiceContract($config);
        }

        public function runCreateService(array $config): void
        {
            $this->createService($config);
        }

        public function runCreateController(array $config): void
        {
            $this->createController($config);
        }

        public function runCreateIndexPage(array $config): void
        {
            $this->createIndexPage($config);
        }
    };

    $config = [
        'timestamp' => '2026_12_09_000000',
        'modelTitle' => 'Especialidades QA',
        'modelTitleSingular' => 'Especialidad QA',
        'modelNameSingular' => 'QaSpecialtyTemp',
        'modelNamePlural' => 'QaSpecialtiesTemp',
        'modelNameKebabCase' => 'qa-specialties-temp',
        'modelNameRoutes' => 'qa-specialties-temp',
        'modelNameController' => 'QaSpecialtiesTempController',
        'modelNameTable' => 'qa_specialties_temp',
    ];

    $modelPath = app_path('Models/QaSpecialtyTemp.php');
    $policyPath = app_path('Policies/QaSpecialtyTempPolicy.php');
    $requestsDir = app_path('Http/Requests/QaSpecialtyTemp');
    $contractPath = app_path('Contracts/QaSpecialtyTempServiceInterface.php');
    $serviceDir = app_path('Services/QaSpecialtyTemp');
    $controllerDir = app_path('Http/Controllers/QaSpecialtiesTemp');
    $pageDir = resource_path('js/pages/qa_specialties_temp');

    try {
        $command->runCreateModel($config);
        $command->runCreatePolicy($config);
        $command->runCreateRequests($config);
        $command->runCreateServiceContract($config);
        $command->runCreateService($config);
        $command->runCreateController($config);
        $command->runCreateIndexPage($config);

        $model = File::get($modelPath);
        $policy = File::get($policyPath);
        $storeRequest = File::get("{$requestsDir}/StoreQaSpecialtyTempRequest.php");
        $updateRequest = File::get("{$requestsDir}/UpdateQaSpecialtyTempRequest.php");
        $contract = File::get($contractPath);
        $service = File::get("{$serviceDir}/QaSpecialtyTempService.php");
        $controller = File::get("{$controllerDir}/QaSpecialtiesTempController.php");
        $vue = File::get("{$pageDir}/Index.vue");

        // Laravel 13 model with #[Fillable] attribute
        expect($model)
            ->toContain("#[Fillable(['name', 'description', 'value'])]")
            ->toContain('protected function casts(): array')
            ->not->toContain('protected $fillable');

        // Active-role permission policy (no unconditional return true)
        expect($policy)
            ->toContain("in_array('qa-specialties-temp.read', \$user->permissionSlugs(), true)")
            ->toContain("in_array('qa-specialties-temp.create', \$user->permissionSlugs(), true)")
            ->toContain("in_array('qa-specialties-temp.update', \$user->permissionSlugs(), true)")
            ->toContain("in_array('qa-specialties-temp.delete', \$user->permissionSlugs(), true)")
            ->not->toContain('return true;');

        // FormRequests delegate authorization to Policy
        expect($storeRequest)
            ->toContain('public function authorize(): bool')
            ->toContain("can('create', QaSpecialtyTemp::class)");
        expect($updateRequest)
            ->toContain('public function authorize(): bool')
            ->toContain("can('update', \$item)");

        // SOLID DIP: ServiceInterface + Service implementation
        expect($contract)
            ->toContain('interface QaSpecialtyTempServiceInterface')
            ->toContain('public function getList(array $filters): LengthAwarePaginator;');
        expect($service)
            ->toContain('implements QaSpecialtyTempServiceInterface')
            ->toContain('in_array($perPage, [10, 25, 50, 100], true)')
            ->toContain('->withQueryString()');

        // Thin Controller injects interface, enforces Gate::authorize, flat pagination & Spanish toasts
        expect($controller)
            ->toContain('protected QaSpecialtyTempServiceInterface $service')
            ->toContain("Gate::authorize('viewAny', QaSpecialtyTemp::class)")
            ->toContain("Gate::authorize('update', \$item)")
            ->toContain("Gate::authorize('delete', \$item)")
            ->toContain('->through(fn (QaSpecialtyTemp $item): array => (new QaSpecialtyTempResource($item))->resolve())')
            ->toContain('(new QaSpecialtyTempResource($item))->resolve()')
            ->toContain('Especialidad QA creado exitosamente.')
            ->toContain('Especialidad QA actualizado exitosamente.')
            ->toContain('Especialidad QA eliminado exitosamente.')
            ->not->toContain('QaSpecialtyTempResource::collection')
            ->not->toContain('=> QaSpecialtyTempResource($item)');

        // Visual, single-root, breadcrumbs & UX standardization on Index.vue
        expect($vue)
            ->toContain('defineOptions({')
            ->toContain('breadcrumbs: [')
            ->toContain("<template>\n    <div class=\"crud-page\">\n        <Head title=\"Especialidades QA\" />")
            ->toContain('variant="page"')
            ->toContain('class="crud-page"')
            ->toContain('id="qa-specialties-temp-search"')
            ->toContain('class="crud-table-card"')
            ->toContain('TableSkeletonRows')
            ->toContain(':aria-busy="isNavigating"')
            ->toContain('class="crud-table-row"')
            ->toContain('class="crud-pagination"')
            ->toContain('class="crud-sheet-footer"')
            ->toContain('class="text-destructive focus:text-destructive"')
            ->toContain('tabular-nums')
            ->toContain("progressText: '{{current}} de {{total}}'")
            ->toContain('Mostrando 0 resultados.')
            ->toContain('colspan="4"')
            ->toContain('aria-label="Acciones"')
            ->toContain('aria-label="Recargar listado"')
            ->toContain('aria-label="Guía del módulo"')
            ->not->toContain('style="color:red"')
            ->not->toContain('page.props.flash?.toast')
            ->not->toContain('variant="small"')
            ->not->toContain('sticky bottom-0 z-10 -mx-1');
    } finally {
        File::delete($modelPath);
        File::delete($policyPath);
        File::delete($contractPath);
        File::deleteDirectory($requestsDir);
        File::deleteDirectory($serviceDir);
        File::deleteDirectory($controllerDir);
        File::deleteDirectory($pageDir);
    }
});

test('make:crud command does not force fresh migration or dev server unconditionally', function (): void {
    $source = File::get(app_path('Console/Commands/MakeCrudCommand.php'));

    expect($source)
        ->not->toContain("\$this->option('fresh') || true")
        ->not->toContain("\$this->option('rundev') || true")
        ->toContain("Route::middleware(['auth', 'verified', EnsureRoleSelection::class, EnsureModuleAccess::class])");
});

test('make:crud supports custom --fields, --soft-deletes, --with-image, --with-active, and self-referencing parent_id', function (): void {
    $command = new class extends MakeCrudCommand
    {
        public function buildEnrichedConfig(array $config): array
        {
            return $this->enrichConfig($config);
        }

        public function runAll(array $config): void
        {
            $this->createModel($config);
            $this->createMigration($config);
            $this->createModuleRegistrationMigration($config);
            $this->createFactory($config);
            $this->createPolicy($config);
            $this->createRequests($config);
            $this->createResource($config);
            $this->createServiceContract($config);
            $this->createService($config);
            $this->createController($config);
            $this->createTypeScriptTypes($config);
            $this->createIndexPage($config);
            $this->createFeatureTest($config);
        }
    };

    $config = $command->buildEnrichedConfig([
        'timestamp' => '2026_12_09_140000',
        'modelTitle' => 'Áreas Clínicas QA',
        'modelTitleSingular' => 'Área Clínica QA',
        'modelNameSingular' => 'QaClinicalAreaTemp',
        'modelNamePlural' => 'QaClinicalAreasTemp',
        'modelNameKebabCase' => 'qa-clinical-areas-temp',
        'modelNameRoutes' => 'qa-clinical-areas-temp',
        'modelNameController' => 'QaClinicalAreasTempController',
        'modelNameTable' => 'qa_clinical_areas_temp',
        'fields' => 'name:string:required:unique,description:text:nullable,parent_id:foreignId:nullable',
        'softDeletes' => true,
        'withImage' => true,
        'withActive' => true,
        'icon' => 'Stethoscope',
    ]);

    $modelPath = app_path('Models/QaClinicalAreaTemp.php');
    $migrationPath = database_path('migrations/2026_12_09_140000_create_qa_clinical_areas_temp_table.php');
    $regMigrationPath = database_path('migrations/2026_12_09_140001_register_qa_clinical_areas_temp_module_and_permission.php');
    $factoryPath = database_path('factories/QaClinicalAreaTempFactory.php');
    $policyPath = app_path('Policies/QaClinicalAreaTempPolicy.php');
    $requestsDir = app_path('Http/Requests/QaClinicalAreaTemp');
    $resourceDir = app_path('Http/Resources/QaClinicalAreaTemp');
    $contractPath = app_path('Contracts/QaClinicalAreaTempServiceInterface.php');
    $serviceDir = app_path('Services/QaClinicalAreaTemp');
    $controllerDir = app_path('Http/Controllers/QaClinicalAreasTemp');
    $typePath = resource_path('js/types/qa_clinical_areas_temp.ts');
    $pageDir = resource_path('js/pages/qa_clinical_areas_temp');
    $testDir = base_path('tests/Feature/QaClinicalAreasTemp');

    try {
        $command->runAll($config);

        $model = File::get($modelPath);
        $migration = File::get($migrationPath);
        $regMigration = File::get($regMigrationPath);
        $factory = File::get($factoryPath);
        $storeRequest = File::get("{$requestsDir}/StoreQaClinicalAreaTempRequest.php");
        $updateRequest = File::get("{$requestsDir}/UpdateQaClinicalAreaTempRequest.php");
        $resource = File::get("{$resourceDir}/QaClinicalAreaTempResource.php");
        $contract = File::get($contractPath);
        $service = File::get("{$serviceDir}/QaClinicalAreaTempService.php");
        $controller = File::get("{$controllerDir}/QaClinicalAreasTempController.php");
        $tsTypes = File::get($typePath);
        $vue = File::get("{$pageDir}/Index.vue");
        $featureTest = File::get("{$testDir}/QaClinicalAreaTempManagementTest.php");

        expect($model)
            ->toContain('use HasFactory, SoftDeletes;')
            ->toContain('public function parent(): BelongsTo')
            ->toContain('public function children(): HasMany')
            ->toContain('protected function imageUrl(): Attribute')
            ->toContain("'is_active' => 'boolean'");

        expect($migration)
            ->toContain("\$table->foreignId('parent_id')->nullable()->constrained('qa_clinical_areas_temp')->nullOnDelete();")
            ->toContain("\$table->boolean('is_active')->default(true)->index();")
            ->toContain('$table->softDeletes();');

        expect($regMigration)
            ->toContain("whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])")
            ->toContain("'qa-clinical-areas-temp.read'");

        expect($factory)->toContain('public function withParent(QaClinicalAreaTemp $parent): static');

        expect($storeRequest)
            ->toContain("Rule::unique('qa_clinical_areas_temp', 'name')->whereNull('deleted_at')")
            ->toContain("'mimes:jpg,jpeg,png,webp'");

        expect($updateRequest)
            ->toContain('$service->getDescendantIds($item->id)')
            ->toContain('Rule::notIn($disallowedParentIds)')
            ->toContain("'remove_image' => ['nullable', 'boolean']");

        expect($resource)
            ->toContain("'imageUrl' => \$this->image_url")
            ->toContain("'childrenCount'");

        expect($contract)
            ->toContain('public function getDescendantIds(int $itemId): array;')
            ->toContain('public function toggleActive(QaClinicalAreaTemp $item): QaClinicalAreaTemp;');

        expect($service)
            ->toContain("Storage::disk('public')->delete(\$previousImage)")
            ->toContain("\$item->children()->update(['parent_id' => null])")
            ->toContain('public function toggleActive(QaClinicalAreaTemp $item): QaClinicalAreaTemp');

        expect($controller)
            ->toContain("'availableParents' => fn () => \$this->service->getParentOptions()")
            ->toContain('public function toggleActive(QaClinicalAreaTemp $item): RedirectResponse')
            ->toContain("\$request->file('image')");

        expect($tsTypes)
            ->toContain('export type QaClinicalAreaTempParentOption')
            ->toContain('imageUrl: string | null;')
            ->toContain('is_active: boolean;');

        expect($vue)
            ->toContain('useForm')
            ->toContain('forceFormData: true')
            ->toContain('class="status-switch"')
            ->toContain('selectableParents')
            ->toContain('previewImageUrl')
            ->toContain('TableSkeletonRows')
            ->toContain(':aria-busy="isNavigating"')
            ->toContain('breadcrumbs: [');

        expect($featureTest)
            ->toContain("assertSoftDeleted('qa_clinical_areas_temp'")
            ->toContain('/toggle-active');
    } finally {
        File::delete($modelPath);
        File::delete($migrationPath);
        File::delete($regMigrationPath);
        File::delete($factoryPath);
        File::delete($policyPath);
        File::delete($contractPath);
        File::delete($typePath);
        File::deleteDirectory($requestsDir);
        File::deleteDirectory($resourceDir);
        File::deleteDirectory($serviceDir);
        File::deleteDirectory($controllerDir);
        File::deleteDirectory($pageDir);
        File::deleteDirectory($testDir);
    }
});
