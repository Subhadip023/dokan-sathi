<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A customer's booking: items promised at an agreed price, delivered later.
 * Stock is untouched until delivery, which records a normal sale invoice (see SaleRecorder).
 */
class CustomerOrder extends Model
{
    const STATUS_PENDING = 'pending';
    const STATUS_DELIVERED = 'delivered';
    const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'dokan_id',
        'customer_id',
        'order_number',
        'order_date',
        'delivery_date',
        'status',
        'advance_paid',
        'advance_paid_by',
        'notes',
        'delivered_at',
        'added_by',
        'edited_by',
    ];

    protected $casts = [
        'order_date' => 'date:Y-m-d',
        'delivery_date' => 'date:Y-m-d',
        'delivered_at' => 'datetime',
        'advance_paid' => 'float',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'advance_paid' => 0,
    ];

    public function customer()
    {
        return $this->belongsTo(Coustomer::class, 'customer_id');
    }

    public function items()
    {
        return $this->hasMany(CustomerOrderItem::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Agreed total: sum of qty x rate minus line discounts. */
    public function total(): float
    {
        return round($this->items->sum(fn (CustomerOrderItem $item) => $item->lineTotal()), 2);
    }

    public static function nextNumber(int $dokanId): string
    {
        do {
            $number = 'CO-' . now()->format('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        } while (self::where('dokan_id', $dokanId)->where('order_number', $number)->exists());

        return $number;
    }
}
