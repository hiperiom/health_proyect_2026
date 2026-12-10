<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use Illuminate\Foundation\Http\FormRequest;

class StoreEvolutionNoteRequest extends FormRequest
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
            'note' => ['required', 'string', 'min:5', 'max:1500'],
        ];
    }
}
