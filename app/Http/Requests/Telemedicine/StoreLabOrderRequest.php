<?php

namespace App\Http\Requests\Telemedicine;

use App\Models\TelemedicineSession;
use Illuminate\Foundation\Http\FormRequest;

class StoreLabOrderRequest extends FormRequest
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
            'priority' => ['required', 'string', 'in:rutina,urgente'],
            'studies' => ['required', 'array', 'min:1', 'max:25'],
            'studies.*' => ['required', 'string', 'max:180'],
            'observations' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
