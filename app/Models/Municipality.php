<?php

namespace App\Models;

use App\Observers\GeoCatalogObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(GeoCatalogObserver::class)]
#[Fillable(['name', 'description', 'value', 'state_id', 'is_active'])]
class Municipality extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<State, $this> */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /** @return HasMany<Parish, $this> */
    public function parishes(): HasMany
    {
        return $this->hasMany(Parish::class);
    }
}
