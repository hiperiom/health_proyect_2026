<?php

use App\Enums\AppointmentModality;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\Doctor;
use App\Models\DoctorBranchSpecialty;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Role;
use App\Models\User;

function createCollisionFixture(): array
{
    $role = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $admin = User::factory()->create(['active_role_id' => $role->id]);
    $admin->roles()->sync([$role->id]);

    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branchA = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $branchB = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);

    $floorA = BranchFloor::factory()->groundFloor()->create(['ambulatory_id' => $branchA->id, 'is_active' => true]);
    $floorB = BranchFloor::factory()->groundFloor()->create(['ambulatory_id' => $branchB->id, 'is_active' => true]);

    $officeA = FacilitySpace::factory()->office()->create(['branch_floor_id' => $floorA->id, 'code' => 'CON-A1', 'is_bookable' => true]);
    $cubicleA = FacilitySpace::factory()->cubicle()->create(['branch_floor_id' => $floorA->id, 'code' => 'CUB-A1', 'is_bookable' => true]);
    $labA = FacilitySpace::factory()->laboratory()->create(['branch_floor_id' => $floorA->id, 'code' => 'LAB-A1', 'is_bookable' => true]);
    $roomA = FacilitySpace::factory()->room()->create(['branch_floor_id' => $floorA->id, 'code' => 'HAB-A1', 'is_bookable' => false]);
    $officeB = FacilitySpace::factory()->office()->create(['branch_floor_id' => $floorB->id, 'code' => 'CON-B1', 'is_bookable' => true]);

    $specialty = MedicalSpecialty::factory()->create(['is_active' => true]);
    $doctorA = Doctor::factory()->create(['is_active' => true]);
    $doctorB = Doctor::factory()->create(['is_active' => true]);

    $center->medicalSpecialties()->sync([$specialty->id]);
    $branchA->medicalSpecialties()->sync([$specialty->id]);
    $center->doctors()->sync([$doctorA->id, $doctorB->id]);
    $branchA->doctors()->sync([$doctorA->id, $doctorB->id]);
    foreach ([$doctorA, $doctorB] as $doc) {
        $doc->specialties()->sync([$specialty->id]);
        DoctorBranchSpecialty::query()->firstOrCreate([
            'doctor_id' => $doc->id,
            'ambulatory_id' => $branchA->id,
            'medical_specialty_id' => $specialty->id,
        ]);
    }

    return compact('admin', 'center', 'branchA', 'branchB', 'officeA', 'cubicleA', 'labA', 'roomA', 'officeB', 'specialty', 'doctorA', 'doctorB');
}

it('scopes available spaces to the selected branch and includes only bookable office, cubicle, and laboratory types', function (): void {
    $f = createCollisionFixture();

    $response = $this->actingAs($f['admin'])
        ->getJson("/appointment-organizer/available-consulting-rooms?ambulatory_id={$f['branchA']->id}&start_date=2026-12-21&period_type=daily&start_time=08:00&end_time=12:00&work_days=1");

    $response->assertOk();
    $codes = collect($response->json('rooms'))->pluck('code')->all();

    expect($codes)->toContain('CON-A1', 'CUB-A1', 'LAB-A1')
        ->not->toContain('HAB-A1')
        ->not->toContain('CON-B1');
});

it('requires a physical space for in_person/laboratory schedules and allows 100% video without one', function (): void {
    $f = createCollisionFixture();

    // Presencial without space -> validation error
    $this->actingAs($f['admin'])
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $f['center']->id,
            'ambulatory_id' => $f['branchA']->id,
            'medical_specialty_id' => $f['specialty']->id,
            'doctor_id' => $f['doctorA']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-21',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('consulting_room_id');

    // 100% video without space -> succeeds
    $this->actingAs($f['admin'])
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $f['center']->id,
            'ambulatory_id' => $f['branchA']->id,
            'medical_specialty_id' => $f['specialty']->id,
            'doctor_id' => $f['doctorA']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-21',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::Video->value,
            'work_days' => [1],
        ])
        ->assertRedirect();
});

it('lists occupied spaces with conflicting doctor and time, blocks overlaps, and frees the space during break windows', function (): void {
    $f = createCollisionFixture();

    // Doctor A books LAB-A1 from 08:00 to 16:00 with break 12:00-13:00 on Monday 2026-12-21
    $this->actingAs($f['admin'])
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $f['center']->id,
            'ambulatory_id' => $f['branchA']->id,
            'medical_specialty_id' => $f['specialty']->id,
            'doctor_id' => $f['doctorA']->id,
            'facility_space_id' => $f['labA']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-21',
            'shift_preset' => ScheduleShiftPreset::FullDay->value,
            'start_time' => '08:00',
            'end_time' => '16:00',
            'break_start_time' => '12:00',
            'break_end_time' => '13:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::Laboratory->value,
            'work_days' => [1],
        ])
        ->assertRedirect();

    // Overlapping attention window 09:00-11:00 shows LAB-A1 in occupiedRooms with conflict doctor info
    $conflictResp = $this->actingAs($f['admin'])
        ->getJson("/appointment-organizer/available-consulting-rooms?ambulatory_id={$f['branchA']->id}&start_date=2026-12-21&period_type=daily&start_time=09:00&end_time=11:00&work_days=1");

    $conflictResp->assertOk();
    $freeCodes = collect($conflictResp->json('rooms'))->pluck('code')->all();
    $occupiedCodes = collect($conflictResp->json('occupiedRooms'))->pluck('code')->all();
    $labConflict = collect($conflictResp->json('occupiedRooms'))->firstWhere('code', 'LAB-A1');

    expect($freeCodes)->not->toContain('LAB-A1')
        ->and($occupiedCodes)->toContain('LAB-A1')
        ->and($labConflict['conflict']['doctorName'] ?? null)->not->toBeEmpty();

    // Doctor B attempting to book LAB-A1 during 09:00-11:00 is rejected
    $this->actingAs($f['admin'])
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $f['center']->id,
            'ambulatory_id' => $f['branchA']->id,
            'medical_specialty_id' => $f['specialty']->id,
            'doctor_id' => $f['doctorB']->id,
            'facility_space_id' => $f['labA']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-21',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::Laboratory->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('consulting_room_id');

    // Break window 12:00-13:00 MUST free LAB-A1 so Doctor B can book strictly inside the break!
    $breakResp = $this->actingAs($f['admin'])
        ->getJson("/appointment-organizer/available-consulting-rooms?ambulatory_id={$f['branchA']->id}&start_date=2026-12-21&period_type=daily&start_time=12:00&end_time=13:00&work_days=1");

    $breakResp->assertOk();
    expect(collect($breakResp->json('rooms'))->pluck('code')->all())->toContain('LAB-A1');

    $this->actingAs($f['admin'])
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $f['center']->id,
            'ambulatory_id' => $f['branchA']->id,
            'medical_specialty_id' => $f['specialty']->id,
            'doctor_id' => $f['doctorB']->id,
            'facility_space_id' => $f['labA']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-21',
            'shift_preset' => ScheduleShiftPreset::Afternoon->value,
            'start_time' => '12:00',
            'end_time' => '13:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::Laboratory->value,
            'work_days' => [1],
        ])
        ->assertRedirect();
});
