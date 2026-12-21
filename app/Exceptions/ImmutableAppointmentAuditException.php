<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class ImmutableAppointmentAuditException extends RuntimeException
{
    public static function modificationForbidden(string $operation = 'modificar'): self
    {
        return new self(
            "La bitácora de auditoría de solicitudes es inmutable (append-only); no se permite {$operation} registros existentes."
        );
    }
}
