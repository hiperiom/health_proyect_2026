<?php

declare(strict_types=1);

namespace App\Http\Requests\PatientDashboard;

use App\Enums\RelativeDelegationReason;
use App\Models\PatientRelative;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePatientRelativeDelegationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        /** @var PatientRelative|null $relative */
        $relative = $this->route('relative');

        if ($user === null || $relative === null) {
            return false;
        }

        return (int) $relative->user_id === (int) $user->id
            && $user->can('viewAny', PatientRelative::class);
    }

    protected function prepareForValidation(): void
    {
        foreach (['delegation_reason', 'delegation_notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field)) && trim($this->input($field)) === '') {
                $this->merge([$field => null]);
            }
        }

        if ($this->has('enable_delegation')) {
            $this->merge([
                'enable_delegation' => filter_var($this->input('enable_delegation'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }

        if ($this->has('sworn_declaration_accepted')) {
            $this->merge([
                'sworn_declaration_accepted' => filter_var($this->input('sworn_declaration_accepted'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $enableDelegation = filter_var($this->input('enable_delegation', true), FILTER_VALIDATE_BOOLEAN);

        return [
            'enable_delegation' => ['required', 'boolean'],
            'delegation_reason' => [
                $enableDelegation ? 'required' : 'nullable',
                'string',
                Rule::in(RelativeDelegationReason::values()),
            ],
            'delegation_notes' => ['nullable', 'string', 'max:500'],
            'sworn_declaration_accepted' => $enableDelegation ? ['required', 'accepted'] : ['nullable', 'boolean'],
            'support_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'delegation_reason.required' => 'Selecciona el motivo por el cual gestionas las citas de este familiar.',
            'delegation_reason.in' => 'El motivo seleccionado no es válido.',
            'sworn_declaration_accepted.required' => 'Debes aceptar la declaración jurada para activar la gestión delegada.',
            'sworn_declaration_accepted.accepted' => 'Debes aceptar la declaración jurada para activar la gestión delegada.',
            'support_document.mimes' => 'El documento de respaldo debe ser PDF, JPG o PNG.',
            'support_document.max' => 'El documento de respaldo no debe superar los 5 MB.',
        ];
    }
}
