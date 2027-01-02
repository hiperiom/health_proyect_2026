<?php

use App\Contracts\SystemParameterServiceInterface;
use App\Models\Module;
use App\Models\PatientPromotion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemParameter;
use App\Models\User;
use App\Notifications\AccountPasswordSetupNotification;
use App\Services\SystemParameters\SystemParameterService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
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
            ->where('can.updateBranding', false)
            ->where('parameters.app_name', 'MedicAraguaney')
            ->where('parameters.default_app_name', 'MedicAraguaney')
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
            ->where('parameters.default_app_name', 'MedicAraguaney')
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

    $notification = new AccountPasswordSetupNotification('fake-token', (string) $actor->email);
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
    expect($service->getAppName())->toBe('MedicAraguaney')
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
        ->and($service->getAppName())->toBe('MedicAraguaney');
});

it('allows only superuser to update appointment modality feature flags and requires at least one enabled', function (): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);
    $admin = createSystemParametersUser('administrador');

    // Administrator cannot see/edit features section
    $this->actingAs($admin)
        ->get('/dashboard/administrador/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.update', true)
            ->where('can.updateFeatures', false)
        );

    $this->actingAs($admin)
        ->patch('/dashboard/administrador/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'feature_appointment_video_enabled' => false,
        ])
        ->assertForbidden();

    // Superuser can disable video & laboratory leaving only in_person
    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.updateFeatures', true)
            ->where('parameters.feature_appointment_in_person_enabled', true)
            ->where('parameters.feature_appointment_video_enabled', true)
            ->where('parameters.feature_appointment_laboratory_enabled', true)
            ->where('features.appointmentModalities', ['in_person', 'video', 'laboratory'])
        );

    $this->actingAs($superuser)
        ->from('/dashboard/superusuario/system-parameters')
        ->patch('/dashboard/superusuario/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'feature_appointment_in_person_enabled' => true,
            'feature_appointment_video_enabled' => false,
            'feature_appointment_laboratory_enabled' => false,
        ])
        ->assertRedirect('/dashboard/superusuario/system-parameters');

    $service = app(SystemParameterServiceInterface::class);
    expect($service->getEnabledAppointmentModalities())->toBe(['in_person'])
        ->and($service->isAppointmentModalityEnabled('in_person'))->toBeTrue()
        ->and($service->isAppointmentModalityEnabled('video'))->toBeFalse()
        ->and($service->isAppointmentModalityEnabled('laboratory'))->toBeFalse();

    $record = SystemParameter::query()
        ->where('key', SystemParameter::KEY_FEATURE_APPOINTMENT_VIDEO_ENABLED)
        ->first();
    expect($record)->not->toBeNull()
        ->and($record?->group)->toBe(SystemParameter::GROUP_FEATURES)
        ->and($record?->value)->toBe('0');

    // Disabling all 3 modalities is rejected
    $this->actingAs($superuser)
        ->from('/dashboard/superusuario/system-parameters')
        ->patch('/dashboard/superusuario/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'feature_appointment_in_person_enabled' => false,
            'feature_appointment_video_enabled' => false,
            'feature_appointment_laboratory_enabled' => false,
        ])
        ->assertRedirect('/dashboard/superusuario/system-parameters')
        ->assertSessionHasErrors('appointment_modalities_feature');

    expect($service->getEnabledAppointmentModalities())->toBe(['in_person']);

    // New appointment & doctor directory respect the enabled modalities
    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/new-appointment?appointment_type=video')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('initialSelection.appointment_modality', 'in_person')
            ->has('availableModalities', 1)
            ->where('availableModalities.0.value', 'in_person')
            ->where('features.appointmentModalities', ['in_person'])
        );

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('filterOptions.modalities', 1)
            ->where('filterOptions.modalities.0.value', 'in_person')
        );
});

