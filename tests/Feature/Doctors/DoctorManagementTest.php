<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\ModuleType;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Models\DoctorBranchSpecialty;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Notifications\AccountPasswordSetupNotification;
use App\Support\AvatarCatalog;
use Carbon\CarbonImmutable;
use Database\Seeders\DoctorSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createDoctorSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('redirects guests away from doctors', function (): void {
    $this->get('/doctors')->assertRedirect('/login');
});

it('forbids users whose active role lacks doctors module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'doctors'],
        ['display_name' => 'Doctores']
    );

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get('/doctors')
        ->assertForbidden();
});

it('enforces granular policy permissions for read-only roles on doctors', function (): void {
    $module = Module::query()->firstOrCreate(
        ['name' => 'doctors'],
        ['display_name' => 'Doctores']
    );

    $readPermission = Permission::query()->firstOrCreate(
        ['slug' => 'doctors.read'],
        ['name' => 'View', 'module' => 'doctors']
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

    $doctor = Doctor::factory()->create();

    $this->actingAs($user)->get('/doctors')->assertOk();
    $this->actingAs($user)->post('/doctors', [])->assertForbidden();
    $this->actingAs($user)->patch("/doctors/{$doctor->id}", [])->assertForbidden();
    $this->actingAs($user)->patch("/doctors/{$doctor->id}/toggle-active")->assertForbidden();
    $this->actingAs($user)->delete("/doctors/{$doctor->id}")->assertForbidden();
});

function createTestFacility(): array
{
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create([
        'health_center_id' => $center->id,
        'is_active' => true,
    ]);

    return [$center, $branch];
}

it('creates a new doctor account with photo, signature, location, specialties, and structured titles', function (): void {
    Storage::fake('public');
    Notification::fake();

    $admin = createDoctorSuperuser();
    [$center, $branch] = createTestFacility();

    $state = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $municipality = Municipality::factory()->create(['name' => 'Chacao', 'state_id' => $state->id, 'is_active' => true]);
    $parish = Parish::factory()->forMunicipality($municipality)->create(['name' => 'Chacao Centro', 'is_active' => true]);

    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $internal = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna']);

    $photo = UploadedFile::fake()->image('doctor.jpg', 512, 512);
    $signature = UploadedFile::fake()->image('signature.png', 600, 200);

    $this->actingAs($admin)
        ->post('/doctors', [
            'email' => 'dra.maria@medicalapp.com',
            'status' => 'active',
            'first_name' => 'María Elena',
            'last_name' => 'González',
            'nacionality' => 'V',
            'dni' => '18456789',
            'birth_date' => '1986-04-12',
            'gender' => 'F',
            'phone_mobile' => '04141234567',
            'phone_landline' => '02129876543',
            'state_id' => $state->id,
            'municipality_id' => $municipality->id,
            'parish_id' => $parish->id,
            'address' => 'Av. Francisco de Miranda, Torre Clínica',
            'license_number' => 'MPPS-901234',
            'hire_date' => '2018-03-15',
            'bio' => 'Cardióloga clínica con 12 años de experiencia en cuidados coronarios.',
            'is_active' => true,
            'specialty_ids' => [$cardiology->id, $internal->id],
            'health_center_ids' => [$center->id],
            'ambulatory_ids' => [$branch->id],
            'branch_specialties' => [
                $branch->id => [$cardiology->id, $internal->id],
            ],
            'titles' => [
                [
                    'title' => 'Médico Cirujano',
                    'institution' => 'UCV',
                    'year' => 2011,
                    'is_verified' => true,
                ],
                [
                    'title' => 'Especialista en Cardiología',
                    'institution' => 'Hospital Universitario de Caracas',
                    'year' => 2015,
                    'is_verified' => false,
                ],
            ],
            'photo' => $photo,
            'signature' => $signature,
        ])
        ->assertRedirect('/doctors');

    $doctor = Doctor::query()
        ->with(['user.roles', 'user.usersProfile', 'specialties', 'titles'])
        ->where('license_number', 'MPPS-901234')
        ->firstOrFail();

    $profile = $doctor->user->usersProfile->first();

    expect($doctor->user->name)->toBe('María Elena González')
        ->and($doctor->user->email)->toBe('dra.maria@medicalapp.com')
        ->and($doctor->user->roles->pluck('slug')->all())->toContain('doctor')
        ->and($doctor->user->hasDomainRecordForRole('doctor'))->toBeTrue()
        ->and($profile)->not->toBeNull()
        ->and($profile->parish_id)->toBe($parish->id)
        ->and($profile->photo_path)->not->toBeNull()
        ->and($doctor->signature_path)->not->toBeNull()
        ->and($doctor->hire_date?->toDateString())->toBe('2018-03-15')
        ->and($doctor->specialties->pluck('id')->all())->toEqualCanonicalizing([$cardiology->id, $internal->id])
        ->and($doctor->titles)->toHaveCount(2)
        ->and($doctor->titles[0]->title)->toBe('Médico Cirujano')
        ->and($doctor->titles[0]->is_verified)->toBeTrue()
        ->and($doctor->titles[1]->is_verified)->toBeFalse();

    Storage::disk('public')->assertExists($profile->photo_path);
    Storage::disk('public')->assertExists($doctor->signature_path);
    Notification::assertSentTo($doctor->user, AccountPasswordSetupNotification::class);

    // Real-time check endpoints detect existing values and respect ignore IDs
    $this->actingAs($admin)
        ->getJson('/doctors/check-email?email=dra.maria@medicalapp.com')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson("/doctors/check-email?email=dra.maria@medicalapp.com&ignore_user_id={$doctor->user_id}")
        ->assertOk()
        ->assertJson(['exists' => false]);

    $this->actingAs($admin)
        ->getJson('/doctors/check-dni?dni=18456789')
        ->assertOk()
        ->assertJson(['exists' => true]);

    $this->actingAs($admin)
        ->getJson('/doctors/check-license?license_number=MPPS-901234')
        ->assertOk()
        ->assertJson(['exists' => true]);
});

it('links an existing user to a doctor profile, filters, edits, updates, toggles active, and soft-deletes', function (): void {
    Storage::fake('public');
    Notification::fake();

    $admin = createDoctorSuperuser();

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $existingUser = User::factory()->create([
        'name' => 'Carlos Méndez',
        'email' => 'carlos.mendez@medicalapp.com',
    ]);
    $existingUser->roles()->sync([$patientRole->id]);

    $pediatrics = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);
    $neurology = MedicalSpecialty::factory()->create(['name' => 'Neurología']);
    [$center, $branch] = createTestFacility();

    $this->actingAs($admin)
        ->post('/doctors', [
            'existing_user_id' => $existingUser->id,
            'email' => 'carlos.mendez@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Carlos',
            'last_name' => 'Méndez',
            'nacionality' => 'V',
            'dni' => '15222333',
            'birth_date' => '1982-08-20',
            'gender' => 'M',
            'phone_mobile' => '04125556677',
            'license_number' => 'MPPS-777888',
            'hire_date' => '2020-01-10',
            'bio' => 'Pediatra general.',
            'specialty_ids' => json_encode([$pediatrics->id]),
            'health_center_ids' => json_encode([$center->id]),
            'ambulatory_ids' => json_encode([$branch->id]),
            'titles' => json_encode([
                ['title' => 'Médico Cirujano', 'institution' => 'ULA', 'year' => 2008, 'is_verified' => true],
            ]),
        ])
        ->assertRedirect('/doctors');

    // No password setup email sent when linking an existing user
    Notification::assertNotSentTo($existingUser, AccountPasswordSetupNotification::class);

    // Existing user keeps previous role and gains doctor role
    expect($existingUser->fresh()->roles->pluck('slug')->all())
        ->toContain('paciente')
        ->toContain('doctor');

    // Linking the same user a second time fails validation
    $this->actingAs($admin)
        ->post('/doctors', [
            'existing_user_id' => $existingUser->id,
            'email' => 'carlos.mendez@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Carlos',
            'last_name' => 'Méndez',
            'nacionality' => 'V',
            'dni' => '15222333',
            'birth_date' => '1982-08-20',
            'gender' => 'M',
            'phone_mobile' => '04125556677',
            'specialty_ids' => [$pediatrics->id],
            'health_center_ids' => [$center->id],
            'ambulatory_ids' => [$branch->id],
        ])
        ->assertSessionHasErrors('existing_user_id');

    $doctor = Doctor::query()->where('user_id', $existingUser->id)->firstOrFail();

    // Filter by specialty and search
    $this->actingAs($admin)
        ->get("/doctors?specialty_id={$pediatrics->id}&search=MPPS-777888")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctors/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
            ->where('items.data.0.titlesCount', 1)
            ->where('items.data.0.verifiedTitlesCount', 1)
        );

    // Edit route loads item + items
    $this->actingAs($admin)
        ->get("/doctors/{$doctor->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctors/Index')
            ->where('item.id', $doctor->id)
            ->where('item.hireDate', '2020-01-10')
            ->has('availableSpecialties')
            ->has('availableStates')
            ->has('availableParishes')
        );

    // Update doctor specialties, titles, and signature
    $this->actingAs($admin)
        ->patch("/doctors/{$doctor->id}", [
            'email' => 'carlos.mendez@medicalapp.com',
            'status' => 'active',
            'first_name' => 'Carlos Alberto',
            'last_name' => 'Méndez',
            'nacionality' => 'V',
            'dni' => '15222333',
            'birth_date' => '1982-08-20',
            'gender' => 'M',
            'phone_mobile' => '04125556677',
            'license_number' => 'MPPS-777888',
            'hire_date' => '2019-09-01',
            'bio' => 'Pediatra y neurólogo infantil.',
            'is_active' => true,
            'specialty_ids' => [$pediatrics->id, $neurology->id],
            'health_center_ids' => [$center->id],
            'ambulatory_ids' => [$branch->id],
            'branch_specialties' => [
                $branch->id => [$pediatrics->id, $neurology->id],
            ],
            'titles' => [
                ['title' => 'Médico Cirujano', 'institution' => 'ULA', 'year' => 2008, 'is_verified' => true],
                ['title' => 'Neurología Pediátrica', 'institution' => 'UCV', 'year' => 2014, 'is_verified' => true],
            ],
            'signature' => UploadedFile::fake()->image('sig-new.png', 600, 200),
        ])
        ->assertRedirect('/doctors');

    $doctor->refresh()->load(['user', 'specialties', 'titles']);
    expect($doctor->user->name)->toBe('Carlos Alberto Méndez')
        ->and($doctor->hire_date?->toDateString())->toBe('2019-09-01')
        ->and($doctor->specialties->pluck('id')->all())->toEqualCanonicalizing([$pediatrics->id, $neurology->id])
        ->and($doctor->titles)->toHaveCount(2)
        ->and($doctor->signature_path)->not->toBeNull();

    // Toggle active preserves filter query via back()
    $this->actingAs($admin)
        ->from('/doctors?status=all')
        ->patch("/doctors/{$doctor->id}/toggle-active")
        ->assertRedirect('/doctors?status=all');

    expect($doctor->fresh()->is_active)->toBeFalse();

    // Filter by inactive finds it
    $this->actingAs($admin)
        ->get('/doctors?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctors/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
            ->where('items.data.0.isActive', false)
        );

    // Soft-delete preserves User account
    $this->actingAs($admin)
        ->delete("/doctors/{$doctor->id}")
        ->assertRedirect('/doctors');

    $this->assertSoftDeleted('doctors', ['id' => $doctor->id]);
    $this->assertDatabaseHas('users', ['id' => $existingUser->id]);
});

