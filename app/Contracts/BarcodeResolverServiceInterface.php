<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Scanner\BarcodeResolutionResult;

interface BarcodeResolverServiceInterface
{
    public function resolve(string $rawCode): BarcodeResolutionResult;
}
