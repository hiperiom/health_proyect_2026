<?php

use App\Enums\NursingArea;
use App\Enums\NursingLevel;
use App\Enums\WorkShift;
use App\Models\Module;
use App\Models\Municipality;
use App\Models\Nurse;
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

function createNurseSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('redirects guests away from nurses', function (): void {
    $this->get('/nurses')->assertRedirect('/login');
});

it('forbids users whose active role lacks nurses module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'nurses'],
        ['display_name' => 'Enfermería']
    );

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get('/nurses')
        ->assertForbidden();
});

it('enforces granular policy permissions for read-only roles on nurses', function (): void {
    $module = Module::query()->firstOrCreate(
        ['name' => 'nurses'],
        ['display_name' => 'Enfermería']
    );

    $readPermission = Permission::query()->firstOrCreate(
        ['slug' => 'nurses.read'],
        ['name' => 'View', 'module' => 'nurses']
    );

    $role = Role::query()->firstOrCreate(
        ['slug' => 'asistencial'],
        ['name' => 'Personal Asistencial']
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

    $nurse = Nurse::factory()->create();

    $this->actingAs($user)->get('/nurses')->assertOk();
    $this->actingAs($user)->post('/nurses', [])->assertForbidden();
    $this->actingAs($user)->patch("/nurses/{$nurse->id}", [])->assertForbidden();
    $this->actingAs($user)->patch("/nurses/{$nurse->id}/toggle-active")->assertForbidden();
    $this->actingAs($user)->delete("/nurses/{$nurse->id}")->assertForbidden();
});

it('creates a new nurse account with photo, location, operational fields, and live availability checks', function (): void {
    Storage::fake('public');
    Notification::fake();

    $admin = createNurseSuperuser();

    $state = State::factory()->create(['name' => 'Carabobo', 'is_active' => true]);
    $municipality = Municipality::factory()->create(['name' => 'Valencia', 'state_id' => $state->id, 'is_active' => true]);
    $parish = Parish::factory()->forMunicipality($municipality)->create(['name' => 'San José', 'is_active' => true]);

    $photo = UploadedFile::fake()->image('nurse.jpg', 512, 512);

    $this->actingAs($admin)
        ->post('/nurses', [
            'email' => 'enf.carmen@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Carmen Sofía',
            'last_name' => 'Morales Pérez',
            'nacionality' => 'V',
            'dni' => '20345678',
            'birth_date' => '1991-07-18',
            'gender' => 'F',
            'phone_mobile' => '04145559988',
            'phone_landline' => '02418223344',
            'state_id' => $state->id,
            'municipality_id' => $municipality->id,
            'parish_id' => $parish->id,
            'address' => 'Urb. El Viñedo, Calle 140',
            'license_number' => 'CE-784512',
            'nursing_level' => NursingLevel::Bachelor->value,
            'service_area' => NursingArea::Icu->value,
            'shift' => WorkShift::Night->value,
            'hire_date' => '2022-05-01',
            'has_bls_certification' => true,
            'emergency_contact_name' => 'Luis Morales',
            'emergency_contact_phone' => '04127778899',
            'shift_notes' => 'Disponible para cobertura de UCI fines de semana.',
            'is_active' => true,
            'photo' => $photo,
        ])
        ->assertRedirect('/nurses');

    $nurse = Nurse::query()
        ->with(['user.roles', 'user.usersProfile'])
        ->where('license_number', 'CE-784512')
        ->firstOrFail();

    $profile = $nurse->user->usersProfile->first();

    expect($nurse->user->name)->toBe('Carmen Sofía Morales Pérez')
        ->and($nurse->user->email)->toBe('enf.carmen@medicalapp.com')
        ->and($nurse->user->roles->pluck('slug')->all())->toContain('enfermeria')
        ->and($nurse->user->hasDomainRecordForRole('enfermeria'))->toBeTrue()
        ->and($profile)->not->toBeNull()
        ->and($profile->parish_id)->toBe($parish->id)
        ->and($profile->photo_path)->not->toBeNull()
        ->and($nurse->nursing_level)->toBe(NursingLevel::Bachelor)
        ->and($nurse->service_area)->toBe(NursingArea::Icu)
        ->and($nurse->shift)->toBe(WorkShift::Night)
        ->and($nurse->hire_date?->toDateString())->toBe('2022-05-01')
        ->and($nurse->has_bls_certification)->toBeTrue()
        ->and($nurse->emergency_contact_name)->toBe('Luis Morales')
        ->and($nurse->emergency_contact_phone)->toBe('04127778899')
        ->and($nurse->shift_notes)->toBe('Disponible para cobertura de UCI fines de semana.');

    Storage::disk('public')->assertExists($profile->photo_path);
    Notification::assertSentTo($nurse->user, AccountPasswordSetupNotification::class);

    // Real-time check endpoints
    $this->actingAs($admin)
        ->getJson('/nurses/check-email?email=enf.carmen@medicalapp.com')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson("/nurses/check-email?email=enf.carmen@medicalapp.com&ignore_user_id={$nurse->user_id}")
        ->assertOk()
        ->assertJson(['exists' => false]);

    $this->actingAs($admin)
        ->getJson('/nurses/check-dni?dni=20345678')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson('/nurses/check-license?license_number=CE-784512')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson("/nurses/check-license?license_number=CE-784512&ignore_nurse_id={$nurse->id}")
        ->assertOk()
        ->assertJson(['exists' => false]);
});

it('links an existing user as a nurse, filters, edits, updates, removes photo, toggles active, and soft-deletes', function (): void {
    Storage::fake('public');
    Notification::fake();

    $admin = createNurseSuperuser();

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $existingUser = User::factory()->create([
        'name' => 'Daniela Torres',
        'email' => 'daniela.torres@medicalapp.com',
    ]);
    $existingUser->roles()->sync([$patientRole->id]);

    $this->actingAs($admin)
        ->post('/nurses', [
            'existing_user_id' => $existingUser->id,
            'email' => 'daniela.torres@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Daniela',
            'last_name' => 'Torres',
            'nacionality' => 'V',
            'dni' => '22444555',
            'birth_date' => '1994-11-03',
            'gender' => 'F',
            'phone_mobile' => '04141112233',
            'license_number' => 'CE-332211',
            'nursing_level' => NursingLevel::Tsu->value,
            'service_area' => NursingArea::Emergency->value,
            'shift' => WorkShift::Morning->value,
            'hire_date' => '2023-02-15',
            'has_bls_certification' => false,
            'photo' => UploadedFile::fake()->image('daniela.jpg', 512, 512),
        ])
        ->assertRedirect('/nurses');

    // No password setup email sent when linking an existing user
    Notification::assertNotSentTo($existingUser, AccountPasswordSetupNotification::class);

    expect($existingUser->fresh()->roles->pluck('slug')->all())
        ->toContain('paciente')
        ->toContain('enfermeria');

    // Linking the same user twice fails validation
    $this->actingAs($admin)
        ->post('/nurses', [
            'existing_user_id' => $existingUser->id,
            'email' => 'daniela.torres@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Daniela',
            'last_name' => 'Torres',
            'nacionality' => 'V',
            'dni' => '22444555',
            'birth_date' => '1994-11-03',
            'gender' => 'F',
            'phone_mobile' => '04141112233',
            'nursing_level' => NursingLevel::Tsu->value,
        ])
        ->assertSessionHasErrors('existing_user_id');

    $nurse = Nurse::query()->with('user.usersProfile')->where('user_id', $existingUser->id)->firstOrFail();
    $initialPhotoPath = $nurse->user->usersProfile->first()->photo_path;
    expect($initialPhotoPath)->not->toBeNull();
    Storage::disk('public')->assertExists($initialPhotoPath);

    // Filter by level, service_area, shift, and search
    $this->actingAs($admin)
        ->get('/nurses?nursing_level=tsu&service_area=emergency&shift=morning&search=CE-332211')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nurses/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $nurse->id)
            ->where('items.data.0.nursingLevel', 'tsu')
            ->where('items.data.0.serviceArea', 'emergency')
            ->where('items.data.0.shift', 'morning')
            ->where('items.data.0.hireDate', '2023-02-15')
        );

    // Edit route loads item + options
    $this->actingAs($admin)
        ->get("/nurses/{$nurse->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nurses/Index')
            ->where('item.id', $nurse->id)
            ->where('item.hireDate', '2023-02-15')
            ->has('availableNursingLevels')
            ->has('availableServiceAreas')
            ->has('availableShifts')
            ->has('availableStates')
            ->has('availableParishes')
        );

    // Update operational fields and remove photo
    $this->actingAs($admin)
        ->patch("/nurses/{$nurse->id}", [
            'email' => 'daniela.torres@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Daniela Alejandra',
            'last_name' => 'Torres',
            'nacionality' => 'V',
            'dni' => '22444555',
            'birth_date' => '1994-11-03',
            'gender' => 'F',
            'phone_mobile' => '04141112233',
            'license_number' => 'CE-332211',
            'nursing_level' => NursingLevel::Specialist->value,
            'service_area' => NursingArea::OperatingRoom->value,
            'shift' => WorkShift::Rotating->value,
            'hire_date' => '2023-01-10',
            'has_bls_certification' => true,
            'emergency_contact_name' => 'María Torres',
            'emergency_contact_phone' => '04169990011',
            'shift_notes' => 'Instrumentista de quirófano.',
            'is_active' => true,
            'remove_photo' => true,
        ])
        ->assertRedirect('/nurses');

    $nurse->refresh()->load('user.usersProfile');
    expect($nurse->user->name)->toBe('Daniela Alejandra Torres')
        ->and($nurse->nursing_level)->toBe(NursingLevel::Specialist)
        ->and($nurse->service_area)->toBe(NursingArea::OperatingRoom)
        ->and($nurse->shift)->toBe(WorkShift::Rotating)
        ->and($nurse->hire_date?->toDateString())->toBe('2023-01-10')
        ->and($nurse->has_bls_certification)->toBeTrue()
        ->and($nurse->user->usersProfile->first()->photo_path)->toBeNull();

    Storage::disk('public')->assertMissing($initialPhotoPath);

    // Toggle active preserves filter query via back()
    $this->actingAs($admin)
        ->from('/nurses?status=all')
        ->patch("/nurses/{$nurse->id}/toggle-active")
        ->assertRedirect('/nurses?status=all');

    expect($nurse->fresh()->is_active)->toBeFalse();

    // Filter by inactive finds it
    $this->actingAs($admin)
        ->get('/nurses?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nurses/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $nurse->id)
            ->where('items.data.0.isActive', false)
        );

    // Soft-delete preserves User account
    $this->actingAs($admin)
        ->delete("/nurses/{$nurse->id}")
        ->assertRedirect('/nurses');

    $this->assertSoftDeleted('nurses', ['id' => $nurse->id]);
    $this->assertDatabaseHas('users', ['id' => $existingUser->id]);
});