it('rejects creating an appointment with a disabled modality at validation level', function (): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);
    $patient = createSystemParametersUser('paciente');

    app(SystemParameterServiceInterface::class)->updateAppointmentModalityFeatures(
        inPersonEnabled: true,
        videoEnabled: false,
        laboratoryEnabled: false,
        actor: $superuser,
    );

    $this->actingAs($patient)
        ->from('/dashboard/paciente/new-appointment')
        ->post('/dashboard/paciente/new-appointment', [
            'appointment_modality' => 'video',
            'consultation_reason' => 'Consulta virtual desactivada',
        ])
        ->assertSessionHasErrors('appointment_modality');

    $this->actingAs($patient)
        ->from('/dashboard/paciente/new-appointment')
        ->post('/dashboard/paciente/new-appointment', [
            'appointment_modality' => 'laboratory',
            'consultation_reason' => 'Laboratorio desactivado',
        ])
        ->assertSessionHasErrors('appointment_modality');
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
            'app_name' => 'MedicAraguaney',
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
            'app_name' => 'MedicAraguaney',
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
            'app_name' => 'MedicAraguaney',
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
            'app_name' => 'MedicAraguaney Clínica',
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

it('shares default MedicAraguaney branding on authenticated pages and login', function (): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);

    $this->actingAs($superuser)
        ->get('/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.updateBranding', true)
            ->where('branding.app_name', 'MedicAraguaney')
            ->where('branding.subtitle', SystemParameter::DEFAULT_APP_SUBTITLE)
            ->where('branding.title_accent_text', SystemParameter::DEFAULT_APP_TITLE_ACCENT_TEXT)
            ->where('branding.title_primary_color', SystemParameter::DEFAULT_APP_TITLE_PRIMARY_COLOR)
            ->where('branding.title_accent_color', SystemParameter::DEFAULT_APP_TITLE_ACCENT_COLOR)
            ->where('branding.logo_variant', 'color')
            ->where('branding.logo_color_url', SystemParameter::DEFAULT_LOGO_COLOR_URL)
            ->where('branding.logo_mono_url', SystemParameter::DEFAULT_LOGO_MONO_URL)
            ->where('branding.active_logo_url', SystemParameter::DEFAULT_LOGO_COLOR_URL)
            ->where('branding.is_custom_logo_color', false)
            ->where('branding.is_custom_logo_mono', false)
        );

    auth()->logout();

    $loginResponse = $this->get('/login')->assertOk();
    expect($loginResponse->getContent())
        ->toContain('<title>MedicAraguaney</title>')
        ->toContain('/brand/medicaraguaney-logo-color.png');
});

