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
        ];
    }
}
