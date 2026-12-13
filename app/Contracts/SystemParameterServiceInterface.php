<?php

namespace App\Contracts;

use App\Models\SystemParameter;
use App\Models\User;

interface SystemParameterServiceInterface
{
    public function getAppName(): string;

    public function getDefaultAppName(): string;

    public function syncRuntimeAppName(): string;

    /**
     * @return array{
     *     app_name: string,
     *     default_app_name: string,
     *     is_custom_app_name: bool,
     *     updated_at: ?string,
     *     updated_by: ?array{id: int, name: string, email: string}
     * }
     */
    public function getGeneralParameters(): array;

    public function updateAppName(string $appName, User $actor): SystemParameter;

    public function forgetCache(): void;
}
