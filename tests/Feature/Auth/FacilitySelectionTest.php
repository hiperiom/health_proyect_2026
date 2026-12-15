<?php

use App\Models\Ambulatory;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects to facility selection after role selection when active health centers exist', function (): void {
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
        ->assertRedirect('/dashboard');

    // With active health center -> goes to facility selection
    $center = HealthCenter::factory()->create(['name' => 'Hospital Metropolitano', 'is_active' => true]);

    $this->actingAs($user->fresh())
        ->post('/role-selection', ['role_id' => $adminRole->id])
        ->assertRedirect('/facility-selection');

    $this->actingAs($user->fresh())
        ->get('/facility-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/FacilitySelect')
            ->has('healthCenters', 1)
            ->where('healthCenters.0.id', $center->id)
            ->where('can_change_role', true)
        );
});

it('handles standalone centers directly and separates multi-branch selection onto /branch-selection', function (): void {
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

    $standaloneCenter = HealthCenter::factory()->create([
        'name' => 'Clínica Sede Única',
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
        ->assertRedirect('/dashboard');

    expect($user->fresh()->active_health_center_id)->toBe($standaloneCenter->id)
        ->and($user->fresh()->active_ambulatory_id)->toBeNull();

    // 2. Multi-branch center from /facility-selection saves center in session and redirects to /branch-selection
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
            ->has('branches', 1)
            ->where('branches.0.id', $branchA->id)
        );

    // 3. Branch selection rejects missing or mismatched ambulatory_id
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

    // 4. Direct POST to /facility-selection with null ambulatory_id on multi-branch center still rejects missing branch
    $this->actingAs($user->fresh())
        ->post('/facility-selection', [
            'health_center_id' => $multiBranchCenter->id,
            'ambulatory_id' => null,
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    // 5. Branch selection with valid child branch succeeds and shares activeFacility via Inertia
    $this->actingAs($user->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $multiBranchCenter->id,
            'ambulatory_id' => $branchA->id,
        ])
        ->assertRedirect('/dashboard');

    expect($user->fresh()->active_health_center_id)->toBe($multiBranchCenter->id)
        ->and($user->fresh()->active_ambulatory_id)->toBe($branchA->id);

    $this->actingAs($user->fresh())
        ->get('/dashboard')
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

    // Selecting patient role redirects directly to patient-dashboard, skipping facility-selection
    $this->actingAs($user)
        ->post('/role-selection', ['role_id' => $patientRole->id])
        ->assertRedirect(route('patient-dashboard.index'));

    // Direct visit to /facility-selection or /branch-selection as patient redirects straight to patient-dashboard
    $this->actingAs($user->fresh())
        ->get('/facility-selection')
        ->assertRedirect(route('patient-dashboard.index'));

    $this->actingAs($user->fresh())
        ->get('/branch-selection')
        ->assertRedirect(route('patient-dashboard.index'));
});

it('restricts doctors to their assigned health centers and branches across both selection screens', function (): void {
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);

    $centerA = HealthCenter::factory()->create(['name' => 'Centro Asignado', 'is_active' => true]);
    $branchA = Ambulatory::factory()->create(['name' => 'Sucursal Asignada', 'health_center_id' => $centerA->id, 'is_active' => true]);

    $centerB = HealthCenter::factory()->create(['name' => 'Centro Ajeno', 'is_active' => true]);
    $branchB = Ambulatory::factory()->create(['name' => 'Sucursal Ajena', 'health_center_id' => $centerB->id, 'is_active' => true]);

    $doctorUser = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $doctorRole->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);

    // 1. Without assigned center & branch, doctor is blocked from /dashboard and redirected to /facility-selection with warning
    $this->actingAs($doctorUser)
        ->get('/dashboard')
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
            'health_center_id' => $centerB->id,
        ])
        ->assertSessionHasErrors('health_center_id');

    // 2. Once assigned to centerA + branchA, doctor sees only centerA on /facility-selection and advances to /branch-selection
    $doctor->healthCenters()->sync([$centerA->id]);
    $doctor->ambulatories()->sync([$branchA->id]);

    $this->actingAs($doctorUser->fresh())
        ->get('/facility-selection')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/FacilitySelect')
            ->has('healthCenters', 1)
            ->where('healthCenters.0.id', $centerA->id)
            ->where('healthCenters.0.branches.0.id', $branchA->id)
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
            ->has('branches', 1)
            ->where('branches.0.id', $branchA->id)
        );

    $this->actingAs($doctorUser->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $centerA->id,
            'ambulatory_id' => $branchB->id,
        ])
        ->assertSessionHasErrors('ambulatory_id');

    $this->actingAs($doctorUser->fresh())
        ->post('/branch-selection', [
            'health_center_id' => $centerA->id,
            'ambulatory_id' => $branchA->id,
        ])
        ->assertRedirect('/dashboard');

    $this->actingAs($doctorUser->fresh())
        ->get('/dashboard')
        ->assertOk();
});
