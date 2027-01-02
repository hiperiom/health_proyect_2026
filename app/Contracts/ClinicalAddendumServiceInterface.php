<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\ClinicalAddendum;
use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

interface ClinicalAddendumServiceInterface
{
    /**
     * Append an immutable addendum to an already-signed clinical entity.
     *
     * @param  array{reason_type: string, content: string}  $payload
     */
    public function createAddendum(
        MedicalRecord $record,
        Model $amendable,
        User $actor,
        array $payload,
    ): ClinicalAddendum;
}
