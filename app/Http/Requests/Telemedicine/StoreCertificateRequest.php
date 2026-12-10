<?php

namespace App\Http\Requests\Telemedicine;

use App\Models\TelemedicineSession;
use Illuminate\Foundation\Http\FormRequest;

class StoreCertificateRequest extends FormRequest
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
            'type' => ['required', 'string', 'in:attendance,rest'],
            'rest_days' => ['required_if:type,rest', 'integer', 'min:0', 'max:90'],
            'start_date' => ['required', 'date'],
            'cie10_code' => ['nullable', 'string', 'max:20'],
            'diagnosis' => ['nullable', 'string', 'max:255'],
            'observations' => ['nullable', 'string', 'max:1500'],
        ];
    }
}
