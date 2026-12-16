<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

class ImmutableAttendanceLogException extends RuntimeException
{
    public static function modificationForbidden(string $operation = 'modificar'): self
    {
        return new self(
            "La bitácora de asistencia es inmutable (append-only); no se permite {$operation} registros existentes. Agrega un evento correction_note en su lugar."
        );
    }
}
