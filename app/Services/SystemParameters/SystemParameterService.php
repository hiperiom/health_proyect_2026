<?php

namespace App\Services\SystemParameters;

use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentModality;
use App\Models\SystemParameter;
use App\Models\User;
use App\Support\SvgSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SystemParameterService implements SystemParameterServiceInterface
{
    public const CACHE_KEY_APP_NAME = 'system_parameters:app_name:v1';

    public const CACHE_KEY_BRANDING = 'system_parameters:branding:v1';

    public const CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB = 'system_parameters:appointment_max_file_size_mb:v1';

    public const CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB = 'system_parameters:user_private_storage_quota_mb:v1';

    public const CACHE_KEY_AUTO_CONFIRM_APPOINTMENTS = 'system_parameters:auto_confirm_appointments:v1';

    public const CACHE_KEY_NO_SHOW_PENALTY_ENABLED = 'system_parameters:no_show_penalty_enabled:v1';

    public const CACHE_KEY_FEATURE_APPOINTMENT_IN_PERSON = 'system_parameters:feature_appointment_in_person_enabled:v1';

    public const CACHE_KEY_FEATURE_APPOINTMENT_VIDEO = 'system_parameters:feature_appointment_video_enabled:v1';

    public const CACHE_KEY_FEATURE_APPOINTMENT_LABORATORY = 'system_parameters:feature_appointment_laboratory_enabled:v1';

    public const CACHE_KEY_FEATURE_PATIENT_PROMOTIONS = 'system_parameters:feature_patient_promotions_enabled:v1';

    public const CACHE_KEY_DOCTOR_CAN_MANAGE_SCHEDULES = 'system_parameters:doctor_can_manage_schedules:v1';

    public function getAppName(): string
    {
        try {
            if (! Schema::hasTable('system_parameters')) {
                return $this->getDefaultAppName();
            }

            $cachedValue = Cache::rememberForever(
                self::CACHE_KEY_APP_NAME,
                static function (): string {
                    $raw = SystemParameter::query()
                        ->where('key', SystemParameter::KEY_APP_NAME)
                        ->value('value');

                    if (! is_string($raw)) {
                        return '';
                    }

                    return trim($raw);
                },
            );

            if (is_string($cachedValue) && trim($cachedValue) !== '') {
                return trim($cachedValue);
            }
        } catch (Throwable) {
            return $this->getDefaultAppName();
        }

        return $this->getDefaultAppName();
    }

    public function getDefaultAppName(): string
    {
        $configured = trim((string) config('app.default_name', 'MedicAraguaney'));

        return $configured !== '' ? $configured : 'MedicAraguaney';
    }

    public function syncRuntimeAppName(): string
    {
        $appName = $this->getAppName();
        config(['app.name' => $appName]);

        return $appName;
    }

    public function getAppointmentMaxFileSizeMb(): int
    {
        try {
            if (! Schema::hasTable('system_parameters')) {
                return $this->getDefaultAppointmentMaxFileSizeMb();
            }

            $cachedValue = Cache::rememberForever(
                self::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB,
                static function (): int {
                    $raw = SystemParameter::query()
                        ->where('key', SystemParameter::KEY_APPOINTMENT_MAX_FILE_SIZE_MB)
                        ->value('value');

                    if (! is_string($raw) && ! is_int($raw)) {
                        return SystemParameter::DEFAULT_APPOINTMENT_MAX_FILE_SIZE_MB;
                    }

                    $trimmed = trim((string) $raw);

                    if ($trimmed === '' || ! ctype_digit($trimmed)) {
                        return SystemParameter::DEFAULT_APPOINTMENT_MAX_FILE_SIZE_MB;
                    }

                    $parsed = (int) $trimmed;

                    if (
                        $parsed < SystemParameter::MIN_APPOINTMENT_MAX_FILE_SIZE_MB
                        || $parsed > SystemParameter::MAX_APPOINTMENT_MAX_FILE_SIZE_MB
                    ) {
                        return SystemParameter::DEFAULT_APPOINTMENT_MAX_FILE_SIZE_MB;
                    }

                    return $parsed;
                },
            );

            if (is_int($cachedValue) || (is_string($cachedValue) && ctype_digit(trim($cachedValue)))) {
                $parsedCached = (int) trim((string) $cachedValue);

                if (
                    $parsedCached >= SystemParameter::MIN_APPOINTMENT_MAX_FILE_SIZE_MB
                    && $parsedCached <= SystemParameter::MAX_APPOINTMENT_MAX_FILE_SIZE_MB
                ) {
                    return $parsedCached;
                }
            }
        } catch (Throwable) {
            return $this->getDefaultAppointmentMaxFileSizeMb();
        }

        return $this->getDefaultAppointmentMaxFileSizeMb();
    }

    public function getAppointmentMaxFileSizeKb(): int
    {
        return $this->getAppointmentMaxFileSizeMb() * 1024;
    }

    public function getDefaultAppointmentMaxFileSizeMb(): int
    {
        return SystemParameter::DEFAULT_APPOINTMENT_MAX_FILE_SIZE_MB;
    }

    public function getUserPrivateStorageQuotaMb(): int
    {
        try {
            if (! Schema::hasTable('system_parameters')) {
                return $this->getDefaultUserPrivateStorageQuotaMb();
            }

            $cachedValue = Cache::rememberForever(
                self::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB,
                static function (): int {
                    $raw = SystemParameter::query()
                        ->where('key', SystemParameter::KEY_USER_PRIVATE_STORAGE_QUOTA_MB)
                        ->value('value');

                    if (! is_string($raw) && ! is_int($raw)) {
                        return SystemParameter::DEFAULT_USER_PRIVATE_STORAGE_QUOTA_MB;
                    }

                    $trimmed = trim((string) $raw);

                    if ($trimmed === '' || ! ctype_digit($trimmed)) {
                        return SystemParameter::DEFAULT_USER_PRIVATE_STORAGE_QUOTA_MB;
                    }

                    $parsed = (int) $trimmed;

                    if (
                        $parsed < SystemParameter::MIN_USER_PRIVATE_STORAGE_QUOTA_MB
                        || $parsed > SystemParameter::MAX_USER_PRIVATE_STORAGE_QUOTA_MB
                    ) {
                        return SystemParameter::DEFAULT_USER_PRIVATE_STORAGE_QUOTA_MB;
                    }

                    return $parsed;
                },
            );

            if (is_int($cachedValue) || (is_string($cachedValue) && ctype_digit(trim($cachedValue)))) {
                $parsedCached = (int) trim((string) $cachedValue);

                if (
                    $parsedCached >= SystemParameter::MIN_USER_PRIVATE_STORAGE_QUOTA_MB
                    && $parsedCached <= SystemParameter::MAX_USER_PRIVATE_STORAGE_QUOTA_MB
                ) {
                    return $parsedCached;
                }
            }
        } catch (Throwable) {
            return $this->getDefaultUserPrivateStorageQuotaMb();
        }

        return $this->getDefaultUserPrivateStorageQuotaMb();
    }

    public function getUserPrivateStorageQuotaBytes(): int
    {
        return $this->getUserPrivateStorageQuotaMb() * 1024 * 1024;
    }

    public function getDefaultUserPrivateStorageQuotaMb(): int
    {
        return SystemParameter::DEFAULT_USER_PRIVATE_STORAGE_QUOTA_MB;
    }

    public function isAutoConfirmAppointmentsEnabled(): bool
    {
        return $this->resolveBooleanParameter(
            key: SystemParameter::KEY_AUTO_CONFIRM_APPOINTMENTS,
            cacheKey: self::CACHE_KEY_AUTO_CONFIRM_APPOINTMENTS,
            default: SystemParameter::DEFAULT_AUTO_CONFIRM_APPOINTMENTS,
        );
    }

    public function isNoShowPenaltyEnabled(): bool
    {
        return $this->resolveBooleanParameter(
            key: SystemParameter::KEY_NO_SHOW_PENALTY_ENABLED,
            cacheKey: self::CACHE_KEY_NO_SHOW_PENALTY_ENABLED,
            default: SystemParameter::DEFAULT_NO_SHOW_PENALTY_ENABLED,
        );
    }

    public function isPatientPromotionsEnabled(): bool
    {
        return $this->resolveBooleanParameter(
            key: SystemParameter::KEY_FEATURE_PATIENT_PROMOTIONS_ENABLED,
            cacheKey: self::CACHE_KEY_FEATURE_PATIENT_PROMOTIONS,
            default: SystemParameter::DEFAULT_FEATURE_PATIENT_PROMOTIONS_ENABLED,
        );
    }

    public function isDoctorAllowedToManageSchedules(): bool
    {
        return $this->resolveBooleanParameter(
            key: SystemParameter::KEY_DOCTOR_CAN_MANAGE_SCHEDULES,
            cacheKey: self::CACHE_KEY_DOCTOR_CAN_MANAGE_SCHEDULES,
            default: SystemParameter::DEFAULT_DOCTOR_CAN_MANAGE_SCHEDULES,
        );
    }

    public function isAppointmentModalityEnabled(AppointmentModality|string $modality): bool
    {
        $value = $modality instanceof AppointmentModality ? $modality->value : strtolower(trim($modality));

        return in_array($value, $this->getEnabledAppointmentModalities(), true);
    }

    /**
     * @return list<string>
     */
    public function getEnabledAppointmentModalities(): array
    {
        $enabled = [];

        if ($this->resolveBooleanParameter(
            key: SystemParameter::KEY_FEATURE_APPOINTMENT_IN_PERSON_ENABLED,
            cacheKey: self::CACHE_KEY_FEATURE_APPOINTMENT_IN_PERSON,
            default: SystemParameter::DEFAULT_FEATURE_APPOINTMENT_IN_PERSON_ENABLED,
        )) {
            $enabled[] = AppointmentModality::InPerson->value;
        }

        if ($this->resolveBooleanParameter(
            key: SystemParameter::KEY_FEATURE_APPOINTMENT_VIDEO_ENABLED,
            cacheKey: self::CACHE_KEY_FEATURE_APPOINTMENT_VIDEO,
            default: SystemParameter::DEFAULT_FEATURE_APPOINTMENT_VIDEO_ENABLED,
        )) {
            $enabled[] = AppointmentModality::Video->value;
        }

        if ($this->resolveBooleanParameter(
            key: SystemParameter::KEY_FEATURE_APPOINTMENT_LABORATORY_ENABLED,
            cacheKey: self::CACHE_KEY_FEATURE_APPOINTMENT_LABORATORY,
            default: SystemParameter::DEFAULT_FEATURE_APPOINTMENT_LABORATORY_ENABLED,
        )) {
            $enabled[] = AppointmentModality::Laboratory->value;
        }

        return $enabled !== [] ? $enabled : [AppointmentModality::InPerson->value];
    }

    /**
     * @return list<array{value: string, label: string, shortLabel: string, description: string}>
     */
    public function getEnabledAppointmentModalityOptions(): array
    {
        $enabled = $this->getEnabledAppointmentModalities();

        return array_values(array_filter(
            AppointmentModality::options(),
            static fn (array $option): bool => in_array($option['value'], $enabled, true),
        ));
    }

    /**
     * @return array{
     *     app_name: string,
     *     subtitle: string,
     *     title_accent_text: string,
     *     title_primary_color: string,
     *     title_accent_color: string,
     *     logo_variant: 'color'|'mono',
     *     logo_color_url: string,
     *     logo_mono_url: string,
     *     active_logo_url: string,
     *     is_custom_logo_color: bool,
     *     is_custom_logo_mono: bool
     * }
     */
    public function getBrandingPayload(): array
    {
        $appName = $this->getAppName();

        try {
            if (! Schema::hasTable('system_parameters')) {
                return $this->defaultBrandingPayload($appName);
            }

            /** @var array{
             *     subtitle: string,
             *     title_accent_text: string,
             *     title_primary_color: string,
             *     title_accent_color: string,
             *     logo_variant: 'color'|'mono',
             *     logo_color_url: string,
             *     logo_mono_url: string,
             *     active_logo_url: string,
             *     is_custom_logo_color: bool,
             *     is_custom_logo_mono: bool
             * } $cached */
            $cached = Cache::rememberForever(
                self::CACHE_KEY_BRANDING,
                function (): array {
                    $keys = [
                        SystemParameter::KEY_APP_SUBTITLE,
                        SystemParameter::KEY_APP_TITLE_ACCENT_TEXT,
                        SystemParameter::KEY_APP_TITLE_PRIMARY_COLOR,
                        SystemParameter::KEY_APP_TITLE_ACCENT_COLOR,
                        SystemParameter::KEY_APP_LOGO_VARIANT,
                        SystemParameter::KEY_APP_LOGO_COLOR_PATH,
                        SystemParameter::KEY_APP_LOGO_MONO_PATH,
                    ];

                    $stored = SystemParameter::query()
                        ->whereIn('key', $keys)
                        ->pluck('value', 'key')
                        ->all();

                    // Distinguish missing row (use default) from explicit empty string '' (hidden by superuser).
                    $subtitle = array_key_exists(SystemParameter::KEY_APP_SUBTITLE, $stored)
                        ? trim((string) ($stored[SystemParameter::KEY_APP_SUBTITLE] ?? ''))
                        : SystemParameter::DEFAULT_APP_SUBTITLE;

                    $accentText = array_key_exists(SystemParameter::KEY_APP_TITLE_ACCENT_TEXT, $stored)
                        ? trim((string) ($stored[SystemParameter::KEY_APP_TITLE_ACCENT_TEXT] ?? ''))
                        : SystemParameter::DEFAULT_APP_TITLE_ACCENT_TEXT;

                    $rawPrimaryColor = trim((string) ($stored[SystemParameter::KEY_APP_TITLE_PRIMARY_COLOR] ?? ''));
                    $primaryColor = preg_match('/^#[0-9A-Fa-f]{6}$/', $rawPrimaryColor) === 1
                        ? strtoupper($rawPrimaryColor)
                        : SystemParameter::DEFAULT_APP_TITLE_PRIMARY_COLOR;

                    $rawAccentColor = trim((string) ($stored[SystemParameter::KEY_APP_TITLE_ACCENT_COLOR] ?? ''));
                    $accentColor = preg_match('/^#[0-9A-Fa-f]{6}$/', $rawAccentColor) === 1
                        ? strtoupper($rawAccentColor)
                        : SystemParameter::DEFAULT_APP_TITLE_ACCENT_COLOR;

                    $rawVariant = strtolower(trim((string) ($stored[SystemParameter::KEY_APP_LOGO_VARIANT] ?? '')));
                    $variant = in_array($rawVariant, [SystemParameter::LOGO_VARIANT_COLOR, SystemParameter::LOGO_VARIANT_MONO], true)
                        ? $rawVariant
                        : SystemParameter::DEFAULT_LOGO_VARIANT;

                    $colorPath = trim((string) ($stored[SystemParameter::KEY_APP_LOGO_COLOR_PATH] ?? ''));
                    $hasCustomColor = $this->isValidStoredBrandingPath($colorPath);
                    $logoColorUrl = $hasCustomColor
                        ? '/storage/'.ltrim($colorPath, '/')
                        : SystemParameter::DEFAULT_LOGO_COLOR_URL;

                    $monoPath = trim((string) ($stored[SystemParameter::KEY_APP_LOGO_MONO_PATH] ?? ''));
                    $hasCustomMono = $this->isValidStoredBrandingPath($monoPath);
                    $logoMonoUrl = $hasCustomMono
                        ? '/storage/'.ltrim($monoPath, '/')
                        : SystemParameter::DEFAULT_LOGO_MONO_URL;

                    return [
                        'subtitle' => $subtitle,
                        'title_accent_text' => $accentText,
                        'title_primary_color' => $primaryColor,
                        'title_accent_color' => $accentColor,
                        'logo_variant' => $variant,
                        'logo_color_url' => $logoColorUrl,
                        'logo_mono_url' => $logoMonoUrl,
                        'active_logo_url' => $variant === SystemParameter::LOGO_VARIANT_MONO ? $logoMonoUrl : $logoColorUrl,
                        'is_custom_logo_color' => $hasCustomColor,
                        'is_custom_logo_mono' => $hasCustomMono,
                    ];
                },
            );

            return [
                'app_name' => $appName,
                ...$cached,
            ];
        } catch (Throwable) {
            return $this->defaultBrandingPayload($appName);
        }
    }

    /**
     * @return array{
     *     app_name: string,
     *     default_app_name: string,
     *     is_custom_app_name: bool,
     *     app_subtitle: string,
     *     default_app_subtitle: string,
     *     app_title_accent_text: string,
     *     default_app_title_accent_text: string,
     *     app_title_primary_color: string,
     *     default_app_title_primary_color: string,
     *     app_title_accent_color: string,
     *     default_app_title_accent_color: string,
     *     app_logo_variant: 'color'|'mono',
     *     default_app_logo_variant: 'color'|'mono',
     *     logo_color_url: string,
     *     default_logo_color_url: string,
     *     logo_mono_url: string,
     *     default_logo_mono_url: string,
     *     active_logo_url: string,
     *     is_custom_logo_color: bool,
     *     is_custom_logo_mono: bool,
     *     is_custom_branding: bool,
     *     appointment_max_file_size_mb: int,
     *     default_appointment_max_file_size_mb: int,
     *     min_appointment_max_file_size_mb: int,
     *     max_appointment_max_file_size_mb: int,
     *     is_custom_appointment_max_file_size_mb: bool,
     *     user_private_storage_quota_mb: int,
     *     default_user_private_storage_quota_mb: int,
     *     min_user_private_storage_quota_mb: int,
     *     max_user_private_storage_quota_mb: int,
     *     is_custom_user_private_storage_quota_mb: bool,
     *     auto_confirm_appointments: bool,
     *     default_auto_confirm_appointments: bool,
     *     is_custom_auto_confirm_appointments: bool,
     *     no_show_penalty_enabled: bool,
     *     default_no_show_penalty_enabled: bool,
     *     is_custom_no_show_penalty_enabled: bool,
     *     feature_appointment_in_person_enabled: bool,
     *     default_feature_appointment_in_person_enabled: bool,
     *     feature_appointment_video_enabled: bool,
     *     default_feature_appointment_video_enabled: bool,
     *     feature_appointment_laboratory_enabled: bool,
     *     default_feature_appointment_laboratory_enabled: bool,
     *     feature_patient_promotions_enabled: bool,
     *     default_feature_patient_promotions_enabled: bool,
     *     doctor_can_manage_schedules: bool,
     *     default_doctor_can_manage_schedules: bool,
     *     is_custom_doctor_can_manage_schedules: bool,
     *     is_custom_features: bool,
     *     updated_at: ?string,
     *     updated_by: ?array{id: int, name: string, email: string}
     * }
     */
    public function getGeneralParameters(): array
    {
        $records = SystemParameter::query()
            ->with('updatedBy:id,name,email')
            ->whereIn('key', [
                SystemParameter::KEY_APP_NAME,
                SystemParameter::KEY_APP_SUBTITLE,
                SystemParameter::KEY_APP_TITLE_ACCENT_TEXT,
                SystemParameter::KEY_APP_TITLE_PRIMARY_COLOR,
                SystemParameter::KEY_APP_TITLE_ACCENT_COLOR,
                SystemParameter::KEY_APP_LOGO_VARIANT,
                SystemParameter::KEY_APP_LOGO_COLOR_PATH,
                SystemParameter::KEY_APP_LOGO_MONO_PATH,
                SystemParameter::KEY_APPOINTMENT_MAX_FILE_SIZE_MB,
                SystemParameter::KEY_USER_PRIVATE_STORAGE_QUOTA_MB,
                SystemParameter::KEY_AUTO_CONFIRM_APPOINTMENTS,
                SystemParameter::KEY_NO_SHOW_PENALTY_ENABLED,
                SystemParameter::KEY_FEATURE_APPOINTMENT_IN_PERSON_ENABLED,
                SystemParameter::KEY_FEATURE_APPOINTMENT_VIDEO_ENABLED,
                SystemParameter::KEY_FEATURE_APPOINTMENT_LABORATORY_ENABLED,
                SystemParameter::KEY_FEATURE_PATIENT_PROMOTIONS_ENABLED,
                SystemParameter::KEY_DOCTOR_CAN_MANAGE_SCHEDULES,
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $latestRecord = $records->first();
        $activeName = $this->getAppName();
        $defaultName = $this->getDefaultAppName();
        $branding = $this->getBrandingPayload();
        $activeMaxFileSizeMb = $this->getAppointmentMaxFileSizeMb();
        $defaultMaxFileSizeMb = $this->getDefaultAppointmentMaxFileSizeMb();
        $activeStorageQuotaMb = $this->getUserPrivateStorageQuotaMb();
        $defaultStorageQuotaMb = $this->getDefaultUserPrivateStorageQuotaMb();
        $activeAutoConfirm = $this->isAutoConfirmAppointmentsEnabled();
        $defaultAutoConfirm = SystemParameter::DEFAULT_AUTO_CONFIRM_APPOINTMENTS;
        $activeNoShowPenalty = $this->isNoShowPenaltyEnabled();
        $defaultNoShowPenalty = SystemParameter::DEFAULT_NO_SHOW_PENALTY_ENABLED;
        $featureInPerson = $this->resolveBooleanParameter(
            key: SystemParameter::KEY_FEATURE_APPOINTMENT_IN_PERSON_ENABLED,
            cacheKey: self::CACHE_KEY_FEATURE_APPOINTMENT_IN_PERSON,
            default: SystemParameter::DEFAULT_FEATURE_APPOINTMENT_IN_PERSON_ENABLED,
        );
        $featureVideo = $this->resolveBooleanParameter(
            key: SystemParameter::KEY_FEATURE_APPOINTMENT_VIDEO_ENABLED,
            cacheKey: self::CACHE_KEY_FEATURE_APPOINTMENT_VIDEO,
            default: SystemParameter::DEFAULT_FEATURE_APPOINTMENT_VIDEO_ENABLED,
        );
        $featureLaboratory = $this->resolveBooleanParameter(
            key: SystemParameter::KEY_FEATURE_APPOINTMENT_LABORATORY_ENABLED,
            cacheKey: self::CACHE_KEY_FEATURE_APPOINTMENT_LABORATORY,
            default: SystemParameter::DEFAULT_FEATURE_APPOINTMENT_LABORATORY_ENABLED,
        );
        $featurePatientPromotions = $this->isPatientPromotionsEnabled();
        $doctorCanManageSchedules = $this->isDoctorAllowedToManageSchedules();
        $defaultDoctorCanManageSchedules = SystemParameter::DEFAULT_DOCTOR_CAN_MANAGE_SCHEDULES;
        $isCustomFeatures = $featureInPerson !== SystemParameter::DEFAULT_FEATURE_APPOINTMENT_IN_PERSON_ENABLED
            || $featureVideo !== SystemParameter::DEFAULT_FEATURE_APPOINTMENT_VIDEO_ENABLED
            || $featureLaboratory !== SystemParameter::DEFAULT_FEATURE_APPOINTMENT_LABORATORY_ENABLED
            || $featurePatientPromotions !== SystemParameter::DEFAULT_FEATURE_PATIENT_PROMOTIONS_ENABLED;

        $isCustomBranding = $branding['subtitle'] !== SystemParameter::DEFAULT_APP_SUBTITLE
            || $branding['title_accent_text'] !== SystemParameter::DEFAULT_APP_TITLE_ACCENT_TEXT
            || $branding['title_primary_color'] !== SystemParameter::DEFAULT_APP_TITLE_PRIMARY_COLOR
            || $branding['title_accent_color'] !== SystemParameter::DEFAULT_APP_TITLE_ACCENT_COLOR
            || $branding['logo_variant'] !== SystemParameter::DEFAULT_LOGO_VARIANT
            || $branding['is_custom_logo_color']
            || $branding['is_custom_logo_mono'];

        return [
            'app_name' => $activeName,
            'default_app_name' => $defaultName,
            'is_custom_app_name' => $activeName !== $defaultName,
            'app_subtitle' => $branding['subtitle'],
            'default_app_subtitle' => SystemParameter::DEFAULT_APP_SUBTITLE,
            'app_title_accent_text' => $branding['title_accent_text'],
            'default_app_title_accent_text' => SystemParameter::DEFAULT_APP_TITLE_ACCENT_TEXT,
            'app_title_primary_color' => $branding['title_primary_color'],
            'default_app_title_primary_color' => SystemParameter::DEFAULT_APP_TITLE_PRIMARY_COLOR,
            'app_title_accent_color' => $branding['title_accent_color'],
            'default_app_title_accent_color' => SystemParameter::DEFAULT_APP_TITLE_ACCENT_COLOR,
            'app_logo_variant' => $branding['logo_variant'],
            'default_app_logo_variant' => SystemParameter::DEFAULT_LOGO_VARIANT,
            'logo_color_url' => $branding['logo_color_url'],
            'default_logo_color_url' => SystemParameter::DEFAULT_LOGO_COLOR_URL,
            'logo_mono_url' => $branding['logo_mono_url'],
            'default_logo_mono_url' => SystemParameter::DEFAULT_LOGO_MONO_URL,
            'active_logo_url' => $branding['active_logo_url'],
            'is_custom_logo_color' => $branding['is_custom_logo_color'],
            'is_custom_logo_mono' => $branding['is_custom_logo_mono'],
            'is_custom_branding' => $isCustomBranding,
            'appointment_max_file_size_mb' => $activeMaxFileSizeMb,
            'default_appointment_max_file_size_mb' => $defaultMaxFileSizeMb,
            'min_appointment_max_file_size_mb' => SystemParameter::MIN_APPOINTMENT_MAX_FILE_SIZE_MB,
            'max_appointment_max_file_size_mb' => SystemParameter::MAX_APPOINTMENT_MAX_FILE_SIZE_MB,
            'is_custom_appointment_max_file_size_mb' => $activeMaxFileSizeMb !== $defaultMaxFileSizeMb,
            'user_private_storage_quota_mb' => $activeStorageQuotaMb,
            'default_user_private_storage_quota_mb' => $defaultStorageQuotaMb,
            'min_user_private_storage_quota_mb' => SystemParameter::MIN_USER_PRIVATE_STORAGE_QUOTA_MB,
            'max_user_private_storage_quota_mb' => SystemParameter::MAX_USER_PRIVATE_STORAGE_QUOTA_MB,
            'is_custom_user_private_storage_quota_mb' => $activeStorageQuotaMb !== $defaultStorageQuotaMb,
            'auto_confirm_appointments' => $activeAutoConfirm,
            'default_auto_confirm_appointments' => $defaultAutoConfirm,
            'is_custom_auto_confirm_appointments' => $activeAutoConfirm !== $defaultAutoConfirm,
            'no_show_penalty_enabled' => $activeNoShowPenalty,
            'default_no_show_penalty_enabled' => $defaultNoShowPenalty,
            'is_custom_no_show_penalty_enabled' => $activeNoShowPenalty !== $defaultNoShowPenalty,
            'feature_appointment_in_person_enabled' => $featureInPerson,
            'default_feature_appointment_in_person_enabled' => SystemParameter::DEFAULT_FEATURE_APPOINTMENT_IN_PERSON_ENABLED,
            'feature_appointment_video_enabled' => $featureVideo,
            'default_feature_appointment_video_enabled' => SystemParameter::DEFAULT_FEATURE_APPOINTMENT_VIDEO_ENABLED,
            'feature_appointment_laboratory_enabled' => $featureLaboratory,
            'default_feature_appointment_laboratory_enabled' => SystemParameter::DEFAULT_FEATURE_APPOINTMENT_LABORATORY_ENABLED,
            'feature_patient_promotions_enabled' => $featurePatientPromotions,
            'default_feature_patient_promotions_enabled' => SystemParameter::DEFAULT_FEATURE_PATIENT_PROMOTIONS_ENABLED,
            'doctor_can_manage_schedules' => $doctorCanManageSchedules,
            'default_doctor_can_manage_schedules' => $defaultDoctorCanManageSchedules,
            'is_custom_doctor_can_manage_schedules' => $doctorCanManageSchedules !== $defaultDoctorCanManageSchedules,
            'is_custom_features' => $isCustomFeatures,
            'updated_at' => $latestRecord?->updated_at?->toIso8601String(),
            'updated_by' => $latestRecord?->updatedBy ? [
                'id' => (int) $latestRecord->updatedBy->id,
                'name' => (string) $latestRecord->updatedBy->name,
                'email' => (string) $latestRecord->updatedBy->email,
            ] : null,
        ];
    }

    public function updateAppName(string $appName, User $actor): SystemParameter
    {
        $normalized = trim((string) (preg_replace('/\s+/', ' ', $appName) ?? $appName));

        $record = SystemParameter::query()->updateOrCreate(
            ['key' => SystemParameter::KEY_APP_NAME],
            [
                'value' => $normalized,
                'group' => SystemParameter::GROUP_GENERAL,
                'label' => 'Nombre de la aplicación',
                'description' => 'Nombre comercial o institucional mostrado en la barra lateral, pestañas del navegador, pantallas de acceso y notificaciones.',
                'updated_by' => $actor->id,
            ],
        );

        $this->forgetCache();
        config(['app.name' => $normalized]);
        $record->load('updatedBy:id,name,email');

        return $record;
    }

    public function updateAppointmentMaxFileSizeMb(int $maxFileSizeMb, User $actor): SystemParameter
    {
        $record = SystemParameter::query()->updateOrCreate(
            ['key' => SystemParameter::KEY_APPOINTMENT_MAX_FILE_SIZE_MB],
            [
                'value' => (string) $maxFileSizeMb,
                'group' => SystemParameter::GROUP_APPOINTMENTS,
                'label' => 'Peso máximo por archivo en Nueva Cita (MB)',
                'description' => 'Tamaño máximo permitido en megabytes por cada archivo adjunto al crear una cita médica.',
                'updated_by' => $actor->id,
            ],
        );

        $this->forgetCache();
        $record->load('updatedBy:id,name,email');

        return $record;
    }

    public function updateUserPrivateStorageQuotaMb(int $quotaMb, User $actor): SystemParameter
    {
        $record = SystemParameter::query()->updateOrCreate(
            ['key' => SystemParameter::KEY_USER_PRIVATE_STORAGE_QUOTA_MB],
            [
                'value' => (string) $quotaMb,
                'group' => SystemParameter::GROUP_STORAGE,
                'label' => 'Cuota máxima de almacenamiento privado por usuario (MB)',
                'description' => 'Espacio máximo acumulado en megabytes permitido por usuario para sus documentos PDF privados.',
                'updated_by' => $actor->id,
            ],
        );

        $this->forgetCache();
        $record->load('updatedBy:id,name,email');

        return $record;
    }

    public function updateAutoConfirmAppointments(bool $enabled, User $actor): SystemParameter
    {
        $record = SystemParameter::query()->updateOrCreate(
            ['key' => SystemParameter::KEY_AUTO_CONFIRM_APPOINTMENTS],
            [
                'value' => $enabled ? '1' : '0',
                'group' => SystemParameter::GROUP_APPOINTMENTS,
                'label' => 'Confirmación automática de citas',
                'description' => 'Indica si las citas solicitadas quedan confirmadas automáticamente o nacen en estado Por confirmar.',
                'updated_by' => $actor->id,
            ],
        );

        $this->forgetCache();
        $record->load('updatedBy:id,name,email');

        return $record;
    }

    public function updateNoShowPenaltyEnabled(bool $enabled, User $actor): SystemParameter
    {
        $record = SystemParameter::query()->updateOrCreate(
            ['key' => SystemParameter::KEY_NO_SHOW_PENALTY_ENABLED],
            [
                'value' => $enabled ? '1' : '0',
                'group' => SystemParameter::GROUP_APPOINTMENTS,
                'label' => 'Penalización por inasistencias consecutivas',
                'description' => 'Activa o desactiva la suspensión temporal de 1 mes al acumular 3 citas seguidas en estado No asistió.',
                'updated_by' => $actor->id,
            ],
        );

        $this->forgetCache();
        $record->load('updatedBy:id,name,email');

        return $record;
    }

    public function updateDoctorCanManageSchedules(bool $enabled, User $actor): SystemParameter
    {
        $record = SystemParameter::query()->updateOrCreate(
            ['key' => SystemParameter::KEY_DOCTOR_CAN_MANAGE_SCHEDULES],
            [
                'value' => $enabled ? '1' : '0',
                'group' => SystemParameter::GROUP_DOCTOR,
                'label' => 'Permitir al doctor crear o renovar agenda',
                'description' => 'Controla si el rol Doctor puede crear nuevas agendas y renovar agendas existentes desde el Organizador de Citas.',
                'updated_by' => $actor->id,
            ],
        );

        $this->forgetCache();
        $record->load('updatedBy:id,name,email');

        return $record;
    }

    public function updateAppointmentModalityFeatures(
        bool $inPersonEnabled,
        bool $videoEnabled,
        bool $laboratoryEnabled,
        User $actor,
    ): void {
        if (! $inPersonEnabled && ! $videoEnabled && ! $laboratoryEnabled) {
            throw new \InvalidArgumentException('Debe permanecer activa al menos una modalidad para la creación de citas.');
        }

        $entries = [
            [
                'key' => SystemParameter::KEY_FEATURE_APPOINTMENT_IN_PERSON_ENABLED,
                'value' => $inPersonEnabled ? '1' : '0',
                'label' => 'Habilitar citas presenciales',
                'description' => 'Permite crear citas médicas en modalidad presencial y mostrarlas en el portal del paciente y filtros del directorio.',
            ],
            [
                'key' => SystemParameter::KEY_FEATURE_APPOINTMENT_VIDEO_ENABLED,
                'value' => $videoEnabled ? '1' : '0',
                'label' => 'Habilitar citas por videollamada',
                'description' => 'Permite crear citas médicas en modalidad videollamada (telemedicina) y mostrarlas en el portal del paciente y filtros del directorio.',
            ],
            [
                'key' => SystemParameter::KEY_FEATURE_APPOINTMENT_LABORATORY_ENABLED,
                'value' => $laboratoryEnabled ? '1' : '0',
                'label' => 'Habilitar citas de laboratorio',
                'description' => 'Permite crear solicitudes de laboratorio y mostrarlas en el portal del paciente y filtros del directorio.',
            ],
        ];

        foreach ($entries as $entry) {
            SystemParameter::query()->updateOrCreate(
                ['key' => $entry['key']],
                [
                    'value' => $entry['value'],
                    'group' => SystemParameter::GROUP_FEATURES,
                    'label' => $entry['label'],
                    'description' => $entry['description'],
                    'updated_by' => $actor->id,
                ],
            );
        }

        $this->forgetCache();
    }

    public function updatePatientPromotionsFeature(bool $enabled, User $actor): SystemParameter
    {
        $record = SystemParameter::query()->updateOrCreate(
            ['key' => SystemParameter::KEY_FEATURE_PATIENT_PROMOTIONS_ENABLED],
            [
                'value' => $enabled ? '1' : '0',
                'group' => SystemParameter::GROUP_FEATURES,
                'label' => 'Habilitar promociones y destacados',
                'description' => 'Muestra la sección de Promociones y Destacados en el Dashboard de Pacientes y su acceso en la barra inferior móvil.',
                'updated_by' => $actor->id,
            ],
        );

        $this->forgetCache();
        $record->load('updatedBy:id,name,email');

        return $record;
    }

    public function updateBranding(
        array $data,
        ?UploadedFile $logoColorFile,
        ?UploadedFile $logoMonoFile,
        User $actor,
    ): void {
        if (array_key_exists('app_subtitle', $data)) {
            $rawSubtitle = (string) ($data['app_subtitle'] ?? '');
            $normalizedSubtitle = trim((string) (preg_replace('/\s+/', ' ', $rawSubtitle) ?? $rawSubtitle));

            SystemParameter::query()->updateOrCreate(
                ['key' => SystemParameter::KEY_APP_SUBTITLE],
                [
                    'value' => $normalizedSubtitle,
                    'group' => SystemParameter::GROUP_BRANDING,
                    'label' => 'Subtítulo de marca',
                    'description' => 'Texto secundario mostrado bajo el nombre comercial en el logotipo.',
                    'updated_by' => $actor->id,
                ],
            );
        }

        if (array_key_exists('app_title_accent_text', $data)) {
            $rawAccent = (string) ($data['app_title_accent_text'] ?? '');
            $normalizedAccent = trim((string) (preg_replace('/\s+/', ' ', $rawAccent) ?? $rawAccent));

            SystemParameter::query()->updateOrCreate(
                ['key' => SystemParameter::KEY_APP_TITLE_ACCENT_TEXT],
                [
                    'value' => $normalizedAccent,
                    'group' => SystemParameter::GROUP_BRANDING,
                    'label' => 'Segmento resaltado del título',
                    'description' => 'Fragmento del nombre de la aplicación mostrado en color secundario.',
                    'updated_by' => $actor->id,
                ],
            );
        }

        if (array_key_exists('app_title_primary_color', $data) && is_string($data['app_title_primary_color'])) {
            SystemParameter::query()->updateOrCreate(
                ['key' => SystemParameter::KEY_APP_TITLE_PRIMARY_COLOR],
                [
                    'value' => strtoupper(trim($data['app_title_primary_color'])),
                    'group' => SystemParameter::GROUP_BRANDING,
                    'label' => 'Color primario del título',
                    'description' => 'Color hexadecimal principal del logotipo tipográfico.',
                    'updated_by' => $actor->id,
                ],
            );
        }

        if (array_key_exists('app_title_accent_color', $data) && is_string($data['app_title_accent_color'])) {
            SystemParameter::query()->updateOrCreate(
                ['key' => SystemParameter::KEY_APP_TITLE_ACCENT_COLOR],
                [
                    'value' => strtoupper(trim($data['app_title_accent_color'])),
                    'group' => SystemParameter::GROUP_BRANDING,
                    'label' => 'Color secundario del título',
                    'description' => 'Color hexadecimal de acento del logotipo tipográfico.',
                    'updated_by' => $actor->id,
                ],
            );
        }

        if (array_key_exists('app_logo_variant', $data) && is_string($data['app_logo_variant'])) {
            $variant = strtolower(trim($data['app_logo_variant']));
            if (in_array($variant, [SystemParameter::LOGO_VARIANT_COLOR, SystemParameter::LOGO_VARIANT_MONO], true)) {
                SystemParameter::query()->updateOrCreate(
                    ['key' => SystemParameter::KEY_APP_LOGO_VARIANT],
                    [
                        'value' => $variant,
                        'group' => SystemParameter::GROUP_BRANDING,
                        'label' => 'Variante activa del logotipo',
                        'description' => 'Selecciona si la interfaz muestra la versión a color o monocromática.',
                        'updated_by' => $actor->id,
                    ],
                );
            }
        }

        if ($logoColorFile instanceof UploadedFile) {
            $this->storeBrandLogoFile(
                $logoColorFile,
                SystemParameter::KEY_APP_LOGO_COLOR_PATH,
                'logo-color',
                'Logotipo a color',
                $actor,
            );
        } elseif (! empty($data['reset_logo_color'])) {
            $this->resetBrandLogoFile(SystemParameter::KEY_APP_LOGO_COLOR_PATH);
        }

        if ($logoMonoFile instanceof UploadedFile) {
            $this->storeBrandLogoFile(
                $logoMonoFile,
                SystemParameter::KEY_APP_LOGO_MONO_PATH,
                'logo-mono',
                'Logotipo monocromático',
                $actor,
            );
        } elseif (! empty($data['reset_logo_mono'])) {
            $this->resetBrandLogoFile(SystemParameter::KEY_APP_LOGO_MONO_PATH);
        }

        $this->forgetCache();
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY_APP_NAME);
        Cache::forget(self::CACHE_KEY_BRANDING);
        Cache::forget(self::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB);
        Cache::forget(self::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB);
        Cache::forget(self::CACHE_KEY_AUTO_CONFIRM_APPOINTMENTS);
        Cache::forget(self::CACHE_KEY_NO_SHOW_PENALTY_ENABLED);
        Cache::forget(self::CACHE_KEY_FEATURE_APPOINTMENT_IN_PERSON);
        Cache::forget(self::CACHE_KEY_FEATURE_APPOINTMENT_VIDEO);
        Cache::forget(self::CACHE_KEY_FEATURE_APPOINTMENT_LABORATORY);
        Cache::forget(self::CACHE_KEY_FEATURE_PATIENT_PROMOTIONS);
        Cache::forget(self::CACHE_KEY_DOCTOR_CAN_MANAGE_SCHEDULES);
    }

    /**
     * @return array{
     *     app_name: string,
     *     subtitle: string,
     *     title_accent_text: string,
     *     title_primary_color: string,
     *     title_accent_color: string,
     *     logo_variant: 'color'|'mono',
     *     logo_color_url: string,
     *     logo_mono_url: string,
     *     active_logo_url: string,
     *     is_custom_logo_color: bool,
     *     is_custom_logo_mono: bool
     * }
     */
    private function defaultBrandingPayload(string $appName): array
    {
        return [
            'app_name' => $appName,
            'subtitle' => SystemParameter::DEFAULT_APP_SUBTITLE,
            'title_accent_text' => SystemParameter::DEFAULT_APP_TITLE_ACCENT_TEXT,
            'title_primary_color' => SystemParameter::DEFAULT_APP_TITLE_PRIMARY_COLOR,
            'title_accent_color' => SystemParameter::DEFAULT_APP_TITLE_ACCENT_COLOR,
            'logo_variant' => SystemParameter::DEFAULT_LOGO_VARIANT,
            'logo_color_url' => SystemParameter::DEFAULT_LOGO_COLOR_URL,
            'logo_mono_url' => SystemParameter::DEFAULT_LOGO_MONO_URL,
            'active_logo_url' => SystemParameter::DEFAULT_LOGO_COLOR_URL,
            'is_custom_logo_color' => false,
            'is_custom_logo_mono' => false,
        ];
    }

    private function isValidStoredBrandingPath(string $path): bool
    {
        if ($path === '' || ! str_starts_with($path, 'branding/')) {
            return false;
        }

        if (str_contains($path, '..')) {
            return false;
        }

        return Storage::disk('public')->exists($path);
    }

    private function storeBrandLogoFile(
        UploadedFile $file,
        string $parameterKey,
        string $prefix,
        string $label,
        User $actor,
    ): void {
        $existingPath = trim((string) (SystemParameter::query()->where('key', $parameterKey)->value('value') ?? ''));
        $ext = strtolower($file->getClientOriginalExtension());
        $mime = strtolower((string) $file->getMimeType());
        $isSvg = $ext === 'svg' || str_contains($mime, 'svg');

        if ($isSvg) {
            $rawContent = (string) file_get_contents($file->getRealPath());
            $sanitized = SvgSanitizer::sanitizeBrandSvg($rawContent);

            if ($sanitized === null) {
                throw new \InvalidArgumentException('El archivo SVG contiene elementos no permitidos o no es válido.');
            }

            $newPath = 'branding/'.$prefix.'-'.Str::uuid().'.svg';
            Storage::disk('public')->put($newPath, $sanitized);
        } else {
            $safeExt = match ($ext) {
                'jpeg', 'jpg' => 'jpg',
                'webp' => 'webp',
                default => 'png',
            };

            $newPath = 'branding/'.$prefix.'-'.Str::uuid().'.'.$safeExt;
            Storage::disk('public')->putFileAs('branding', $file, basename($newPath));
        }

        if ($this->isValidStoredBrandingPath($existingPath) && $existingPath !== $newPath) {
            Storage::disk('public')->delete($existingPath);
        }

        SystemParameter::query()->updateOrCreate(
            ['key' => $parameterKey],
            [
                'value' => $newPath,
                'group' => SystemParameter::GROUP_BRANDING,
                'label' => $label,
                'description' => 'Archivo de logotipo personalizado almacenado en el disco público.',
                'updated_by' => $actor->id,
            ],
        );
    }

    private function resetBrandLogoFile(string $parameterKey): void
    {
        $record = SystemParameter::query()->where('key', $parameterKey)->first();

        if ($record === null) {
            return;
        }

        $existingPath = trim((string) ($record->value ?? ''));

        if ($this->isValidStoredBrandingPath($existingPath)) {
            Storage::disk('public')->delete($existingPath);
        }

        $record->delete();
    }

    private function resolveBooleanParameter(string $key, string $cacheKey, bool $default): bool
    {
        try {
            if (! Schema::hasTable('system_parameters')) {
                return $default;
            }

            $cachedValue = Cache::rememberForever(
                $cacheKey,
                static function () use ($key, $default): int {
                    $raw = SystemParameter::query()
                        ->where('key', $key)
                        ->value('value');

                    if (! is_string($raw) && ! is_int($raw) && ! is_bool($raw)) {
                        return $default ? 1 : 0;
                    }

                    $normalized = strtolower(trim((string) $raw));

                    if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
                        return 1;
                    }

                    if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
                        return 0;
                    }

                    return $default ? 1 : 0;
                },
            );

            if (is_bool($cachedValue)) {
                return $cachedValue;
            }

            if (is_int($cachedValue)) {
                return $cachedValue === 1;
            }

            if (is_string($cachedValue)) {
                $normalizedCached = strtolower(trim($cachedValue));

                if (in_array($normalizedCached, ['1', 'true', 'yes', 'on'], true)) {
                    return true;
                }

                if (in_array($normalizedCached, ['0', 'false', 'no', 'off'], true)) {
                    return false;
                }
            }

            return $default;
        } catch (Throwable) {
            return $default;
        }
    }
}
