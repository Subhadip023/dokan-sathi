<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductFamily extends Model
{
    protected $fillable = [
        'dokan_id',
        'name',
    ];

    public function dokan()
    {
        return $this->belongsTo(Dokan::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /** Find or create a family by name within a shop. Blank name means "no family". */
    public static function resolveId(int $dokanId, ?string $name): ?int
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return static::firstOrCreate(['dokan_id' => $dokanId, 'name' => $name])->id;
    }

    /** Remove families that no longer have any products. */
    public static function pruneEmpty(int $dokanId): void
    {
        static::where('dokan_id', $dokanId)->whereDoesntHave('products')->delete();
    }
}
