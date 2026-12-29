<?php

declare(strict_types=1);

namespace App\Http\Requests\Notifications;

use App\Support\WebPushEndpointValidator;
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
        return [
            'endpoint' => [
                'required',
                'string',
                'url:https',
                'max:1000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! WebPushEndpointValidator::isAllowed($value)) {
                        $fail('El endpoint de notificaciones push no pertenece a un proveedor HTTPS autorizado.');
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
