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

it('redirects deprecated /ambulatories index to consolidated /health-centers with permission checks', function (): void {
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
        ->get('/ambulatories?status=active')
        ->assertRedirect('/health-centers?tab=branches&status=active');
});

it('manages branches with automatic ground floor, image upload, toggle, and soft delete inside /health-centers', function (): void {
    Storage::fake('public');

    $superuser = createAmbulatorySuperuser();
    $center = HealthCenter::factory()->create(['name' => 'Clínica Padre Test']);
    $photo = UploadedFile::fake()->image('fachada.jpg', 640, 480);

    $this->actingAs($superuser)
        ->post("/health-centers/{$center->id}/branches", [
            'name' => 'Sucursal Los Palos Grandes',
            'description' => 'Sede con consulta externa y laboratorio.',
            'google_maps_url' => '10.4981, -66.8425',
            'opening_time' => '07:30',
            'closing_time' => '17:00',
            'image' => $photo,
            'is_active' => true,
        ])
        ->assertRedirect();

    $ambulatory = Ambulatory::query()->where('name', 'Sucursal Los Palos Grandes')->firstOrFail();

    expect($ambulatory->health_center_id)->toBe($center->id)
        ->and($ambulatory->google_maps_url)->toBe('https://www.google.com/maps?q=10.4981,-66.8425')
        ->and($ambulatory->opening_time)->toBe('07:30')
        ->and($ambulatory->closing_time)->toBe('17:00')
        ->and($ambulatory->is_active)->toBeTrue()
        ->and($ambulatory->image)->not->toBeNull()
        ->and($ambulatory->floors()->where('code', 'PB')->where('floor_order', 0)->exists())->toBeTrue();

    Storage::disk('public')->assertExists($ambulatory->image);

    $previousImage = $ambulatory->image;

    $this->actingAs($superuser)
        ->patch("/health-centers/{$center->id}/branches/{$ambulatory->id}", [
            'name' => 'Sucursal Los Palos Grandes Sur',
            'description' => 'Descripción actualizada.',
            'google_maps_url' => 'https://maps.google.com/?q=10.4982,-66.8426',
            'opening_time' => '08:00',
            'closing_time' => '19:00',
            'remove_image' => true,
            'is_active' => true,
        ])
        ->assertRedirect();

    $ambulatory->refresh();
    expect($ambulatory->name)->toBe('Sucursal Los Palos Grandes Sur')
        ->and($ambulatory->opening_time)->toBe('08:00')
        ->and($ambulatory->closing_time)->toBe('19:00')
        ->and($ambulatory->image)->toBeNull();

    Storage::disk('public')->assertMissing($previousImage);

    $this->actingAs($superuser)
        ->patch("/health-centers/{$center->id}/branches/{$ambulatory->id}/toggle-active")
        ->assertRedirect();

    expect($ambulatory->refresh()->is_active)->toBeFalse();

    $this->actingAs($superuser)
        ->delete("/health-centers/{$center->id}/branches/{$ambulatory->id}")
        ->assertRedirect();

    expect(Ambulatory::query()->find($ambulatory->id))->toBeNull()
        ->and(Ambulatory::withTrashed()->find($ambulatory->id))->not->toBeNull();
});
