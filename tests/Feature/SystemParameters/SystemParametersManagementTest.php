<?php

use App\Contracts\SystemParameterServiceInterface;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemParameter;
use App\Models\User;
use App\Notifications\UserCreatedTemporaryPassword;
use App\Services\SystemParameters\SystemParameterService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia as Assert;

function createSystemParametersUser(string $roleSlug, array $permissionSlugs = []): User
{
    $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $role->id,
    ]);
    $user->roles()->sync([$role->id]);

    if ($permissionSlugs !== []) {
        $module = Module::query()->where('name', 'system-parameters')->firstOrFail();
        $role->modules()->syncWithoutDetaching([$module->id]);

        $permissionIds = Permission::query()
            ->where('module', 'system-parameters')
            ->whereIn('slug', $permissionSlugs)
            ->pluck('id')
            ->all();

        foreach ($permissionIds as $permissionId) {
            $role->modulePermissions()->syncWithoutDetaching([
                $permissionId => ['module_id' => $module->id],
            ]);
        }
    }

    return $user;
}

it('redirects guests away from system parameters routes', function (): void {
    $this->get('/system-parameters')->assertRedirect('/login');
    $this->patch('/system-parameters', ['app_name' => 'Clínica Norte'])->assertRedirect('/login');
});

it('forbids roles without system parameters module access', function (): void {
    $this->seed(DatabaseSeeder::class);

    $doctor = createSystemParametersUser('doctor');
    $patient = createSystemParametersUser('paciente');

    $this->actingAs($doctor)
        ->get('/system-parameters')
        ->assertForbidden();

    $this->actingAs($patient)
        ->patch('/system-parameters', ['app_name' => 'Clínica Norte'])
        ->assertForbidden();
});

it('allows read-only users to view parameters without permitting updates', function (): void {
    $this->seed(DatabaseSeeder::class);

    $nurse = createSystemParametersUser('enfermeria', ['system-parameters.read']);

    $this->actingAs($nurse)
        ->get('/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('system_parameters/Index')
            ->where('can.update', false)
            ->where('parameters.app_name', 'MedicalApp')
            ->where('parameters.default_app_name', 'MedicalApp')
            ->where('parameters.is_custom_app_name', false)
        );

    $this->actingAs($nurse)
        ->patch('/system-parameters', ['app_name' => 'Hospital Central'])
        ->assertForbidden();
});

it('allows superuser and administrator to update the application name and propagates it everywhere', function (string $roleSlug): void {
    $this->seed(DatabaseSeeder::class);

    $actor = createSystemParametersUser($roleSlug);

    $response = $this->actingAs($actor)
        ->from('/system-parameters')
        ->patch('/system-parameters', [
            'app_name' => '  Clínica   Santa   Ana  ',
        ]);

    $response->assertRedirect('/system-parameters');

    $record = SystemParameter::query()
        ->where('key', SystemParameter::KEY_APP_NAME)
        ->first();

    expect($record)->not->toBeNull()
        ->and($record?->value)->toBe('Clínica Santa Ana')
        ->and($record?->group)->toBe(SystemParameter::GROUP_GENERAL)
        ->and($record?->updated_by)->toBe($actor->id)
        ->and(config('app.name'))->toBe('Clínica Santa Ana');

    $this->actingAs($actor)
        ->get('/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('system_parameters/Index')
            ->where('name', 'Clínica Santa Ana')
            ->where('can.update', true)
            ->where('parameters.app_name', 'Clínica Santa Ana')
            ->where('parameters.default_app_name', 'MedicalApp')
            ->where('parameters.is_custom_app_name', true)
            ->where('parameters.updated_by.id', $actor->id)
        );

    $this->actingAs($actor)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('name', 'Clínica Santa Ana'));

    auth()->logout();

    $loginResponse = $this->get('/login')->assertOk();
    expect($loginResponse->getContent())->toContain('<title>Clínica Santa Ana</title>');

    Lang::addLines([
        'mail.temporary_password.intro' => 'Tu cuenta fue creada en :app.',
    ], app()->getLocale());

    $notification = new UserCreatedTemporaryPassword('TempPass123!');
    $mailMessage = $notification->toMail($actor);
    expect($mailMessage->introLines[0])->toContain('Clínica Santa Ana');
})->with([Role::SUPERUSER_SLUG, 'administrador']);

it('validates the application name input strictly', function (string $invalidName): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);

    $this->actingAs($superuser)
        ->from('/system-parameters')
        ->patch('/system-parameters', [
            'app_name' => $invalidName,
        ])
        ->assertRedirect('/system-parameters')
        ->assertSessionHasErrors('app_name');

    expect(SystemParameter::query()->where('key', SystemParameter::KEY_APP_NAME)->exists())->toBeFalse();
})->with([
    'empty' => '',
    'spaces only' => '     ',
    'too short' => 'A',
    'too long' => str_repeat('A', 81),
    'html tags' => '<script>alert(1)</script>',
]);

it('invalidates the cached application name through the model observer on save and delete', function (): void {
    $this->seed(DatabaseSeeder::class);

    $service = app(SystemParameterServiceInterface::class);
    expect($service->getAppName())->toBe('MedicalApp')
        ->and(Cache::has(SystemParameterService::CACHE_KEY_APP_NAME))->toBeTrue();

    $parameter = SystemParameter::factory()->create([
        'key' => SystemParameter::KEY_APP_NAME,
        'value' => 'Instituto Médico Sur',
    ]);

    expect(Cache::has(SystemParameterService::CACHE_KEY_APP_NAME))->toBeFalse()
        ->and($service->getAppName())->toBe('Instituto Médico Sur')
        ->and(Cache::has(SystemParameterService::CACHE_KEY_APP_NAME))->toBeTrue();

    $parameter->update(['value' => 'Hospital Metropolitano']);
    expect(Cache::has(SystemParameterService::CACHE_KEY_APP_NAME))->toBeFalse()
        ->and($service->getAppName())->toBe('Hospital Metropolitano')
        ->and(Cache::has(SystemParameterService::CACHE_KEY_APP_NAME))->toBeTrue();

    $parameter->delete();
    expect(Cache::has(SystemParameterService::CACHE_KEY_APP_NAME))->toBeFalse()
        ->and($service->getAppName())->toBe('MedicalApp');
});
