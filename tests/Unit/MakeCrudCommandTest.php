<?php

use App\Console\Commands\MakeCrudCommand;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class);

test('make:crud generates standardized index page, controller, and service templates', function () {
    $command = new class extends MakeCrudCommand
    {
        public function runCreateIndexPage(array $config): void
        {
            $this->createIndexPage($config);
        }

        public function runCreateController(array $config): void
        {
            $this->createController($config);
        }

        public function runCreateService(array $config): void
        {
            $this->createService($config);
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

    $pageDir = resource_path('js/pages/qa_specialties_temp');
    $controllerDir = app_path('Http/Controllers/QaSpecialtiesTemp');
    $serviceDir = app_path('Services/QaSpecialtyTemp');

    try {
        $command->runCreateIndexPage($config);
        $command->runCreateController($config);
        $command->runCreateService($config);

        $vue = File::get("{$pageDir}/Index.vue");
        $controller = File::get("{$controllerDir}/QaSpecialtiesTempController.php");
        $service = File::get("{$serviceDir}/QaSpecialtyTempService.php");

        // Visual & UX standardization assertions on generated Index.vue
        expect($vue)
            ->toContain('variant="page"')
            ->toContain('class="crud-page"')
            ->toContain('id="qa-specialties-temp-search"')
            ->toContain('class="crud-table-card"')
            ->toContain('class="crud-table-row"')
            ->toContain('class="crud-pagination"')
            ->toContain('class="crud-sheet-footer"')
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

        // Backend controller flat pagination, edit fix, and Spanish toasts
        expect($controller)
            ->toContain('->through(fn (QaSpecialtyTemp $item): array => (new QaSpecialtyTempResource($item))->resolve())')
            ->toContain('(new QaSpecialtyTempResource($item))->resolve()')
            ->toContain('Especialidad QA creado exitosamente.')
            ->toContain('Especialidad QA actualizado exitosamente.')
            ->toContain('Especialidad QA eliminado exitosamente.')
            ->not->toContain('QaSpecialtyTempResource::collection')
            ->not->toContain('=> QaSpecialtyTempResource($item)');

        // Service per_page clamping and query string preservation
        expect($service)
            ->toContain('in_array($perPage, [10, 25, 50, 100], true)')
            ->toContain('->withQueryString()');
    } finally {
        File::deleteDirectory($pageDir);
        File::deleteDirectory($controllerDir);
        File::deleteDirectory($serviceDir);
    }
});
