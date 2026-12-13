<?php

namespace App\Http\Middleware;

use App\Contracts\SystemParameterServiceInterface;
use App\Enums\ClinicalThemePreset;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    public function __construct(
        protected SystemParameterServiceInterface $systemParameters,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->systemParameters->syncRuntimeAppName();

        View::share('appearance', $request->cookie('appearance') ?? 'system');

        $userTheme = $request->user()?->theme_settings;

        if ($userTheme !== null) {
            $themeSettings = ClinicalThemePreset::normalize($userTheme);
        } else {
            $cookiePreset = $request->cookie('clinical_theme');
            $themeSettings = is_string($cookiePreset) && in_array($cookiePreset, ClinicalThemePreset::presetValues(), true)
                ? ['preset' => $cookiePreset, 'custom' => null]
                : ClinicalThemePreset::defaultPayload();
        }

        View::share('clinicalTheme', $themeSettings);

        return $next($request);
    }
}