it('looks up existing users by email for nurse linking with available, already_nurse, and not_found statuses', function (): void {
    $admin = createNurseSuperuser();

    $availableUser = User::factory()->create([
        'name' => 'Valeria Campos',
        'email' => 'valeria.campos@medicalapp.com',
    ]);

    $alreadyNurseUser = User::factory()->create([
        'name' => 'Enf. Pedro Silva',
        'email' => 'pedro.silva@medicalapp.com',
    ]);
    Nurse::factory()->create(['user_id' => $alreadyNurseUser->id]);

    $this->actingAs($admin)
        ->getJson('/nurses/lookup-user?email=VALERIA.CAMPOS@medicalapp.com')
        ->assertOk()
        ->assertJson([
            'status' => 'available',
            'user' => [
                'id' => $availableUser->id,
                'name' => 'Valeria Campos',
                'email' => 'valeria.campos@medicalapp.com',
            ],
        ]);

    $this->actingAs($admin)
        ->getJson('/nurses/lookup-user?email=pedro.silva@medicalapp.com')
        ->assertOk()
        ->assertJson([
            'status' => 'already_nurse',
            'user' => [
                'id' => $alreadyNurseUser->id,
                'email' => 'pedro.silva@medicalapp.com',
            ],
        ]);

    $this->actingAs($admin)
        ->getJson('/nurses/lookup-user?email=desconocido@medicalapp.com')
        ->assertOk()
        ->assertJson([
            'status' => 'not_found',
            'user' => null,
        ]);
});

