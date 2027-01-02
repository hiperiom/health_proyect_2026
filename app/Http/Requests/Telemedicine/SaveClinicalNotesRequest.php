<?php

namespace App\Http\Requests\Telemedicine;

use App\Models\TelemedicineSession;
use Illuminate\Foundation\Http\FormRequest;

class SaveClinicalNotesRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var TelemedicineSession|null $session */
        $session = $this->route('telemedicineSession');

        return $session !== null
            && $this->user() !== null
            && $this->user()->can('manageClinicalData', $session);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'clinical_notes' => ['nullable', 'string', 'max:15000'],
            'soap' => ['nullable', 'array'],
            'soap.motivo' => ['nullable', 'string', 'max:8000'],
            'soap.enfermedad' => ['nullable', 'string', 'max:8000'],
            'soap.examen' => ['nullable', 'string', 'max:8000'],
            'soap.plan' => ['nullable', 'string', 'max:8000'],
            'vitals' => ['nullable', 'array'],
            'diagnoses' => ['nullable', 'array', 'max:20'],
            'diagnoses.*.id' => ['nullable', 'string', 'max:80'],
            'diagnoses.*.name' => ['required_with:diagnoses', 'string', 'max:191'],
            'diagnoses.*.code' => ['nullable', 'string', 'max:30'],
            'diagnoses.*.desc' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
