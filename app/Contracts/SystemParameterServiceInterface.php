<?php

namespace App\Contracts;

use App\Models\SystemParameter;
use App\Models\User;

interface SystemParameterServiceInterface
{
    public function getAppName(): string;

    public function getDefaultAppName(): string;

    public function syncRuntimeAppName(): string;

    public function getAppointmentMaxFileSizeMb(): int;

    public function getAppointmentMaxFileSizeKb(): int;

    public function getDefaultAppointmentMaxFileSizeMb(): int;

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
    public function getGeneralParameters(): array;

    public function updateAppName(string $appName, User $actor): SystemParameter;

    public function updateAppointmentMaxFileSizeMb(int $maxFileSizeMb, User $actor): SystemParameter;

    public function forgetCache(): void;
}
