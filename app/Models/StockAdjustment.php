<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockAdjustment extends Model
{
    use HasFactory;

    protected $fillable = [
        'dokan_id',
        'product_id',
        'user_id',
        'type',
        'quantity',
        'unit',
        'packet_size',
        'cost_rate',
        'selling_rate',
        'total_cost',
        'adjustment_date',
        'note',
        'overhead_cost_id',
    ];

    protected $attributes = [
        'unit' => Product::UNIT_PIECES,
    ];

    protected $casts = [
        'adjustment_date' => 'date',
        'quantity' => 'float',
        'packet_size' => 'integer',
        'cost_rate' => 'float',
        'selling_rate' => 'float',
        'total_cost' => 'float',
    ];

    public function dokan()
    {
        return $this->belongsTo(Dokan::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function overheadCost()
    {
        return $this->belongsTo(OverheadCost::class);
    }

    public static function getTypeLabel(string $type): string
    {
        return match ($type) {
            'damage' => 'Damaged / Broken',
            'expired' => 'Expired',
            'shop_use' => 'Used in Shop / Reused',
            'lost' => 'Lost / Missing',
            'return_restock' => 'Returned / Restocked',
            default => ucfirst(str_replace('_', ' ', $type)),
        };
    }
}
