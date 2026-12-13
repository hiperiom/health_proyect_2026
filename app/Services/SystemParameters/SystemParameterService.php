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

    /**
     * @return array{
     *     app_name: string,
     *     default_app_name: string,
     *     is_custom_app_name: bool,
     *     updated_at: ?string,
     *     updated_by: ?array{id: int, name: string, email: string}
     * }
     */
    public function getGeneralParameters(): array
    {
        $record = SystemParameter::query()
            ->with('updatedBy:id,name,email')
            ->where('key', SystemParameter::KEY_APP_NAME)
            ->first();

        $activeName = $this->getAppName();
        $defaultName = $this->getDefaultAppName();

        return [
            'app_name' => $activeName,
            'default_app_name' => $defaultName,
            'is_custom_app_name' => $activeName !== $defaultName,
            'updated_at' => $record?->updated_at?->toIso8601String(),
            'updated_by' => $record?->updatedBy ? [
                'id' => (int) $record->updatedBy->id,
                'name' => (string) $record->updatedBy->name,
                'email' => (string) $record->updatedBy->email,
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

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY_APP_NAME);
    }
}
