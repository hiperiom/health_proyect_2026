<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StorePushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $requireHttps = app()->isProduction();

        return [
            'endpoint' => [
                'required',
                'string',
                'url:https,http',
                'max:1000',
                function (string $attribute, mixed $value, Closure $fail) use ($requireHttps): void {
                    if ($requireHttps && is_string($value) && ! str_starts_with(strtolower(trim($value)), 'https://')) {
                        $fail('El endpoint de notificaciones push debe utilizar HTTPS.');
                    }
                },
            ],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
        ];
    }
}
