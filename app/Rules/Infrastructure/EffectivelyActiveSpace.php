<?php

namespace App\Rules\Infrastructure;

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

class EffectivelyActiveSpace implements ValidationRule
{
    public function __construct(
        protected ?int $expectedBranchId = null,
        protected bool $requireBookable = false,
        protected bool $requireAvailableStatus = false,
        protected ?InfrastructureAvailabilityServiceInterface $availability = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_numeric($value)) {
            $fail('El espacio operativo seleccionado no es válido.');

            return;
        }

        $service = $this->availability ?? app(InfrastructureAvailabilityServiceInterface::class);

        try {
            $service->assertSpaceCanBeAssigned(
                spaceId: (int) $value,
                expectedBranchId: $this->expectedBranchId,
                requireBookable: $this->requireBookable,
                requireAvailableStatus: $this->requireAvailableStatus,
                field: $attribute,
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'El espacio operativo seleccionado está desactivado o bloqueado por un ancestro inactivo.';
            $fail((string) $message);
        }
    }
}
