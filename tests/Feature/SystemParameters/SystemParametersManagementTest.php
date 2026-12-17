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

beforeEach(function (): void {
    app(SystemParameterServiceInterface::class)->forgetCache();
});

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
            ->where('parameters.appointment_max_file_size_mb', 5)
            ->where('parameters.default_appointment_max_file_size_mb', 5)
            ->where('parameters.min_appointment_max_file_size_mb', 1)
            ->where('parameters.max_appointment_max_file_size_mb', 20)
            ->where('parameters.is_custom_appointment_max_file_size_mb', false)
        );

    $this->actingAs($nurse)
        ->patch('/system-parameters', [
            'app_name' => 'Hospital Central',
            'appointment_max_file_size_mb' => 10,
        ])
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

it('allows superuser and administrator to update the new-appointment max file size and invalidates its cache via observer', function (string $roleSlug): void {
    $this->seed(DatabaseSeeder::class);

    $actor = createSystemParametersUser($roleSlug);
    $service = app(SystemParameterServiceInterface::class);

    expect($service->getAppointmentMaxFileSizeMb())->toBe(5)
        ->and($service->getAppointmentMaxFileSizeKb())->toBe(5120)
        ->and(Cache::has(SystemParameterService::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB))->toBeTrue();

    $this->actingAs($actor)
        ->from('/system-parameters')
        ->patch('/system-parameters', [
            'app_name' => 'Clínica del Sur',
            'appointment_max_file_size_mb' => 12,
        ])
        ->assertRedirect('/system-parameters');

    $record = SystemParameter::query()
        ->where('key', SystemParameter::KEY_APPOINTMENT_MAX_FILE_SIZE_MB)
        ->first();

    expect($record)->not->toBeNull()
        ->and($record?->value)->toBe('12')
        ->and($record?->group)->toBe(SystemParameter::GROUP_APPOINTMENTS)
        ->and($record?->updated_by)->toBe($actor->id)
        ->and(Cache::has(SystemParameterService::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB))->toBeFalse()
        ->and($service->getAppointmentMaxFileSizeMb())->toBe(12)
        ->and($service->getAppointmentMaxFileSizeKb())->toBe(12288);

    $this->actingAs($actor)
        ->get('/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('system_parameters/Index')
            ->where('can.update', true)
            ->where('parameters.appointment_max_file_size_mb', 12)
            ->where('parameters.is_custom_appointment_max_file_size_mb', true)
        );

    $record?->delete();

    expect(Cache::has(SystemParameterService::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB))->toBeFalse()
        ->and($service->getAppointmentMaxFileSizeMb())->toBe(5);
})->with([Role::SUPERUSER_SLUG, 'administrador']);

it('validates the new-appointment max file size input strictly', function (mixed $invalidMaxSize): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);

    $this->actingAs($superuser)
        ->from('/system-parameters')
        ->patch('/system-parameters', [
            'app_name' => 'MedicalApp',
            'appointment_max_file_size_mb' => $invalidMaxSize,
        ])
        ->assertRedirect('/system-parameters')
        ->assertSessionHasErrors('appointment_max_file_size_mb');

    expect(SystemParameter::query()->where('key', SystemParameter::KEY_APPOINTMENT_MAX_FILE_SIZE_MB)->exists())->toBeFalse();
})->with([
    'empty' => '',
    'zero' => 0,
    'negative' => -1,
    'above max' => 21,
    'non numeric' => 'abc',
    'decimal' => 2.5,
]);

