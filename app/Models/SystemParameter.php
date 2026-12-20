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

    public const KEY_APPOINTMENT_MAX_FILE_SIZE_MB = 'appointment_max_file_size_mb';

    public const KEY_USER_PRIVATE_STORAGE_QUOTA_MB = 'user_private_storage_quota_mb';

    public const KEY_AUTO_CONFIRM_APPOINTMENTS = 'auto_confirm_appointments';

    public const KEY_NO_SHOW_PENALTY_ENABLED = 'no_show_penalty_enabled';

    public const GROUP_GENERAL = 'general';

    public const GROUP_APPOINTMENTS = 'appointments';

    public const GROUP_STORAGE = 'storage';

    public const DEFAULT_APPOINTMENT_MAX_FILE_SIZE_MB = 5;

    public const MIN_APPOINTMENT_MAX_FILE_SIZE_MB = 1;

    public const MAX_APPOINTMENT_MAX_FILE_SIZE_MB = 20;

    public const DEFAULT_USER_PRIVATE_STORAGE_QUOTA_MB = 250;

    public const MIN_USER_PRIVATE_STORAGE_QUOTA_MB = 1;

    public const MAX_USER_PRIVATE_STORAGE_QUOTA_MB = 10240;

    public const DEFAULT_AUTO_CONFIRM_APPOINTMENTS = true;

    public const DEFAULT_NO_SHOW_PENALTY_ENABLED = true;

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
