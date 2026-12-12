<?php

namespace App\Http\Resources\MedicalSpecialty;

use App\Models\MedicalSpecialty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MedicalSpecialty
 */
class MedicalSpecialtyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'image' => $this->image,
            'imageUrl' => $this->image_url,
            'parent_id' => $this->parent_id,
            'is_active' => (bool) $this->is_active,
            'isActive' => (bool) $this->is_active,
            'parent' => $this->relationLoaded('parent') && $this->parent !== null ? [
                'id' => $this->parent->id,
                'name' => $this->parent->name,
            ] : null,
            'childrenCount' => isset($this->children_count) ? (int) $this->children_count : 0,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
