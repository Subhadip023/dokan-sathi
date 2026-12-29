<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coustomer extends Model
{
    /** @use HasFactory<\Database\Factories\CoustomerFactory> */
    use HasFactory;

    protected $fillable = [
        'dokan_id',
        'coustomer_group_id',
        'name',
        'phone',
        'email',
        'shop_name',
        'added_by',
        'edited_by',
    ];

    public function dokan()
    {
        return $this->belongsTo(Dokan::class, 'dokan_id');
    }

    public function group()
    {
        return $this->belongsTo(CoustomerGroup::class, 'coustomer_group_id');
    }

    public function prices()
    {
        return $this->hasMany(CustomerPrice::class, 'customer_id');
    }

    /**
     * This customer's own list price for a product: their fixed price, else the normal selling
     * price. Group discounts are not included; they are shown as a discount off this price.
     */
    public function listPriceFor(Product $product): float
    {
        return $this->prices->firstWhere('product_id', $product->id)?->price ?? (float) $product->selling_rate;
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function editedBy()
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function sales()
    {
        return $this->hasMany(Sale::class, 'customer_id');
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'customer_id');
    }
}
