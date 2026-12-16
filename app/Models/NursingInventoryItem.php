<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $cart_name
 * @property string $item_name
 * @property string|null $barcode
 * @property string|null $gtin
 * @property string|null $lot_number
 * @property CarbonInterface|null $expires_at
 * @property bool $is_blocked
 * @property string|null $blocked_reason
 * @property string $unit
 * @property int $quantity
 * @property int $min_threshold
 * @property string $restock_status
 * @property string|null $requested_by
 * @property CarbonInterface|null $requested_at
 */
class NursingInventoryItem extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'nursing_inventory_items';

    protected $fillable = [
        'cart_name',
        'item_name',
        'barcode',
        'gtin',
        'lot_number',
        'expires_at',
        'is_blocked',
        'blocked_reason',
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
            'expires_at' => 'date',
            'is_blocked' => 'boolean',
            'quantity' => 'integer',
            'min_threshold' => 'integer',
            'requested_at' => 'datetime',
        ];
    }
}
