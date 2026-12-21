<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait HasPublicUuid
{
    protected static function bootHasPublicUuid(): void
    {
        static::creating(static function (Model $model): void {
            $current = $model->getAttribute('uuid');

            if (! is_string($current) || trim($current) === '') {
                $model->setAttribute('uuid', (string) Str::uuid());
            }
        });
    }
}
