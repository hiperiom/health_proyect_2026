<?php

namespace App\Rules\Infrastructure;

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

class EffectivelyActiveHealthCenter implements ValidationRule
{
    public function __construct(
        protected ?InfrastructureAvailabilityServiceInterface $availability = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value)) {
            $fail('El centro de salud seleccionado no es válido.');

            return;
        }

        $service = $this->availability ?? app(InfrastructureAvailabilityServiceInterface::class);

        try {
            $service->assertCenterIsOperational((int) $value, $attribute);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'El centro de salud seleccionado está desactivado.';
            $fail((string) $message);
        }
    }
}