it('looks up existing users by email for doctor linking with available, already_doctor, and not_found statuses', function (): void {
    $admin = createDoctorSuperuser();

    $availableUser = User::factory()->create([
        'name' => 'Ana Pérez',
        'email' => 'ana.perez@medicalapp.com',
    ]);

    $alreadyDoctorUser = User::factory()->create([
        'name' => 'Dr. Luis Rojas',
        'email' => 'luis.rojas@medicalapp.com',
    ]);
    Doctor::factory()->create(['user_id' => $alreadyDoctorUser->id]);

    // Case-insensitive match for an available user
    $this->actingAs($admin)
        ->getJson('/doctors/lookup-user?email=ANA.PEREZ@medicalapp.com')
        ->assertOk()
        ->assertJson([
            'status' => 'available',
            'user' => [
                'id' => $availableUser->id,
                'name' => 'Ana Pérez',
                'email' => 'ana.perez@medicalapp.com',
            ],
        ]);

    // Already linked as a doctor
    $this->actingAs($admin)
        ->getJson('/doctors/lookup-user?email=luis.rojas@medicalapp.com')
        ->assertOk()
        ->assertJson([
            'status' => 'already_doctor',
            'user' => [
                'id' => $alreadyDoctorUser->id,
                'email' => 'luis.rojas@medicalapp.com',
            ],
        ]);

    // Unknown email
    $this->actingAs($admin)
        ->getJson('/doctors/lookup-user?email=inexistente@medicalapp.com')
        ->assertOk()
        ->assertJson([
            'status' => 'not_found',
            'user' => null,
        ]);
});

