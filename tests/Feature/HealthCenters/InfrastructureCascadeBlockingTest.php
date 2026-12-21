<?php

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use App\Enums\EffectiveInfrastructureStatus;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AuditLog;
use App\Models\BranchFloor;
use App\Models\Doctor;
use App\Models\DoctorBranchSpecialty;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

function createCascadeSuperuser(): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('cascades blocking when deactivating center, branch, floor, or space while preserving individual states on reactivation', function (): void {
    $admin = createCascadeSuperuser();
    $availability = app(InfrastructureAvailabilityServiceInterface::class);

    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $floorActive = BranchFloor::factory()->groundFloor()->create(['ambulatory_id' => $branch->id, 'is_active' => true]);
    $floorOwnInactive = BranchFloor::factory()->create(['ambulatory_id' => $branch->id, 'code' => 'P2', 'floor_order' => 2, 'is_active' => false]);

    $spaceActive = FacilitySpace::factory()->office()->create(['branch_floor_id' => $floorActive->id, 'is_active' => true]);
    $spaceOwnInactive = FacilitySpace::factory()->office()->create(['branch_floor_id' => $floorActive->id, 'is_active' => false]);

    // Deactivate root Health Center
    $this->actingAs($admin)
        ->patch("/health-centers/{$center->id}/toggle-active")
        ->assertRedirect();

    $center->refresh();
    $branch->refresh();
    $floorActive->refresh();
    $floorOwnInactive->refresh();
    $spaceActive->refresh();
    $spaceOwnInactive->refresh();

    // Own flags MUST stay intact
    expect($center->is_active)->toBeFalse()
        ->and($branch->is_active)->toBeTrue()
        ->and($floorActive->is_active)->toBeTrue()
        ->and($floorOwnInactive->is_active)->toBeFalse()
        ->and($spaceActive->is_active)->toBeTrue()
        ->and($spaceOwnInactive->is_active)->toBeFalse();

    // Effective status reflects cascading block
    expect($availability->resolveBranchStatus($branch)['effective_status'])->toBe(EffectiveInfrastructureStatus::BlockedByParent->value)
        ->and($availability->resolveFloorStatus($floorActive)['effective_status'])->toBe(EffectiveInfrastructureStatus::BlockedByParent->value)
        ->and($availability->resolveFloorStatus($floorOwnInactive)['effective_status'])->toBe(EffectiveInfrastructureStatus::InactiveAndBlocked->value)
        ->and($availability->resolveSpaceStatus($spaceActive)['effective_status'])->toBe(EffectiveInfrastructureStatus::BlockedByParent->value)
        ->and($availability->resolveSpaceStatus($spaceOwnInactive)['effective_status'])->toBe(EffectiveInfrastructureStatus::InactiveAndBlocked->value);

    // Domain guard blocks assignment
    expect(fn () => $availability->assertSpaceCanBeAssigned($spaceActive->id))
        ->toThrow(ValidationException::class);

    // Operational status cannot transition to occupied while blocked
    $this->actingAs($admin)
        ->patch("/health-centers/{$center->id}/branches/{$branch->id}/floors/{$floorActive->id}/spaces/{$spaceActive->id}/operational-status", [
            'operational_status' => 'occupied',
        ])
        ->assertSessionHasErrors('operational_status');

    // Audit log recorded the deactivation
    expect(AuditLog::query()->where('target_resource', 'health-centers.toggleActive')->where('target_id', $center->id)->exists())->toBeTrue();

    // Reactivate root Health Center -> previous states are preserved!
    $this->actingAs($admin)
        ->patch("/health-centers/{$center->id}/toggle-active")
        ->assertRedirect();

    expect($availability->resolveSpaceStatus($spaceActive->fresh())['effective_status'])->toBe(EffectiveInfrastructureStatus::Active->value)
        ->and($availability->resolveSpaceStatus($spaceOwnInactive->fresh())['effective_status'])->toBe(EffectiveInfrastructureStatus::InactiveSelf->value)
        ->and($availability->resolveFloorStatus($floorOwnInactive->fresh())['effective_status'])->toBe(EffectiveInfrastructureStatus::InactiveSelf->value);
});

it('prevents scheduling agendas using a space under an inactive floor or inactive space', function (): void {
    $admin = createCascadeSuperuser();

    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $floor = BranchFloor::factory()->groundFloor()->create(['ambulatory_id' => $branch->id, 'is_active' => true]);
    $space = FacilitySpace::factory()->office()->create(['branch_floor_id' => $floor->id, 'is_active' => true, 'is_bookable' => true]);

    $specialty = MedicalSpecialty::factory()->create(['is_active' => true]);
    $doctor = Doctor::factory()->create(['is_active' => true]);
    $center->medicalSpecialties()->sync([$specialty->id]);
    $branch->medicalSpecialties()->sync([$specialty->id]);
    $center->doctors()->sync([$doctor->id]);
    $branch->doctors()->sync([$doctor->id]);
    $doctor->specialties()->sync([$specialty->id]);
    DoctorBranchSpecialty::query()->firstOrCreate([
        'doctor_id' => $doctor->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
    ]);

    // Deactivate the floor (space itself remains is_active = true)
    $this->actingAs($admin)
        ->patch("/health-centers/{$center->id}/branches/{$branch->id}/floors/{$floor->id}/toggle-active")
        ->assertRedirect();

    // Available rooms endpoint MUST exclude the space
    $response = $this->actingAs($admin)
        ->getJson("/appointment-organizer/available-consulting-rooms?ambulatory_id={$branch->id}&start_date=2026-12-21&period_type=daily&start_time=08:00&end_time=12:00&work_days=1");

    $response->assertOk();
    expect($response->json('rooms'))->toBeEmpty();

    // Attempting to force-submit that space in schedules.store MUST return validation error
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'facility_space_id' => $space->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-21',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('facility_space_id');
});
