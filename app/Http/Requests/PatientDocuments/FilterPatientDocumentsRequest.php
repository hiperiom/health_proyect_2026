<?php

namespace App\Http\Requests\PatientDocuments;

use App\Models\PatientDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterPatientDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', PatientDocument::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', 'string', Rule::in(['all', 'appointment', 'manual'])],
            'sort' => ['nullable', 'string', Rule::in(['newest', 'oldest', 'date_desc', 'date_asc'])],
        ];
    }
}
