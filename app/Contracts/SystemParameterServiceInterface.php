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

    public function getUserPrivateStorageQuotaMb(): int;

    public function getUserPrivateStorageQuotaBytes(): int;

    public function getDefaultUserPrivateStorageQuotaMb(): int;

    public function isAutoConfirmAppointmentsEnabled(): bool;

    public function isNoShowPenaltyEnabled(): bool;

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
     *     updated_at: ?string,
     *     updated_by: ?array{id: int, name: string, email: string}
     * }
     */
    public function getGeneralParameters(): array;

    public function updateAppName(string $appName, User $actor): SystemParameter;

    public function updateAppointmentMaxFileSizeMb(int $maxFileSizeMb, User $actor): SystemParameter;

    public function updateUserPrivateStorageQuotaMb(int $quotaMb, User $actor): SystemParameter;

    public function updateAutoConfirmAppointments(bool $enabled, User $actor): SystemParameter;

    public function updateNoShowPenaltyEnabled(bool $enabled, User $actor): SystemParameter;

    public function forgetCache(): void;
}