function makeTestPngUpload(string $filename, bool $transparent): UploadedFile
{
    $image = imagecreatetruecolor(120, 60);
    imagealphablending($image, false);
    imagesavealpha($image, true);

    if ($transparent) {
        $bg = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, 119, 59, $bg);
    } else {
        $bg = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, 119, 59, $bg);
    }

    $ink = imagecolorallocate($image, 15, 23, 42);
    imagerectangle($image, 10, 10, 109, 49, $ink);

    $tmpPath = tempnam(sys_get_temp_dir(), 'stamp_').'.png';
    imagepng($image, $tmpPath);
    imagedestroy($image);

    return new UploadedFile($tmpPath, $filename, 'image/png', null, true);
}

it('requires doctor stamp to be a PNG with transparent background and supports storing and removing it', function (): void {
    Storage::fake('public');
    Notification::fake();

    $admin = createDoctorSuperuser();
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Dermatología']);
    [$center, $branch] = createTestFacility();

    $basePayload = [
        'email' => 'dr.sello@medicalapp.com',
        'status' => 'active',
        'first_name' => 'Andrés',
        'last_name' => 'Bello',
        'nacionality' => 'V',
        'dni' => '19111222',
        'birth_date' => '1985-06-15',
        'gender' => 'M',
        'phone_mobile' => '04141112233',
        'license_number' => 'MPPS-554433',
        'specialty_ids' => [$specialty->id],
        'health_center_ids' => [$center->id],
        'ambulatory_ids' => [$branch->id],
    ];

    // 1. Rejects non-PNG (JPG)
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'stamp' => UploadedFile::fake()->image('stamp.jpg', 200, 100),
        ])
        ->assertSessionHasErrors('stamp');

    // 2. Rejects opaque PNG (no transparent background)
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'stamp' => makeTestPngUpload('opaque-stamp.png', false),
        ])
        ->assertSessionHasErrors('stamp');

    // 3. Accepts PNG with transparent background
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'stamp' => makeTestPngUpload('valid-stamp.png', true),
        ])
        ->assertRedirect('/doctors');

    $doctor = Doctor::query()->where('license_number', 'MPPS-554433')->firstOrFail();
    $stampPath = $doctor->stamp_path;

    expect($stampPath)->not->toBeNull();
    Storage::disk('public')->assertExists($stampPath);

    // 4. Removing stamp on update deletes file and clears stamp_path
    $this->actingAs($admin)
        ->patch("/doctors/{$doctor->id}", [
            ...$basePayload,
            'remove_stamp' => true,
        ])
        ->assertRedirect('/doctors');

    expect($doctor->fresh()->stamp_path)->toBeNull();
    Storage::disk('public')->assertMissing($stampPath);
});

