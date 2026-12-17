<?php

namespace App\Models;

use Database\Factories\PatientPromotionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property string $description
 * @property string $badge_label
 * @property string $icon
 * @property string $cta_label
 * @property string $cta_variant
 * @property string|null $appointment_modality
 * @property string|null $terms
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int $display_order
 * @property bool $is_featured
 * @property bool $is_active
 * @property int|null $created_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $createdBy
 */
#[Fillable([
    'title',
    'description',
    'badge_label',
    'icon',
    'cta_label',
    'cta_variant',
    'appointment_modality',
    'terms',
    'starts_at',
    'ends_at',
    'display_order',
    'is_featured',
    'is_active',
    'created_by_user_id',
])]
class PatientPromotion extends Model
{
    /** @use HasFactory<PatientPromotionFactory> */
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    public const ALLOWED_ICONS = [
        'heart-pulse',
        'flask-conical',
        'stethoscope',
        'video',
        'calendar-check',
        'shield-check',
        'sparkles',
        'tag',
    ];

    /** @var list<string> */
    public const ALLOWED_CTA_VARIANTS = [
        'primary',
        'outline',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'date',
            'ends_at' => 'date',
            'display_order' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Scope promotions that are active and currently within their optional validity window.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrentlyVisible(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query
            ->where('is_active', true)
            ->where(function (Builder $builder) use ($today): void {
                $builder
                    ->whereNull('starts_at')
                    ->orWhereDate('starts_at', '<=', $today);
            })
            ->where(function (Builder $builder) use ($today): void {
                $builder
                    ->whereNull('ends_at')
                    ->orWhereDate('ends_at', '>=', $today);
            })
            ->orderByDesc('is_featured')
            ->orderBy('display_order')
            ->orderBy('id');
    }

    public function isCurrentlyVisible(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $today = now()->startOfDay();

        if ($this->starts_at !== null && $this->starts_at->startOfDay()->gt($today)) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->startOfDay()->lt($today)) {
            return false;
        }

        return true;
    }
}
