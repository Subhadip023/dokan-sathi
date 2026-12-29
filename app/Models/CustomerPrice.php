<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Fixed selling price of one product for one customer. */
class CustomerPrice extends Model
{
    protected $fillable = ['customer_id', 'product_id', 'price'];

    protected $casts = ['price' => 'float'];

    public function customer()
    {
        return $this->belongsTo(Coustomer::class, 'customer_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
