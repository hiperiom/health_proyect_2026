<?php

declare(strict_types=1);

use App\Contracts\ClinicalAddendumServiceInterface;
use App\Contracts\ClinicalEventServiceInterface;
use App\Enums\ClinicalNoteType;
use App\Exceptions\ImmutableClinicalRecordException;
use App\Models\ClinicalAddendum;
use App\Models\ClinicalAuditLog;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;

it('blocks destructive edits and deletes on signed clinical notes and medical records', function (): void {
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $record = MedicalRecord::factory()->create(['opened_by_user_id' => $doctor->id]);
    $events = app(ClinicalEventServiceInterface::class);

    $note = $events->storeClinicalNote($record, $doctor, [
        'note_type' => ClinicalNoteType::SoapEvolution->value,
        'title' => 'Evolución inicial firmada',
        'assessment' => 'Diagnóstico inicial',
        'plan' => 'Plan terapéutico',
        'sign_now' => true,
    ]);

    expect(fn () => $note->update(['assessment' => 'Alteración no autorizada']))
        ->toThrow(ImmutableClinicalRecordException::class);

    expect(fn () => $note->delete())
        ->toThrow(ImmutableClinicalRecordException::class);

    expect(fn () => $record->delete())
        ->toThrow(ImmutableClinicalRecordException::class);

    expect(fn () => $record->update(['mrn' => 'HCE-2099-000001-0']))
        ->toThrow(ImmutableClinicalRecordException::class);
});

it('preserves original content when creating an immutable addendum and records audit trail', function (): void {
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $record = MedicalRecord::factory()->create(['opened_by_user_id' => $doctor->id]);
    $events = app(ClinicalEventServiceInterface::class);
    $addenda = app(ClinicalAddendumServiceInterface::class);

    $note = $events->storeClinicalNote($record, $doctor, [
        'note_type' => ClinicalNoteType::SoapEvolution->value,
        'title' => 'Consulta cardiología',
        'assessment' => 'Texto clínico original',
        'plan' => 'Losartán 50 mg',
        'sign_now' => true,
    ]);

    $addendum = $addenda->createAddendum($record, $note, $doctor, [
        'reason_type' => 'clarification',
        'content' => 'Se aclara que la dosis es cada 12 horas.',
    ]);

    $note->refresh();

    expect($note->assessment)->toBe('Texto clínico original')
        ->and($note->status->value)->toBe('amended')
        ->and($addendum->signature_hash)->not->toBeEmpty()
        ->and(ClinicalAddendum::query()->count())->toBe(1);

    expect(fn () => $addendum->update(['content' => 'Intentar editar adenda']))
        ->toThrow(ImmutableClinicalRecordException::class);

    expect(fn () => $addendum->delete())
        ->toThrow(ImmutableClinicalRecordException::class);

    $auditActions = ClinicalAuditLog::query()
        ->where('medical_record_id', $record->id)
        ->pluck('action')
        ->all();

    expect($auditActions)->toContain('signed')
        ->and($auditActions)->toContain('amended');
});
