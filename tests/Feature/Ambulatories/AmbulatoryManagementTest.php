<?php

use App\Enums\ModuleType;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createAmbulatorySuperuser(): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('registers ambulatories as a crud module and enforces role and permission access', function (): void {
    $this->get('/ambulatories')->assertRedirect('/login');

    $module = Module::query()->where('name', 'ambulatories')->firstOrFail();
    expect($module->display_name)->toBe('Sucursales')
        ->and($module->type)->toBe(ModuleType::Crud);

    foreach (['ambulatories.read', 'ambulatories.create', 'ambulatories.update', 'ambulatories.delete'] as $slug) {
        expect(Permission::query()->where('slug', $slug)->exists())->toBeTrue();
    }

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/ambulatories')
        ->assertForbidden();

    $superuser = createAmbulatorySuperuser();

    $this->actingAs($superuser)
        ->get('/ambulatories')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ambulatories/Index')
            ->has('items.data')
        );
});

it('supports creating, filtering, updating with image, toggling status, and soft deleting ambulatories', function (): void {
    Storage::fake('public');

    $superuser = createAmbulatorySuperuser();

    $center = HealthCenter::factory()->create(['name' => 'Clínica Padre Test']);

    // Create with parent health center, coordinates (auto-normalized to Google Maps URL) and reference photo
    $photo = UploadedFile::fake()->image('fachada.jpg', 640, 480);

    $this->actingAs($superuser)
        ->post('/ambulatories', [
            'health_center_id' => $center->id,
            'name' => 'Sucursal Los Palos Grandes',
            'description' => 'Sede con consulta externa y laboratorio.',
            'google_maps_url' => '10.4981, -66.8425',
            'image' => $photo,
            'is_active' => true,
        ])
        ->assertRedirect('/ambulatories');

    $ambulatory = Ambulatory::query()->where('name', 'Sucursal Los Palos Grandes')->firstOrFail();

    expect($ambulatory->health_center_id)->toBe($center->id)
        ->and($ambulatory->google_maps_url)->toBe('https://www.google.com/maps?q=10.4981,-66.8425')
        ->and($ambulatory->is_active)->toBeTrue()
        ->and($ambulatory->image)->not->toBeNull();

    Storage::disk('public')->assertExists($ambulatory->image);

    // Validation rejects duplicate name and non-Google-Maps URLs
    $this->actingAs($superuser)
        ->post('/ambulatories', [
            'name' => 'Sucursal Los Palos Grandes',
            'google_maps_url' => 'https://example.com/not-a-map',
        ])
        ->assertSessionHasErrors(['name', 'google_maps_url']);

    // Update name, detach health center (standalone branch), replace map URL, and remove photo
    $previousImage = $ambulatory->image;

    $this->actingAs($superuser)
        ->patch("/ambulatories/{$ambulatory->id}", [
            'health_center_id' => 'none',
            'name' => 'Sucursal Los Palos Grandes Sur',
            'description' => 'Descripción actualizada.',
            'google_maps_url' => 'https://maps.google.com/?q=10.4982,-66.8426',
            'remove_image' => true,
            'is_active' => true,
        ])
        ->assertRedirect('/ambulatories');

    $ambulatory->refresh();
    expect($ambulatory->name)->toBe('Sucursal Los Palos Grandes Sur')
        ->and($ambulatory->health_center_id)->toBeNull()
        ->and($ambulatory->image)->toBeNull();

    Storage::disk('public')->assertMissing($previousImage);

    // Toggle active status
    $this->actingAs($superuser)
        ->patch("/ambulatories/{$ambulatory->id}/toggle-active")
        ->assertRedirect('/ambulatories');

    expect($ambulatory->refresh()->is_active)->toBeFalse();

    // Filter inactive status
    $this->actingAs($superuser)
        ->get('/ambulatories?status=inactive&search=Palos')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ambulatories/Index')
            ->where('items.data.0.id', $ambulatory->id)
        );

    // Soft-delete
    $this->actingAs($superuser)
        ->delete("/ambulatories/{$ambulatory->id}")
        ->assertRedirect('/ambulatories');

    expect(Ambulatory::query()->find($ambulatory->id))->toBeNull()
        ->and(Ambulatory::withTrashed()->find($ambulatory->id))->not->toBeNull();
});