it('allows superuser and administrator to update the per-user private storage quota and invalidates cache via observer', function (string $roleSlug): void {
    $this->seed(DatabaseSeeder::class);

    $actor = createSystemParametersUser($roleSlug);
    $service = app(SystemParameterServiceInterface::class);

    expect($service->getUserPrivateStorageQuotaMb())->toBe(250)
        ->and($service->getUserPrivateStorageQuotaBytes())->toBe(250 * 1024 * 1024)
        ->and(Cache::has(SystemParameterService::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB))->toBeTrue();

    $this->actingAs($actor)
        ->from('/system-parameters')
        ->patch('/system-parameters', [
            'app_name' => 'MedicalApp',
            'user_private_storage_quota_mb' => 500,
        ])
        ->assertRedirect('/system-parameters');

    $record = SystemParameter::query()
        ->where('key', SystemParameter::KEY_USER_PRIVATE_STORAGE_QUOTA_MB)
        ->first();

    expect($record)->not->toBeNull()
        ->and($record?->value)->toBe('500')
        ->and($record?->group)->toBe(SystemParameter::GROUP_STORAGE)
        ->and($record?->updated_by)->toBe($actor->id)
        ->and(Cache::has(SystemParameterService::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB))->toBeFalse()
        ->and($service->getUserPrivateStorageQuotaMb())->toBe(500)
        ->and($service->getUserPrivateStorageQuotaBytes())->toBe(500 * 1024 * 1024);

    $this->actingAs($actor)
        ->get('/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('system_parameters/Index')
            ->where('parameters.user_private_storage_quota_mb', 500)
            ->where('parameters.default_user_private_storage_quota_mb', 250)
            ->where('parameters.min_user_private_storage_quota_mb', 1)
            ->where('parameters.max_user_private_storage_quota_mb', 10240)
            ->where('parameters.is_custom_user_private_storage_quota_mb', true)
        );

    $record?->delete();

    expect(Cache::has(SystemParameterService::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB))->toBeFalse()
        ->and($service->getUserPrivateStorageQuotaMb())->toBe(250);
})->with([Role::SUPERUSER_SLUG, 'administrador']);

it('validates the per-user private storage quota input strictly', function (mixed $invalidQuota): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);

    $this->actingAs($superuser)
        ->from('/system-parameters')
        ->patch('/system-parameters', [
            'app_name' => 'MedicalApp',
            'user_private_storage_quota_mb' => $invalidQuota,
        ])
        ->assertRedirect('/system-parameters')
        ->assertSessionHasErrors('user_private_storage_quota_mb');

    expect(SystemParameter::query()->where('key', SystemParameter::KEY_USER_PRIVATE_STORAGE_QUOTA_MB)->exists())->toBeFalse();
})->with([
    'empty' => '',
    'zero' => 0,
    'negative' => -1,
    'above max' => 10241,
    'non numeric' => 'abc',
    'decimal' => 250.5,
]);

it('displays auto confirm appointments and no show penalty defaults and updates them cleanly', function (): void {
    $superUser = createSystemParametersUser('superusuario', ['system_parameters.view', 'system_parameters.update']);

    $this->actingAs($superUser)
        ->get('/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('parameters.auto_confirm_appointments', true)
            ->where('parameters.no_show_penalty_enabled', true)
        );

    $this->actingAs($superUser)
        ->patch('/system-parameters', [
            'app_name' => 'MedicalApp Clínica',
            'auto_confirm_appointments' => false,
            'no_show_penalty_enabled' => false,
        ])
        ->assertRedirect('/system-parameters');

    $service = app(SystemParameterServiceInterface::class);

    expect($service->isAutoConfirmAppointmentsEnabled())->toBeFalse()
        ->and($service->isNoShowPenaltyEnabled())->toBeFalse()
        ->and(SystemParameter::query()->where('key', SystemParameter::KEY_AUTO_CONFIRM_APPOINTMENTS)->value('value'))->toBe('0')
        ->and(SystemParameter::query()->where('key', SystemParameter::KEY_NO_SHOW_PENALTY_ENABLED)->value('value'))->toBe('0');
});

it('invalidates auto confirm and no show penalty cache when system parameter model is saved', function (): void {
    $service = app(SystemParameterServiceInterface::class);

    expect($service->isAutoConfirmAppointmentsEnabled())->toBeTrue()
        ->and($service->isNoShowPenaltyEnabled())->toBeTrue()
        ->and(Cache::has(SystemParameterService::CACHE_KEY_AUTO_CONFIRM_APPOINTMENTS))->toBeTrue()
        ->and(Cache::has(SystemParameterService::CACHE_KEY_NO_SHOW_PENALTY_ENABLED))->toBeTrue();

    SystemParameter::query()->updateOrCreate(
        ['key' => SystemParameter::KEY_AUTO_CONFIRM_APPOINTMENTS],
        [
            'group' => SystemParameter::GROUP_GENERAL,
            'label' => 'Confirmación automática de citas',
            'value' => '0',
        ]
    );

    SystemParameter::query()->updateOrCreate(
        ['key' => SystemParameter::KEY_NO_SHOW_PENALTY_ENABLED],
        [
            'group' => SystemParameter::GROUP_GENERAL,
            'label' => 'Penalización por inasistencias consecutivas',
            'value' => '0',
        ]
    );

    expect($service->isAutoConfirmAppointmentsEnabled())->toBeFalse()
        ->and($service->isNoShowPenaltyEnabled())->toBeFalse();
});
