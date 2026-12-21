<?php

namespace App\Rules\Infrastructure;

use App\Contracts\InfrastructureAvailabilityServiceInterface;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

class EffectivelyActiveConsultingRoom implements ValidationRule
{
    public function __construct(
        protected ?int $expectedBranchId = null,
        protected ?InfrastructureAvailabilityServiceInterface $availability = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_numeric($value)) {
            $fail('El consultorio seleccionado no es válido.');

            return;
        }

        $service = $this->availability ?? app(InfrastructureAvailabilityServiceInterface::class);

        try {
            $service->assertConsultingRoomCanBeAssigned(
                consultingRoomId: (int) $value,
                expectedBranchId: $this->expectedBranchId,
                field: $attribute,
            );
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'El consultorio seleccionado está desactivado o bloqueado por un ancestro inactivo.';
            $fail((string) $message);
        }
    }
}
