<?php

use App\Models\Ambulatory;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects to facility selection after role selection when multiple active health centers exist', function (): void {
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $adminRole = Role::query()->firstOrCreate(['slug' => 'administrador'], ['name' => 'Administrador']);

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => null,
    ]);
    $user->roles()->sync([$doctorRole->id, $adminRole->id]);

    // Without active health centers -> goes straight to dashboard
    HealthCenter::query()->delete();

    $this->actingAs($user)
        ->post('/role-selection', ['role_id' => $doctorRole->id])
        ->assertRedirect('/dashboard/doctor');

    // With 2 active health centers -> renders facility selection screen
    $centerA = HealthCenter::factory()->create(['name' => 'Hospital Metropolitano', 'is_active' => true]);
    $centerB = HealthCenter::factory()->create(['name' => 'Clínica El Ávila', 'is_active' => true]);

    $this->actingAs($user->fresh())
        ->post('/role-selection', ['role_id' => $adminRole->id])
        ->assertRedirect('/facility-selection');

    $this->actingAs($user->fresh())
        ->get('/facility-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/FacilitySelect')
            ->has('healthCenters', 2)
            ->where('healthCenters.0.id', $centerB->id)
            ->where('healthCenters.1.id', $centerA->id)
            ->where('can_change_role', true)
        );
});

it('auto-advances /facility-selection when only one center or one branch exists', function (): void {
    $adminRole = Role::query()->firstOrCreate(['slug' => 'administrador'], ['name' => 'Administrador']);
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $adminDashboardModule = Module::query()->firstOrCreate(
        ['name' => 'admin-dashboard'],
        ['display_name' => 'Dashboard Administrador']
    );
    $adminRole->modules()->syncWithoutDetaching([$adminDashboardModule->id]);

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $adminRole->id,
    ]);
    $user->roles()->sync([$adminRole->id, $doctorRole->id]);

    HealthCenter::query()->delete();

    // 1. Single standalone center (0 branches) -> assigns center and skips straight to /dashboard
    $standalone = HealthCenter::factory()->create([
        'name' => 'Clínica Única',
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->get('/facility-selection')
        ->assertRedirect('/dashboard/administrador');

    expect($user->fresh()->active_health_center_id)->toBe($standalone->id)
        ->and($user->fresh()->active_ambulatory_id)->toBeNull();

    // 2. Single center with 1 active branch -> assigns both and skips straight to /dashboard/administrador
    $onlyBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Principal',
        'health_center_id' => $standalone->id,
        'is_active' => true,
    ]);

    $user->update(['active_health_center_id' => null, 'active_ambulatory_id' => null]);

    $this->actingAs($user->fresh())
        ->get('/facility-selection')
        ->assertRedirect('/dashboard/administrador');

    expect($user->fresh()->active_health_center_id)->toBe($standalone->id)
        ->and($user->fresh()->active_ambulatory_id)->toBe($onlyBranch->id);

    // 3. Single center with 2+ branches -> skips /facility-selection and lands directly on /branch-selection
    $secondBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Norte',
        'health_center_id' => $standalone->id,
        'is_active' => true,
    ]);

    $user->update(['active_health_center_id' => null, 'active_ambulatory_id' => null]);

    $this->actingAs($user->fresh())
        ->get('/facility-selection')
        ->assertRedirect('/branch-selection');

    $this->actingAs($user->fresh())
        ->get('/branch-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/BranchSelect')
            ->where('healthCenter.id', $standalone->id)
            ->has('branches', 2)
            ->where('can_change_center', false)
            ->where('can_change_role', true)
        );

    expect($secondBranch->id)->not->toBeNull();
});

