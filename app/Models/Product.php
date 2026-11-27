<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory;

    protected $fillable = [
        'dokan_id',
        'name',
        'description',
        'reorder_level',
        'purchased_packets',
        'packet_size',
        'cost_rate',
        'selling_rate',
    ];

    protected static function booted(): void
    {
        // Delete through Eloquent so each image file is removed from disk too
        // (the DB foreign key cascade alone would leave orphaned files).
        static::deleting(function (Product $product) {
            $product->images()->get()->each->delete();
        });
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function coverImage()
    {
        return $this->hasOne(ProductImage::class)->ofMany(['sort_order' => 'min', 'id' => 'min']);
    }

    public function dokan()
    {
        return $this->belongsTo(Dokan::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class, 'product_id');
    }

    public function stockAdjustments()
    {
        return $this->hasMany(StockAdjustment::class, 'product_id');
    }
}