it('supports selecting one of the 10 doctor SVG avatar presets instead of uploading a photo', function (): void {
    Notification::fake();

    $admin = createDoctorSuperuser();
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    [$center, $branch] = createTestFacility();

    $this->actingAs($admin)
        ->get('/doctors')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctors/Index')
            ->has('availableAvatars', 10)
            ->has('availableHealthCenters', HealthCenter::query()->where('is_active', true)->count())
        );

    foreach (AvatarCatalog::optionsFor('doctor') as $preset) {
        expect(file_exists(public_path($preset['path'])))->toBeTrue();
    }

    $basePayload = [
        'email' => 'dr.avatar@medicalapp.com',
        'status' => 'active',
        'first_name' => 'Mateo',
        'last_name' => 'Salazar',
        'nacionality' => 'V',
        'dni' => '21555666',
        'birth_date' => '1988-03-10',
        'gender' => 'M',
        'phone_mobile' => '04143334455',
        'license_number' => 'MPPS-882211',
        'specialty_ids' => [$specialty->id],
        'health_center_ids' => [$center->id],
        'ambulatory_ids' => [$branch->id],
    ];

    // Rejects nurse preset on doctor endpoint
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'avatar_preset' => 'avatars/nurses/nurse-01.svg',
        ])
        ->assertSessionHasErrors('avatar_preset');

    // Accepts valid doctor preset
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'avatar_preset' => 'avatars/doctors/doctor-04.svg',
        ])
        ->assertRedirect('/doctors');

    $doctor = Doctor::query()->with('user.usersProfile')->where('license_number', 'MPPS-882211')->firstOrFail();
    $profile = $doctor->user->usersProfile->first();

    expect($profile->photo_path)->toBe('avatars/doctors/doctor-04.svg')
        ->and($profile->photo_url)->toBe('/avatars/doctors/doctor-04.svg');

    // Switch to another preset on update
    $this->actingAs($admin)
        ->patch("/doctors/{$doctor->id}", [
            ...$basePayload,
            'avatar_preset' => 'avatars/doctors/doctor-09.svg',
        ])
        ->assertRedirect('/doctors');

    $profile->refresh();
    expect($profile->photo_path)->toBe('avatars/doctors/doctor-09.svg')
        ->and($profile->photo_url)->toBe('/avatars/doctors/doctor-09.svg');

    // Remove preset on update without touching public SVG files
    $this->actingAs($admin)
        ->patch("/doctors/{$doctor->id}", [
            ...$basePayload,
            'remove_photo' => true,
        ])
        ->assertRedirect('/doctors');

    expect($profile->fresh()->photo_path)->toBeNull()
        ->and(file_exists(public_path('avatars/doctors/doctor-09.svg')))->toBeTrue();
});

