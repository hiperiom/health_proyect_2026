<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FamilyRelationshipType;
use App\Enums\RelativeDelegationReason;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $relative_user_id
 * @property FamilyRelationshipType $relationship_type
 * @property RelativeManagementMode $management_mode
 * @property RelativeDelegationStatus $delegation_status
 * @property RelativeDelegationReason|null $delegation_reason
 * @property string|null $delegation_notes
 * @property Carbon|null $sworn_declaration_accepted_at
 * @property string|null $sworn_declaration_ip
 * @property string|null $support_document_path
 * @property string|null $support_document_original_name
 * @property string|null $support_document_disk
 * @property int|null $support_document_size_bytes
 * @property Carbon|null $support_document_verified_at
 * @property int|null $support_document_verified_by
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read User $relative
 */
#[Fillable([
    'user_id',
    'relative_user_id',
    'relationship_type',
    'management_mode',
    'delegation_status',
    'delegation_reason',
    'delegation_notes',
    'sworn_declaration_accepted_at',
    'sworn_declaration_ip',
    'support_document_path',
    'support_document_original_name',
    'support_document_disk',
    'support_document_size_bytes',
    'support_document_verified_at',
    'support_document_verified_by',
    'revoked_at',
])]
class PatientRelative extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'relative_user_id' => 'integer',
            'relationship_type' => FamilyRelationshipType::class,
            'management_mode' => RelativeManagementMode::class,
            'delegation_status' => RelativeDelegationStatus::class,
            'delegation_reason' => RelativeDelegationReason::class,
            'sworn_declaration_accepted_at' => 'datetime',
            'support_document_size_bytes' => 'integer',
            'support_document_verified_at' => 'datetime',
            'support_document_verified_by' => 'integer',
            'revoked_at' => 'datetime',
        ];
    }

    public function canManageAppointments(): bool
    {
        return $this->delegation_status === RelativeDelegationStatus::Active
            && in_array(
                $this->management_mode,
                [RelativeManagementMode::MinorDependent, RelativeManagementMode::DelegatedAdult],
                true,
            );
    }

    /**
     * Titular patient owning this family relationship record.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * User account corresponding to the linked relative.
     *
     * @return BelongsTo<User, $this>
     */
    public function relative(): BelongsTo
    {
        return $this->belongsTo(User::class, 'relative_user_id');
    }
}
