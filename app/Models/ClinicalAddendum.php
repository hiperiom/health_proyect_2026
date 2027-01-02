<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AddendumReasonType;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $addendum_code
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property string $amendable_type
 * @property int $amendable_id
 * @property AddendumReasonType $reason_type
 * @property string $content
 * @property int $author_user_id
 * @property string $author_role_slug
 * @property Carbon|null $signed_at
 * @property string $signature_hash
 */
#[Fillable([
    'addendum_code',
    'medical_record_id',
    'clinical_episode_id',
    'amendable_type',
    'amendable_id',
    'reason_type',
    'content',
    'author_user_id',
    'author_role_slug',
    'signed_at',
    'signature_hash',
])]
class ClinicalAddendum extends Model
{
    use ClinicallyImmutable;

    protected $table = 'clinical_addenda';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'amendable_id' => 'integer',
            'author_user_id' => 'integer',
            'reason_type' => AddendumReasonType::class,
            'signed_at' => 'datetime',
        ];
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
     * @return MorphTo<Model, $this>
     */
    public function amendable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
