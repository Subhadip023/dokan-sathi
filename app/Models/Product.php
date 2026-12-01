<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory;

    /** Counted in whole pieces/packets. The default for every product created before units existed. */
    const UNIT_PIECES = 'pcs';

    /**
     * Units a product can be sold in. Anything other than pieces is sold loose:
     * stock, rates and sold quantities are per unit and may have up to 3 decimals.
     */
    const UNITS = [
        'pcs' => 'Pieces / Packets',
        'kg' => 'Kilogram (kg)',
        'g' => 'Gram (g)',
        'litre' => 'Litre',
        'ml' => 'Millilitre (ml)',
    ];

    protected $fillable = [
        'dokan_id',
        'product_family_id',
        'name',
        'variant_label',
        'unit',
        'is_active',
        'description',
        'reorder_level',
        'purchased_packets',
        'packet_size',
        'cost_rate',
        'selling_rate',
    ];

    protected $attributes = [
        'unit' => self::UNIT_PIECES,
        'is_active' => true,
    ];

    // DECIMAL columns come back from MySQL as strings ("5.000"); cast so the frontend
    // receives numbers and existing whole-number stock still shows as 5, not "5.000".
    protected $casts = [
        'purchased_packets' => 'float',
        'is_active' => 'boolean',
    ];

    /** Products that can be sold, ordered and shown on the price list. */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isLoose(): bool
    {
        return self::unitIsLoose($this->unit);
    }

    public static function unitIsLoose(?string $unit): bool
    {
        return ($unit ?? self::UNIT_PIECES) !== self::UNIT_PIECES;
    }

    /**
     * Whether $qty is an allowed quantity for this unit: whole numbers for pieces,
     * up to 3 decimals for loose units.
     */
    public static function isValidQuantityFor(?string $unit, $qty): bool
    {
        if (! is_numeric($qty)) {
            return false;
        }

        $decimals = self::unitIsLoose($unit) ? 3 : 0;

        return round((float) $qty, $decimals) == (float) $qty;
    }

    /** Whether the product has any recorded history (sales, purchase/customer orders, adjustments). */
    public function hasStockHistory(): bool
    {
        return $this->sales()->exists()
            || $this->stockAdjustments()->exists()
            || OrderItem::where('product_id', $this->id)->exists()
            || CustomerOrderItem::where('product_id', $this->id)->exists();
    }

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
