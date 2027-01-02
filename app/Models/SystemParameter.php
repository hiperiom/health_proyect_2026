<?php

namespace App\Models;

use App\Observers\SystemParameterObserver;
use Database\Factories\SystemParameterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(SystemParameterObserver::class)]
#[Fillable([
    'key',
    'value',
    'group',
    'label',
    'description',
    'updated_by',
])]
class SystemParameter extends Model
{
    /** @use HasFactory<SystemParameterFactory> */
    use HasFactory;

    public const KEY_APP_NAME = 'app_name';

    public const KEY_APP_SUBTITLE = 'app_subtitle';

    public const KEY_APP_TITLE_ACCENT_TEXT = 'app_title_accent_text';

    public const KEY_APP_TITLE_PRIMARY_COLOR = 'app_title_primary_color';

    public const KEY_APP_TITLE_ACCENT_COLOR = 'app_title_accent_color';

    public const KEY_APP_LOGO_VARIANT = 'app_logo_variant';

    public const KEY_APP_LOGO_COLOR_PATH = 'app_logo_color_path';

    public const KEY_APP_LOGO_MONO_PATH = 'app_logo_mono_path';

    public const KEY_APPOINTMENT_MAX_FILE_SIZE_MB = 'appointment_max_file_size_mb';

    public const KEY_USER_PRIVATE_STORAGE_QUOTA_MB = 'user_private_storage_quota_mb';

    public const KEY_AUTO_CONFIRM_APPOINTMENTS = 'auto_confirm_appointments';

    public const KEY_NO_SHOW_PENALTY_ENABLED = 'no_show_penalty_enabled';

    public const KEY_FEATURE_APPOINTMENT_IN_PERSON_ENABLED = 'feature_appointment_in_person_enabled';

    public const KEY_FEATURE_APPOINTMENT_VIDEO_ENABLED = 'feature_appointment_video_enabled';

    public const KEY_FEATURE_APPOINTMENT_LABORATORY_ENABLED = 'feature_appointment_laboratory_enabled';

    public const KEY_FEATURE_PATIENT_PROMOTIONS_ENABLED = 'feature_patient_promotions_enabled';

    public const KEY_DOCTOR_CAN_MANAGE_SCHEDULES = 'doctor_can_manage_schedules';

    public const GROUP_GENERAL = 'general';

    public const GROUP_BRANDING = 'branding';

    public const GROUP_APPOINTMENTS = 'appointments';

    public const GROUP_STORAGE = 'storage';

    public const GROUP_DOCTOR = 'doctor';

    public const GROUP_FEATURES = 'features';

    public const LOGO_VARIANT_COLOR = 'color';

    public const LOGO_VARIANT_MONO = 'mono';

    public const DEFAULT_APP_SUBTITLE = 'SISTEMA DE HISTORIAS MÉDICAS';

    public const DEFAULT_APP_TITLE_ACCENT_TEXT = 'Araguaney';

    public const DEFAULT_APP_TITLE_PRIMARY_COLOR = '#0F7682';

    public const DEFAULT_APP_TITLE_ACCENT_COLOR = '#CE8514';

    public const DEFAULT_LOGO_VARIANT = self::LOGO_VARIANT_COLOR;

    public const DEFAULT_LOGO_COLOR_URL = '/brand/medicaraguaney-logo-color.png';

    public const DEFAULT_LOGO_MONO_URL = '/brand/medicaraguaney-logo-mono.png';

    public const DEFAULT_APPOINTMENT_MAX_FILE_SIZE_MB = 5;

    public const MIN_APPOINTMENT_MAX_FILE_SIZE_MB = 1;

    public const MAX_APPOINTMENT_MAX_FILE_SIZE_MB = 20;

    public const DEFAULT_USER_PRIVATE_STORAGE_QUOTA_MB = 250;

    public const MIN_USER_PRIVATE_STORAGE_QUOTA_MB = 1;

    public const MAX_USER_PRIVATE_STORAGE_QUOTA_MB = 10240;

    public const DEFAULT_AUTO_CONFIRM_APPOINTMENTS = true;

    public const DEFAULT_NO_SHOW_PENALTY_ENABLED = true;

    public const DEFAULT_FEATURE_APPOINTMENT_IN_PERSON_ENABLED = true;

    public const DEFAULT_FEATURE_APPOINTMENT_VIDEO_ENABLED = true;

    public const DEFAULT_FEATURE_APPOINTMENT_LABORATORY_ENABLED = true;

    public const DEFAULT_FEATURE_PATIENT_PROMOTIONS_ENABLED = true;

    public const DEFAULT_DOCTOR_CAN_MANAGE_SCHEDULES = false;

    /**
     * @var list<string>
     */

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
