<?php

namespace App\Models;

use App\Observers\SystemParameterObserver;
use Database\Factories\SystemParameterFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(SystemParameterObserver::class)]
class SystemParameter extends Model
{
    /** @use HasFactory<SystemParameterFactory> */
    use HasFactory;

    public const KEY_APP_NAME = 'app_name';

    public const KEY_APPOINTMENT_MAX_FILE_SIZE_MB = 'appointment_max_file_size_mb';

    public const GROUP_GENERAL = 'general';

    public const GROUP_APPOINTMENTS = 'appointments';

    public const DEFAULT_APPOINTMENT_MAX_FILE_SIZE_MB = 5;

    public const MIN_APPOINTMENT_MAX_FILE_SIZE_MB = 1;

    public const MAX_APPOINTMENT_MAX_FILE_SIZE_MB = 20;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
        'group',
        'label',
        'description',
        'updated_by',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
