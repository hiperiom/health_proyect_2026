<?php

namespace App\Services\SystemParameters;

use App\Contracts\SystemParameterServiceInterface;
use App\Models\SystemParameter;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemParameterService implements SystemParameterServiceInterface
{
    public const CACHE_KEY_APP_NAME = 'system_parameters:app_name:v1';

    public const CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB = 'system_parameters:appointment_max_file_size_mb:v1';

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
        $configured = trim((string) config('app.default_name', 'MedicalApp'));

        return $configured !== '' ? $configured : 'MedicalApp';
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

    /**
     * @return array{
     *     app_name: string,
     *     default_app_name: string,
     *     is_custom_app_name: bool,
     *     appointment_max_file_size_mb: int,
     *     default_appointment_max_file_size_mb: int,
     *     min_appointment_max_file_size_mb: int,
     *     max_appointment_max_file_size_mb: int,
     *     is_custom_appointment_max_file_size_mb: bool,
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
                SystemParameter::KEY_APPOINTMENT_MAX_FILE_SIZE_MB,
            ])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $latestRecord = $records->first();
        $activeName = $this->getAppName();
        $defaultName = $this->getDefaultAppName();
        $activeMaxFileSizeMb = $this->getAppointmentMaxFileSizeMb();
        $defaultMaxFileSizeMb = $this->getDefaultAppointmentMaxFileSizeMb();

        return [
            'app_name' => $activeName,
            'default_app_name' => $defaultName,
            'is_custom_app_name' => $activeName !== $defaultName,
            'appointment_max_file_size_mb' => $activeMaxFileSizeMb,
            'default_appointment_max_file_size_mb' => $defaultMaxFileSizeMb,
            'min_appointment_max_file_size_mb' => SystemParameter::MIN_APPOINTMENT_MAX_FILE_SIZE_MB,
            'max_appointment_max_file_size_mb' => SystemParameter::MAX_APPOINTMENT_MAX_FILE_SIZE_MB,
            'is_custom_appointment_max_file_size_mb' => $activeMaxFileSizeMb !== $defaultMaxFileSizeMb,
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

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY_APP_NAME);
        Cache::forget(self::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB);
    }
}
