<?php

use App\Enums\AssistanceArea;
use App\Enums\AssistancePosition;
use App\Enums\EmploymentType;
use App\Enums\WorkShift;
use App\Models\AssistanceStaff;
use App\Models\Module;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Notifications\AccountPasswordSetupNotification;
use App\Support\AvatarCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createAssistanceStaffSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('redirects guests away from assistance-staff', function (): void {
    $this->get('/assistance-staff')->assertRedirect('/login');
});

it('forbids users whose active role lacks assistance-staff module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'assistance-staff'],
        ['display_name' => 'Personal Asistencial']
    );

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get('/assistance-staff')
        ->assertForbidden();
});

it('enforces granular policy permissions for read-only roles on assistance-staff', function (): void {
    $module = Module::query()->firstOrCreate(
        ['name' => 'assistance-staff'],
        ['display_name' => 'Personal Asistencial']
    );

    $readPermission = Permission::query()->firstOrCreate(
        ['slug' => 'assistance-staff.read'],
        ['name' => 'View', 'module' => 'assistance-staff']
    );

    $role = Role::query()->firstOrCreate(
        ['slug' => 'asistencial'],
        ['name' => 'Asistencial']
    );

    DB::table('roles_modules')->insertOrIgnore([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('roles_modules_permissions')->insertOrIgnore([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'permission_id' => $readPermission->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $staff = AssistanceStaff::factory()->create();

    $this->actingAs($user)->get('/assistance-staff')->assertOk();
    $this->actingAs($user)->post('/assistance-staff', [])->assertForbidden();
    $this->actingAs($user)->patch("/assistance-staff/{$staff->id}", [])->assertForbidden();
    $this->actingAs($user)->patch("/assistance-staff/{$staff->id}/toggle-active")->assertForbidden();
    $this->actingAs($user)->delete("/assistance-staff/{$staff->id}")->assertForbidden();
});

it('creates a new assistance staff account with photo, location, operational fields, and live checks', function (): void {
    Storage::fake('public');
    Notification::fake();

    $admin = createAssistanceStaffSuperuser();

    $state = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $municipality = Municipality::factory()->create(['name' => 'Chacao', 'state_id' => $state->id, 'is_active' => true]);
    $parish = Parish::factory()->forMunicipality($municipality)->create(['name' => 'Chacao', 'is_active' => true]);

    $photo = UploadedFile::fake()->image('staff.jpg', 512, 512);

    $this->actingAs($admin)
        ->post('/assistance-staff', [
            'email' => 'pa.andres@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Andrés Felipe',
            'last_name' => 'Navarro Ruiz',
            'nacionality' => 'V',
            'dni' => '21888999',
            'birth_date' => '1992-04-11',
            'gender' => 'M',
            'phone_mobile' => '04148889900',
            'phone_landline' => '02124445566',
            'state_id' => $state->id,
            'municipality_id' => $municipality->id,
            'parish_id' => $parish->id,
            'address' => 'Av. Francisco de Miranda, Piso 2',
            'employee_code' => 'PA-00142',
            'position' => AssistancePosition::AdmissionReception->value,
            'service_area' => AssistanceArea::ReceptionAdmission->value,
            'shift' => WorkShift::Morning->value,
            'employment_type' => EmploymentType::Permanent->value,
            'hire_date' => '2023-03-01',
            'workstation' => 'Taquilla 2 - Planta Baja',
            'internal_extension' => 'Ext. 204',
            'supervisor_name' => 'Lic. Roberto Méndez',
            'has_biosecurity_training' => true,
            'emergency_contact_name' => 'María Navarro',
            'emergency_contact_phone' => '04123334455',
            'operational_notes' => 'Manejo de facturación y seguros privados.',
            'is_active' => true,
            'photo' => $photo,
        ])
        ->assertRedirect('/assistance-staff');

    $staff = AssistanceStaff::query()
        ->with(['user.roles', 'user.usersProfile'])
        ->where('employee_code', 'PA-00142')
        ->firstOrFail();

    $profile = $staff->user->usersProfile->first();

    expect($staff->user->name)->toBe('Andrés Felipe Navarro Ruiz')
        ->and($staff->user->email)->toBe('pa.andres@medicalapp.com')
        ->and($staff->user->roles->pluck('slug')->all())->toContain('asistencial')
        ->and($staff->user->hasDomainRecordForRole('asistencial'))->toBeTrue()
        ->and($profile)->not->toBeNull()
        ->and($profile->parish_id)->toBe($parish->id)
        ->and($profile->photo_path)->not->toBeNull()
        ->and($staff->position)->toBe(AssistancePosition::AdmissionReception)
        ->and($staff->service_area)->toBe(AssistanceArea::ReceptionAdmission)
        ->and($staff->shift)->toBe(WorkShift::Morning)
        ->and($staff->employment_type)->toBe(EmploymentType::Permanent)
        ->and($staff->hire_date?->toDateString())->toBe('2023-03-01')
        ->and($staff->workstation)->toBe('Taquilla 2 - Planta Baja')
        ->and($staff->internal_extension)->toBe('Ext. 204')
        ->and($staff->supervisor_name)->toBe('Lic. Roberto Méndez')
        ->and($staff->has_biosecurity_training)->toBeTrue();

    Storage::disk('public')->assertExists($profile->photo_path);
    Notification::assertSentTo($staff->user, AccountPasswordSetupNotification::class);

    // Real-time check endpoints
    $this->actingAs($admin)
        ->getJson('/assistance-staff/check-email?email=pa.andres@medicalapp.com')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson("/assistance-staff/check-email?email=pa.andres@medicalapp.com&ignore_user_id={$staff->user_id}")
        ->assertOk()
        ->assertJson(['exists' => false]);

    $this->actingAs($admin)
        ->getJson('/assistance-staff/check-dni?dni=21888999')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson('/assistance-staff/check-code?employee_code=PA-00142')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson("/assistance-staff/check-code?employee_code=PA-00142&ignore_staff_id={$staff->id}")
        ->assertOk()
        ->assertJson(['exists' => false]);
});

it('links an existing user, filters, edits, updates, removes photo, toggles active, and soft-deletes', function (): void {
    Storage::fake('public');
    Notification::fake();

    $admin = createAssistanceStaffSuperuser();

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $existingUser = User::factory()->create([
        'name' => 'Javier Soto',
        'email' => 'javier.soto@medicalapp.com',
    ]);
    $existingUser->roles()->sync([$patientRole->id]);

    $this->actingAs($admin)
        ->post('/assistance-staff', [
            'existing_user_id' => $existingUser->id,
            'email' => 'javier.soto@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Javier',
            'last_name' => 'Soto',
            'nacionality' => 'V',
            'dni' => '19555666',
            'birth_date' => '1989-09-14',
            'gender' => 'M',
            'phone_mobile' => '04141112233',
            'employee_code' => 'PA-00201',
            'position' => AssistancePosition::OrderlyTransport->value,
            'service_area' => AssistanceArea::Emergency->value,
            'shift' => WorkShift::Night->value,
            'employment_type' => EmploymentType::Contract->value,
            'hire_date' => '2024-02-10',
            'workstation' => 'Central de Camilleros',
            'internal_extension' => 'Ext. 108',
            'has_biosecurity_training' => false,
            'photo' => UploadedFile::fake()->image('javier.jpg', 512, 512),
        ])
        ->assertRedirect('/assistance-staff');

    Notification::assertNotSentTo($existingUser, AccountPasswordSetupNotification::class);

    expect($existingUser->fresh()->roles->pluck('slug')->all())
        ->toContain('paciente')
        ->toContain('asistencial');

    $staff = AssistanceStaff::query()->with('user.usersProfile')->where('user_id', $existingUser->id)->firstOrFail();
    $initialPhotoPath = $staff->user->usersProfile->first()->photo_path;
    expect($initialPhotoPath)->not->toBeNull();
    Storage::disk('public')->assertExists($initialPhotoPath);

    // Filter by position, area, shift, and search
    $this->actingAs($admin)
        ->get('/assistance-staff?position=orderly_transport&service_area=emergency&shift=night&search=Ext. 108')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('assistance_staff/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $staff->id)
            ->where('items.data.0.internalExtension', 'Ext. 108')
        );

    // Edit route loads item + options
    $this->actingAs($admin)
        ->get("/assistance-staff/{$staff->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('assistance_staff/Index')
            ->where('item.id', $staff->id)
            ->has('availablePositions')
            ->has('availableServiceAreas')
            ->has('availableEmploymentTypes')
            ->has('availableAvatars', 10)
        );

    // Update operational fields and remove photo
    $this->actingAs($admin)
        ->patch("/assistance-staff/{$staff->id}", [
            'email' => 'javier.soto@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Javier Antonio',
            'last_name' => 'Soto',
            'nacionality' => 'V',
            'dni' => '19555666',
            'birth_date' => '1989-09-14',
            'gender' => 'M',
            'phone_mobile' => '04141112233',
            'employee_code' => 'PA-00201',
            'position' => AssistancePosition::ServiceCoordination->value,
            'service_area' => AssistanceArea::GeneralLogistics->value,
            'shift' => WorkShift::Rotating->value,
            'employment_type' => EmploymentType::Permanent->value,
            'hire_date' => '2024-02-01',
            'workstation' => 'Oficina de Logística Piso 1',
            'internal_extension' => 'Ext. 112',
            'supervisor_name' => 'Ing. Carla Díaz',
            'has_biosecurity_training' => true,
            'is_active' => true,
            'remove_photo' => true,
        ])
        ->assertRedirect('/assistance-staff');

    $staff->refresh()->load('user.usersProfile');
    expect($staff->user->name)->toBe('Javier Antonio Soto')
        ->and($staff->position)->toBe(AssistancePosition::ServiceCoordination)
        ->and($staff->internal_extension)->toBe('Ext. 112')
        ->and($staff->has_biosecurity_training)->toBeTrue()
        ->and($staff->user->usersProfile->first()->photo_path)->toBeNull();

    Storage::disk('public')->assertMissing($initialPhotoPath);

    // Toggle active preserves filter query
    $this->actingAs($admin)
        ->from('/assistance-staff?status=all')
        ->patch("/assistance-staff/{$staff->id}/toggle-active")
        ->assertRedirect('/assistance-staff?status=all');

    expect($staff->fresh()->is_active)->toBeFalse();

    // Soft-delete preserves User account
    $this->actingAs($admin)
        ->delete("/assistance-staff/{$staff->id}")
        ->assertRedirect('/assistance-staff');

    $this->assertSoftDeleted('assistance_staff', ['id' => $staff->id]);
    $this->assertDatabaseHas('users', ['id' => $existingUser->id]);
});

it('looks up existing users by email and supports the 10 assistance-staff SVG avatars', function (): void {
    Notification::fake();

    $admin = createAssistanceStaffSuperuser();

    foreach (AvatarCatalog::optionsFor('assistance-staff') as $preset) {
        expect(file_exists(public_path($preset['path'])))->toBeTrue();
    }

    $availableUser = User::factory()->create([
        'name' => 'Gaby León',
        'email' => 'gaby.leon@medicalapp.com',
    ]);

    $alreadyStaffUser = User::factory()->create([
        'name' => 'Luis Peña',
        'email' => 'luis.pena@medicalapp.com',
    ]);
    AssistanceStaff::factory()->create(['user_id' => $alreadyStaffUser->id]);

    $this->actingAs($admin)
        ->getJson('/assistance-staff/lookup-user?email=GABY.LEON@medicalapp.com')
        ->assertOk()
        ->assertJson(['status' => 'available', 'user' => ['id' => $availableUser->id]]);

    $this->actingAs($admin)
        ->getJson('/assistance-staff/lookup-user?email=luis.pena@medicalapp.com')
        ->assertOk()
        ->assertJson(['status' => 'already_staff', 'user' => ['id' => $alreadyStaffUser->id]]);

    $this->actingAs($admin)
        ->getJson('/assistance-staff/lookup-user?email=nadie@medicalapp.com')
        ->assertOk()
        ->assertJson(['status' => 'not_found', 'user' => null]);

    $basePayload = [
        'email' => 'pa.avatar@medicalapp.com',
        'status' => 'active',
        'first_name' => 'Paula',
        'last_name' => 'Romero',
        'nacionality' => 'V',
        'dni' => '25444333',
        'birth_date' => '1996-02-19',
        'gender' => 'F',
        'phone_mobile' => '04241234567',
        'employee_code' => 'PA-00555',
        'position' => AssistancePosition::PharmacyAssistant->value,
    ];

    // Rejects doctor preset
    $this->actingAs($admin)
        ->post('/assistance-staff', [
            ...$basePayload,
            'avatar_preset' => 'avatars/doctors/doctor-01.svg',
        ])
        ->assertSessionHasErrors('avatar_preset');

    // Accepts assistance-staff preset
    $this->actingAs($admin)
        ->post('/assistance-staff', [
            ...$basePayload,
            'avatar_preset' => 'avatars/assistance-staff/staff-05.svg',
        ])
        ->assertRedirect('/assistance-staff');

    $staff = AssistanceStaff::query()->with('user.usersProfile')->where('employee_code', 'PA-00555')->firstOrFail();
    $profile = $staff->user->usersProfile->first();

    expect($profile->photo_path)->toBe('avatars/assistance-staff/staff-05.svg')
        ->and($profile->photo_url)->toBe('/avatars/assistance-staff/staff-05.svg');
});
