<?php

namespace App\Http\Requests\FacilitySpace;

use App\Enums\SpaceOperationalStatus;
use App\Models\FacilitySpace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSpaceOperationalStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $space = $this->route('space');

        return $space instanceof FacilitySpace
            && ($this->user()?->can('update', $space) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var FacilitySpace|null $space */
        $space = $this->route('space');
        $allowed = $space !== null
            ? SpaceOperationalStatus::allowedValuesForSpaceType($space->space_type)
            : SpaceOperationalStatus::values();

        return [
            'operational_status' => ['required', 'string', Rule::in($allowed)],
        ];
    }
}
