<?php

use App\Actions\Infrastructure\CreateBranchWithGroundFloorAction;
use App\Enums\FacilitySpaceType;
use App\Models\Ambulatory;
use App\Models\AuditLog;
use App\Models\BranchFloor;
use App\Models\ConsultingRoom;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\HospitalRoom;
use App\Models\Role;
use App\Models\User;
use App\Services\Doctor\FacilitySpecialtySyncService;
use App\Services\Infrastructure\InfrastructureAuditService;
use Illuminate\Support\Str;

function createHierarchySuperuser(): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('creates a branch with automatic Planta Baja (PB / order 0) and writes atomic audit log', function (): void {
    $admin = createHierarchySuperuser();
    $center = HealthCenter::factory()->create(['is_active' => true]);

    expect(Str::isUuid($center->uuid))->toBeTrue();

    $this->actingAs($admin)
        ->post("/health-centers/{$center->id}/branches", [
            'name' => 'Sucursal Chacao PB Test',
            'code' => 'suc-chacao',
            'description' => 'Sede con planta baja automática.',
            'google_maps_url' => '10.4959, -66.8537',
            'opening_time' => '07:00',
            'closing_time' => '18:00',
            'is_active' => true,
        ])
        ->assertRedirect();

    $branch = Ambulatory::query()->where('name', 'Sucursal Chacao PB Test')->firstOrFail();
    expect($branch->health_center_id)->toBe($center->id)
        ->and($branch->code)->toBe('SUC-CHACAO')
        ->and($branch->opening_time)->toBe('07:00')
        ->and($branch->closing_time)->toBe('18:00')
        ->and(Str::isUuid($branch->uuid))->toBeTrue();

    $groundFloor = BranchFloor::query()
        ->where('ambulatory_id', $branch->id)
        ->firstOrFail();

    expect($groundFloor->code)->toBe('PB')
        ->and($groundFloor->name)->toBe('Planta Baja')
        ->and($groundFloor->floor_order)->toBe(0)
        ->and($groundFloor->is_ground_floor)->toBeTrue()
        ->and($groundFloor->is_active)->toBeTrue()
        ->and(Str::isUuid($groundFloor->uuid))->toBeTrue();

    $audit = AuditLog::query()
        ->where('target_resource', 'health-centers.branches.store')
        ->where('target_id', $branch->id)
        ->firstOrFail();

    expect($audit->payload['event'] ?? null)->toBe('branch_created_with_ground_floor')
        ->and($audit->payload['ground_floor_code'] ?? null)->toBe('PB')
        ->and($audit->payload['ground_floor_order'] ?? null)->toBe(0);
});

it('rolls back branch, floor, and audit log completely if ground floor creation fails', function (): void {
    $admin = createHierarchySuperuser();
    $this->actingAs($admin);

    $center = HealthCenter::factory()->create(['is_active' => true]);

    $failingAction = new class(app(InfrastructureAuditService::class), app(FacilitySpecialtySyncService::class)) extends CreateBranchWithGroundFloorAction
    {
        protected function createGroundFloor(Ambulatory $branch): BranchFloor
        {
            throw new RuntimeException('Simulated ground floor persistence failure');
        }
    };

    $auditCountBefore = AuditLog::query()->count();

    expect(fn () => $failingAction->execute($center, [
        'name' => 'Sucursal Que Debe Revertirse',
        'code' => 'REV-01',
        'is_active' => true,
    ]))->toThrow(RuntimeException::class, 'Simulated ground floor persistence failure');

    expect(Ambulatory::query()->where('name', 'Sucursal Que Debe Revertirse')->exists())->toBeFalse()
        ->and(BranchFloor::query()->whereHas('branch', fn ($q) => $q->where('name', 'Sucursal Que Debe Revertirse'))->exists())->toBeFalse()
        ->and(AuditLog::query()->count())->toBe($auditCountBefore);
});

