<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use Illuminate\Foundation\Http\FormRequest;

class AdministerMedicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', NursingCareRecord::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'drug' => ['required', 'string', 'max:140'],
            'dose' => ['required', 'string', 'max:80'],
            'route' => ['required', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:300'],
            'inventory_item_id' => ['nullable', 'integer', 'exists:nursing_inventory_items,id'],
        ];
    }
}
