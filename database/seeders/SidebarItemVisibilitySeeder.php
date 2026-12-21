<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\SidebarItemVisibility;
use App\Models\User;
use App\Services\Sidebar\SidebarVisibilityService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SidebarItemVisibilitySeeder extends Seeder
{
    /**
     * Seed the default hidden sidebar item keys declared in
     * `database/seeders/data/sidebar_visibility.php`.
     */
    public function run(): void
    {
        if (! Schema::hasTable('sidebar_item_visibilities')) {
            return;
        }

        $path = database_path('seeders/data/sidebar_visibility.php');

        if (! file_exists($path)) {
            return;
        }

        $rawKeys = require $path;

        if (! is_array($rawKeys) || $rawKeys === []) {
            return;
        }

        $superuserId = User::query()
            ->whereHas('roles', static fn ($query) => $query->where('slug', Role::SUPERUSER_SLUG))
            ->value('id');

        DB::transaction(static function () use ($rawKeys, $superuserId): void {
            foreach ($rawKeys as $rawKey) {
                if (! is_string($rawKey)) {
                    continue;
                }

                $key = trim($rawKey);

                if ($key === '' || preg_match('/^[a-z0-9:_-]{2,120}$/', $key) !== 1) {
                    continue;
                }

                SidebarItemVisibility::query()->updateOrCreate(
                    ['item_key' => $key],
                    [
                        'is_visible' => false,
                        'updated_by' => $superuserId,
                    ],
                );
            }
        });

        Cache::forget(SidebarVisibilityService::CACHE_KEY);
    }
}
