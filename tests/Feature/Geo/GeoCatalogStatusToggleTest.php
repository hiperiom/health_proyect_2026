<?php

use App\Contracts\GeoCatalogCacheInterface;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createGeoAdminUser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('keeps deactivated states visible, preserves pagination on toggle, filters by status, and allows reactivation', function (): void {
    $user = createGeoAdminUser();

    $activeState = State::factory()->create(['name' => 'Amazonas', 'is_active' => true]);
    $targetState = State::factory()->create(['name' => 'Anzoátegui', 'is_active' => true]);

    // Deactivate while on a filtered/paginated URL -> redirects back preserving query string
    $this->actingAs($user)
        ->from('/states?page=1&status=all')
        ->patch("/states/{$targetState->id}/toggle-active")
        ->assertRedirect('/states?page=1&status=all');

    expect($targetState->fresh()->is_active)->toBeFalse();

    // Default listing still shows both active and inactive states in deterministic alphabetical order
    $this->actingAs($user)
        ->get('/states')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('states/Index')
            ->has('items.data', 2)
            ->where('items.data.0.id', $activeState->id)
            ->where('items.data.0.isActive', true)
            ->where('items.data.1.id', $targetState->id)
            ->where('items.data.1.isActive', false)
        );

    // Filter only inactive states
    $this->actingAs($user)
        ->get('/states?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('states/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $targetState->id)
            ->where('items.data.0.isActive', false)
            ->where('filters.status', 'inactive')
        );

    // Filter only active states
    $this->actingAs($user)
        ->get('/states?status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('states/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $activeState->id)
        );

    // Reactivate from inactive filter
    $this->actingAs($user)
        ->from('/states?status=inactive')
        ->patch("/states/{$targetState->id}/toggle-active")
        ->assertRedirect('/states?status=inactive');

    expect($targetState->fresh()->is_active)->toBeTrue();
});

it('keeps deactivated municipalities visible, preserves pagination on toggle, filters by status, and allows reactivation', function (): void {
    $user = createGeoAdminUser();

    $state = State::factory()->create(['name' => 'Miranda']);
    $activeMunicipality = Municipality::factory()->create([
        'name' => 'Baruta',
        'state_id' => $state->id,
        'is_active' => true,
    ]);
    $targetMunicipality = Municipality::factory()->create([
        'name' => 'Chacao',
        'state_id' => $state->id,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->from('/municipalities?page=2&search=Cha')
        ->patch("/municipalities/{$targetMunicipality->id}/toggle-active")
        ->assertRedirect('/municipalities?page=2&search=Cha');

    expect($targetMunicipality->fresh()->is_active)->toBeFalse();

    $this->actingAs($user)
        ->get('/municipalities?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('municipalities/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $targetMunicipality->id)
            ->where('items.data.0.isActive', false)
        );

    $this->actingAs($user)
        ->get('/municipalities?status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('municipalities/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $activeMunicipality->id)
        );

    $this->actingAs($user)
        ->from('/municipalities?status=inactive')
        ->patch("/municipalities/{$targetMunicipality->id}/toggle-active")
        ->assertRedirect('/municipalities?status=inactive');

    expect($targetMunicipality->fresh()->is_active)->toBeTrue();
});

