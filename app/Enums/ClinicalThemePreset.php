<?php

namespace App\Enums;

enum ClinicalThemePreset: string
{
    case Default = 'default';
    case SurgicalEmerald = 'surgical-emerald';
    case SereneHospitalBlue = 'serene-hospital-blue';
    case PediatricMint = 'pediatric-mint';
    case NightGuardDark = 'night-guard-dark';
    case Custom = 'custom';

    /**
     * All valid theme preset identifiers, including `custom`.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }

    /**
     * All predefined clinical palette identifiers, excluding `custom`.
     *
     * @return list<string>
     */
    public static function presetValues(): array
    {
        return array_values(array_filter(
            self::values(),
            static fn (string $value): bool => $value !== self::Custom->value,
        ));
    }

    /**
     * Default theme settings payload.
     *
     * @return array{preset: string, custom: null}
     */
    public static function defaultPayload(): array
    {
        return [
            'preset' => self::Default->value,
            'custom' => null,
        ];
    }

    /**
     * Normalize persisted or request theme settings into a canonical payload.
     *
     * @return array{
     *     preset: string,
     *     custom: array{primary: string, background: string, surface: string, text: string}|null
     * }
     */
    public static function normalize(mixed $settings): array
    {
        if (! is_array($settings)) {
            return self::defaultPayload();
        }

        $preset = $settings['preset'] ?? null;

        if (! is_string($preset) || self::tryFrom($preset) === null) {
            return self::defaultPayload();
        }

        if ($preset !== self::Custom->value) {
            return [
                'preset' => $preset,
                'custom' => null,
            ];
        }

        $custom = $settings['custom'] ?? null;

        if (! is_array($custom)) {
            return self::defaultPayload();
        }

        $primary = self::normalizeHex($custom['primary'] ?? null);
        $background = self::normalizeHex($custom['background'] ?? null);
        $surface = self::normalizeHex($custom['surface'] ?? null);

        if ($primary === null || $background === null || $surface === null) {
            return self::defaultPayload();
        }

        $text = self::normalizeHex($custom['text'] ?? null) ?? '#0f172a';

        return [
            'preset' => self::Custom->value,
            'custom' => [
                'primary' => $primary,
                'background' => $background,
                'surface' => $surface,
                'text' => $text,
            ],
        ];
    }

    private static function normalizeHex(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^#[0-9A-Fa-f]{6}$/', $value) !== 1) {
            return null;
        }

        return strtolower($value);
    }
}
