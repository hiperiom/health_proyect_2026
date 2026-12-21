<?php

namespace App\Rules\Infrastructure;

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

class EffectivelyActiveBranch implements ValidationRule
{
    public function __construct(
        protected ?int $expectedCenterId = null,
        protected ?InfrastructureAvailabilityServiceInterface $availability = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value)) {
            $fail('La sucursal seleccionada no es válida.');

            return;
        }

        $service = $this->availability ?? app(InfrastructureAvailabilityServiceInterface::class);

        try {
            $service->assertBranchIsOperational((int) $value, $this->expectedCenterId, $attribute);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'La sucursal seleccionada está desactivada o bloqueada por su centro de salud.';
            $fail((string) $message);
        }
    }
}
