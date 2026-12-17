<?php

declare(strict_types=1);

use App\Enums\FamilyRelationshipType;
use App\Enums\RelativeDelegationReason;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Enums\UserStatus;
use App\Models\Municipality;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function makePatientUserForRelatives(): User
{
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $user = User::factory()->create(['active_role_id' => $patientRole->id]);
    $user->roles()->sync([$patientRole->id]);

    return $user;
}

it('requires authentication and patient-dashboard permission for relatives and family tree', function (): void {
    $this->get('/patient-dashboard/relatives')->assertRedirect('/login');
    $this->get('/patient-dashboard/family-tree')->assertRedirect('/login');

    $restrictedRole = Role::query()->firstOrCreate(
        ['slug' => 'sin-acceso-familiares'],
        ['name' => 'Sin Acceso Familiares']
    );
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/patient-dashboard/relatives')
        ->assertForbidden();

    $this->actingAs($restrictedUser)
        ->get('/patient-dashboard/family-tree')
        ->assertForbidden();
});

it('registers father, mother, and multiple children as patient users and exposes them in dashboard and family tree', function (): void {
    Notification::fake();

    $patient = makePatientUserForRelatives();
    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'created_by_user_id' => $patient->id,
        'first_name' => 'Elena',
        'last_name' => 'Mendoza',
        'nacionality' => 'V',
        'dni' => '18111222',
        'birth_date' => '1990-05-14',
        'gender' => 'F',
    ]);

    $otherPatient = makePatientUserForRelatives();

    $state = State::factory()->create(['name' => 'Miranda']);
    $municipality = Municipality::factory()->create([
        'state_id' => $state->id,
        'name' => 'Chacao',
    ]);

    $this->actingAs($patient)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Father->value,
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'nacionality' => 'V',
            'dni' => '10111222',
            'birth_date' => '1962-03-10',
            'gender' => 'M',
            'email' => 'carlos.mendoza.padre@example.com',
            'phone_mobile' => '04141112233',
            'phone_landline' => '02122223344',
            'state_id' => $state->id,
            'municipality_id' => $municipality->id,
            'address' => 'Av. Francisco de Miranda',
        ])
        ->assertRedirect('/patient-dashboard/relatives')
        ->assertSessionHasNoErrors();

    $this->actingAs($patient)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Mother->value,
            'first_name' => 'Carmen',
            'last_name' => 'Rivas',
            'nacionality' => 'V',
            'dni' => '11222333',
            'birth_date' => '1965-08-22',
            'gender' => 'F',
            'email' => 'carmen.rivas.madre@example.com',
            'phone_mobile' => '04122223344',
        ])
        ->assertRedirect('/patient-dashboard/relatives')
        ->assertSessionHasNoErrors();

    $this->actingAs($patient)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Child->value,
            'first_name' => 'Mateo',
            'last_name' => 'Mendoza',
            'nacionality' => 'V',
            'dni' => '32111222',
            'birth_date' => '2016-01-20',
            'gender' => 'M',
            'email' => 'mateo.mendoza.hijo@example.com',
            'phone_mobile' => '04143334455',
        ])
        ->assertRedirect('/patient-dashboard/relatives')
        ->assertSessionHasNoErrors();

    $this->actingAs($patient)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Child->value,
            'first_name' => 'Sofía',
            'last_name' => 'Mendoza',
            'nacionality' => 'V',
            'dni' => '34111222',
            'birth_date' => '2019-11-04',
            'gender' => 'F',
            'email' => 'sofia.mendoza.hija@example.com',
            'phone_mobile' => '04143334466',
        ])
        ->assertRedirect('/patient-dashboard/relatives')
        ->assertSessionHasNoErrors();

    // Unrelated relative for another patient must never leak
    $otherRelativeUser = User::factory()->create(['email' => 'ajeno.familiar@example.com']);
    PatientRelative::query()->create([
        'user_id' => $otherPatient->id,
        'relative_user_id' => $otherRelativeUser->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
    ]);

    // Verify User + Paciente role + UsersProfile created for father
    $fatherUser = User::query()->where('email', 'carlos.mendoza.padre@example.com')->firstOrFail();
    expect($fatherUser->status)->toBe(UserStatus::Active)
        ->and($fatherUser->roles()->where('slug', 'paciente')->exists())->toBeTrue();

    $fatherProfile = UsersProfile::query()->where('user_id', $fatherUser->id)->firstOrFail();
    expect($fatherProfile->dni)->toBe('10111222')
        ->and($fatherProfile->created_by_user_id)->toBe($patient->id)
        ->and($fatherProfile->state_id)->toBe($state->id)
        ->and($fatherProfile->municipality_id)->toBe($municipality->id);

    // Verify Patient Dashboard summary counts
    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->where('relativesCount', 4)
            ->where('relativesSummary.total', 4)
            ->where('relativesSummary.hasFather', true)
            ->where('relativesSummary.hasMother', true)
            ->where('relativesSummary.childrenCount', 2)
        );

    // Verify Relatives index page
    $this->actingAs($patient)
        ->get('/patient-dashboard/relatives')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_relatives/Index')
            ->has('relatives', 4)
            ->where('summary.total', 4)
            ->where('relatives.0.relationshipType', 'padre')
            ->where('relatives.1.relationshipType', 'madre')
            ->where('relatives.2.relationshipType', 'hijo')
            ->where('relatives.3.relationshipType', 'hijo')
        );

    // Verify 3-generation Family Tree page
    $this->actingAs($patient)
        ->get('/patient-dashboard/family-tree')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_relatives/FamilyTree')
            ->where('tree.self.fullName', 'Elena Mendoza')
            ->where('tree.parents.father.fullName', 'Carlos Mendoza')
            ->where('tree.parents.mother.fullName', 'Carmen Rivas')
            ->has('tree.children', 2)
            ->where('tree.children.0.fullName', 'Mateo Mendoza')
            ->where('tree.children.1.fullName', 'Sofía Mendoza')
            ->where('tree.summary.total', 4)
        );
});