it('handles standalone centers directly, auto-advances single-branch centers, and separates multi-branch selection onto /branch-selection', function (): void {
    $this->get('/facility-selection')->assertRedirect('/login');
    $this->get('/branch-selection')->assertRedirect('/login');

    $adminRole = Role::query()->firstOrCreate(['slug' => 'administrador'], ['name' => 'Administrador']);
    $adminDashboardModule = Module::query()->firstOrCreate(
        ['name' => 'admin-dashboard'],
        ['display_name' => 'Dashboard Administrador']
    );
    $adminRole->modules()->syncWithoutDetaching([$adminDashboardModule->id]);
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $adminRole->id,
    ]);
    $user->roles()->sync([$adminRole->id]);

    HealthCenter::query()->delete();

    $standaloneCenter = HealthCenter::factory()->create([
        'name' => 'Clínica Sede Única',
        'is_active' => true,
    ]);

    $singleBranchCenter = HealthCenter::factory()->create([
        'name' => 'Centro Una Sucursal',
        'is_active' => true,
    ]);
    $onlyChildBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Única',
        'health_center_id' => $singleBranchCenter->id,
        'is_active' => true,
    ]);

    $multiBranchCenter = HealthCenter::factory()->create([
        'name' => 'Red Médica Caracas',
        'is_active' => true,
    ]);

    $branchA = Ambulatory::factory()->create([
        'name' => 'Sucursal Chacao',
        'health_center_id' => $multiBranchCenter->id,
        'is_active' => true,
    ]);

    $branchB = Ambulatory::factory()->create([
        'name' => 'Sucursal Las Mercedes',
        'health_center_id' => $multiBranchCenter->id,
        'is_active' => true,
    ]);

    $unrelatedBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Externa',
        'health_center_id' => null,
        'is_active' => true,
    ]);

    // 0. Visiting /branch-selection without a chosen or active center redirects back to /facility-selection
    $this->actingAs($user)
        ->get('/branch-selection')
        ->assertRedirect('/facility-selection');

    // 1. Standalone center (0 branches) succeeds directly from /facility-selection with ambulatory_id = null
    $this->actingAs($user)
        ->post('/facility-selection', [
            'health_center_id' => $standaloneCenter->id,
        ])
        ->assertRedirect('/dashboard/administrador');

    expect($user->fresh()->active_health_center_id)->toBe($standaloneCenter->id)
        ->and($user->fresh()->active_ambulatory_id)->toBeNull();

    // 2. Center with only 1 active branch auto-assigns that branch from POST /facility-selection -> /dashboard/administrador
    $this->actingAs($user->fresh())
        ->post('/facility-selection', [
            'health_center_id' => $singleBranchCenter->id,
        ])
        ->assertRedirect('/dashboard/administrador');

    expect($user->fresh()->active_health_center_id)->toBe($singleBranchCenter->id)
        ->and($user->fresh()->active_ambulatory_id)->toBe($onlyChildBranch->id);

    // 2b. Visiting /branch-selection directly with that 1-branch center also auto-advances to /dashboard/administrador
    $this->actingAs($user->fresh())
        ->get('/branch-selection')
        ->assertRedirect('/dashboard/administrador');

    // 3. Multi-branch center (2+ branches) from /facility-selection saves center in session and redirects to /branch-selection
    $this->actingAs($user->fresh())
        ->post('/facility-selection', [
            'health_center_id' => $multiBranchCenter->id,
        ])
        ->assertRedirect('/branch-selection');

    $this->actingAs($user->fresh())
        ->get('/branch-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/BranchSelect')
            ->where('healthCenter.id', $multiBranchCenter->id)
            ->has('branches', 2)
            ->where('can_change_center', true)
            ->where('branches.0.id', $branchA->id)
            ->where('branches.1.id', $branchB->id)
        );

    // 4. Branch selection rejects missing or mismatched ambulatory_id
    $this->actingAs($user->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $multiBranchCenter->id,
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    $this->actingAs($user->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $multiBranchCenter->id,
            'ambulatory_id' => $unrelatedBranch->id,
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    // 5. Direct POST to /facility-selection with null ambulatory_id on multi-branch center still rejects missing branch
    $this->actingAs($user->fresh())
        ->post('/facility-selection', [
            'health_center_id' => $multiBranchCenter->id,
            'ambulatory_id' => null,
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    // 6. Branch selection with valid child branch succeeds and shares activeFacility via Inertia
    $this->actingAs($user->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $multiBranchCenter->id,
            'ambulatory_id' => $branchA->id,
        ])
        ->assertRedirect('/dashboard/administrador');

    expect($user->fresh()->active_health_center_id)->toBe($multiBranchCenter->id)
        ->and($user->fresh()->active_ambulatory_id)->toBe($branchA->id);

    $this->actingAs($user->fresh())
        ->get('/dashboard/administrador')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.activeFacility.healthCenter.id', $multiBranchCenter->id)
            ->where('auth.activeFacility.branch.id', $branchA->id)
        );
});

