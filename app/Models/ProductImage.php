<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ProductImage extends Model
{
    public const MAX_PER_PRODUCT = 6;

    protected $fillable = [
        'product_id',
        'path',
        'sort_order',
    ];

    protected $appends = ['url'];

    protected $hidden = ['path', 'created_at', 'updated_at'];

    protected static function booted(): void
    {
        static::deleted(function (ProductImage $image) {
            Storage::disk('public')->delete($image->path);
        });
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function getUrlAttribute(): string
    {
        return asset('storage/' . $this->path);
    }
}
