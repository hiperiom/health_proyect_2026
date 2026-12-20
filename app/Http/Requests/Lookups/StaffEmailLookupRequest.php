<?php

namespace App\Http\Requests\Lookups;

use App\Models\AssistanceStaff;
use App\Models\Doctor;
use App\Models\Nurse;
use Illuminate\Foundation\Http\FormRequest;

class StaffEmailLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        return match (true) {
            $this->routeIs('doctors.lookup-user') => $user->can('create', Doctor::class),
            $this->routeIs('doctors.*') => $user->can('viewAny', Doctor::class),
            $this->routeIs('nurses.lookup-user') => $user->can('create', Nurse::class),
            $this->routeIs('nurses.*') => $user->can('viewAny', Nurse::class),
            $this->routeIs('assistance-staff.lookup-user') => $user->can('create', AssistanceStaff::class),
            $this->routeIs('assistance-staff.*') => $user->can('viewAny', AssistanceStaff::class),
            default => false,
        };
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'ignore_user_id' => ['nullable', 'integer'],
        ];
    }
}
