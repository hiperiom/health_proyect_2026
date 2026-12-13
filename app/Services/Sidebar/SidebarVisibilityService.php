<?php

namespace App\Services\Sidebar;

use App\Models\SidebarItemVisibility;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SidebarVisibilityService
{
    public const CACHE_KEY = 'sidebar:hidden_item_keys:v1';

    /**
     * @return list<string>
     */
    public function getHiddenKeys(): array
    {
        if (! Schema::hasTable('sidebar_item_visibilities')) {
            return [];
        }

        /** @var list<string> $keys */
        $keys = Cache::rememberForever(
            self::CACHE_KEY,
            static fn (): array => SidebarItemVisibility::query()
                ->where('is_visible', false)
                ->orderBy('item_key')
                ->pluck('item_key')
                ->map(static fn ($key): string => (string) $key)
                ->values()
                ->all(),
        );

        return $keys;
    }

    /**
     * Persist the exact set of hidden sidebar item keys.
     *
     * @param  array<int, mixed>  $hiddenKeys
     * @return list<string>
     */
    public function syncHiddenKeys(array $hiddenKeys, User $actor): array
    {
        $normalized = [];

        foreach ($hiddenKeys as $rawKey) {
            if (! is_string($rawKey)) {
                continue;
            }

            $key = trim($rawKey);

            if ($key === '' || preg_match('/^[a-z0-9:_-]{2,120}$/', $key) !== 1) {
                continue;
            }

            $normalized[$key] = $key;
        }

        $finalKeys = array_values($normalized);
        sort($finalKeys);

        DB::transaction(static function () use ($finalKeys, $actor): void {
            if ($finalKeys === []) {
                SidebarItemVisibility::query()->delete();

                return;
            }

            SidebarItemVisibility::query()
                ->whereNotIn('item_key', $finalKeys)
                ->delete();

            foreach ($finalKeys as $key) {
                SidebarItemVisibility::query()->updateOrCreate(
                    ['item_key' => $key],
                    [
                        'is_visible' => false,
                        'updated_by' => $actor->id,
                    ],
                );
            }
        });

        Cache::forget(self::CACHE_KEY);

        return $finalKeys;
    }
}
