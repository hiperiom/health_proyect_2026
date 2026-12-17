<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Enums\Gender;
use App\Enums\Nacionality;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    protected function prepareForValidation(): void
    {
        foreach (['state_id', 'municipality_id'] as $field) {
            if ($this->has($field) && $this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }

        if ($this->has('address') && $this->input('address') === '') {
            $this->merge(['address' => null]);
        }

        if ($this->has('phone_landline') && $this->input('phone_landline') === '') {
            $this->merge(['phone_landline' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $profileId = $user->usersProfile()->value('id');
        $currentYear = (int) date('Y');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => $this->emailRules($user->id),
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'nacionality' => ['sometimes', 'required', 'string', Rule::in(Nacionality::values())],
            'dni' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                'regex:/^\d+$/',
                Rule::unique('users_profiles', 'dni')->ignore($profileId),
            ],
            'birth_date' => [
                'sometimes',
                'required',
                'date',
                'after_or_equal:1900-01-01',
                'before_or_equal:'.$currentYear.'-12-31',
            ],
            'gender' => ['sometimes', 'required', 'string', Rule::in(Gender::values())],
            'phone_mobile' => ['sometimes', 'required', 'string', 'max:30'],
            'phone_landline' => ['sometimes', 'nullable', 'string', 'max:30'],
            'state_id' => ['sometimes', 'nullable', 'integer', 'exists:states,id'],
            'municipality_id' => [
                'sometimes',
                'nullable',
                'integer',
                $this->filled('state_id')
                    ? Rule::exists('municipalities', 'id')->where('state_id', $this->input('state_id'))
                    : 'exists:municipalities,id',
            ],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dni.regex' => 'El número de documento debe contener solo dígitos.',
        ];
    }
}
