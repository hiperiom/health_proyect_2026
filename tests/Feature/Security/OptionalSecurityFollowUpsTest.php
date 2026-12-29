<?php

declare(strict_types=1);

use App\Actions\Fortify\ResetUserPassword;
use App\Enums\AssistancePosition;
use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\NursingLevel;
use App\Enums\UserStatus;
use App\Models\Ambulatory;
use App\Models\AssistanceStaff;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Nurse;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\AccountPasswordSetupNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function makeSuperuserForOptionalSecurity(): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );

    $user = User::factory()->create([
        'active_role_id' => $role->id,
        'email_verified_at' => now(),
    ]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('sends signed password setup links without flashing temporary_password across users, reset, doctors, nurses, and assistance staff', function (): void {
    Notification::fake();

    $super = makeSuperuserForOptionalSecurity();
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $specialty = MedicalSpecialty::factory()->create(['is_active' => true]);

    // 1. users.store
    $this->actingAs($super)
        ->post(route('users.store', ['role' => Role::SUPERUSER_SLUG]), [
            'email' => 'setup.user@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Ana',
            'last_name' => 'Suárez',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '21111222',
            'birth_date' => '1991-04-10',
            'gender' => Gender::Female->value,
            'phone_mobile' => '04141112233',
        ])
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    $createdUser = User::query()->where('email', 'setup.user@example.com')->firstOrFail();

    Notification::assertSentTo(
        $createdUser,
        AccountPasswordSetupNotification::class,
        function (AccountPasswordSetupNotification $notification) use ($createdUser): bool {
            $mail = $notification->toMail($createdUser);

            return $notification->context === 'account_created'
                && str_contains((string) $mail->actionUrl, '/reset-password/')
                && ! str_contains(implode(' ', $mail->introLines), '**');
        },
    );

    // 2. users.reset-password
    $this->actingAs($super)
        ->patch(route('users.reset-password', ['role' => Role::SUPERUSER_SLUG, 'user' => $createdUser->id]))
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    Notification::assertSentTo(
        $createdUser,
        AccountPasswordSetupNotification::class,
        fn (AccountPasswordSetupNotification $notification): bool => $notification->context === 'password_reset',
    );

    // 3. doctors.store
    $this->actingAs($super)
        ->post('/dashboard/superusuario/doctors', [
            'email' => 'setup.doctor@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Pedro',
            'last_name' => 'Rojas',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '22222333',
            'birth_date' => '1984-06-12',
            'gender' => Gender::Male->value,
            'phone_mobile' => '04122223344',
            'license_number' => 'MPPS-SETUP-1',
            'specialty_ids' => [$specialty->id],
            'health_center_ids' => [$center->id],
            'ambulatory_ids' => [$branch->id],
        ])
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    $doctorUser = User::query()->where('email', 'setup.doctor@example.com')->firstOrFail();
    Notification::assertSentTo($doctorUser, AccountPasswordSetupNotification::class);

    // 4. nurses.store
    $this->actingAs($super)
        ->post('/dashboard/superusuario/nurses', [
            'email' => 'setup.nurse@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Lucía',
            'last_name' => 'Paredes',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '23333444',
            'birth_date' => '1993-01-22',
            'gender' => Gender::Female->value,
            'phone_mobile' => '04163334455',
            'nursing_level' => NursingLevel::Bachelor->value,
            'health_center_ids' => [$center->id],
            'ambulatory_ids' => [$branch->id],
        ])
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    $nurseUser = User::query()->where('email', 'setup.nurse@example.com')->firstOrFail();
    Notification::assertSentTo($nurseUser, AccountPasswordSetupNotification::class);

    // 5. assistance-staff.store
    $this->actingAs($super)
        ->post('/dashboard/superusuario/assistance-staff', [
            'email' => 'setup.staff@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Mateo',
            'last_name' => 'Gil',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '24444555',
            'birth_date' => '1995-09-08',
            'gender' => Gender::Male->value,
            'phone_mobile' => '04244445566',
            'position' => AssistancePosition::AdmissionReception->value,
            'health_center_ids' => [$center->id],
            'ambulatory_ids' => [$branch->id],
        ])
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    $staffUser = User::query()->where('email', 'setup.staff@example.com')->firstOrFail();
    Notification::assertSentTo($staffUser, AccountPasswordSetupNotification::class);
});

it('sends password setup link for adult relatives and skips notification for dependent minors', function (): void {
    Notification::fake();

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $module = Module::query()->firstOrCreate(
        ['name' => 'patient-dashboard'],
        ['display_name' => 'Dashboard Paciente'],
    );
    $perm = Permission::query()->firstOrCreate(
        ['slug' => 'patient-dashboard.read'],
        ['name' => 'Ver dashboard paciente', 'module' => 'patient-dashboard'],
    );
    $patientRole->modules()->syncWithoutDetaching([$module->id]);
    DB::table('roles_modules_permissions')->insertOrIgnore([
        'role_id' => $patientRole->id,
        'module_id' => $module->id,
        'permission_id' => $perm->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $patient = User::factory()->create([
        'active_role_id' => $patientRole->id,
        'email_verified_at' => now(),
    ]);
    $patient->roles()->sync([$patientRole->id]);
    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'created_by_user_id' => $patient->id,
        'dni' => '19111222',
    ]);

    // Adult relative -> sends AccountPasswordSetupNotification, no temporary_password flash
    $this->actingAs($patient)
        ->post('/dashboard/paciente/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Father->value,
            'first_name' => 'Jorge',
            'last_name' => 'Díaz',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '10999888',
            'birth_date' => '1965-05-05',
            'gender' => Gender::Male->value,
            'email' => 'jorge.diaz.rel@example.com',
            'phone_mobile' => '04145556677',
        ])
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    $adultUser = User::query()->where('email', 'jorge.diaz.rel@example.com')->firstOrFail();
    Notification::assertSentTo($adultUser, AccountPasswordSetupNotification::class);

    // Minor child -> skips notification
    $this->actingAs($patient)
        ->post('/dashboard/paciente/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Child->value,
            'first_name' => 'Sofía',
            'last_name' => 'Díaz',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '',
            'birth_date' => now()->subYears(8)->toDateString(),
            'gender' => Gender::Female->value,
            'email' => 'sofia.menor.rel@example.com',
            'phone_mobile' => '04145556677',
        ])
        ->assertRedirect()
        ->assertSessionMissing('inertia.flash_data.temporary_password');

    $minorUser = User::query()->where('email', 'sofia.menor.rel@example.com')->firstOrFail();
    Notification::assertNotSentTo($minorUser, AccountPasswordSetupNotification::class);
});