it('requires health centers, branches, and valid per-branch specialties and derives branch and center specialties from active doctors', function (): void {
    Notification::fake();

    $admin = createDoctorSuperuser();

    $centerA = HealthCenter::factory()->create(['name' => 'Centro Norte', 'is_active' => true]);
    $centerB = HealthCenter::factory()->create(['name' => 'Centro Sur', 'is_active' => true]);
    $branchA1 = Ambulatory::factory()->create(['name' => 'Sede Norte 1', 'health_center_id' => $centerA->id, 'is_active' => true]);
    $branchB1 = Ambulatory::factory()->create(['name' => 'Sede Sur 1', 'health_center_id' => $centerB->id, 'is_active' => true]);

    $cardio = MedicalSpecialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);
    $internal = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna', 'is_active' => true]);
    $pediatrics = MedicalSpecialty::factory()->create(['name' => 'Pediatría', 'is_active' => true]);

    $basePayload = [
        'email' => 'dr.sedes@medicalapp.com',
        'status' => 'active',
        'first_name' => 'Lucía',
        'last_name' => 'Ramírez',
        'nacionality' => 'V',
        'dni' => '22334455',
        'birth_date' => '1987-05-12',
        'gender' => 'F',
        'phone_mobile' => '04149998877',
        'license_number' => 'MPPS-445566',
        'specialty_ids' => [$cardio->id, $internal->id],
    ];

    // 1. Missing health_center_ids and ambulatory_ids fail
    $this->actingAs($admin)
        ->post('/doctors', $basePayload)
        ->assertSessionHasErrors(['health_center_ids', 'ambulatory_ids']);

    // 2. Branch belonging to an unselected center fails
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'health_center_ids' => [$centerA->id],
            'ambulatory_ids' => [$branchB1->id],
            'branch_specialties' => [$branchB1->id => [$cardio->id]],
        ])
        ->assertSessionHasErrors('ambulatory_ids');

    // 3. Multi-specialty doctor without per-branch specialty assignment fails
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'health_center_ids' => [$centerA->id, $centerB->id],
            'ambulatory_ids' => [$branchA1->id, $branchB1->id],
            'branch_specialties' => [$branchA1->id => [$cardio->id]],
        ])
        ->assertSessionHasErrors('branch_specialties');

    // 4. Branch specialty outside the doctor's master specialties fails
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'health_center_ids' => [$centerA->id],
            'ambulatory_ids' => [$branchA1->id],
            'branch_specialties' => [$branchA1->id => [$pediatrics->id]],
        ])
        ->assertSessionHasErrors('branch_specialties');

    // 5. Valid multi-center, multi-branch, distinct per-branch specialties derives exact branch & center offerings
    $this->actingAs($admin)
        ->post('/doctors', [
            ...$basePayload,
            'health_center_ids' => [$centerA->id, $centerB->id],
            'ambulatory_ids' => [$branchA1->id, $branchB1->id],
            'branch_specialties' => [
                $branchA1->id => [$cardio->id],
                $branchB1->id => [$internal->id],
            ],
        ])
        ->assertRedirect('/doctors');

    $doctor = Doctor::query()->where('license_number', 'MPPS-445566')->firstOrFail();

    expect($branchA1->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$cardio->id])
        ->and($branchB1->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$internal->id])
        ->and($centerA->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$cardio->id])
        ->and($centerB->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$internal->id])
        ->and(DoctorBranchSpecialty::query()->where('doctor_id', $doctor->id)->count())->toBe(2);

    // 6. Toggling doctor inactive removes their derived specialties; re-activating restores them
    $this->actingAs($admin)
        ->patch("/doctors/{$doctor->id}/toggle-active")
        ->assertRedirect();

    expect($branchA1->fresh()->medicalSpecialties()->count())->toBe(0)
        ->and($centerA->fresh()->medicalSpecialties()->count())->toBe(0);

    $this->actingAs($admin)
        ->patch("/doctors/{$doctor->id}/toggle-active")
        ->assertRedirect();

    expect($branchA1->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$cardio->id])
        ->and($centerA->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$cardio->id]);

    // 7. Updating assignments recalculates old and new branches/centers, and deleting clears them
    $this->actingAs($admin)
        ->patch("/doctors/{$doctor->id}", [
            ...$basePayload,
            'health_center_ids' => [$centerA->id],
            'ambulatory_ids' => [$branchA1->id],
            'branch_specialties' => [
                $branchA1->id => [$cardio->id, $internal->id],
            ],
        ])
        ->assertRedirect('/doctors');

    expect($branchA1->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$cardio->id, $internal->id])
        ->and($centerA->fresh()->medicalSpecialties()->pluck('medical_specialties.id')->all())
        ->toEqualCanonicalizing([$cardio->id, $internal->id])
        ->and($branchB1->fresh()->medicalSpecialties()->count())->toBe(0)
        ->and($centerB->fresh()->medicalSpecialties()->count())->toBe(0);

    $this->actingAs($admin)
        ->delete("/doctors/{$doctor->id}")
        ->assertRedirect('/doctors');

    expect($branchA1->fresh()->medicalSpecialties()->count())->toBe(0)
        ->and($centerA->fresh()->medicalSpecialties()->count())->toBe(0);
});

