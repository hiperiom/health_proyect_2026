<?php

use App\Models\Module;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function createParishSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('redirects guests away from parishes', function (): void {
    $this->get('/parishes')->assertRedirect('/login');
});

it('forbids users whose active role lacks parishes module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'parishes'],
        ['display_name' => 'Parroquias']
    );

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get('/parishes')
        ->assertForbidden();
});

it('enforces granular policy permissions for read-only roles on parishes', function (): void {
    $module = Module::query()->firstOrCreate(
        ['name' => 'parishes'],
        ['display_name' => 'Parroquias']
    );

    $readPermission = Permission::query()->firstOrCreate(
        ['slug' => 'parishes.read'],
        ['name' => 'View', 'module' => 'parishes']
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

    $state = State::factory()->create(['name' => 'Miranda']);
    $municipality = Municipality::factory()->create(['name' => 'Chacao', 'state_id' => $state->id]);
    $parish = Parish::factory()->forMunicipality($municipality)->create(['name' => 'Chacao']);

    $this->actingAs($user)
        ->get('/parishes')
        ->assertOk();

    $this->actingAs($user)
        ->post('/parishes', [
            'name' => 'Altamira',
            'municipality_id' => $municipality->id,
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->patch("/parishes/{$parish->id}", [
            'name' => 'Chacao Centro',
            'municipality_id' => $municipality->id,
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->patch("/parishes/{$parish->id}/toggle-active")
        ->assertForbidden();

    $this->actingAs($user)
        ->delete("/parishes/{$parish->id}")
        ->assertForbidden();
});

it('lists, searches, and filters parishes by state and municipality', function (): void {
    $user = createParishSuperuser();

    $miranda = State::factory()->create(['name' => 'Miranda']);
    $carabobo = State::factory()->create(['name' => 'Carabobo']);

    $baruta = Municipality::factory()->create(['name' => 'Baruta', 'state_id' => $miranda->id]);
    $valencia = Municipality::factory()->create(['name' => 'Valencia', 'state_id' => $carabobo->id]);

    Parish::factory()->forMunicipality($baruta)->create([
        'name' => 'El Cafetal',
        'value' => 'MI-0302',
    ]);
    Parish::factory()->forMunicipality($valencia)->create([
        'name' => 'San José',
        'value' => 'CA-0402',
    ]);

    $this->actingAs($user)
        ->get('/parishes?search=MI-0302')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parishes/Index')
            ->has('items.data', 1)
            ->where('items.data.0.name', 'El Cafetal')
            ->where('items.data.0.municipality.name', 'Baruta')
            ->where('items.data.0.municipality.state.name', 'Miranda')
        );

    $this->actingAs($user)
        ->get("/parishes?state_id={$carabobo->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parishes/Index')
            ->has('items.data', 1)
            ->where('items.data.0.name', 'San José')
        );

    $this->actingAs($user)
        ->get("/parishes?municipality_id={$baruta->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parishes/Index')
            ->has('items.data', 1)
            ->where('items.data.0.name', 'El Cafetal')
        );
});

it('creates, validates per-municipality uniqueness, edits, updates, and soft-deletes parishes', function (): void {
    $user = createParishSuperuser();

    $state = State::factory()->create(['name' => 'Distrito Capital']);
    $libertador = Municipality::factory()->create(['name' => 'Libertador', 'state_id' => $state->id]);
    $valencia = Municipality::factory()->create(['name' => 'Valencia', 'state_id' => $state->id]);

    $this->actingAs($user)
        ->post('/parishes', [
            'name' => 'Catedral',
            'description' => 'Parroquia histórica',
            'value' => 'DC-0101',
            'municipality_id' => $libertador->id,
        ])
        ->assertRedirect('/parishes');

    // Duplicate name inside the same municipality must fail
    $this->actingAs($user)
        ->post('/parishes', [
            'name' => 'Catedral',
            'municipality_id' => $libertador->id,
        ])
        ->assertSessionHasErrors('name');

    // Same name inside a different municipality is allowed
    $this->actingAs($user)
        ->post('/parishes', [
            'name' => 'Catedral',
            'value' => 'CA-0401',
            'municipality_id' => $valencia->id,
        ])
        ->assertRedirect('/parishes');

    $parish = Parish::query()
        ->where('municipality_id', $libertador->id)
        ->where('name', 'Catedral')
        ->firstOrFail();

    $this->actingAs($user)
        ->get("/parishes/{$parish->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parishes/Index')
            ->where('item.id', $parish->id)
            ->has('items.data', 2)
            ->has('availableStates')
            ->has('availableMunicipalities')
        );

    $this->actingAs($user)
        ->patch("/parishes/{$parish->id}", [
            'name' => 'Catedral Centro',
            'description' => 'Actualizada',
            'value' => 'DC-0101-A',
            'municipality_id' => $libertador->id,
        ])
        ->assertRedirect('/parishes');

    expect($parish->fresh()->name)->toBe('Catedral Centro')
        ->and($parish->fresh()->value)->toBe('DC-0101-A')
        ->and($parish->fresh()->is_active)->toBeTrue();

    $this->actingAs($user)
        ->patch("/parishes/{$parish->id}/toggle-active")
        ->assertRedirect('/parishes');

    expect($parish->fresh()->is_active)->toBeFalse();

    $this->actingAs($user)
        ->delete("/parishes/{$parish->id}")
        ->assertRedirect('/parishes');

    $this->assertSoftDeleted('parishes', ['id' => $parish->id]);

    // Soft-deleted parish name can be reused in the same municipality
    $this->actingAs($user)
        ->post('/parishes', [
            'name' => 'Catedral Centro',
            'municipality_id' => $libertador->id,
        ])
        ->assertRedirect('/parishes');

    expect(Parish::query()->where('municipality_id', $libertador->id)->where('name', 'Catedral Centro')->count())->toBe(1)
        ->and(Parish::withTrashed()->where('municipality_id', $libertador->id)->where('name', 'Catedral Centro')->count())->toBe(2);
});