it('allows superuser to update branding typography, colors, variant, and upload PNG and safe SVG logos', function (): void {
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);
    $colorPng = UploadedFile::fake()->image('logo-color.png', 256, 256);
    $safeSvg = UploadedFile::fake()->createWithContent(
        'logo-mono.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="24" fill="#0F7682"/></svg>',
    );

    $this->actingAs($superuser)
        ->from('/system-parameters')
        ->post('/system-parameters', [
            '_method' => 'PATCH',
            'app_name' => 'MedicAraguaney Plus',
            'app_subtitle' => '',
            'app_title_accent_text' => 'Plus',
            'app_title_primary_color' => '#075985',
            'app_title_accent_color' => '#d97706',
            'app_logo_variant' => 'mono',
            'logo_color' => $colorPng,
            'logo_mono' => $safeSvg,
        ])
        ->assertRedirect('/system-parameters');

    $service = app(SystemParameterServiceInterface::class);
    $branding = $service->getBrandingPayload();

    expect($branding['app_name'])->toBe('MedicAraguaney Plus')
        ->and($branding['subtitle'])->toBe('')
        ->and($branding['title_accent_text'])->toBe('Plus')
        ->and($branding['title_primary_color'])->toBe('#075985')
        ->and($branding['title_accent_color'])->toBe('#D97706')
        ->and($branding['logo_variant'])->toBe('mono')
        ->and($branding['is_custom_logo_color'])->toBeTrue()
        ->and($branding['is_custom_logo_mono'])->toBeTrue()
        ->and($branding['logo_color_url'])->toStartWith('/storage/branding/logo-color-')
        ->and($branding['logo_mono_url'])->toStartWith('/storage/branding/logo-mono-')
        ->and($branding['active_logo_url'])->toBe($branding['logo_mono_url']);

    $storedColorPath = (string) SystemParameter::query()->where('key', SystemParameter::KEY_APP_LOGO_COLOR_PATH)->value('value');
    $storedMonoPath = (string) SystemParameter::query()->where('key', SystemParameter::KEY_APP_LOGO_MONO_PATH)->value('value');

    Storage::disk('public')->assertExists($storedColorPath);
    Storage::disk('public')->assertExists($storedMonoPath);

    // Reset both logos back to default assets and confirm old files are deleted
    $this->actingAs($superuser)
        ->from('/system-parameters')
        ->post('/system-parameters', [
            '_method' => 'PATCH',
            'app_name' => 'MedicAraguaney Plus',
            'app_subtitle' => SystemParameter::DEFAULT_APP_SUBTITLE,
            'app_logo_variant' => 'color',
            'reset_logo_color' => '1',
            'reset_logo_mono' => '1',
        ])
        ->assertRedirect('/system-parameters');

    Storage::disk('public')->assertMissing($storedColorPath);
    Storage::disk('public')->assertMissing($storedMonoPath);

    $resetBranding = $service->getBrandingPayload();
    expect($resetBranding['is_custom_logo_color'])->toBeFalse()
        ->and($resetBranding['is_custom_logo_mono'])->toBeFalse()
        ->and($resetBranding['logo_color_url'])->toBe(SystemParameter::DEFAULT_LOGO_COLOR_URL)
        ->and($resetBranding['logo_mono_url'])->toBe(SystemParameter::DEFAULT_LOGO_MONO_URL)
        ->and($resetBranding['subtitle'])->toBe(SystemParameter::DEFAULT_APP_SUBTITLE);
});

it('rejects malicious SVG uploads and invalid logo files', function (string $filename, string $content): void {
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);
    $badFile = UploadedFile::fake()->createWithContent($filename, $content);

    $this->actingAs($superuser)
        ->from('/system-parameters')
        ->post('/system-parameters', [
            '_method' => 'PATCH',
            'app_name' => 'MedicAraguaney',
            'logo_color' => $badFile,
        ])
        ->assertRedirect('/system-parameters')
        ->assertSessionHasErrors('logo_color');

    expect(SystemParameter::query()->where('key', SystemParameter::KEY_APP_LOGO_COLOR_PATH)->exists())->toBeFalse();
})->with([
    'script tag' => ['evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'onload handler' => ['onload.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle cx="10" cy="10" r="5"/></svg>'],
    'foreignObject' => ['foreign.svg', '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><div>xss</div></foreignObject></svg>'],
    'javascript href' => ['js.svg', '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><rect width="10" height="10"/></a></svg>'],
]);

it('forbids administrator from modifying branding while allowing general app_name updates', function (): void {
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);

    $admin = createSystemParametersUser('administrador');

    $this->actingAs($admin)
        ->get('/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.update', true)
            ->where('can.updateBranding', false)
        );

    $this->actingAs($admin)
        ->patch('/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'app_subtitle' => 'Intento no autorizado',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->post('/system-parameters', [
            '_method' => 'PATCH',
            'app_name' => 'MedicAraguaney',
            'logo_color' => UploadedFile::fake()->image('admin-logo.png', 128, 128),
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->patch('/system-parameters', [
            'app_name' => 'Clínica Permitida',
        ])
        ->assertRedirect('/system-parameters');

    expect(SystemParameter::query()->where('key', SystemParameter::KEY_APP_NAME)->value('value'))->toBe('Clínica Permitida');
});

