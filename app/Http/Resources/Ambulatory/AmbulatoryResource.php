<?php

namespace App\Http\Resources\Ambulatory;

use App\Models\Ambulatory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ambulatory
 */
class AmbulatoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'health_center_id' => $this->health_center_id,
            'healthCenterName' => $this->healthCenter?->name,
            'name' => $this->name,
            'description' => $this->description,
            'google_maps_url' => $this->google_maps_url,
            'image' => $this->image,
            'imageUrl' => $this->image_url,
            'is_active' => (bool) $this->is_active,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
