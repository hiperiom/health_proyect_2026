<?php

namespace App\Http\Requests\Lookups;

use App\Models\Doctor;
use App\Models\Nurse;
use Illuminate\Foundation\Http\FormRequest;

class StaffLicenseLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return match (true) {
            $this->routeIs('doctors.*') => $user->can('viewAny', Doctor::class),
            $this->routeIs('nurses.*') => $user->can('viewAny', Nurse::class),
            default => false,
        };
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'license_number' => ['required', 'string', 'max:80'],
            'ignore_doctor_id' => ['nullable', 'integer'],
            'ignore_nurse_id' => ['nullable', 'integer'],
        ];
    }
}
