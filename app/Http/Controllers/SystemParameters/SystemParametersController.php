<?php

namespace App\Http\Controllers\SystemParameters;

use App\Contracts\SystemParameterServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\SystemParameters\UpdateSystemParametersRequest;
use App\Models\SystemParameter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SystemParametersController extends Controller
{
    public function __construct(
        protected SystemParameterServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SystemParameter::class);

        return Inertia::render('system_parameters/Index', [
            'parameters' => $this->service->getGeneralParameters(),
            'can' => [
                'update' => $request->user()?->can('update', SystemParameter::class) ?? false,
            ],
        ]);
    }

    public function update(UpdateSystemParametersRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->service->updateAppName(
            (string) $request->validated('app_name'),
            $user,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Nombre de la aplicación actualizado correctamente.',
        ]);

        return to_route('system-parameters.index');
    }
}
