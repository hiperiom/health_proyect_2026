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

function createHealthCenterSuperuser(): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('registers health-centers as a CRUD module and enforces role and permission access', function (): void {
    $this->get('/health-centers')->assertRedirect('/login');

    $module = Module::query()->where('name', 'health-centers')->firstOrFail();
    expect($module->display_name)->toBe('Centros de Salud')
        ->and($module->type)->toBe(ModuleType::Crud);

    foreach (['health-centers.read', 'health-centers.create', 'health-centers.update', 'health-centers.delete'] as $slug) {
        expect(Permission::query()->where('slug', $slug)->exists())->toBeTrue();
    }

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/health-centers')
        ->assertForbidden();

    $superuser = createHealthCenterSuperuser();

    $this->actingAs($superuser)
        ->get('/health-centers')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('health_centers/Index')
            ->has('items.data')
            ->has('centerTypes')
            ->has('branchOptions')
        );
});

it('supports standalone health centers and health centers with child branches, plus filters, toggle, and safe delete', function (): void {
    Storage::fake('public');

    $superuser = createHealthCenterSuperuser();
    $branchA = Ambulatory::factory()->create(['name' => 'Sucursal Norte Test', 'health_center_id' => null]);
    $branchB = Ambulatory::factory()->create(['name' => 'Sucursal Sur Test', 'health_center_id' => null]);

    // 1. Create a standalone Health Center (without branches)
    $this->actingAs($superuser)
        ->post('/health-centers', [
            'name' => 'Centro Diagnóstico Único',
            'center_type' => 'centro_diagnostico',
            'tax_id' => 'J-99887766-1',
            'phone' => '+58 212-1002000',
            'email' => 'unico@salud.test',
            'description' => 'Sede única sin sucursales.',
            'google_maps_url' => '10.5010, -66.8510',
            'is_active' => true,
            'branch_ids' => [],
        ])
        ->assertRedirect('/health-centers');

    $standalone = HealthCenter::query()->where('name', 'Centro Diagnóstico Único')->firstOrFail();
    expect($standalone->branches()->count())->toBe(0)
        ->and($standalone->google_maps_url)->toBe('https://www.google.com/maps?q=10.5010,-66.8510');

    // 2. Create a multi-branch Health Center with child Sucursales and photo
    $photo = UploadedFile::fake()->image('centro.jpg', 640, 480);

    $this->actingAs($superuser)
        ->post('/health-centers', [
            'name' => 'Red Clínica Integral',
            'center_type' => 'red_ambulatoria',
            'tax_id' => 'J-11223344-5',
            'image' => $photo,
            'is_active' => true,
            'branch_ids' => [$branchA->id, $branchB->id],
        ])
        ->assertRedirect('/health-centers');

    $multiBranch = HealthCenter::query()->where('name', 'Red Clínica Integral')->firstOrFail();
    expect($multiBranch->branches()->count())->toBe(2)
        ->and($branchA->fresh()->health_center_id)->toBe($multiBranch->id)
        ->and($branchB->fresh()->health_center_id)->toBe($multiBranch->id);

    Storage::disk('public')->assertExists($multiBranch->image);

    // 3. Filter with_branches vs without_branches
    $this->actingAs($superuser)
        ->get('/health-centers?branches_filter=with_branches&search=Red+Clínica+Integral')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.id', $multiBranch->id)
            ->where('items.data.0.branchesCount', 2)
        );

    $this->actingAs($superuser)
        ->get('/health-centers?branches_filter=without_branches&search=Único')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.id', $standalone->id)
            ->where('items.data.0.branchesCount', 0)
        );

    // 4. Update linked branches (keep only branchA) and toggle status
    $this->actingAs($superuser)
        ->patch("/health-centers/{$multiBranch->id}", [
            'name' => 'Red Clínica Integral Actualizada',
            'center_type' => 'hospital',
            'is_active' => true,
            'branch_ids' => [$branchA->id],
        ])
        ->assertRedirect('/health-centers');

    expect($branchA->fresh()->health_center_id)->toBe($multiBranch->id)
        ->and($branchB->fresh()->health_center_id)->toBeNull();

    $this->actingAs($superuser)
        ->patch("/health-centers/{$multiBranch->id}/toggle-active")
        ->assertRedirect();

    expect($multiBranch->fresh()->is_active)->toBeFalse();

    // 5. Deleting a Health Center detaches child branches cleanly without deleting them
    $this->actingAs($superuser)
        ->delete("/health-centers/{$multiBranch->id}")
        ->assertRedirect('/health-centers');

    expect(HealthCenter::query()->find($multiBranch->id))->toBeNull()
        ->and(HealthCenter::withTrashed()->find($multiBranch->id))->not->toBeNull()
        ->and($branchA->fresh()->health_center_id)->toBeNull()
        ->and(Ambulatory::query()->find($branchA->id))->not->toBeNull();
});
