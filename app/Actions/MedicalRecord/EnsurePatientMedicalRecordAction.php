<?php

declare(strict_types=1);

namespace App\Actions\MedicalRecord;

use App\Contracts\ClinicalAuditServiceInterface;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Support\MrnGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class EnsurePatientMedicalRecordAction
{
    public function __construct(
        protected ClinicalAuditServiceInterface $auditService,
    ) {}

    public function execute(int $patientUserId, ?User $actor = null): MedicalRecord
    {
        return DB::transaction(function () use ($patientUserId, $actor): MedicalRecord {
            // Serialize concurrent provisioning requests for the same patient
            User::query()
                ->whereKey($patientUserId)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = MedicalRecord::withTrashed()
                ->where('patient_user_id', $patientUserId)
                ->first();

            if ($existing !== null) {
                if ($existing->trashed()) {
                    $existing->restore();
                    if ($existing->status !== 'active') {
                        $existing->status = 'active';
                        $existing->save();
                    }

                    $this->auditService->record(
                        action: 'mrn_restored',
                        record: $existing,
                        actor: $actor,
                        context: ['mrn' => $existing->mrn],
                    );
                }

                return $existing;
            }

            try {
                $record = MedicalRecord::query()->create([
                    'mrn' => MrnGenerator::generate(),
                    'fhir_uuid' => MrnGenerator::generateFhirUuid(),
                    'patient_user_id' => $patientUserId,
                    'status' => 'active',
                    'opened_by_user_id' => $actor?->id,
                    'opened_at' => now(),
                ]);

                $this->auditService->record(
                    action: 'mrn_provisioned',
                    record: $record,
                    auditable: $record,
                    actor: $actor,
                    context: ['mrn' => $record->mrn, 'patient_user_id' => $patientUserId],
                );

                return $record;
            } catch (UniqueConstraintViolationException) {
                return MedicalRecord::withTrashed()
                    ->where('patient_user_id', $patientUserId)
                    ->firstOrFail();
            }
        });
    }
}
