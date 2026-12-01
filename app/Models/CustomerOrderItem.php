<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerOrderItem extends Model
{
    protected $fillable = [
        'customer_order_id',
        'product_id',
        'qty',
        'unit',
        'rate',
        'discount',
    ];

    protected $casts = [
        'qty' => 'float',
        'rate' => 'float',
        'discount' => 'float',
    ];

    protected $attributes = [
        'unit' => Product::UNIT_PIECES,
        'discount' => 0,
    ];

    public function order()
    {
        return $this->belongsTo(CustomerOrder::class, 'customer_order_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function lineTotal(): float
    {
        return max(0, round($this->qty * $this->rate - $this->discount, 2));
    }
}
