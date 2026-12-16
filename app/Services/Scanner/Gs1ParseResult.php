<?php

declare(strict_types=1);

namespace App\Services\Scanner;

use Carbon\CarbonImmutable;

final readonly class Gs1ParseResult
{
    /**
     * @param  array<int|string, string>  $ais
     */
    public function __construct(
        public bool $isGs1,
        public ?string $gtin,
        public ?string $lot,
        public ?CarbonImmutable $expiryDate,
        public ?string $rawExpiry,
        public ?string $serial,
        public ?CarbonImmutable $productionDate,
        public array $ais = [],
    ) {}

    /**
     * @return array{
     *     is_gs1: bool,
     *     gtin: string|null,
     *     lot: string|null,
     *     expiry_date: string|null,
     *     raw_expiry: string|null,
     *     serial: string|null,
     *     production_date: string|null,
     *     ais: array<int|string, string>
     * }
     */
    public function toArray(): array
    {
        return [
            'is_gs1' => $this->isGs1,
            'gtin' => $this->gtin,
            'lot' => $this->lot,
            'expiry_date' => $this->expiryDate?->toDateString(),
            'raw_expiry' => $this->rawExpiry,
            'serial' => $this->serial,
            'production_date' => $this->productionDate?->toDateString(),
            'ais' => $this->ais,
        ];
    }
}
