<?php

use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\HomeCareConversation;
use App\Models\HomeCareMessage;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{patient: User, doctorUser: User, conversation: HomeCareConversation}
 */
function createActiveHomeCareConversation(): array
{
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $doctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'is_active' => true,
    ]);

    $appointment = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'status' => 'completed',
    ]);
    $conversation = HomeCareConversation::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'activated_by_user_id' => $doctorUser->id,
        'source_type' => $appointment->getMorphClass(),
        'source_id' => (int) $appointment->getKey(),
    ]);

    return [
        'patient' => $patient,
        'doctorUser' => $doctorUser,
        'conversation' => $conversation,
    ];
}

it('shows only active home-care conversations belonging to the patient', function (): void {
    $fixture = createActiveHomeCareConversation();
    createActiveHomeCareConversation();

    $this->actingAs($fixture['patient'])
        ->get('/patient-dashboard/home-care')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_home_care/Index')
            ->has('conversations', 1)
            ->where('conversations.0.id', $fixture['conversation']->id)
            ->where('conversations.0.doctorName', $fixture['doctorUser']->name)
        );
});

it('shows an empty state without creating or activating a conversation for the patient', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/patient-dashboard/home-care')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_home_care/Index')
            ->has('conversations', 0)
        );

    expect(HomeCareConversation::query()->count())->toBe(0);
});

it('persists patient messages and prevents access to another patients conversation', function (): void {
    $fixture = createActiveHomeCareConversation();
    $otherFixture = createActiveHomeCareConversation();
    $conversationUrl = route('patient-dashboard.home-care.show', $fixture['conversation']);

    $this->actingAs($fixture['patient'])
        ->get($conversationUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('home_care/Conversation')
            ->where('viewerRole', 'patient')
        );

    $this->from($conversationUrl)
        ->post(route('patient-dashboard.home-care.messages.store', $fixture['conversation']), [
            'body' => 'Necesito consultar una indicación médica.',
        ])
        ->assertRedirect($conversationUrl);

    $this->assertDatabaseHas('home_care_messages', [
        'home_care_conversation_id' => $fixture['conversation']->id,
        'sender_user_id' => $fixture['patient']->id,
        'body' => 'Necesito consultar una indicación médica.',
    ]);

    $this->post(route('home-care.conversations.messages.store', $fixture['conversation']), [
        'body' => 'No debo enviar desde la ruta del médico.',
    ])->assertForbidden();

    $this->get(route('patient-dashboard.home-care.show', $otherFixture['conversation']))
        ->assertForbidden();
});

it('lets the assigned doctor open the chat card and send a message', function (): void {
    $fixture = createActiveHomeCareConversation();
    $conversation = $fixture['conversation'];

    $this->actingAs($fixture['doctorUser'])
        ->get('/home-care')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('home_care/Index')
            ->has('activeConversations', 1)
            ->where('activeConversations.0.id', $conversation->id)
            ->where('activeConversations.0.patientName', $fixture['patient']->name)
        );

    $chatUrl = route('home-care.conversations.show', $conversation);

    $this->get($chatUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('home_care/Conversation')
            ->where('viewerRole', 'doctor')
        );

    $this->from($chatUrl)
        ->post(route('home-care.conversations.messages.store', $conversation), [
            'body' => 'Gracias por escribir. ¿Desde cuándo presenta el síntoma?',
        ])
        ->assertRedirect($chatUrl);

    $this->assertDatabaseHas('home_care_messages', [
        'home_care_conversation_id' => $conversation->id,
        'sender_user_id' => $fixture['doctorUser']->id,
        'body' => 'Gracias por escribir. ¿Desde cuándo presenta el síntoma?',
    ]);

    $this->post(route('patient-dashboard.home-care.messages.store', $conversation), [
        'body' => 'No debo enviar desde la ruta del paciente.',
    ])->assertForbidden();
});

it('does not allow messages in a closed home-care conversation', function (): void {
    $fixture = createActiveHomeCareConversation();
    $conversation = $fixture['conversation'];
    $conversation->update(['status' => HomeCareConversation::STATUS_CLOSED]);

    $this->actingAs($fixture['patient'])
        ->post(route('patient-dashboard.home-care.messages.store', $conversation), [
            'body' => 'Mensaje posterior al cierre.',
        ])
        ->assertForbidden();

    expect(HomeCareMessage::query()
        ->where('home_care_conversation_id', $conversation->id)
        ->exists())->toBeFalse();
});

it('shares activeHomeCareCount in patientNavCounts only when active conversations exist', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/patient-dashboard/home-care')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patientNavCounts.activeHomeCareCount', 0)
        );

    $fixture = createActiveHomeCareConversation();

    $this->actingAs($fixture['patient'])
        ->get('/patient-dashboard/home-care')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patientNavCounts.activeHomeCareCount', 1)
        );

    $fixture['conversation']->update(['status' => HomeCareConversation::STATUS_CLOSED]);

    $this->actingAs($fixture['patient'])
        ->get('/patient-dashboard/home-care')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patientNavCounts.activeHomeCareCount', 0)
        );
});