it('enforces MustVerifyEmail on verified routes and auto-verifies email when resetting password', function (): void {
    $super = makeSuperuserForOptionalSecurity();
    $unverifiedRole = $super->roles()->firstOrFail();

    $unverified = User::factory()->unverified()->create([
        'active_role_id' => $unverifiedRole->id,
    ]);
    $unverified->roles()->sync([$unverifiedRole->id]);

    $this->actingAs($unverified)
        ->get('/dashboard/superusuario')
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($unverified)
        ->get('/settings/profile/check-email?email=test@example.com')
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($unverified)
        ->get('/settings/profile/check-dni?dni=12345678')
        ->assertRedirect(route('verification.notice'));

    app(ResetUserPassword::class)->reset($unverified, [
        'password' => 'Str0ng!Pass#2026',
        'password_confirmation' => 'Str0ng!Pass#2026',
    ]);

    $unverified->refresh();

    expect($unverified->email_verified_at)->not->toBeNull()
        ->and($unverified->password_updated)->toBeTrue();
});

it('scopes facility selection for assigned nurses and assistance staff while keeping unassigned accounts unrestricted', function (): void {
    $nurseRole = Role::query()->firstOrCreate(['slug' => 'enfermeria'], ['name' => 'Enfermería']);
    $staffRole = Role::query()->firstOrCreate(['slug' => 'asistencial'], ['name' => 'Asistencial']);

    HealthCenter::query()->delete();

    $centerA = HealthCenter::factory()->create(['name' => 'Centro Norte', 'is_active' => true]);
    $branchA1 = Ambulatory::factory()->create(['name' => 'Sede A1', 'health_center_id' => $centerA->id, 'is_active' => true]);
    $branchA2 = Ambulatory::factory()->create(['name' => 'Sede A2', 'health_center_id' => $centerA->id, 'is_active' => true]);

    $centerB = HealthCenter::factory()->create(['name' => 'Centro Sur', 'is_active' => true]);
    $branchB1 = Ambulatory::factory()->create(['name' => 'Sede B1', 'health_center_id' => $centerB->id, 'is_active' => true]);

    // Unassigned nurse sees both centers
    $unassignedNurseUser = User::factory()->create([
        'active_role_id' => $nurseRole->id,
        'email_verified_at' => now(),
    ]);
    $unassignedNurseUser->roles()->sync([$nurseRole->id]);
    Nurse::factory()->create(['user_id' => $unassignedNurseUser->id, 'is_active' => true]);

    $this->actingAs($unassignedNurseUser)
        ->get('/facility-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('healthCenters', 2));

    // Assigned nurse only sees Center A / Branch A1 + A2
    $assignedNurseUser = User::factory()->create([
        'active_role_id' => $nurseRole->id,
        'email_verified_at' => now(),
    ]);
    $assignedNurseUser->roles()->sync([$nurseRole->id]);
    $assignedNurse = Nurse::factory()->create(['user_id' => $assignedNurseUser->id, 'is_active' => true]);
    $assignedNurse->healthCenters()->sync([$centerA->id]);
    $assignedNurse->ambulatories()->sync([$branchA1->id, $branchA2->id]);

    $this->actingAs($assignedNurseUser)
        ->post('/facility-selection', ['health_center_id' => $centerB->id])
        ->assertSessionHasErrors('health_center_id');

    $this->actingAs($assignedNurseUser)
        ->post('/branch-selection', [
            'health_center_id' => $centerA->id,
            'ambulatory_id' => $branchB1->id,
        ])
        ->assertSessionHasErrors('ambulatory_id');

    $this->actingAs($assignedNurseUser)
        ->post('/branch-selection', [
            'health_center_id' => $centerA->id,
            'ambulatory_id' => $branchA2->id,
        ])
        ->assertRedirect('/dashboard/enfermeria');

    // Assigned assistance staff only sees Center A / Branch A1 in shared availableFacilities
    $assignedStaffUser = User::factory()->create([
        'active_role_id' => $staffRole->id,
        'email_verified_at' => now(),
        'active_health_center_id' => $centerA->id,
        'active_ambulatory_id' => $branchA1->id,
    ]);
    $assignedStaffUser->roles()->sync([$staffRole->id]);
    $assignedStaff = AssistanceStaff::factory()->create(['user_id' => $assignedStaffUser->id, 'is_active' => true]);
    $assignedStaff->healthCenters()->sync([$centerA->id]);
    $assignedStaff->ambulatories()->sync([$branchA1->id]);

    $this->actingAs($assignedStaffUser)
        ->post('/facility-selection', ['health_center_id' => $centerB->id])
        ->assertSessionHasErrors('health_center_id');

    $this->actingAs($assignedStaffUser)
        ->get('/dashboard/asistencial')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('auth.availableFacilities', 1)
            ->where('auth.availableFacilities.0.id', $centerA->id)
            ->has('auth.availableFacilities.0.branches', 1)
            ->where('auth.availableFacilities.0.branches.0.id', $branchA1->id)
        );
});