it('exposes appointment-organizer access in /doctors so authorized users can open a doctor personal agenda', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'appointment-organizer'],
        ['display_name' => 'Organizador de Citas', 'type' => ModuleType::Crud->value]
    );

    $admin = createDoctorSuperuser();

    $this->actingAs($admin)
        ->get('/doctors')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctors/Index')
            ->where('auth.accessibleModules', fn ($modules): bool => collect($modules)->contains('appointment-organizer'))
        );
});

it('seeds 4 complete operational doctors idempotently via DoctorSeeder', function (): void {
    $expectedCenter = HealthCenter::query()->where('is_active', true)->orderBy('id')->first()
        ?? HealthCenter::factory()->create(['is_active' => true]);
    $expectedBranch = Ambulatory::query()
        ->where('health_center_id', $expectedCenter->id)
        ->where('is_active', true)
        ->orderBy('id')
        ->first()
        ?? Ambulatory::factory()->create([
            'health_center_id' => $expectedCenter->id,
            'is_active' => true,
        ]);

    $this->seed(DoctorSeeder::class);

    expect(Doctor::query()->count())->toBe(4);

    // Re-running the seeder must not duplicate doctors or titles
    $this->seed(DoctorSeeder::class);

    expect(Doctor::query()->count())->toBe(4);

    $doctors = Doctor::query()
        ->with(['user.roles', 'user.usersProfile', 'specialties', 'titles', 'healthCenters', 'ambulatories'])
        ->get();

    expect($doctors)->toHaveCount(4);

    foreach ($doctors as $doctor) {
        expect($doctor->is_active)->toBeTrue()
            ->and($doctor->hasOperationalFacility())->toBeTrue()
            ->and($doctor->specialties->count())->toBeGreaterThanOrEqual(1)
            ->and($doctor->titles->count())->toBe(2)
            ->and($doctor->user->roles->contains('slug', 'doctor'))->toBeTrue()
            ->and($doctor->user->usersProfile)->not->toBeEmpty()
            ->and($doctor->user->active_health_center_id)->toBe($expectedCenter->id)
            ->and($doctor->user->active_ambulatory_id)->toBe($expectedBranch->id)
            ->and(
                DoctorBranchSpecialty::query()
                    ->where('doctor_id', $doctor->id)
                    ->where('ambulatory_id', $expectedBranch->id)
                    ->count()
            )->toBe($doctor->specialties->count());
    }
});

