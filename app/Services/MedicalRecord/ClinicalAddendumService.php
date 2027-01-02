<?php

declare(strict_types=1);

namespace App\Services\MedicalRecord;

use App\Contracts\ClinicalAddendumServiceInterface;
use App\Contracts\ClinicalAuditServiceInterface;
use App\Enums\AddendumReasonType;
use App\Enums\ClinicalRecordStatus;
use App\Models\ClinicalAddendum;
use App\Models\Concerns\ClinicallyImmutable;
use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClinicalAddendumService implements ClinicalAddendumServiceInterface
{
    public function __construct(
        protected ClinicalAuditServiceInterface $auditService,
    ) {}

    /**
     * @param  array{reason_type: string, content: string}  $payload
     */
    public function createAddendum(
        MedicalRecord $record,
        Model $amendable,
        User $actor,
        array $payload,
    ): ClinicalAddendum {
        $recordIdAttr = $amendable->getAttribute('medical_record_id');
        if ((int) $recordIdAttr !== (int) $record->id) {
            throw ValidationException::withMessages([
                'amendable_id' => 'El evento clínico no pertenece a esta historia médica.',
            ]);
        }

        if ($amendable->getAttribute('signed_at') === null) {
            throw ValidationException::withMessages([
                'amendable_id' => 'Los registros en borrador se editan directamente; las adendas solo aplican a registros firmados.',
            ]);
        }

        return DB::transaction(function () use ($record, $amendable, $actor, $payload): ClinicalAddendum {
            $reasonType = AddendumReasonType::from($payload['reason_type']);
            $actor->loadMissing('activeRole');
            $roleSlug = ($actor->activeRole ?? $actor->primaryRole())?->slug ?? 'unknown';
            $signedAt = now();
            $content = trim($payload['content']);
            $code = $this->generateAddendumCode();
            $encounterId = $amendable->getAttribute('clinical_episode_id');
            $encounterIdInt = $encounterId !== null ? (int) $encounterId : null;

            $hash = ClinicallyImmutable::computeSignatureHash([
                'code' => $code,
                'record_id' => $record->id,
                'amendable_type' => $amendable::class,
                'amendable_id' => (int) $amendable->getKey(),
                'reason_type' => $reasonType->value,
                'content' => $content,
                'author_user_id' => $actor->id,
                'signed_at' => $signedAt->toIso8601String(),
            ]);

            $addendum = ClinicalAddendum::query()->create([
                'addendum_code' => $code,
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $encounterIdInt,
                'amendable_type' => $amendable::class,
                'amendable_id' => (int) $amendable->getKey(),
                'reason_type' => $reasonType,
                'content' => $content,
                'author_user_id' => $actor->id,
                'author_role_slug' => $roleSlug,
                'signed_at' => $signedAt,
                'signature_hash' => $hash,
            ]);

            $targetStatus = $reasonType === AddendumReasonType::Retraction
                ? ClinicalRecordStatus::EnteredInError
                : ClinicalRecordStatus::Amended;

            if (method_exists($amendable, 'allowSystemTransition')) {
                $amendable->allowSystemTransition();
            }

            $amendable->setAttribute('status', $targetStatus);
            $amendable->save();

            $this->auditService->record(
                action: 'amended',
                record: $record,
                encounterId: $encounterIdInt,
                auditable: $amendable,
                actor: $actor,
                context: [
                    'addendum_code' => $addendum->addendum_code,
                    'reason_type' => $reasonType->value,
                    'resulting_status' => $targetStatus->value,
                ],
            );

            return $addendum;
        });
    }

    private function generateAddendumCode(): string
    {
        $prefix = 'ADD-'.now()->format('Y').'-';
        $count = ClinicalAddendum::query()->count() + 1;

        do {
            $code = $prefix.str_pad((string) $count, 5, '0', STR_PAD_LEFT);
            $exists = ClinicalAddendum::query()->where('addendum_code', $code)->exists();
            $count++;
        } while ($exists);

        return $code;
    }
}
