<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $prescription_id
 * @property string $medication_name
 * @property string|null $active_ingredient
 * @property string $dosage
 * @property string|null $route
 * @property string $frequency
 * @property int|null $duration_days
 * @property string|null $quantity
 * @property string|null $instructions
 * @property bool $is_chronic
 */
#[Fillable([
    'prescription_id',
    'medication_name',
    'active_ingredient',
    'dosage',
    'route',
    'frequency',
    'duration_days',
    'quantity',
    'instructions',
    'is_chronic',
])]
class PrescriptionItem extends Model
{
    protected $table = 'prescription_items';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'prescription_id' => 'integer',
            'duration_days' => 'integer',
            'is_chronic' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }
}