it('rejects duplicate father or mother, duplicate dni, duplicate email, and invalid relationship types', function (): void {
    $patient = makePatientUserForRelatives();

    $existingFather = User::factory()->create(['email' => 'padre.existente@example.com']);
    UsersProfile::factory()->create([
        'user_id' => $existingFather->id,
        'created_by_user_id' => $patient->id,
        'dni' => '15000111',
    ]);
    PatientRelative::query()->create([
        'user_id' => $patient->id,
        'relative_user_id' => $existingFather->id,
        'relationship_type' => FamilyRelationshipType::Father->value,
    ]);

    // Second father must be rejected
    $this->actingAs($patient)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Father->value,
            'first_name' => 'Otro',
            'last_name' => 'Padre',
            'nacionality' => 'V',
            'dni' => '15000999',
            'birth_date' => '1960-01-01',
            'gender' => 'M',
            'email' => 'otro.padre@example.com',
            'phone_mobile' => '04140000001',
        ])
        ->assertSessionHasErrors(['relationship_type']);

    // Duplicate DNI, duplicate email, and invalid relationship must be rejected
    $this->actingAs($patient)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => 'primo',
            'first_name' => 'Luis',
            'last_name' => 'Perez',
            'nacionality' => 'V',
            'dni' => '15000111',
            'birth_date' => '1980-01-01',
            'gender' => 'M',
            'email' => 'padre.existente@example.com',
            'phone_mobile' => '04140000002',
        ])
        ->assertSessionHasErrors(['relationship_type', 'dni', 'email']);
});

