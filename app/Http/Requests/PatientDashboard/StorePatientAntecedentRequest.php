<?php

declare(strict_types=1);

namespace App\Http\Requests\PatientDashboard;

use App\Contracts\PatientRelativeServiceInterface;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StorePatientAntecedentRequest extends FormRequest
{
    public const VALID_TYPES = [
        'allergy',
        'condition',
        'surgery',
        'hospitalization',
        'medication',
    ];

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User || ! Gate::forUser($user)->allows('viewPatientDashboard')) {
            return false;
        }

        $beneficiaryId = $this->input('beneficiary_user_id');
        if ($beneficiaryId !== null && $beneficiaryId !== '') {
            $relativeService = app(PatientRelativeServiceInterface::class);

            return $relativeService->canManageBeneficiary($user, (int) $beneficiaryId);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $routeType = $this->route('type');
        if (is_string($routeType) && $routeType !== '') {
            $this->merge(['type' => $routeType]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = (string) ($this->route('type') ?? $this->input('type', ''));

        $rules = [
            'beneficiary_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'type' => ['required', 'string', Rule::in(self::VALID_TYPES)],
        ];

        return match ($type) {
            'allergy' => array_merge($rules, [
                'substance' => ['required', 'string', 'min:2', 'max:160'],
                'category' => ['required', 'string', Rule::in(['medication', 'food', 'environment', 'latex', 'other'])],
                'criticality' => ['required', 'string', Rule::in(['low', 'medium', 'high'])],
                'reaction' => ['nullable', 'string', 'max:255'],
            ]),
            'condition' => array_merge($rules, [
                'display_name' => ['required', 'string', 'min:2', 'max:191'],
                'category' => ['required', 'string', Rule::in(['chronic', 'preexisting', 'genetic', 'other'])],
                'severity' => ['nullable', 'string', Rule::in(['mild', 'moderate', 'severe'])],
                'onset_date' => ['nullable', 'date', 'before_or_equal:today'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]),
            'surgery', 'hospitalization', 'medication' => array_merge($rules, [
                'title' => ['required', 'string', 'min:2', 'max:191'],
                'description' => ['nullable', 'string', 'max:1000'],
                'event_date' => ['nullable', 'date', 'before_or_equal:today'],
            ]),
            default => $rules,
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Selecciona el tipo de antecedente médico.',
            'type.in' => 'El tipo de antecedente seleccionado no es válido.',
            'substance.required' => 'Indica el medicamento, alimento o sustancia que produce la alergia.',
            'substance.min' => 'El nombre de la sustancia debe tener al menos 2 caracteres.',
            'category.required' => 'Selecciona una categoría.',
            'category.in' => 'La categoría seleccionada no es válida.',
            'criticality.required' => 'Selecciona la severidad de la alergia.',
            'criticality.in' => 'La severidad seleccionada no es válida.',
            'display_name.required' => 'Indica el nombre de la condición médica.',
            'display_name.min' => 'El nombre de la condición debe tener al menos 2 caracteres.',
            'severity.in' => 'La severidad seleccionada no es válida.',
            'title.required' => 'Indica el nombre o descripción principal del antecedente.',
            'title.min' => 'El título debe tener al menos 2 caracteres.',
            'onset_date.date' => 'Ingresa una fecha de diagnóstico válida.',
            'onset_date.before_or_equal' => 'La fecha de diagnóstico no puede ser futura.',
            'event_date.date' => 'Ingresa una fecha válida.',
            'event_date.before_or_equal' => 'La fecha no puede ser futura.',
            'beneficiary_user_id.exists' => 'El beneficiario seleccionado no existe.',
        ];
    }
}
