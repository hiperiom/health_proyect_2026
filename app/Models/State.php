<?php

namespace App\Models;

use App\Observers\GeoCatalogObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(GeoCatalogObserver::class)]
class State extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'value', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
