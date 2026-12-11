<?php

use App\Models\Ambulatory;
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

it('allows entering a standalone health center without branches and requires a matching branch when branches exist', function (): void {
    $this->get('/facility-selection')->assertRedirect('/login');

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

    // 1. Standalone center (0 branches) succeeds with ambulatory_id = null
    $this->actingAs($user)
        ->post('/facility-selection', [
            'health_center_id' => $standaloneCenter->id,
            'ambulatory_id' => null,
        ])
        ->assertRedirect('/dashboard');

    expect($user->fresh()->active_health_center_id)->toBe($standaloneCenter->id)
        ->and($user->fresh()->active_ambulatory_id)->toBeNull();

    // 2. Multi-branch center rejects missing ambulatory_id
    $this->actingAs($user->fresh())
        ->post('/facility-selection', [
            'health_center_id' => $multiBranchCenter->id,
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    // 3. Multi-branch center rejects mismatched ambulatory_id
    $this->actingAs($user->fresh())
        ->post('/facility-selection', [
            'health_center_id' => $multiBranchCenter->id,
            'ambulatory_id' => $unrelatedBranch->id,
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    // 4. Multi-branch center with valid child branch succeeds and shares activeFacility via Inertia
    $this->actingAs($user->fresh())
        ->post('/facility-selection', [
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

it('skips facility selection for the patient role and redirects straight to patient-dashboard', function (): void {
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

    // Direct visit to /facility-selection as patient redirects straight to patient-dashboard
    $this->actingAs($user->fresh())
        ->get('/facility-selection')
        ->assertRedirect(route('patient-dashboard.index'));
});
