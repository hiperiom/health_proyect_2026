<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AttendanceDomainException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        string $message,
        public readonly int $httpStatus = 422,
        public readonly string $errorCode = 'ATTENDANCE_ERROR',
        public readonly array $context = [],
    ) {
        parent::__construct($message, $httpStatus);
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return null;
        }

        return response()->json(array_merge([
            'success' => false,
            'error_code' => $this->errorCode,
            'message' => $this->getMessage(),
        ], $this->context), $this->httpStatus);
    }
}