it('computes upcoming weekday attention summary and profile completion for doctors list', function (): void {
    config()->set('app.clinic_timezone', 'America/Caracas');
    // Monday 2026-12-21 10:00 America/Caracas (14:00 UTC)
    $this->travelTo(CarbonImmutable::parse('2026-12-21 14:00:00', 'UTC'));

    $admin = createDoctorSuperuser();
    [$center, $branch] = createTestFacility();
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);

    $doctorUser = User::factory()->create();
    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'MPPS-555999',
        'hire_date' => '2023-05-01',
        'signature_path' => 'doctors/signatures/test.png',
        'stamp_path' => null,
        'is_active' => true,
    ]);
    $doctor->specialties()->attach($specialty->id);
    $doctor->healthCenters()->attach($center->id);
    $doctor->ambulatories()->attach($branch->id);

    AppointmentSchedule::query()->create([
        'name' => 'Agenda L-X-V',
        'doctor_id' => $doctor->id,
        'medical_specialty_id' => $specialty->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'period_type' => SchedulePeriod::Monthly->value,
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [1, 3, 5],
        'is_active' => true,
        'created_by_user_id' => $admin->id,
    ]);

    $patient = User::factory()->create();

    // 2 valid Monday bookings (2026-12-21 and 2026-12-28)
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => '2026-12-21',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => '2026-12-28',
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);
    // 1 valid Wednesday booking (2026-12-23)
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => '2026-12-23',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);
    // Excluded bookings: cancelled, expired, no_show, and past date
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => '2026-12-23',
        'status' => AppointmentBookingStatus::Cancelled->value,
    ]);
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => '2026-12-23',
        'status' => AppointmentBookingStatus::Expired->value,
    ]);
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => '2026-12-23',
        'status' => AppointmentBookingStatus::NoShow->value,
    ]);
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => '2026-12-18', // past Friday
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    $this->actingAs($admin)
        ->get('/doctors')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctors/Index')
            ->has('items.data', 1)
            ->where('items.data.0.attentionSummary.hasActiveSchedule', true)
            ->where('items.data.0.attentionSummary.totalUpcomingBookings', 3)
            ->where('items.data.0.attentionSummary.days.0.short', 'L')
            ->where('items.data.0.attentionSummary.days.0.attends', true)
            ->where('items.data.0.attentionSummary.days.0.bookingsCount', 2)
            ->where('items.data.0.attentionSummary.days.1.attends', false)
            ->where('items.data.0.attentionSummary.days.1.bookingsCount', 0)
            ->where('items.data.0.attentionSummary.days.2.short', 'X')
            ->where('items.data.0.attentionSummary.days.2.attends', true)
            ->where('items.data.0.attentionSummary.days.2.bookingsCount', 1)
            ->where('items.data.0.attentionSummary.days.4.short', 'V')
            ->where('items.data.0.attentionSummary.days.4.attends', true)
            ->where('items.data.0.attentionSummary.days.4.bookingsCount', 0)
            // Completed: license, hire_date, specialties, locations, signature = 5/11 => 45%
            ->where('items.data.0.profileCompletion.completed', 5)
            ->where('items.data.0.profileCompletion.total', 11)
            ->where('items.data.0.profileCompletion.percentage', 45)
            ->where('items.data.0.profileCompletion.hasSignature', true)
            ->where('items.data.0.profileCompletion.hasStamp', false)
        );
});

