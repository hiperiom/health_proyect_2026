<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNursingCareRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', NursingCareRecord::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'staff_shift_id' => ['required', 'integer', 'exists:staff_shifts,id'],
            'medical_record_id' => ['nullable', 'integer', 'exists:medical_records,id'],
            'clinical_episode_id' => ['nullable', 'integer', 'exists:clinical_episodes,id'],
            'patient_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'round_time' => ['required', 'string', 'regex:/^\d{2}:\d{2}$/'],
            'patient_name' => ['required', 'string', 'max:160'],
            'bed_code' => ['required', 'string', 'max:40'],
            'acuity_level' => ['required', Rule::in(['stable', 'observation', 'critical'])],
            'care_tasks' => ['required', 'array', 'min:1', 'max:10'],
            'care_tasks.*' => ['required', 'string', 'max:120'],
            'bp' => ['nullable', 'string', 'max:20'],
            'hr' => ['nullable', 'integer', 'min:30', 'max:240'],
            'temp' => ['nullable', 'numeric', 'min:32', 'max:43'],
            'spo2' => ['nullable', 'integer', 'min:50', 'max:100'],
            'glucose' => ['nullable', 'integer', 'min:20', 'max:700'],
        ];
    }
}
