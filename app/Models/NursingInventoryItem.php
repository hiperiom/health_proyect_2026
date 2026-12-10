<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NursingInventoryItem extends Model
{
    use HasFactory;

    protected $table = 'nursing_inventory_items';

    protected $fillable = [
        'cart_name',
        'item_name',
        'unit',
        'quantity',
        'min_threshold',
        'restock_status',
        'requested_by',
        'requested_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'min_threshold' => 'integer',
            'requested_at' => 'datetime',
        ];
    }
}