it('exposes schedule renewal metadata accurately for doctors without schedules, with active schedules, and with expired-only schedules', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', config('app.clinic_timezone', 'America/Caracas')));

    $admin = createDoctorSuperuser();
    [$center, $branch] = createTestFacility();
    $specialty = MedicalSpecialty::factory()->create(['is_active' => true]);

    $docNone = Doctor::factory()->create(['created_at' => now()->subMinutes(3)]);
    $docActive = Doctor::factory()->create(['created_at' => now()->subMinutes(2)]);
    $docExpired = Doctor::factory()->create(['created_at' => now()->subMinute()]);

    AppointmentSchedule::query()->create([
        'name' => 'Agenda Vigente',
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $docActive->id,
        'period_type' => SchedulePeriod::Weekly->value,
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-27',
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [1, 2, 3, 4, 5],
        'is_active' => true,
    ]);

    AppointmentSchedule::query()->create([
        'name' => 'Agenda Vencida',
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $docExpired->id,
        'period_type' => SchedulePeriod::Weekly->value,
        'start_date' => '2026-11-02',
        'end_date' => '2026-11-08',
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [1, 2, 3, 4, 5],
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get('/dashboard/superusuario/doctors')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctors/Index')
            ->has('items.data', 3)
            // Order is desc by created_at: expired, active, none
            ->where('items.data.0.id', $docExpired->id)
            ->where('items.data.0.hasRenewableSchedule', true)
            ->where('items.data.0.renewableSchedulesCount', 1)
            ->where('items.data.0.latestScheduleEndDate', '2026-11-08')
            ->where('items.data.0.hasExpiredSchedule', true)
            ->where('items.data.1.id', $docActive->id)
            ->where('items.data.1.hasRenewableSchedule', true)
            ->where('items.data.1.renewableSchedulesCount', 1)
            ->where('items.data.1.latestScheduleEndDate', '2026-12-27')
            ->where('items.data.1.hasExpiredSchedule', false)
            ->where('items.data.2.id', $docNone->id)
            ->where('items.data.2.hasRenewableSchedule', false)
            ->where('items.data.2.renewableSchedulesCount', 0)
            ->where('items.data.2.latestScheduleEndDate', null)
            ->where('items.data.2.hasExpiredSchedule', false)
        );
});
