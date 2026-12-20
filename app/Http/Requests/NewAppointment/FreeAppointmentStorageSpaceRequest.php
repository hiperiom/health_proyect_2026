<?php

namespace App\Http\Requests\NewAppointment;

use App\Models\AppointmentBooking;
use Illuminate\Foundation\Http\FormRequest;

class FreeAppointmentStorageSpaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', AppointmentBooking::class) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'document_ids' => ['required', 'array', 'min:1', 'max:50'],
            'document_ids.*' => ['required', 'integer', 'distinct'],
            'beneficiary_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
