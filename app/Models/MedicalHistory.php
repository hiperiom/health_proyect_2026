<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\MedicalHistoryCategory;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $history_code
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property MedicalHistoryCategory $category
 * @property string $title
 * @property string|null $description
 * @property string|null $coding_system
 * @property string|null $code
 * @property Carbon|null $event_date
 * @property string|null $relative_relationship
 * @property ClinicalRecordStatus $status
 * @property ClinicalVisibility $visibility
 * @property int|null $author_user_id
 * @property string|null $author_role_slug
 * @property Carbon|null $signed_at
 * @property int|null $signed_by_user_id
 * @property string|null $signature_hash
 * @property Carbon|null $occurred_at
 */
#[Fillable([
    'history_code',
    'medical_record_id',
    'clinical_episode_id',
    'category',
    'title',
    'description',
    'coding_system',
    'code',
    'event_date',
    'relative_relationship',
    'status',
    'visibility',
    'author_user_id',
    'author_role_slug',
    'signed_at',
    'signed_by_user_id',
    'signature_hash',
    'occurred_at',
])]
class MedicalHistory extends Model
{
    use ClinicallyImmutable;

    protected $table = 'medical_histories';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'category' => MedicalHistoryCategory::class,
            'event_date' => 'date',
            'status' => ClinicalRecordStatus::class,
            'visibility' => ClinicalVisibility::class,
            'author_user_id' => 'integer',
            'signed_by_user_id' => 'integer',
            'signed_at' => 'datetime',
            'occurred_at' => 'datetime',
        ];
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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    /**
     * @return MorphMany<ClinicalAddendum, $this>
     */
    public function addenda(): MorphMany
    {
        return $this->morphMany(ClinicalAddendum::class, 'amendable')->orderBy('signed_at');
    }
}