it('supports selecting one of the 10 nurse SVG avatar presets instead of uploading a photo', function (): void {
    Notification::fake();

    $admin = createNurseSuperuser();

    $this->actingAs($admin)
        ->get('/nurses')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nurses/Index')
            ->has('availableAvatars', 10)
        );

    foreach (AvatarCatalog::optionsFor('nurse') as $preset) {
        expect(file_exists(public_path($preset['path'])))->toBeTrue();
    }

    $basePayload = [
        'email' => 'enf.avatar@medicalapp.com',
        'status' => 'active',
        'first_name' => 'Lucía',
        'last_name' => 'Herrera',
        'nacionality' => 'V',
        'dni' => '23666777',
        'birth_date' => '1993-05-22',
        'gender' => 'F',
        'phone_mobile' => '04124445566',
        'license_number' => 'CE-991122',
        'nursing_level' => NursingLevel::Bachelor->value,
    ];

    // Rejects doctor preset on nurse endpoint
    $this->actingAs($admin)
        ->post('/nurses', [
            ...$basePayload,
            'avatar_preset' => 'avatars/doctors/doctor-01.svg',
        ])
        ->assertSessionHasErrors('avatar_preset');

    // Accepts valid nurse preset
    $this->actingAs($admin)
        ->post('/nurses', [
            ...$basePayload,
            'avatar_preset' => 'avatars/nurses/nurse-03.svg',
        ])
        ->assertRedirect('/nurses');

    $nurse = Nurse::query()->with('user.usersProfile')->where('license_number', 'CE-991122')->firstOrFail();
    $profile = $nurse->user->usersProfile->first();

    expect($profile->photo_path)->toBe('avatars/nurses/nurse-03.svg')
        ->and($profile->photo_url)->toBe('/avatars/nurses/nurse-03.svg');

    // Switch to another preset on update
    $this->actingAs($admin)
        ->patch("/nurses/{$nurse->id}", [
            ...$basePayload,
            'avatar_preset' => 'avatars/nurses/nurse-07.svg',
        ])
        ->assertRedirect('/nurses');

    $profile->refresh();
    expect($profile->photo_path)->toBe('avatars/nurses/nurse-07.svg')
        ->and($profile->photo_url)->toBe('/avatars/nurses/nurse-07.svg');

    // Remove preset on update without touching public SVG files
    $this->actingAs($admin)
        ->patch("/nurses/{$nurse->id}", [
            ...$basePayload,
            'remove_photo' => true,
        ])
        ->assertRedirect('/nurses');

    expect($profile->fresh()->photo_path)->toBeNull()
        ->and(file_exists(public_path('avatars/nurses/nurse-07.svg')))->toBeTrue();
});
