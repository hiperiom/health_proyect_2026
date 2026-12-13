<?php

namespace App\Http\Controllers\Settings;

use App\Enums\ClinicalThemePreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateThemeSettingsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;
use Inertia\Inertia;

class ThemeSettingsController extends Controller
{
    public function update(UpdateThemeSettingsRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $normalized = ClinicalThemePreset::normalize($request->validated());

        $user->update([
            'theme_settings' => $normalized,
        ]);

        Cookie::queue(
            'clinical_theme',
            $normalized['preset'],
            60 * 24 * 365,
            '/',
            null,
            false,
            false,
            false,
            'Lax',
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Tema clínico guardado correctamente.',
        ]);

        return back(fallback: route('dashboard'));
    }
}