it('validates and persists facility assignments in nurse and assistance staff CRUDs', function (): void {
    Notification::fake();

    $super = makeSuperuserForOptionalSecurity();
    $centerA = HealthCenter::factory()->create(['is_active' => true]);
    $branchA = Ambulatory::factory()->create(['health_center_id' => $centerA->id, 'is_active' => true]);
    $centerB = HealthCenter::factory()->create(['is_active' => true]);
    $branchB = Ambulatory::factory()->create(['health_center_id' => $centerB->id, 'is_active' => true]);

    // Rejects branch from unselected center for nurse
    $this->actingAs($super)
        ->post('/dashboard/superusuario/nurses', [
            'email' => 'bad.nurse@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Elena',
            'last_name' => 'Vega',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '25555666',
            'birth_date' => '1992-03-03',
            'gender' => Gender::Female->value,
            'phone_mobile' => '04146667788',
            'nursing_level' => NursingLevel::Bachelor->value,
            'health_center_ids' => json_encode([$centerA->id]),
            'ambulatory_ids' => json_encode([$branchB->id]),
        ])
        ->assertSessionHasErrors('ambulatory_ids');

    // Accepts valid assignment and updates pivots on PATCH
    $this->actingAs($super)
        ->post('/dashboard/superusuario/nurses', [
            'email' => 'good.nurse@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Elena',
            'last_name' => 'Vega',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '25555667',
            'birth_date' => '1992-03-03',
            'gender' => Gender::Female->value,
            'phone_mobile' => '04146667788',
            'nursing_level' => NursingLevel::Bachelor->value,
            'health_center_ids' => json_encode([$centerA->id]),
            'ambulatory_ids' => json_encode([$branchA->id]),
        ])
        ->assertRedirect();

    $nurse = Nurse::query()->whereHas('user', fn ($q) => $q->where('email', 'good.nurse@example.com'))->firstOrFail();
    expect($nurse->healthCenters()->pluck('health_centers.id')->all())->toBe([$centerA->id])
        ->and($nurse->ambulatories()->pluck('ambulatories.id')->all())->toBe([$branchA->id]);

    $this->actingAs($super)
        ->patch("/dashboard/superusuario/nurses/{$nurse->id}", [
            'email' => 'good.nurse@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Elena',
            'last_name' => 'Vega',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '25555667',
            'birth_date' => '1992-03-03',
            'gender' => Gender::Female->value,
            'phone_mobile' => '04146667788',
            'nursing_level' => NursingLevel::Bachelor->value,
            'health_center_ids' => json_encode([$centerB->id]),
            'ambulatory_ids' => json_encode([$branchB->id]),
        ])
        ->assertRedirect();

    expect($nurse->fresh()->healthCenters()->pluck('health_centers.id')->all())->toBe([$centerB->id])
        ->and($nurse->fresh()->ambulatories()->pluck('ambulatories.id')->all())->toBe([$branchB->id]);

    // Assistance staff validation and persistence
    $this->actingAs($super)
        ->post('/dashboard/superusuario/assistance-staff', [
            'email' => 'bad.staff@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Luis',
            'last_name' => 'Mora',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '26666777',
            'birth_date' => '1990-07-07',
            'gender' => Gender::Male->value,
            'phone_mobile' => '04127778899',
            'position' => AssistancePosition::AdmissionReception->value,
            'health_center_ids' => json_encode([$centerA->id]),
            'ambulatory_ids' => json_encode([$branchB->id]),
        ])
        ->assertSessionHasErrors('ambulatory_ids');

    $this->actingAs($super)
        ->post('/dashboard/superusuario/assistance-staff', [
            'email' => 'good.staff@example.com',
            'status' => UserStatus::Active->value,
            'first_name' => 'Luis',
            'last_name' => 'Mora',
            'nacionality' => Nacionality::Venezuelan->value,
            'dni' => '26666778',
            'birth_date' => '1990-07-07',
            'gender' => Gender::Male->value,
            'phone_mobile' => '04127778899',
            'position' => AssistancePosition::AdmissionReception->value,
            'health_center_ids' => json_encode([$centerA->id]),
            'ambulatory_ids' => json_encode([$branchA->id]),
        ])
        ->assertRedirect();

    $staff = AssistanceStaff::query()->whereHas('user', fn ($q) => $q->where('email', 'good.staff@example.com'))->firstOrFail();
    expect($staff->healthCenters()->pluck('health_centers.id')->all())->toBe([$centerA->id])
        ->and($staff->ambulatories()->pluck('ambulatories.id')->all())->toBe([$branchA->id]);
});
