<?php

declare(strict_types=1);

namespace App\Services\Scanner;

final readonly class BarcodeResolutionResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $gs1
     * @param  list<string>  $warnings
     */
    public function __construct(
        public int $httpStatus,
        public bool $success,
        public string $entityType,
        public string $status,
        public string $code,
        public string $message,
        public array $data = [],
        public ?array $gs1 = null,
        public array $warnings = [],
    ) {}

    /**
     * @return array{
     *     success: bool,
     *     entity_type: string,
     *     status: string,
     *     code: string,
     *     message: string,
     *     data: array<string, mixed>,
     *     gs1: array<string, mixed>|null,
     *     warnings: list<string>
     * }
     */
    public function toArray(): array
    {
        return [
            'success' => $this->success,
            'entity_type' => $this->entityType,
            'status' => $this->status,
            'code' => $this->code,
            'message' => $this->message,
            'data' => $this->data,
            'gs1' => $this->gs1,
            'warnings' => $this->warnings,
        ];
    }
}