it('requires opening_time and closing_time with closing_time after opening_time when creating a branch', function (): void {
    $admin = createHierarchySuperuser();
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $storeUrl = route('health-centers.branches.store', [
        'role' => Role::SUPERUSER_SLUG,
        'healthCenter' => $center->id,
    ]);

    $this->actingAs($admin)
        ->post($storeUrl, [
            'name' => 'Sucursal Sin Horario',
            'is_active' => true,
        ])
        ->assertSessionHasErrors(['opening_time', 'closing_time']);

    $this->actingAs($admin)
        ->post($storeUrl, [
            'name' => 'Sucursal Horario Inválido',
            'opening_time' => '18:00',
            'closing_time' => '08:00',
            'is_active' => true,
        ])
        ->assertSessionHasErrors(['closing_time']);

    $this->actingAs($admin)
        ->post($storeUrl, [
            'name' => 'Sucursal Horario Válido',
            'opening_time' => '07:30',
            'closing_time' => '17:30',
            'is_active' => true,
        ])
        ->assertRedirect();

    $branch = Ambulatory::query()->where('name', 'Sucursal Horario Válido')->firstOrFail();
    expect($branch->opening_time)->toBe('07:30')
        ->and($branch->closing_time)->toBe('17:30');
});

it('supports CRUD of floors, enforces uniqueness per branch, and protects Planta Baja from deletion', function (): void {
    $admin = createHierarchySuperuser();
    $center = HealthCenter::factory()->create(['is_active' => true]);

    $this->actingAs($admin)->post("/health-centers/{$center->id}/branches", [
        'name' => 'Sucursal Pisos CRUD',
        'opening_time' => '07:00',
        'closing_time' => '18:00',
        'is_active' => true,
    ])->assertRedirect();

    $branch = Ambulatory::query()->where('name', 'Sucursal Pisos CRUD')->firstOrFail();
    $groundFloor = $branch->floors()->firstOrFail();

    // Cannot delete PB when it is the only floor
    $this->actingAs($admin)
        ->delete("/health-centers/{$center->id}/branches/{$branch->id}/floors/{$groundFloor->id}")
        ->assertSessionHasErrors('floor');

    // Duplicate code/order in same branch fails
    $this->actingAs($admin)
        ->post("/health-centers/{$center->id}/branches/{$branch->id}/floors", [
            'code' => 'PB',
            'name' => 'Duplicado',
            'floor_order' => 0,
        ])
        ->assertSessionHasErrors(['code', 'floor_order']);

    // Create basement (order -1) and floor 1 (order 1)
    $this->actingAs($admin)
        ->post("/health-centers/{$center->id}/branches/{$branch->id}/floors", [
            'code' => 's1',
            'name' => 'Sótano 1',
            'floor_order' => -1,
            'is_active' => true,
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post("/health-centers/{$center->id}/branches/{$branch->id}/floors", [
            'code' => 'p1',
            'name' => 'Piso 1',
            'floor_order' => 1,
            'is_active' => true,
        ])
        ->assertRedirect();

    $floor1 = BranchFloor::query()
        ->where('ambulatory_id', $branch->id)
        ->where('code', 'P1')
        ->firstOrFail();

    // Same code/order allowed in a different branch
    $otherBranch = Ambulatory::factory()->create(['health_center_id' => $center->id]);
    $this->actingAs($admin)
        ->post("/health-centers/{$center->id}/branches/{$otherBranch->id}/floors", [
            'code' => 'P1',
            'name' => 'Piso 1 Otra Sede',
            'floor_order' => 1,
        ])
        ->assertRedirect();

    // Update and delete floor1 (empty)
    $this->actingAs($admin)
        ->patch("/health-centers/{$center->id}/branches/{$branch->id}/floors/{$floor1->id}", [
            'code' => 'P1',
            'name' => 'Piso 1 Consulta Externa',
            'floor_order' => 1,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($floor1->fresh()->name)->toBe('Piso 1 Consulta Externa');

    $this->actingAs($admin)
        ->delete("/health-centers/{$center->id}/branches/{$branch->id}/floors/{$floor1->id}")
        ->assertRedirect();

    $this->assertSoftDeleted('branch_floors', ['id' => $floor1->id]);
});

it('supports CRUD for all 5 operational space types and syncs legacy bridges', function (): void {
    $admin = createHierarchySuperuser();
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $floor = BranchFloor::factory()->groundFloor()->create(['ambulatory_id' => $branch->id, 'is_active' => true]);

    $baseUrl = "/health-centers/{$center->id}/branches/{$branch->id}/floors/{$floor->id}/spaces";

    // 1. Room -> mirrors to hospital_rooms (non-bookable)
    $this->actingAs($admin)->post($baseUrl, [
        'space_type' => FacilitySpaceType::Room->value,
        'code' => 'HAB-T1',
        'name' => 'Habitación Suite Test',
        'capacity' => 2,
        'attributes' => [
            'room_type' => 'vip_suite',
            'bed_capacity' => 2,
            'has_oxygen' => true,
            'has_private_bathroom' => true,
            'daily_rate' => 320.50,
        ],
    ])->assertRedirect();

    $roomSpace = FacilitySpace::query()->where('code', 'HAB-T1')->firstOrFail();
    expect($roomSpace->is_bookable)->toBeFalse()
        ->and($roomSpace->legacy_hospital_room_id)->not->toBeNull()
        ->and(HospitalRoom::query()->find($roomSpace->legacy_hospital_room_id)?->bed_capacity)->toBe(2);

    // 2. Office -> mirrors to consulting_rooms (bookable)
    $this->actingAs($admin)->post($baseUrl, [
        'space_type' => FacilitySpaceType::Office->value,
        'code' => 'CON-T1',
        'name' => 'Consultorio Cardiología Test',
        'is_bookable' => true,
        'attributes' => [
            'specialty_focus' => 'Cardiología',
            'has_exam_table' => true,
            'has_telemedicine_kit' => true,
        ],
    ])->assertRedirect();

    $officeSpace = FacilitySpace::query()->where('code', 'CON-T1')->firstOrFail();
    expect($officeSpace->is_bookable)->toBeTrue()
        ->and($officeSpace->legacy_consulting_room_id)->not->toBeNull()
        ->and(ConsultingRoom::query()->find($officeSpace->legacy_consulting_room_id)?->branch_floor_id)->toBe($floor->id);

    // 3. Operating Room -> non-bookable, supports sterilization attributes
    $this->actingAs($admin)->post($baseUrl, [
        'space_type' => FacilitySpaceType::OperatingRoom->value,
        'code' => 'QRX-T1',
        'name' => 'Quirófano Central Test',
        'operational_status' => 'sterilizing',
        'attributes' => [
            'surgery_complexity' => 'high_complexity',
            'sterilization_status' => 'in_sterilization',
            'has_anesthesia_machine' => true,
            'has_laminar_flow' => true,
        ],
    ])->assertRedirect();

    $orSpace = FacilitySpace::query()->where('code', 'QRX-T1')->firstOrFail();
    expect($orSpace->is_bookable)->toBeFalse()
        ->and($orSpace->attributes['surgery_complexity'] ?? null)->toBe('high_complexity');

    // 4. Cubicle -> bookable
    $this->actingAs($admin)->post($baseUrl, [
        'space_type' => FacilitySpaceType::Cubicle->value,
        'code' => 'CUB-T1',
        'name' => 'Cubículo Triaje Test',
        'is_bookable' => true,
        'attributes' => [
            'cubicle_purpose' => 'triage',
            'cleaning_status' => 'clean',
            'has_monitor' => true,
        ],
    ])->assertRedirect();

    $cubicleSpace = FacilitySpace::query()->where('code', 'CUB-T1')->firstOrFail();
    expect($cubicleSpace->is_bookable)->toBeTrue()
        ->and($cubicleSpace->legacy_consulting_room_id)->not->toBeNull();

    // 5. Laboratory -> bookable + biosafety & sterilization
    $this->actingAs($admin)->post($baseUrl, [
        'space_type' => FacilitySpaceType::Laboratory->value,
        'code' => 'LAB-T1',
        'name' => 'Laboratorio Clínico Test',
        'is_bookable' => true,
        'attributes' => [
            'lab_category' => 'clinical',
            'biosafety_level' => 'bsl2',
            'sterilization_status' => 'sterile',
            'has_centrifuge' => true,
            'has_cold_storage' => true,
        ],
    ])->assertRedirect();

    $labSpace = FacilitySpace::query()->where('code', 'LAB-T1')->firstOrFail();
    expect($labSpace->is_bookable)->toBeTrue()
        ->and($labSpace->legacy_consulting_room_id)->not->toBeNull()
        ->and($labSpace->attributes['biosafety_level'] ?? null)->toBe('bsl2');
});
