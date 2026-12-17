<?php

use App\Enums\ClinicalEpisodeType;
use App\Models\MedicalRecord;
use App\Models\NursingCareRecord;
use App\Models\PatientPromotion;
use App\Models\Role;
use App\Models\StaffShift;
use App\Models\User;
use App\Services\MedicalRecord\MedicalRecordService;

it('sanitizes rich text html in patient promotions and preserves allowed formatting', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->post('/patient-promotions', [
            'title' => 'Chequeo Preventivo Rich Text',
            'description' => 'Consulta general + laboratorio básico',
            'badge_label' => '15% DCTO',
            'icon' => 'stethoscope',
            'cta_label' => 'Reservar',
            'cta_variant' => 'primary',
            'appointment_modality' => 'in_person',
            'terms' => '<h2 class="text-lg">Condiciones</h2><ul><li onclick="alert(1)">Válido <strong>lunes a viernes</strong></li></ul><script>alert("xss")</script>',
            'starts_at' => now()->subDay()->toDateString(),
            'ends_at' => now()->addDays(10)->toDateString(),
            'display_order' => 1,
            'is_featured' => false,
            'is_active' => true,
        ])
        ->assertRedirect('/patient-promotions');

    $promotion = PatientPromotion::query()
        ->where('title', 'Chequeo Preventivo Rich Text')
        ->firstOrFail();

    expect($promotion->terms)
        ->toBe('<h3>Condiciones</h3><ul><li>Válido <strong>lunes a viernes</strong></li></ul>')
        ->not->toContain('<script')
        ->not->toContain('onclick');
});

it('rejects empty or too-short rich text markup and sanitizes nursing evolution notes', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $shift = StaffShift::factory()->create(['status' => 'active']);
    $record = NursingCareRecord::factory()->create([
        'staff_shift_id' => $shift->id,
        'status' => 'in_progress',
    ]);

    // Empty TipTap HTML fails required validation
    $this->actingAs($superuser)
        ->post("/nursing-care/{$record->id}/evolution", [
            'note' => '<p><br></p>',
        ])
        ->assertSessionHasErrors(['note']);

    // Visible text shorter than min:5 fails validation even when HTML wrapper exceeds 5 chars
    $this->actingAs($superuser)
        ->post("/nursing-care/{$record->id}/evolution", [
            'note' => '<p><strong>abc</strong></p>',
        ])
        ->assertSessionHasErrors(['note']);

    // Valid clinical rich text succeeds and strips unsafe attributes/tags
    $this->actingAs($superuser)
        ->post("/nursing-care/{$record->id}/evolution", [
            'note' => '<p data-x="1">Paciente <em>afebril</em> y tolerando vía oral.</p><svg onload="alert(1)"></svg>',
        ])
        ->assertRedirect();

    $notes = $record->refresh()->evolution_notes;

    expect($notes)->toHaveCount(1)
        ->and($notes[0]['note'])->toBe('<p>Paciente <em>afebril</em> y tolerando vía oral.</p>');
});

it('rejects empty rich text markup on staff shift handover and strips unsafe tags', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $outgoingShift = StaffShift::factory()->create(['status' => 'active']);
    $incomingShift = StaffShift::factory()->create(['status' => 'scheduled']);

    $this->actingAs($superuser)
        ->post("/staff-shifts/{$outgoingShift->id}/handover", [
            'handed_over_to_shift_id' => $incomingShift->id,
            'handover_notes' => '<p>&nbsp;</p>',
            'transfer_open_rounds' => false,
        ])
        ->assertSessionHasErrors(['handover_notes']);

    $this->actingAs($superuser)
        ->post("/staff-shifts/{$outgoingShift->id}/handover", [
            'handed_over_to_shift_id' => $incomingShift->id,
            'handover_notes' => '<h3>SBAR</h3><p>Sin novedades críticas.<iframe src="https://evil.example"></iframe></p>',
            'transfer_open_rounds' => false,
        ])
        ->assertRedirect();

    expect($outgoingShift->refresh()->handover_notes)
        ->toBe('<h3>SBAR</h3><p>Sin novedades críticas.</p>');
});

it('sanitizes medical record backgrounds, soap activities, and lab summaries via MedicalRecordService', function (): void {
    $doctor = User::factory()->create();
    $patient = User::factory()->create();

    $service = app(MedicalRecordService::class);

    $record = $service->createRecord($doctor, [
        'patient_mode' => 'existing',
        'patient_user_id' => $patient->id,
        'medical_history' => '<p>HTA controlada</p><script>alert(1)</script>',
        'surgical_history' => '<p><br></p>',
        'family_history' => '<ul><li>Padre diabético</li></ul>',
    ]);

    expect($record)->toBeInstanceOf(MedicalRecord::class)
        ->and($record->medical_history)->toBe('<p>HTA controlada</p>')
        ->and($record->surgical_history)->toBeNull()
        ->and($record->family_history)->toBe('<ul><li>Padre diabético</li></ul>');

    $episode = $service->storeEpisode($record, $doctor, [
        'episode_type' => ClinicalEpisodeType::OutpatientConsultation->value,
        'chief_complaint' => 'Control clínico general',
        'subjective' => '<p>Cefalea leve</p>',
    ]);

    $service->updateEpisodeStatus($episode, [
        'status' => 'resolved',
        'discharge_summary' => '<h3>Egreso</h3><p>Estable<style>body{}</style></p>',
    ]);

    expect($episode->refresh()->discharge_summary)->toBe('<h3>Egreso</h3><p>Estable</p>');

    $activity = $service->storeActivity($record, $doctor, [
        'clinical_episode_id' => $episode->id,
        'activity_type' => 'episode_followup',
        'title' => 'Control evolutivo',
        'subjective' => '<p onclick="bad()">Cefalea frontal leve</p>',
        'objective' => '<p>PA 120/80 mmHg</p>',
        'assessment' => '<p>Cefalea tensional</p>',
        'plan' => '<ol><li>Hidratación</li><li>Analgésico PRN</li></ol>',
    ]);

    expect($activity->subjective)->toBe('<p>Cefalea frontal leve</p>')
        ->and($activity->plan)->toBe('<ol><li>Hidratación</li><li>Analgésico PRN</li></ol>');

    $lab = $service->storeActivity($record, $doctor, [
        'clinical_episode_id' => $episode->id,
        'activity_type' => 'lab_exam',
        'title' => 'Hematología completa',
        'lab_test_name' => 'Hematología completa',
        'lab_result_summary' => '<p><strong>Leucocitos:</strong> 6.800/mm3<script>x()</script></p>',
    ]);

    expect($lab->lab_result_summary)->toBe('<p><strong>Leucocitos:</strong> 6.800/mm3</p>');
});