it('resolves boolean and integer parameters correctly when cache store returns numeric strings like Redis', function (): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);

    Cache::forever(SystemParameterService::CACHE_KEY_FEATURE_APPOINTMENT_IN_PERSON, '1');
    Cache::forever(SystemParameterService::CACHE_KEY_FEATURE_APPOINTMENT_VIDEO, '0');
    Cache::forever(SystemParameterService::CACHE_KEY_FEATURE_APPOINTMENT_LABORATORY, '0');
    Cache::forever(SystemParameterService::CACHE_KEY_AUTO_CONFIRM_APPOINTMENTS, '1');
    Cache::forever(SystemParameterService::CACHE_KEY_NO_SHOW_PENALTY_ENABLED, '1');
    Cache::forever(SystemParameterService::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB, '250');

    $service = app(SystemParameterServiceInterface::class);
    $parameters = $service->getGeneralParameters();

    expect($service->isAutoConfirmAppointmentsEnabled())->toBeTrue()
        ->and($service->isNoShowPenaltyEnabled())->toBeTrue()
        ->and($service->getEnabledAppointmentModalities())->toBe(['in_person'])
        ->and($service->getUserPrivateStorageQuotaMb())->toBe(250)
        ->and($parameters['feature_appointment_in_person_enabled'])->toBeTrue()
        ->and($parameters['feature_appointment_video_enabled'])->toBeFalse()
        ->and($parameters['feature_appointment_laboratory_enabled'])->toBeFalse()
        ->and($parameters['is_custom_features'])->toBeTrue()
        ->and($parameters['auto_confirm_appointments'])->toBeTrue()
        ->and($parameters['no_show_penalty_enabled'])->toBeTrue()
        ->and($parameters['user_private_storage_quota_mb'])->toBe(250);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('system_parameters/Index')
            ->where('parameters.feature_appointment_in_person_enabled', true)
            ->where('parameters.feature_appointment_video_enabled', false)
            ->where('parameters.feature_appointment_laboratory_enabled', false)
            ->where('parameters.auto_confirm_appointments', true)
            ->where('parameters.no_show_penalty_enabled', true)
            ->where('parameters.user_private_storage_quota_mb', 250)
        );

    Cache::forever(SystemParameterService::CACHE_KEY_NO_SHOW_PENALTY_ENABLED, 'invalid');
    Cache::forever(SystemParameterService::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB, 'invalid');

    expect($service->isNoShowPenaltyEnabled())->toBe(SystemParameter::DEFAULT_NO_SHOW_PENALTY_ENABLED)
        ->and($service->getUserPrivateStorageQuotaMb())->toBe(SystemParameter::DEFAULT_USER_PRIVATE_STORAGE_QUOTA_MB);
});

