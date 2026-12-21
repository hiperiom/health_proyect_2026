<?php

namespace App\Observers;

use App\Models\SystemParameter;
use App\Services\SystemParameters\SystemParameterService;
use Illuminate\Support\Facades\Cache;

class SystemParameterObserver
{
    public function saved(SystemParameter $systemParameter): void
    {
        Cache::forget(SystemParameterService::CACHE_KEY_APP_NAME);
        Cache::forget(SystemParameterService::CACHE_KEY_BRANDING);
        Cache::forget(SystemParameterService::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB);
        Cache::forget(SystemParameterService::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB);
        Cache::forget(SystemParameterService::CACHE_KEY_AUTO_CONFIRM_APPOINTMENTS);
        Cache::forget(SystemParameterService::CACHE_KEY_NO_SHOW_PENALTY_ENABLED);
    }

    public function deleted(SystemParameter $systemParameter): void
    {
        Cache::forget(SystemParameterService::CACHE_KEY_APP_NAME);
        Cache::forget(SystemParameterService::CACHE_KEY_BRANDING);
        Cache::forget(SystemParameterService::CACHE_KEY_APPOINTMENT_MAX_FILE_SIZE_MB);
        Cache::forget(SystemParameterService::CACHE_KEY_USER_PRIVATE_STORAGE_QUOTA_MB);
        Cache::forget(SystemParameterService::CACHE_KEY_AUTO_CONFIRM_APPOINTMENTS);
        Cache::forget(SystemParameterService::CACHE_KEY_NO_SHOW_PENALTY_ENABLED);
    }
}
