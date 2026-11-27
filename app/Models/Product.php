<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory;

    protected $fillable = [
        'dokan_id',
        'product_family_id',
        'name',
        'variant_label',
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

    public function family()
    {
        return $this->belongsTo(ProductFamily::class, 'product_family_id');
    }

    /**
     * For sizes without photos of their own, attach the photos of the first size in the same
     * family that has some, as `family_images` ([{id, url}]). Used for display only.
     */
    public static function attachFamilyFallbackImages(Collection $products): Collection
    {
        $hasOwnImage = fn (Product $p) => $p->relationLoaded('images')
            ? $p->images->isNotEmpty()
            : $p->coverImage !== null;

        $familyIds = $products
            ->filter(fn (Product $p) => $p->product_family_id && ! $hasOwnImage($p))
            ->pluck('product_family_id')
            ->unique();

        if ($familyIds->isEmpty()) {
            return $products;
        }

        $imagesByFamily = ProductImage::query()
            ->join('products', 'products.id', '=', 'product_images.product_id')
            ->whereIn('products.product_family_id', $familyIds)
            ->orderBy('products.id')
            ->orderBy('product_images.sort_order')
            ->orderBy('product_images.id')
            ->get(['product_images.*', 'products.product_family_id as family_id'])
            ->groupBy('family_id')
            ->map(fn ($images) => $images->groupBy('product_id')->first()
                ->map(fn ($img) => ['id' => $img->id, 'url' => $img->url])
                ->values());

        foreach ($products as $product) {
            if ($product->product_family_id && ! $hasOwnImage($product)) {
                $product->setAttribute('family_images', $imagesByFamily->get($product->product_family_id, collect()));
            }
        }

        return $products;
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