it('lets only superusuario toggle patient promotions and hides them from patient dashboards when disabled', function (): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG);
    $admin = createSystemParametersUser('administrador');
    $patient = createSystemParametersUser('paciente');

    PatientPromotion::query()->delete();
    PatientPromotion::query()->create([
        'title' => 'Campaña de Prueba',
        'description' => 'Chequeo preventivo general',
        'badge_label' => '15% DCTO',
        'icon' => 'heart-pulse',
        'cta_label' => 'Ver oferta',
        'cta_variant' => 'primary',
        'appointment_modality' => 'in_person',
        'terms' => 'Condiciones generales.',
        'display_order' => 1,
        'is_featured' => true,
        'is_active' => true,
    ]);

    // Defaults to enabled
    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('parameters.feature_patient_promotions_enabled', true)
            ->where('parameters.default_feature_patient_promotions_enabled', true)
            ->where('features.patientPromotionsEnabled', true)
        );

    // Administrator cannot modify this superuser-only feature
    $this->actingAs($admin)
        ->patch('/dashboard/administrador/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'feature_patient_promotions_enabled' => false,
        ])
        ->assertForbidden();

    // Superuser disables promotions without needing to send modality keys
    $this->actingAs($superuser)
        ->from('/dashboard/superusuario/system-parameters')
        ->patch('/dashboard/superusuario/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'feature_patient_promotions_enabled' => false,
        ])
        ->assertRedirect('/dashboard/superusuario/system-parameters');

    $service = app(SystemParameterServiceInterface::class);
    expect($service->isPatientPromotionsEnabled())->toBeFalse()
        ->and($service->getGeneralParameters()['is_custom_features'])->toBeTrue();

    $record = SystemParameter::query()
        ->where('key', SystemParameter::KEY_FEATURE_PATIENT_PROMOTIONS_ENABLED)
        ->first();
    expect($record)->not->toBeNull()
        ->and($record?->group)->toBe(SystemParameter::GROUP_FEATURES)
        ->and($record?->value)->toBe('0');

    // Patient dashboards receive empty promotions and disabled feature flag
    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('features.patientPromotionsEnabled', false)
            ->where('promotions', [])
        );

    $this->actingAs($patient)
        ->get('/dashboard/paciente')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('features.patientPromotionsEnabled', false)
            ->where('promotions', [])
        );

    // Re-enabling restores active promotions
    $this->actingAs($superuser)
        ->from('/dashboard/superusuario/system-parameters')
        ->patch('/dashboard/superusuario/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'feature_patient_promotions_enabled' => true,
        ])
        ->assertRedirect('/dashboard/superusuario/system-parameters');

    expect($service->isPatientPromotionsEnabled())->toBeTrue();

    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('features.patientPromotionsEnabled', true)
            ->has('promotions', 1)
            ->where('promotions.0.title', 'Campaña de Prueba')
        );
});

it('defaults doctor_can_manage_schedules to false and allows users with system-parameters.update to toggle it', function (): void {
    $this->seed(DatabaseSeeder::class);

    $service = app(SystemParameterServiceInterface::class);
    $superuser = createSystemParametersUser(Role::SUPERUSER_SLUG, ['system-parameters.read', 'system-parameters.update']);
    $admin = createSystemParametersUser('administrador', ['system-parameters.read', 'system-parameters.update']);
    $readOnly = createSystemParametersUser('enfermeria', ['system-parameters.read']);

    expect($service->isDoctorAllowedToManageSchedules())->toBeFalse();

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('parameters.doctor_can_manage_schedules', false)
            ->where('parameters.default_doctor_can_manage_schedules', false)
            ->where('parameters.is_custom_doctor_can_manage_schedules', false)
        );

    // Read-only role cannot update it
    $this->actingAs($readOnly)
        ->patch('/dashboard/enfermeria/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'doctor_can_manage_schedules' => true,
        ])
        ->assertForbidden();

    // Admin with system-parameters.update can enable it
    $this->actingAs($admin)
        ->from('/dashboard/administrador/system-parameters')
        ->patch('/dashboard/administrador/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'doctor_can_manage_schedules' => true,
        ])
        ->assertRedirect('/dashboard/administrador/system-parameters');

    expect($service->isDoctorAllowedToManageSchedules())->toBeTrue();

    $record = SystemParameter::query()
        ->where('key', SystemParameter::KEY_DOCTOR_CAN_MANAGE_SCHEDULES)
        ->first();

    expect($record)->not->toBeNull()
        ->and($record?->group)->toBe(SystemParameter::GROUP_DOCTOR)
        ->and($record?->value)->toBe('1');

    // Superuser can disable it back to default
    $this->actingAs($superuser)
        ->from('/dashboard/superusuario/system-parameters')
        ->patch('/dashboard/superusuario/system-parameters', [
            'app_name' => 'MedicAraguaney',
            'doctor_can_manage_schedules' => false,
        ])
        ->assertRedirect('/dashboard/superusuario/system-parameters');

    expect($service->isDoctorAllowedToManageSchedules())->toBeFalse();

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/system-parameters')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('parameters.doctor_can_manage_schedules', false)
            ->where('parameters.is_custom_doctor_can_manage_schedules', false)
        );
});
