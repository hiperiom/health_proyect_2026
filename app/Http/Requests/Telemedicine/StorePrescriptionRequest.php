<?php

namespace App\Http\Requests\Telemedicine;

use App\Models\TelemedicineSession;
use Illuminate\Foundation\Http\FormRequest;

class StorePrescriptionRequest extends FormRequest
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
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.drug' => ['required', 'string', 'max:160'],
            'items.*.presentation' => ['required', 'string', 'max:120'],
            'items.*.dosage' => ['required', 'string', 'max:120'],
            'items.*.frequency' => ['required', 'string', 'max:120'],
            'items.*.duration' => ['required', 'string', 'max:80'],
            'items.*.instructions' => ['nullable', 'string', 'max:400'],
        ];
    }
}
