<?php

namespace App\Models;

use Database\Factories\HomeCareConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $patient_user_id
 * @property int $doctor_id
 * @property int $activated_by_user_id
 * @property string $status
 * @property Carbon $activated_at
 * @property Carbon|null $closed_at
 * @property-read User $patient
 * @property-read Doctor $doctor
 * @property-read User $activatedBy
 */
#[Fillable([
    'patient_user_id',
    'doctor_id',
    'activated_by_user_id',
    'source_type',
    'source_id',
    'status',
    'activated_at',
    'closed_at',
])]
class HomeCareConversation extends Model
{
    /** @use HasFactory<HomeCareConversationFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CLOSED = 'closed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'patient_user_id' => 'integer',
            'doctor_id' => 'integer',
            'activated_by_user_id' => 'integer',
            'activated_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by_user_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<HomeCareMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(HomeCareMessage::class)->orderBy('id');
    }

    /**
     * @return HasOne<HomeCareMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(HomeCareMessage::class)->latestOfMany();
    }
}
