<?php

namespace App\Http\Resources\Parish;

use App\Models\Parish;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Parish
 */
class ParishResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $municipality = $this->relationLoaded('municipality') ? $this->municipality : null;
        $state = $municipality !== null && $municipality->relationLoaded('state') ? $municipality->state : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'value' => $this->value,
            'municipality_id' => $this->municipality_id,
            'is_active' => (bool) $this->is_active,
            'municipality' => $municipality !== null ? [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'state_id' => $municipality->state_id,
                'state' => $state !== null ? [
                    'id' => $state->id,
                    'name' => $state->name,
                ] : null,
            ] : null,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
