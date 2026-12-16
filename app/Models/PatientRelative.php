<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FamilyRelationshipType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $relative_user_id
 * @property FamilyRelationshipType $relationship_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read User $relative
 */
#[Fillable(['user_id', 'relative_user_id', 'relationship_type'])]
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
        ];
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
