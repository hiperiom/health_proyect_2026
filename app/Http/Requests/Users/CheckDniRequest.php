<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class CheckDniRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', User::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'dni' => ['required', 'string', 'max:50', 'regex:/^\d+$/'],
            'ignore_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
