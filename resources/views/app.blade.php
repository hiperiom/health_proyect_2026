@php
    $clinicalThemeData = is_array($clinicalTheme ?? null)
        ? $clinicalTheme
        : ['preset' => 'default', 'custom' => null];
    $clinicalThemePreset = is_string($clinicalThemeData['preset'] ?? null)
        ? $clinicalThemeData['preset']
        : 'default';
    $lightClinicalPresets = ['surgical-emerald', 'serene-hospital-blue', 'pediatric-mint'];
    $isDarkInitial = $clinicalThemePreset === 'night-guard-dark'
        || ($clinicalThemePreset === 'default' && ($appearance ?? 'system') === 'dark');
@endphp
<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    data-clinic-theme="{{ $clinicalThemePreset }}"
    data-bs-theme="{{ $isDarkInitial ? 'dark' : 'light' }}"
    @class(['dark' => $isDarkInitial])
>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0d9488">
        <link rel="manifest" href="/manifest.webmanifest">

        {{-- Inline script to apply clinical theme & system dark mode preference immediately before paint --}}
        <script>
            (function() {
                const root = document.documentElement;
                const appearance = '{{ $appearance ?? "system" }}';
                const clinicalTheme = @json($clinicalThemeData);
                const preset = (clinicalTheme && typeof clinicalTheme.preset === 'string')
                    ? clinicalTheme.preset
                    : 'default';

                root.setAttribute('data-clinic-theme', preset);

                const applyBsDark = function(isDark) {
                    root.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');
                    root.classList.toggle('dark', isDark);
                };

                if (preset === 'night-guard-dark') {
                    applyBsDark(true);
                } else if (
                    preset === 'surgical-emerald' ||
                    preset === 'serene-hospital-blue' ||
                    preset === 'pediatric-mint'
                ) {
                    applyBsDark(false);
                } else if (preset === 'custom' && clinicalTheme && clinicalTheme.custom) {
                    const custom = clinicalTheme.custom;
                    const hexPattern = /^#[0-9a-fA-F]{6}$/;

                    if (hexPattern.test(custom.background || '')) {
                        const hex = custom.background.slice(1);
                        const toLinear = function(channel) {
                            const c = parseInt(channel, 16) / 255;
                            return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
                        };
                        const lum = 0.2126 * toLinear(hex.slice(0, 2))
                            + 0.7152 * toLinear(hex.slice(2, 4))
                            + 0.0722 * toLinear(hex.slice(4, 6));
                        applyBsDark(lum < 0.22);
                        root.style.setProperty('--bs-body-bg', custom.background);
                        root.style.setProperty('--color-background', custom.background);
                        root.style.backgroundColor = custom.background;
                    }

                    if (hexPattern.test(custom.primary || '')) {
                        root.style.setProperty('--bs-primary', custom.primary);
                        root.style.setProperty('--color-primary', custom.primary);
                    }

                    if (hexPattern.test(custom.surface || '')) {
                        root.style.setProperty('--clinic-surface', custom.surface);
                        root.style.setProperty('--color-surface', custom.surface);
                    }

                    if (hexPattern.test(custom.text || '')) {
                        root.style.setProperty('--bs-body-color', custom.text);
                        root.style.setProperty('--color-text', custom.text);
                    }
                } else if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    applyBsDark(prefersDark);
                } else {
                    applyBsDark(appearance === 'dark');
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our clinical theme --}}
        <style>
            html {
                background-color: #f1f6fa;
            }

            html[data-bs-theme="dark"],
            html.dark,
            html[data-clinic-theme="night-guard-dark"] {
                background-color: #0b1220;
            }

            html[data-clinic-theme="surgical-emerald"] {
                background-color: #f1f7f5;
            }

            html[data-clinic-theme="serene-hospital-blue"] {
                background-color: #f3f7fc;
            }

            html[data-clinic-theme="pediatric-mint"] {
                background-color: #f6faf7;
            }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'MedicalApp') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
