<?php

use App\Models\ConsultingRoom;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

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

it('seeds 10 default consulting rooms and protects access by auth and module permissions', function (): void {
    $this->get('/consulting-rooms')->assertRedirect('/login');

    expect(ConsultingRoom::query()->count())->toBe(10);

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/consulting-rooms')
        ->assertForbidden();

    // Read-only role can view index but cannot create
    $readOnlyRole = Role::query()->create(['name' => 'Consulta Salas', 'slug' => 'consulta-salas']);
    $module = Module::query()->where('name', 'consulting-rooms')->firstOrFail();
    $readPermission = Permission::query()->where('slug', 'consulting-rooms.read')->firstOrFail();
    DB::table('roles_modules')->insert([
        'role_id' => $readOnlyRole->id,
        'module_id' => $module->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('roles_modules_permissions')->insert([
        'role_id' => $readOnlyRole->id,
        'module_id' => $module->id,
        'permission_id' => $readPermission->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $reader = User::factory()->create(['active_role_id' => $readOnlyRole->id]);
    $reader->roles()->sync([$readOnlyRole->id]);

    $this->actingAs($reader)
        ->get('/consulting-rooms')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('consulting_rooms/Index')
            ->has('items.data', 10)
        );

    $this->actingAs($reader)
        ->post('/consulting-rooms', [
            'code' => 'CON-999',
            'name' => 'Consultorio 999',
        ])
        ->assertForbidden();
});

it('supports full CRUD, search, status filtering, toggle active, and soft delete for consulting rooms', function (): void {
    $admin = createConsultingRoomSuperuser();

    // Create a new consulting room
    $this->actingAs($admin)
        ->post('/consulting-rooms', [
            'code' => 'con-401',
            'name' => 'Consultorio 401',
            'floor' => 'Piso 4',
            'wing' => 'Ala Quirúrgica',
            'description' => 'Sala de evaluación preoperatoria.',
            'is_active' => true,
        ])
        ->assertRedirect('/consulting-rooms');

    $room = ConsultingRoom::query()->where('code', 'CON-401')->firstOrFail();
    expect($room->name)->toBe('Consultorio 401')
        ->and($room->is_active)->toBeTrue();

    // Search filter finds it
    $this->actingAs($admin)
        ->get('/consulting-rooms?search=CON-401')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('consulting_rooms/Index')
            ->has('items.data', 1)
            ->where('items.data.0.code', 'CON-401')
        );

    // Edit & Update
    $this->actingAs($admin)
        ->get("/consulting-rooms/{$room->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('consulting_rooms/Index')
            ->where('item.id', $room->id)
        );

    $this->actingAs($admin)
        ->patch("/consulting-rooms/{$room->id}", [
            'code' => 'CON-401',
            'name' => 'Consultorio 401 VIP',
            'floor' => 'Piso 4',
            'wing' => 'Ala Norte',
            'description' => 'Actualizado.',
            'is_active' => true,
        ])
        ->assertRedirect('/consulting-rooms');

    expect($room->fresh()->name)->toBe('Consultorio 401 VIP');

    // Toggle active -> inactive, verify inactive filter
    $this->actingAs($admin)
        ->patch("/consulting-rooms/{$room->id}/toggle-active")
        ->assertRedirect();

    expect($room->fresh()->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->get('/consulting-rooms?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.id', $room->id)
        );

    // Soft delete
    $this->actingAs($admin)
        ->delete("/consulting-rooms/{$room->id}")
        ->assertRedirect('/consulting-rooms');

    $this->assertSoftDeleted('consulting_rooms', ['id' => $room->id]);
});