it('allows owner to unlink relative preserving user account and forbids other patients from unlinking', function (): void {
    $owner = makePatientUserForRelatives();
    $intruder = makePatientUserForRelatives();

    $childUser = User::factory()->create(['email' => 'hijo.desvincular@example.com']);
    $relative = PatientRelative::query()->create([
        'user_id' => $owner->id,
        'relative_user_id' => $childUser->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
    ]);

    $this->actingAs($intruder)
        ->delete("/patient-dashboard/relatives/{$relative->id}")
        ->assertForbidden();

    expect(PatientRelative::query()->whereKey($relative->id)->exists())->toBeTrue();

    $this->actingAs($owner)
        ->delete("/patient-dashboard/relatives/{$relative->id}")
        ->assertRedirect('/patient-dashboard/relatives');

    expect(PatientRelative::query()->whereKey($relative->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($childUser->id)->exists())->toBeTrue();
});

it('registers a minor child without dni email or phone inheriting representative phone and blocks direct login', function (): void {
    Notification::fake();

    $owner = makePatientUserForRelatives();
    $ownerProfile = UsersProfile::query()->create([
        'user_id' => $owner->id,
        'created_by_user_id' => $owner->id,
        'first_name' => 'Titular',
        'last_name' => 'Prueba',
        'nacionality' => 'V',
        'dni' => '17654321',
        'birth_date' => '1986-04-12',
        'gender' => 'M',
        'phone_mobile' => '+58 412 9001122',
    ]);

    $this->actingAs($owner)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Child->value,
            'first_name' => 'Mateo',
            'last_name' => 'Pérez',
            'nacionality' => 'V',
            'birth_date' => now()->subYears(10)->toDateString(),
            'gender' => 'M',
            'dni' => '',
            'email' => '',
            'phone_mobile' => '',
        ])
        ->assertRedirect('/patient-dashboard/relatives');

    $relative = PatientRelative::query()
        ->where('user_id', $owner->id)
        ->with('relative.usersProfile')
        ->latest('id')
        ->firstOrFail();

    expect($relative->management_mode)->toBe(RelativeManagementMode::MinorDependent)
        ->and($relative->delegation_status)->toBe(RelativeDelegationStatus::Active)
        ->and($relative->relative?->email)->toBeNull()
        ->and($relative->relative?->is_dependent_account)->toBeTrue();

    $childProfile = $relative->relative?->usersProfile()->first();
    expect($childProfile)->not->toBeNull()
        ->and($childProfile->dni)->toBeNull()
        ->and($childProfile->phone_mobile)->toBe($ownerProfile->phone_mobile);

    Notification::assertNothingSentTo($relative->relative);

    // Even if a dependent account receives an email/password, Fortify blocks authentication.
    $this->post('/logout');
    $this->app['auth']->forgetGuards();

    $dependentWithEmail = User::factory()->create([
        'email' => 'menor.bloqueado@example.com',
        'password' => bcrypt('Secret1234!'),
        'is_dependent_account' => true,
    ]);

    $this->post('/login', [
        'email' => $dependentWithEmail->email,
        'password' => 'Secret1234!',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('registers an adult relative with sworn delegation and optional private support document', function (): void {
    Storage::fake('local');

    $owner = makePatientUserForRelatives();
    $intruder = makePatientUserForRelatives();
    $pdf = UploadedFile::fake()->create('informe_incapacidad.pdf', 120, 'application/pdf');

    $this->actingAs($owner)
        ->from('/patient-dashboard/relatives')
        ->post('/patient-dashboard/relatives', [
            'relationship_type' => FamilyRelationshipType::Mother->value,
            'email' => 'madre.delegada@example.com',
            'first_name' => 'Elena',
            'last_name' => 'Rivas',
            'nacionality' => 'V',
            'dni' => '99887766',
            'birth_date' => '1950-05-12',
            'gender' => 'F',
            'phone_mobile' => '+58 412 5550199',
            'enable_delegation' => true,
            'delegation_reason' => RelativeDelegationReason::OlderAdult->value,
            'delegation_notes' => 'Adulto mayor sin acceso digital habitual.',
            'sworn_declaration_accepted' => true,
            'support_document' => $pdf,
        ])
        ->assertRedirect('/patient-dashboard/relatives');

    $relative = PatientRelative::query()
        ->where('user_id', $owner->id)
        ->where('relationship_type', FamilyRelationshipType::Mother->value)
        ->firstOrFail();

    expect($relative->management_mode)->toBe(RelativeManagementMode::DelegatedAdult)
        ->and($relative->delegation_status)->toBe(RelativeDelegationStatus::Active)
        ->and($relative->delegation_reason)->toBe(RelativeDelegationReason::OlderAdult)
        ->and($relative->sworn_declaration_accepted_at)->not->toBeNull()
        ->and($relative->support_document_path)->not->toBeNull();

    Storage::disk('local')->assertExists((string) $relative->support_document_path);

    $this->actingAs($owner)
        ->get("/patient-dashboard/relatives/{$relative->id}/support-document")
        ->assertOk();

    $this->actingAs($intruder)
        ->get("/patient-dashboard/relatives/{$relative->id}/support-document")
        ->assertForbidden();
});

it('allows owner to revoke and reactivate adult delegation via patch endpoint', function (): void {
    $owner = makePatientUserForRelatives();
    $fatherUser = User::factory()->create(['email' => 'padre.toggle@example.com']);

    $relative = PatientRelative::query()->create([
        'user_id' => $owner->id,
        'relative_user_id' => $fatherUser->id,
        'relationship_type' => FamilyRelationshipType::Father->value,
        'management_mode' => RelativeManagementMode::DelegatedAdult->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
        'delegation_reason' => RelativeDelegationReason::PhysicalDisability->value,
        'sworn_declaration_accepted' => true,
        'sworn_declaration_accepted_at' => now(),
    ]);

    $this->actingAs($owner)
        ->from('/patient-dashboard/relatives')
        ->patch("/patient-dashboard/relatives/{$relative->id}/delegation", [
            'enable_delegation' => false,
        ])
        ->assertRedirect('/patient-dashboard/relatives');

    $relative->refresh();
    expect($relative->management_mode)->toBe(RelativeManagementMode::LinkedOnly)
        ->and($relative->delegation_status)->toBe(RelativeDelegationStatus::Revoked);

    $this->actingAs($owner)
        ->from('/patient-dashboard/relatives')
        ->patch("/patient-dashboard/relatives/{$relative->id}/delegation", [
            'enable_delegation' => true,
            'delegation_reason' => RelativeDelegationReason::DigitalGap->value,
            'sworn_declaration_accepted' => true,
        ])
        ->assertRedirect('/patient-dashboard/relatives');

    $relative->refresh();
    expect($relative->management_mode)->toBe(RelativeManagementMode::DelegatedAdult)
        ->and($relative->delegation_status)->toBe(RelativeDelegationStatus::Active)
        ->and($relative->delegation_reason)->toBe(RelativeDelegationReason::DigitalGap);
});
