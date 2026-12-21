<?php

use App\Enums\FacilitySpaceType;
use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\ConsultingRoom;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\Role;
use App\Models\User;

function createConsultingRoomSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('seeds default consulting rooms and redirects legacy /consulting-rooms to consolidated /health-centers', function (): void {
    $this->get('/consulting-rooms')->assertRedirect('/login');

    expect(ConsultingRoom::query()->count())->toBeGreaterThanOrEqual(10);

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/consulting-rooms')
        ->assertForbidden();

    $admin = createConsultingRoomSuperuser();

    $this->actingAs($admin)
        ->get('/consulting-rooms')
        ->assertRedirect('/health-centers?tab=spaces&space_type=office');
});

it('manages consulting offices through consolidated /health-centers spaces and mirrors consulting_rooms', function (): void {
    $admin = createConsultingRoomSuperuser();
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $floor = BranchFloor::factory()->groundFloor()->create(['ambulatory_id' => $branch->id, 'is_active' => true]);
    $baseUrl = "/health-centers/{$center->id}/branches/{$branch->id}/floors/{$floor->id}/spaces";

    $this->actingAs($admin)
        ->post($baseUrl, [
            'space_type' => FacilitySpaceType::Office->value,
            'code' => 'con-401',
            'name' => 'Consultorio 401',
            'wing' => 'Ala Quirúrgica',
            'is_bookable' => true,
            'notes' => 'Sala de evaluación preoperatoria.',
            'is_active' => true,
        ])
        ->assertRedirect();

    $space = FacilitySpace::query()->where('code', 'CON-401')->firstOrFail();
    $room = ConsultingRoom::query()->findOrFail($space->legacy_consulting_room_id);
    expect($room->name)->toBe('Consultorio 401')
        ->and($room->is_active)->toBeTrue();

    $this->actingAs($admin)
        ->patch("{$baseUrl}/{$space->id}", [
            'space_type' => FacilitySpaceType::Office->value,
            'code' => 'CON-401',
            'name' => 'Consultorio 401 VIP',
            'wing' => 'Ala Norte',
            'is_bookable' => true,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($room->fresh()->name)->toBe('Consultorio 401 VIP');

    $this->actingAs($admin)
        ->patch("{$baseUrl}/{$space->id}/toggle-active")
        ->assertRedirect();

    expect($space->fresh()->is_active)->toBeFalse()
        ->and($room->fresh()->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->delete("{$baseUrl}/{$space->id}")
        ->assertRedirect();

    $this->assertSoftDeleted('facility_spaces', ['id' => $space->id]);
    $this->assertSoftDeleted('consulting_rooms', ['id' => $room->id]);
});