it('skips facility and branch selection for the patient role and redirects straight to patient-dashboard', function (): void {
    HealthCenter::factory()->create(['name' => 'Hospital Metropolitano', 'is_active' => true]);

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => null,
    ]);
    $user->roles()->sync([$patientRole->id, $doctorRole->id]);

    // Selecting patient role redirects directly to patient home, skipping facility-selection
    $this->actingAs($user)
        ->post('/role-selection', ['role_id' => $patientRole->id])
        ->assertRedirect('/dashboard/paciente');

    // Direct visit to /facility-selection or /branch-selection as patient redirects straight to patient home
    $this->actingAs($user->fresh())
        ->get('/facility-selection')
        ->assertRedirect('/dashboard/paciente');

    $this->actingAs($user->fresh())
        ->get('/branch-selection')
        ->assertRedirect('/dashboard/paciente');
});

it('auto-advances doctors with a single assigned facility and restricts doctors with multiple options across both screens', function (): void {
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);

    HealthCenter::query()->delete();

    $centerA = HealthCenter::factory()->create(['name' => 'Centro A', 'is_active' => true]);
    $branchA1 = Ambulatory::factory()->create(['name' => 'Sucursal A1', 'health_center_id' => $centerA->id, 'is_active' => true]);
    $branchA2 = Ambulatory::factory()->create(['name' => 'Sucursal A2', 'health_center_id' => $centerA->id, 'is_active' => true]);

    $centerB = HealthCenter::factory()->create(['name' => 'Centro B', 'is_active' => true]);
    $branchB1 = Ambulatory::factory()->create(['name' => 'Sucursal B1', 'health_center_id' => $centerB->id, 'is_active' => true]);

    $centerC = HealthCenter::factory()->create(['name' => 'Centro Ajeno', 'is_active' => true]);
    $branchC1 = Ambulatory::factory()->create(['name' => 'Sucursal Ajena', 'health_center_id' => $centerC->id, 'is_active' => true]);

    $doctorUser = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $doctorRole->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);

    // 1. Without assigned center & branch, doctor is blocked from /dashboard/doctor and redirected to /facility-selection with warning
    $this->actingAs($doctorUser)
        ->get('/dashboard/doctor')
        ->assertRedirect('/facility-selection');

    $this->actingAs($doctorUser)
        ->get('/facility-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/FacilitySelect')
            ->has('healthCenters', 0)
            ->where('missing_doctor_facility_assignment', true)
        );

    $this->actingAs($doctorUser)
        ->post('/facility-selection', [
            'health_center_id' => $centerC->id,
        ])
        ->assertSessionHasErrors('health_center_id');

    // 2. Assigned to exactly 1 center + 1 branch -> GET /facility-selection auto-assigns both and skips to /dashboard/doctor
    $doctor->healthCenters()->sync([$centerA->id]);
    $doctor->ambulatories()->sync([$branchA1->id]);

    $this->actingAs($doctorUser->fresh())
        ->get('/facility-selection')
        ->assertRedirect('/dashboard/doctor');

    expect($doctorUser->fresh()->active_health_center_id)->toBe($centerA->id)
        ->and($doctorUser->fresh()->active_ambulatory_id)->toBe($branchA1->id);

    // 3. Assigned to 2 centers (centerA with 2 branches, centerB with 1 branch) -> both screens enforce doctor scope
    $doctorUser->update(['active_health_center_id' => null, 'active_ambulatory_id' => null]);
    $doctor->healthCenters()->sync([$centerA->id, $centerB->id]);
    $doctor->ambulatories()->sync([$branchA1->id, $branchA2->id, $branchB1->id]);

    $this->actingAs($doctorUser->fresh())
        ->get('/facility-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/FacilitySelect')
            ->has('healthCenters', 2)
            ->where('healthCenters.0.id', $centerA->id)
            ->where('healthCenters.1.id', $centerB->id)
            ->where('missing_doctor_facility_assignment', false)
        );

    $this->actingAs($doctorUser->fresh())
        ->post('/facility-selection', [
            'health_center_id' => $centerA->id,
        ])
        ->assertRedirect('/branch-selection');

    $this->actingAs($doctorUser->fresh())
        ->get('/branch-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/BranchSelect')
            ->where('healthCenter.id', $centerA->id)
            ->has('branches', 2)
            ->where('branches.0.id', $branchA1->id)
            ->where('branches.1.id', $branchA2->id)
        );

    $this->actingAs($doctorUser->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $centerA->id,
            'ambulatory_id' => $branchC1->id,
        ])
        ->assertSessionHasErrors('ambulatory_id');

    $this->actingAs($doctorUser->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $centerA->id,
            'ambulatory_id' => $branchA2->id,
        ])
        ->assertRedirect('/dashboard/doctor');

    $this->actingAs($doctorUser->fresh())
        ->get('/dashboard/doctor')
        ->assertOk();
});

