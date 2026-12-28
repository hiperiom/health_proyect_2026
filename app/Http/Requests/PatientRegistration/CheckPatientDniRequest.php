<?php

namespace App\Http\Requests\PatientRegistration;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CheckPatientDniRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        $gate = Gate::forUser($user);

        return $gate->allows('viewPatientRegistration') || $gate->allows('createPatientRegistration');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'dni' => ['required', 'string', 'max:50', 'regex:/^\d+$/'],
        ];
    }
}
