<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\PatientPromotion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects guests and restricts patient-promotions to roles with module and permissions', function (): void {
    $this->get('/patient-promotions')->assertRedirect('/login');

    $module = Module::query()->where('name', 'patient-promotions')->firstOrFail();
    expect($module->display_name)->toBe('Promociones y Ofertas')
        ->and($module->type)->toBe(ModuleType::Crud);

    foreach (['read', 'create', 'update', 'delete'] as $action) {
        expect(Permission::query()->where('slug', "patient-promotions.{$action}")->exists())->toBeTrue();
    }

    // Patient role cannot access Promociones y Ofertas CRUD
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/patient-promotions')
        ->assertForbidden();

    // Superuser can access index
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/patient-promotions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_promotions/Index')
            ->has('items.data')
        );
});

it('rejects non-numeric route parameters with 404', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/patient-promotions/not-an-id/edit')
        ->assertNotFound();
});

it('allows superuser to create, filter, edit, update, toggle active, and soft-delete promotions', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    // Validation failure: missing required fields & ends_at before starts_at
    $this->actingAs($superuser)
        ->post('/patient-promotions', [
            'title' => '',
            'starts_at' => '2026-12-20',
            'ends_at' => '2026-12-10',
        ])
        ->assertSessionHasErrors(['title', 'description', 'badge_label', 'ends_at']);

    // Store promotion
    $this->actingAs($superuser)
        ->post('/patient-promotions', [
            'title' => 'Control Oftalmológico Anual',
            'description' => 'Consulta + agudeza visual + fondo de ojo',
            'badge_label' => '25% DCTO',
            'icon' => 'stethoscope',
            'cta_label' => 'Reservar chequeo',
            'cta_variant' => 'primary',
            'appointment_modality' => 'in_person',
            'terms' => 'Válido de lunes a viernes.',
            'starts_at' => now()->subDay()->toDateString(),
            'ends_at' => now()->addDays(15)->toDateString(),
            'display_order' => 1,
            'is_featured' => true,
            'is_active' => true,
        ])
        ->assertRedirect('/patient-promotions');

    $promotion = PatientPromotion::query()
        ->where('title', 'Control Oftalmológico Anual')
        ->firstOrFail();

    expect($promotion->created_by_user_id)->toBe($superuser->id)
        ->and($promotion->is_featured)->toBeTrue()
        ->and($promotion->is_active)->toBeTrue();

    // Filter index by search and status
    $this->actingAs($superuser)
        ->get('/patient-promotions?search=Oftalmol%C3%B3gico&status=active&modality=in_person')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_promotions/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $promotion->id)
        );

    // Edit view
    $this->actingAs($superuser)
        ->get("/patient-promotions/{$promotion->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_promotions/Index')
            ->where('item.id', $promotion->id)
            ->where('item.title', 'Control Oftalmológico Anual')
        );

    // Update
    $this->actingAs($superuser)
        ->patch("/patient-promotions/{$promotion->id}", [
            'title' => 'Control Oftalmológico Plus',
            'description' => 'Evaluación completa con especialista',
            'badge_label' => '30% DCTO',
            'icon' => 'shield-check',
            'cta_label' => 'Agendar ahora',
            'cta_variant' => 'outline',
            'appointment_modality' => 'video',
            'terms' => 'Aplica para primera consulta.',
            'starts_at' => null,
            'ends_at' => null,
            'display_order' => 3,
            'is_featured' => false,
            'is_active' => true,
        ])
        ->assertRedirect('/patient-promotions');

    $promotion->refresh();
    expect($promotion->title)->toBe('Control Oftalmológico Plus')
        ->and($promotion->cta_variant)->toBe('outline')
        ->and($promotion->appointment_modality)->toBe('video');

    // Toggle active
    $this->actingAs($superuser)
        ->patch("/patient-promotions/{$promotion->id}/toggle-active")
        ->assertRedirect('/patient-promotions');

    expect($promotion->refresh()->is_active)->toBeFalse();

    // Soft delete
    $this->actingAs($superuser)
        ->delete("/patient-promotions/{$promotion->id}")
        ->assertRedirect('/patient-promotions');

    expect(PatientPromotion::query()->find($promotion->id))->toBeNull()
        ->and(PatientPromotion::withTrashed()->find($promotion->id))->not->toBeNull();
});

it('exposes only active and in-range promotions ordered by featured and display_order in patient dashboard', function (): void {
    PatientPromotion::query()->forceDelete();

    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    PatientPromotion::factory()->create([
        'title' => 'Segunda Oferta Activa',
        'display_order' => 2,
        'is_featured' => false,
        'is_active' => true,
    ]);

    PatientPromotion::factory()->featured()->create([
        'title' => 'Primera Oferta Destacada',
        'display_order' => 5,
        'is_active' => true,
    ]);

    PatientPromotion::factory()->inactive()->create([
        'title' => 'Oferta Inactiva',
        'display_order' => 1,
    ]);

    PatientPromotion::factory()->expired()->create([
        'title' => 'Oferta Expirada',
        'display_order' => 1,
    ]);

    PatientPromotion::factory()->create([
        'title' => 'Oferta Futura',
        'starts_at' => now()->addDays(5)->toDateString(),
        'ends_at' => now()->addDays(20)->toDateString(),
        'is_active' => true,
    ]);

    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->has('promotions', 2)
            ->where('promotions.0.title', 'Primera Oferta Destacada')
            ->where('promotions.1.title', 'Segunda Oferta Activa')
        );
});
