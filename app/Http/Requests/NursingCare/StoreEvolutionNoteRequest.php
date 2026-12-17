<?php

namespace App\Http\Requests\NursingCare;

use App\Models\NursingCareRecord;
use App\Support\RichTextSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreEvolutionNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', NursingCareRecord::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');

        if (is_string($note) && RichTextSanitizer::toPlainText($note) === '') {
            $this->merge(['note' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:5', 'max:6000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $note = $this->input('note');

                if (is_string($note) && mb_strlen(RichTextSanitizer::toPlainText($note)) < 5) {
                    $validator->errors()->add('note', 'La nota de evolución debe tener al menos 5 caracteres.');
                }
            },
        ];
    }
}
