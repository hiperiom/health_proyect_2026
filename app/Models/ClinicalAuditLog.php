<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ImmutableClinicalRecordException;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $medical_record_id
 * @property int|null $clinical_episode_id
 * @property string|null $auditable_type
 * @property int|null $auditable_id
 * @property int|null $user_id
 * @property string|null $role_slug
 * @property string $action
 * @property array<string, mixed>|null $context_summary
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $occurred_at
 * @property Carbon|null $created_at
 */
#[Fillable([
    'medical_record_id',
    'clinical_episode_id',
    'auditable_type',
    'auditable_id',
    'user_id',
    'role_slug',
    'action',
    'context_summary',
    'ip_address',
    'user_agent',
    'occurred_at',
])]
class ClinicalAuditLog extends Model
{
    use ClinicallyImmutable;

    public const UPDATED_AT = null;

    protected $table = 'clinical_audit_logs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'auditable_id' => 'integer',
            'user_id' => 'integer',
            'context_summary' => 'array',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new ImmutableClinicalRecordException(
                'La bitácora de auditoría clínica es de solo inserción (append-only).'
            );
        });
    }

    protected function neverDeletable(): bool
    {
        return true;
    }

    /**
     * @return BelongsTo<MedicalRecord, $this>
     */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    /**
     * @return BelongsTo<ClinicalEpisode, $this>
     */
    public function episode(): BelongsTo
    {
        return $this->belongsTo(ClinicalEpisode::class, 'clinical_episode_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
