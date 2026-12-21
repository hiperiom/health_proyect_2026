<?php

namespace App\Contracts;

use App\Models\SystemParameter;
use App\Models\User;
use Illuminate\Http\UploadedFile;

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
    public function getBrandingPayload(): array;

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
     *     updated_at: ?string,
     *     updated_by: ?array{id: int, name: string, email: string}
     * }
     */
    public function getGeneralParameters(): array;

    public function updateAppName(string $appName, User $actor): SystemParameter;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBranding(
        array $data,
        ?UploadedFile $logoColorFile,
        ?UploadedFile $logoMonoFile,
        User $actor,
    ): void;

    public function updateAppointmentMaxFileSizeMb(int $maxFileSizeMb, User $actor): SystemParameter;

    public function updateUserPrivateStorageQuotaMb(int $quotaMb, User $actor): SystemParameter;

    public function updateAutoConfirmAppointments(bool $enabled, User $actor): SystemParameter;

    public function updateNoShowPenaltyEnabled(bool $enabled, User $actor): SystemParameter;

    public function forgetCache(): void;
}
