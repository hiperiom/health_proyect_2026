<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ImmutableClinicalRecordException extends DomainException
{
    public function __construct(
        string $message = 'Este registro clínico está firmado/cerrado y es inmutable. Para realizar una corrección debes registrar una Adenda.',
    ) {
        parent::__construct($message, 409);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => $this->getMessage(),
                'code' => 'IMMUTABLE_CLINICAL_RECORD',
            ], 409);
        }

        Inertia::flash('toast', [
            'type' => 'error',
            'title' => 'Registro inmutable',
            'message' => $this->getMessage(),
        ]);

        return back()->withErrors(['immutability' => $this->getMessage()]);
    }
}
