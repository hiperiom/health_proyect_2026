<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use Illuminate\Foundation\Http\FormRequest;

class RequestInventoryRestockRequest extends FormRequest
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
            'inventory_item_id' => ['nullable', 'integer', 'exists:nursing_inventory_items,id'],
            'cart_name' => ['required_without:inventory_item_id', 'nullable', 'string', 'max:60'],
            'item_name' => ['required_without:inventory_item_id', 'nullable', 'string', 'max:140'],
            'unit' => ['nullable', 'string', 'max:40'],
            'quantity' => ['nullable', 'integer', 'min:0', 'max:5000'],
        ];
    }
}
