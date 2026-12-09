<?php

use App\Contracts\GeoCatalogCacheInterface;
use App\Models\Municipality;
use App\Models\Parish;
use App\Models\State;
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