it('keeps deactivated parishes visible, preserves filters on toggle, filters by status, and allows reactivation', function (): void {
    $user = createGeoAdminUser();

    $state = State::factory()->create(['name' => 'Distrito Capital']);
    $municipality = Municipality::factory()->create(['name' => 'Libertador', 'state_id' => $state->id]);
    $activeParish = Parish::factory()->forMunicipality($municipality)->create([
        'name' => 'Catedral',
        'is_active' => true,
    ]);
    $targetParish = Parish::factory()->forMunicipality($municipality)->create([
        'name' => 'El Recreo',
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->from("/parishes?state_id={$state->id}&status=all")
        ->patch("/parishes/{$targetParish->id}/toggle-active")
        ->assertRedirect("/parishes?state_id={$state->id}&status=all");

    expect($targetParish->fresh()->is_active)->toBeFalse();

    $this->actingAs($user)
        ->get('/parishes?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parishes/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $targetParish->id)
            ->where('items.data.0.is_active', false)
            ->where('filters.status', 'inactive')
        );

    $this->actingAs($user)
        ->get('/parishes?status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('parishes/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $activeParish->id)
        );

    $this->actingAs($user)
        ->from('/parishes?status=inactive')
        ->patch("/parishes/{$targetParish->id}/toggle-active")
        ->assertRedirect('/parishes?status=inactive');

    expect($targetParish->fresh()->is_active)->toBeTrue();
});

it('cascades deactivation from a state to all its municipalities and parishes and invalidates geo cache', function (): void {
    $user = createGeoAdminUser();
    $geoCache = app(GeoCatalogCacheInterface::class);

    $targetState = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $otherState = State::factory()->create(['name' => 'Carabobo', 'is_active' => true]);

    $mirandaMuniA = Municipality::factory()->create(['name' => 'Baruta', 'state_id' => $targetState->id, 'is_active' => true]);
    $mirandaMuniB = Municipality::factory()->create(['name' => 'Chacao', 'state_id' => $targetState->id, 'is_active' => true]);
    $caraboboMuni = Municipality::factory()->create(['name' => 'Valencia', 'state_id' => $otherState->id, 'is_active' => true]);

    $parishA = Parish::factory()->forMunicipality($mirandaMuniA)->create(['name' => 'El Cafetal', 'is_active' => true]);
    $parishB = Parish::factory()->forMunicipality($mirandaMuniB)->create(['name' => 'Chacao Centro', 'is_active' => true]);
    $otherParish = Parish::factory()->forMunicipality($caraboboMuni)->create(['name' => 'San José', 'is_active' => true]);

    // Warm up Redis/cache entries before deactivation
    expect($geoCache->activeStates())->toHaveCount(2)
        ->and($geoCache->activeMunicipalities())->toHaveCount(3)
        ->and($geoCache->municipalitiesByState($targetState->id, onlyActive: true))->toHaveCount(2)
        ->and($geoCache->parishesByMunicipality($mirandaMuniA->id, onlyActive: true))->toHaveCount(1)
        ->and($geoCache->parishesByMunicipality($mirandaMuniB->id, onlyActive: true))->toHaveCount(1);

    // Deactivate Miranda
    $this->actingAs($user)
        ->from('/states')
        ->patch("/states/{$targetState->id}/toggle-active")
        ->assertRedirect('/states');

    // Target state + all its municipalities & parishes must be inactive
    expect($targetState->fresh()->is_active)->toBeFalse()
        ->and($mirandaMuniA->fresh()->is_active)->toBeFalse()
        ->and($mirandaMuniB->fresh()->is_active)->toBeFalse()
        ->and($parishA->fresh()->is_active)->toBeFalse()
        ->and($parishB->fresh()->is_active)->toBeFalse();

    // Unrelated state, municipality, and parish remain active
    expect($otherState->fresh()->is_active)->toBeTrue()
        ->and($caraboboMuni->fresh()->is_active)->toBeTrue()
        ->and($otherParish->fresh()->is_active)->toBeTrue();

    // Cache reflects updated active counts and collections immediately
    expect($geoCache->activeStates())->toHaveCount(1)
        ->and($geoCache->activeMunicipalities())->toHaveCount(1)
        ->and($geoCache->municipalitiesByState($targetState->id, onlyActive: true))->toBeEmpty()
        ->and($geoCache->parishesByMunicipality($mirandaMuniA->id, onlyActive: true))->toBeEmpty()
        ->and($geoCache->parishesByMunicipality($mirandaMuniB->id, onlyActive: true))->toBeEmpty()
        ->and($geoCache->geoCounts()['activeStates'])->toBe(1)
        ->and($geoCache->geoCounts()['activeMunicipalities'])->toBe(1)
        ->and($geoCache->geoCounts()['activeParishes'])->toBe(1);

    // Reactivating the state does not automatically reactivate its children
    $this->actingAs($user)
        ->from('/states')
        ->patch("/states/{$targetState->id}/toggle-active")
        ->assertRedirect('/states');

    expect($targetState->fresh()->is_active)->toBeTrue()
        ->and($mirandaMuniA->fresh()->is_active)->toBeFalse()
        ->and($parishA->fresh()->is_active)->toBeFalse();
});

it('cascades deactivation from a municipality to all its parishes and invalidates geo cache', function (): void {
    $user = createGeoAdminUser();
    $geoCache = app(GeoCatalogCacheInterface::class);

    $state = State::factory()->create(['name' => 'Distrito Capital', 'is_active' => true]);
    $targetMuni = Municipality::factory()->create(['name' => 'Libertador', 'state_id' => $state->id, 'is_active' => true]);
    $siblingMuni = Municipality::factory()->create(['name' => 'Sucre', 'state_id' => $state->id, 'is_active' => true]);

    $parish1 = Parish::factory()->forMunicipality($targetMuni)->create(['name' => 'Catedral', 'is_active' => true]);
    $parish2 = Parish::factory()->forMunicipality($targetMuni)->create(['name' => 'El Recreo', 'is_active' => true]);
    $siblingParish = Parish::factory()->forMunicipality($siblingMuni)->create(['name' => 'Petare', 'is_active' => true]);

    // Warm up cache
    expect($geoCache->parishesByMunicipality($targetMuni->id, onlyActive: true))->toHaveCount(2)
        ->and($geoCache->parishesByMunicipality($siblingMuni->id, onlyActive: true))->toHaveCount(1);

    // Deactivate Libertador
    $this->actingAs($user)
        ->from('/municipalities')
        ->patch("/municipalities/{$targetMuni->id}/toggle-active")
        ->assertRedirect('/municipalities');

    // Target municipality + its parishes are inactive; state & sibling stay active
    expect($targetMuni->fresh()->is_active)->toBeFalse()
        ->and($parish1->fresh()->is_active)->toBeFalse()
        ->and($parish2->fresh()->is_active)->toBeFalse()
        ->and($state->fresh()->is_active)->toBeTrue()
        ->and($siblingMuni->fresh()->is_active)->toBeTrue()
        ->and($siblingParish->fresh()->is_active)->toBeTrue();

    // Cache reflects updated active parishes immediately
    expect($geoCache->parishesByMunicipality($targetMuni->id, onlyActive: true))->toBeEmpty()
        ->and($geoCache->parishesByMunicipality($siblingMuni->id, onlyActive: true))->toHaveCount(1)
        ->and($geoCache->geoCounts()['activeMunicipalities'])->toBe(1)
        ->and($geoCache->geoCounts()['activeParishes'])->toBe(1);
});
