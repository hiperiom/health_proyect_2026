<?php

use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createMedicalSpecialtySuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('redirects guests away from medical specialties', function (): void {
    $this->get('/medical-specialties')->assertRedirect('/login');
});

it('forbids users whose active role lacks medical-specialties module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'medical-specialties'],
        ['display_name' => 'Especialidades Médicas']
    );

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    $this->actingAs($user)
        ->get('/medical-specialties')
        ->assertForbidden();
});

it('enforces granular policy permissions for roles with read-only access', function (): void {
    $module = Module::query()->firstOrCreate(
        ['name' => 'medical-specialties'],
        ['display_name' => 'Especialidades Médicas']
    );

    $readPermission = Permission::query()->firstOrCreate(
        ['slug' => 'medical-specialties.read'],
        ['name' => 'View', 'module' => 'medical-specialties']
    );

    $doctorRole = Role::query()->firstOrCreate(
        ['slug' => 'doctor'],
        ['name' => 'Doctor']
    );

    DB::table('roles_modules')->insertOrIgnore([
        'role_id' => $doctorRole->id,
        'module_id' => $module->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('roles_modules_permissions')->insertOrIgnore([
        'role_id' => $doctorRole->id,
        'module_id' => $module->id,
        'permission_id' => $readPermission->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $existing = MedicalSpecialty::factory()->create(['name' => 'Dermatología']);

    $this->actingAs($doctor)
        ->get('/medical-specialties')
        ->assertOk();

    $this->actingAs($doctor)
        ->post('/medical-specialties', ['name' => 'Oftalmología'])
        ->assertForbidden();

    $this->actingAs($doctor)
        ->patch("/medical-specialties/{$existing->id}", ['name' => 'Dermatología Clínica'])
        ->assertForbidden();

    $this->actingAs($doctor)
        ->patch("/medical-specialties/{$existing->id}/toggle-active")
        ->assertForbidden();

    $this->actingAs($doctor)
        ->delete("/medical-specialties/{$existing->id}")
        ->assertForbidden();
});

it('lists, searches, and filters medical specialties by hierarchy', function (): void {
    $user = createMedicalSpecialtySuperuser();

    $cardiology = MedicalSpecialty::factory()->create([
        'name' => 'Cardiología',
        'description' => 'Corazón y sistema vascular',
    ]);
    MedicalSpecialty::factory()->withParent($cardiology)->create([
        'name' => 'Cardiología Pediátrica',
    ]);
    MedicalSpecialty::factory()->create([
        'name' => 'Neurología',
    ]);

    $this->actingAs($user)
        ->get('/medical-specialties?search=Cardio')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_specialties/Index')
            ->has('items.data', 2)
            ->has('availableParents', 3)
        );

    $this->actingAs($user)
        ->get('/medical-specialties?parent_id=root')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_specialties/Index')
            ->has('items.data', 2)
        );

    $this->actingAs($user)
        ->get("/medical-specialties?parent_id={$cardiology->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_specialties/Index')
            ->has('items.data', 1)
            ->where('items.data.0.name', 'Cardiología Pediátrica')
            ->where('items.data.0.parent.name', 'Cardiología')
        );
});

it('creates, edits, updates with image management, and prevents circular parents', function (): void {
    Storage::fake('public');

    $user = createMedicalSpecialtySuperuser();

    $parent = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);
    $image = UploadedFile::fake()->image('neonatologia.png', 300, 300);

    $this->actingAs($user)
        ->post('/medical-specialties', [
            'name' => 'Neonatología',
            'description' => 'Cuidados del recién nacido',
            'parent_id' => $parent->id,
            'image' => $image,
        ])
        ->assertRedirect('/medical-specialties');

    $created = MedicalSpecialty::query()->where('name', 'Neonatología')->firstOrFail();

    expect($created->parent_id)->toBe($parent->id)
        ->and($created->image)->not->toBeNull();
    Storage::disk('public')->assertExists($created->image);

    // Edit page includes items, item, and availableParents
    $this->actingAs($user)
        ->get("/medical-specialties/{$created->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_specialties/Index')
            ->where('item.id', $created->id)
            ->has('items.data')
            ->has('availableParents')
        );

    // Prevent circular hierarchy: parent cannot depend on its own child
    $this->actingAs($user)
        ->patch("/medical-specialties/{$parent->id}", [
            'name' => 'Pediatría',
            'parent_id' => $created->id,
        ])
        ->assertSessionHasErrors('parent_id');

    // Prevent self-parenting
    $this->actingAs($user)
        ->patch("/medical-specialties/{$created->id}", [
            'name' => 'Neonatología',
            'parent_id' => $created->id,
        ])
        ->assertSessionHasErrors('parent_id');

    // Update and remove image
    $oldImagePath = $created->image;

    $this->actingAs($user)
        ->patch("/medical-specialties/{$created->id}", [
            'name' => 'Neonatología Intensiva',
            'description' => 'Actualizada',
            'parent_id' => null,
            'remove_image' => true,
        ])
        ->assertRedirect('/medical-specialties');

    $created->refresh();
    expect($created->name)->toBe('Neonatología Intensiva')
        ->and($created->parent_id)->toBeNull()
        ->and($created->image)->toBeNull();
    Storage::disk('public')->assertMissing($oldImagePath);
});

it('soft-deletes specialty, detaches children, and allows reusing the name', function (): void {
    $user = createMedicalSpecialtySuperuser();

    $parent = MedicalSpecialty::factory()->create(['name' => 'Cirugía General']);
    $child = MedicalSpecialty::factory()->withParent($parent)->create(['name' => 'Cirugía Laparoscópica']);

    $this->actingAs($user)
        ->delete("/medical-specialties/{$parent->id}")
        ->assertRedirect('/medical-specialties');

    $this->assertSoftDeleted('medical_specialties', ['id' => $parent->id]);
    expect($child->fresh()->parent_id)->toBeNull();

    // Name of soft-deleted specialty can be reused for a new active record
    $this->actingAs($user)
        ->post('/medical-specialties', [
            'name' => 'Cirugía General',
            'description' => 'Re-creada',
        ])
        ->assertRedirect('/medical-specialties');

    expect(MedicalSpecialty::query()->where('name', 'Cirugía General')->count())->toBe(1)
        ->and(MedicalSpecialty::withTrashed()->where('name', 'Cirugía General')->count())->toBe(2);
});

it('toggles specialty active status and filters by status', function (): void {
    $user = createMedicalSpecialtySuperuser();

    $active = MedicalSpecialty::factory()->create(['name' => 'Cardiología Activa', 'is_active' => true]);
    $inactive = MedicalSpecialty::factory()->inactive()->create(['name' => 'Pediatría Inactiva']);

    $this->actingAs($user)
        ->get('/medical-specialties?status=active')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_specialties/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $active->id)
            ->where('items.data.0.isActive', true)
        );

    $this->actingAs($user)
        ->get('/medical-specialties?status=inactive')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_specialties/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $inactive->id)
            ->where('items.data.0.isActive', false)
        );

    $this->actingAs($user)
        ->from('/medical-specialties')
        ->patch("/medical-specialties/{$active->id}/toggle-active")
        ->assertRedirect('/medical-specialties');

    expect($active->fresh()->is_active)->toBeFalse();

    $this->actingAs($user)
        ->from('/medical-specialties')
        ->patch("/medical-specialties/{$active->id}/toggle-active")
        ->assertRedirect('/medical-specialties');

    expect($active->fresh()->is_active)->toBeTrue();
});