it('shares availableFacilities for inline user-menu switching and supports stay_on_page', function (): void {
    $adminRole = Role::query()->firstOrCreate(['slug' => 'administrador'], ['name' => 'Administrador']);
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $adminDashboardModule = Module::query()->firstOrCreate(
        ['name' => 'admin-dashboard'],
        ['display_name' => 'Dashboard Administrador']
    );
    $adminRole->modules()->syncWithoutDetaching([$adminDashboardModule->id]);

    HealthCenter::query()->delete();

    $centerA = HealthCenter::factory()->create(['name' => 'Hospital Alpha', 'is_active' => true]);
    $branchA1 = Ambulatory::factory()->create(['name' => 'Sede Alpha 1', 'health_center_id' => $centerA->id, 'is_active' => true]);
    $branchA2 = Ambulatory::factory()->create(['name' => 'Sede Alpha 2', 'health_center_id' => $centerA->id, 'is_active' => true]);
    $centerB = HealthCenter::factory()->create(['name' => 'Clínica Beta', 'is_active' => true]);
    $branchB1 = Ambulatory::factory()->create(['name' => 'Sede Beta 1', 'health_center_id' => $centerB->id, 'is_active' => true]);

    $admin = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $adminRole->id,
        'active_health_center_id' => $centerA->id,
        'active_ambulatory_id' => $branchA1->id,
    ]);
    $admin->roles()->sync([$adminRole->id]);

    // Admin sees all active centers and branches in shared auth.availableFacilities
    $this->actingAs($admin)
        ->get('/dashboard/administrador')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('auth.availableFacilities', 2)
            ->where('auth.availableFacilities.0.name', 'Clínica Beta')
            ->where('auth.availableFacilities.1.name', 'Hospital Alpha')
        );

    // Inline switch with stay_on_page keeps user on referring page
    $this->actingAs($admin)
        ->from('/dashboard/administrador')
        ->post('/facility-selection', [
            'health_center_id' => $centerA->id,
            'ambulatory_id' => $branchA2->id,
            'stay_on_page' => true,
        ])
        ->assertRedirect('/dashboard/administrador');

    expect($admin->fresh()->active_health_center_id)->toBe($centerA->id)
        ->and($admin->fresh()->active_ambulatory_id)->toBe($branchA2->id);

    // Doctor sees only assigned facilities
    $doctorUser = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $doctorRole->id,
        'active_health_center_id' => $centerA->id,
        'active_ambulatory_id' => $branchA1->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);
    $doctor->healthCenters()->sync([$centerA->id]);
    $doctor->ambulatories()->sync([$branchA1->id, $branchA2->id]);

    $this->actingAs($doctorUser)
        ->get('/dashboard/doctor')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('auth.availableFacilities', 1)
            ->where('auth.availableFacilities.0.id', $centerA->id)
            ->has('auth.availableFacilities.0.branches', 2)
        );

    // Patient receives empty availableFacilities
    $patient = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $patientRole->id,
    ]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('auth.availableFacilities', 0)
        );

    expect($branchB1->id)->not->toBeNull();
});
