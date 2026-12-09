<?php

use App\Contracts\GeoCatalogCacheInterface;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Services\Geo\GeoCatalogCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('caches states, municipalities, parishes, and counts with zero SQL queries on cache hit', function (): void {
    Cache::flush();

    $state = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $municipality = Municipality::factory()->create([
        'name' => 'Chacao',
        'state_id' => $state->id,
        'is_active' => true,
    ]);
    Parish::factory()->forMunicipality($municipality)->create([
        'name' => 'Chacao',
        'is_active' => true,
    ]);

    /** @var GeoCatalogCacheInterface $geoCache */
    $geoCache = app(GeoCatalogCacheInterface::class);

    // Warm caches
    expect($geoCache->allStates())->toHaveCount(1)
        ->and($geoCache->activeStates())->toHaveCount(1)
        ->and($geoCache->allMunicipalities())->toHaveCount(1)
        ->and($geoCache->municipalitiesByState($state->id))->toHaveCount(1)
        ->and($geoCache->parishesByMunicipality($municipality->id))->toHaveCount(1)
        ->and($geoCache->geoCounts()['totalParishes'])->toBe(1);

    // Verify all keys exist in cache
    expect(Cache::has(GeoCatalogCache::KEY_STATES_ALL))->toBeTrue()
        ->and(Cache::has(GeoCatalogCache::KEY_STATES_ACTIVE))->toBeTrue()
        ->and(Cache::has(GeoCatalogCache::KEY_MUNICIPALITIES_ALL))->toBeTrue()
        ->and(Cache::has(GeoCatalogCache::municipalitiesByStateKey($state->id, false)))->toBeTrue()
        ->and(Cache::has(GeoCatalogCache::parishesByMunicipalityKey($municipality->id, false)))->toBeTrue()
        ->and(Cache::has(GeoCatalogCache::KEY_GEO_COUNTS))->toBeTrue();

    // Second reads must hit cache with 0 database queries
    DB::flushQueryLog();
    DB::enableQueryLog();

    $geoCache->allStates();
    $geoCache->activeStates();
    $geoCache->allMunicipalities();
    $geoCache->municipalitiesByState($state->id);
    $geoCache->parishesByMunicipality($municipality->id);
    $geoCache->geoCounts();

    expect(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();
});

it('automatically invalidates state cache on create, toggle active, and delete', function (): void {
    Cache::flush();

    /** @var GeoCatalogCacheInterface $geoCache */
    $geoCache = app(GeoCatalogCacheInterface::class);

    $state = State::factory()->create(['name' => 'Aragua', 'is_active' => true]);
    expect($geoCache->activeStates())->toHaveCount(1);

    // Toggle active -> Observer invalidates cache
    $state->update(['is_active' => false]);
    expect($geoCache->activeStates())->toHaveCount(0)
        ->and($geoCache->allStates())->toHaveCount(1);

    // Delete -> Observer invalidates cache
    $state->delete();
    expect($geoCache->allStates())->toHaveCount(0)
        ->and($geoCache->geoCounts()['totalStates'])->toBe(0);
});

it('invalidates both old and new parent state caches when municipality moves state', function (): void {
    Cache::flush();

    /** @var GeoCatalogCacheInterface $geoCache */
    $geoCache = app(GeoCatalogCacheInterface::class);

    $miranda = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $carabobo = State::factory()->create(['name' => 'Carabobo', 'is_active' => true]);

    $municipality = Municipality::factory()->create([
        'name' => 'Municipio Demo',
        'state_id' => $miranda->id,
        'is_active' => true,
    ]);

    expect($geoCache->municipalitiesByState($miranda->id))->toHaveCount(1)
        ->and($geoCache->municipalitiesByState($carabobo->id))->toHaveCount(0);

    // Reassign state_id -> Observer invalidates BOTH states' caches
    $municipality->update(['state_id' => $carabobo->id]);

    expect($geoCache->municipalitiesByState($miranda->id))->toHaveCount(0)
        ->and($geoCache->municipalitiesByState($carabobo->id))->toHaveCount(1);
});

it('automatically invalidates parish cache on create, update, soft-delete, and restore', function (): void {
    Cache::flush();

    /** @var GeoCatalogCacheInterface $geoCache */
    $geoCache = app(GeoCatalogCacheInterface::class);

    $state = State::factory()->create(['name' => 'Distrito Capital']);
    $munA = Municipality::factory()->create(['name' => 'Libertador', 'state_id' => $state->id]);
    $munB = Municipality::factory()->create(['name' => 'Chacao', 'state_id' => $state->id]);

    $parish = Parish::factory()->forMunicipality($munA)->create([
        'name' => 'Catedral',
        'is_active' => true,
    ]);

    expect($geoCache->parishesByMunicipality($munA->id, true))->toHaveCount(1)
        ->and($geoCache->parishesByMunicipality($munB->id, true))->toHaveCount(0);

    // Move parish to munB -> invalidates both munA and munB
    $parish->update(['municipality_id' => $munB->id]);
    expect($geoCache->parishesByMunicipality($munA->id, true))->toHaveCount(0)
        ->and($geoCache->parishesByMunicipality($munB->id, true))->toHaveCount(1);

    // Soft-delete -> invalidates munB
    $parish->delete();
    expect($geoCache->parishesByMunicipality($munB->id, true))->toHaveCount(0);

    // Restore -> invalidates munB again
    $parish->restore();
    expect($geoCache->parishesByMunicipality($munB->id, true))->toHaveCount(1);
});

it('caches paginated tables for states, municipalities, and parishes with X-Geo-Cache headers and granular invalidation', function (): void {
    Cache::flush();

    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    $state = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $municipality = Municipality::factory()->create([
        'name' => 'Chacao',
        'state_id' => $state->id,
        'is_active' => true,
    ]);
    $parish = Parish::factory()->forMunicipality($municipality)->create([
        'name' => 'Chacao Centro',
        'is_active' => true,
    ]);

    // 1. First visits are MISS and populate versioned cache keys
    $statesFirst = $this->actingAs($user)->get('/states');
    $statesFirst->assertOk()->assertHeader('X-Geo-Cache', 'MISS');
    $statesKeyV1 = $statesFirst->headers->get('X-Geo-Cache-Key');
    expect($statesKeyV1)->toStartWith('geo:list:states:v');

    $muniFirst = $this->actingAs($user)->get('/municipalities');
    $muniFirst->assertOk()->assertHeader('X-Geo-Cache', 'MISS');

    $parishFirst = $this->actingAs($user)->get('/parishes');
    $parishFirst->assertOk()->assertHeader('X-Geo-Cache', 'MISS');

    // 2. Second visits (including normalized ?page=1&per_page=10) are HIT with 0 catalog SQL queries
    DB::flushQueryLog();
    DB::enableQueryLog();

    $statesSecond = $this->actingAs($user)->get('/states?page=1&per_page=10');
    $statesSecond->assertOk()
        ->assertHeader('X-Geo-Cache', 'HIT')
        ->assertHeader('X-Geo-Cache-Key', $statesKeyV1);

    $muniSecond = $this->actingAs($user)->get('/municipalities');
    $muniSecond->assertOk()->assertHeader('X-Geo-Cache', 'HIT');

    $parishSecond = $this->actingAs($user)->get('/parishes');
    $parishSecond->assertOk()->assertHeader('X-Geo-Cache', 'HIT');

    $geoQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, '"states"')
            || str_contains($sql, '`states`')
            || str_contains($sql, '"municipalities"')
            || str_contains($sql, '`municipalities`')
            || str_contains($sql, '"parishes"')
            || str_contains($sql, '`parishes`')
        );

    DB::disableQueryLog();
    expect($geoQueries)->toBeEmpty();

    // 3. Updating a Parish invalidates ONLY parishes table (states & municipalities stay HIT)
    $parish->update(['name' => 'Chacao Norte']);

    $this->actingAs($user)->get('/states')->assertOk()->assertHeader('X-Geo-Cache', 'HIT');
    $this->actingAs($user)->get('/municipalities')->assertOk()->assertHeader('X-Geo-Cache', 'HIT');
    $this->actingAs($user)->get('/parishes')->assertOk()->assertHeader('X-Geo-Cache', 'MISS');
    $this->actingAs($user)->get('/parishes')->assertOk()->assertHeader('X-Geo-Cache', 'HIT');

    // 4. Updating a Municipality invalidates municipalities & parishes (states stays HIT)
    $municipality->update(['name' => 'Chacao Renovado']);

    $this->actingAs($user)->get('/states')->assertOk()->assertHeader('X-Geo-Cache', 'HIT');
    $this->actingAs($user)->get('/municipalities')->assertOk()->assertHeader('X-Geo-Cache', 'MISS');
    $this->actingAs($user)->get('/parishes')->assertOk()->assertHeader('X-Geo-Cache', 'MISS');

    // Re-warm municipalities & parishes
    $this->actingAs($user)->get('/municipalities')->assertOk()->assertHeader('X-Geo-Cache', 'HIT');
    $this->actingAs($user)->get('/parishes')->assertOk()->assertHeader('X-Geo-Cache', 'HIT');

    // 5. Updating a State invalidates states, municipalities, AND parishes
    $state->update(['name' => 'Estado Miranda']);

    $statesAfter = $this->actingAs($user)->get('/states');
    $statesAfter->assertOk()->assertHeader('X-Geo-Cache', 'MISS');
    expect($statesAfter->headers->get('X-Geo-Cache-Key'))->not->toBe($statesKeyV1);

    $this->actingAs($user)->get('/municipalities')->assertOk()->assertHeader('X-Geo-Cache', 'MISS');
    $this->actingAs($user)->get('/parishes')->assertOk()->assertHeader('X-Geo-Cache', 'MISS');
});
