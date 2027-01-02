<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\ClinicalAuditLog;
use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

interface ClinicalAuditServiceInterface
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        ?MedicalRecord $record = null,
        ?int $encounterId = null,
        ?Model $auditable = null,
        ?User $actor = null,
        array $context = [],
    ): ClinicalAuditLog;
}
