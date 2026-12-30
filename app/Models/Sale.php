<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    /** @use HasFactory<\Database\Factories\SaleFactory> */
    use HasFactory;

    const STATUS_FULL_PAID      = 'full_paid';
    const STATUS_PARTIALLY_PAID = 'partially_paid';
    const STATUS_CREDIT         = 'credit';

    protected $fillable = [
        'dokan_id',
        'sale_date',
        'customer_id',
        'sold_by',
        'customer_order_id',
        'product_id',
        'qty',
        'unit',
        'packet_size',
        'rate',
        'list_rate',
        'price_discount_label',
        'cost_rate',
        'discount',
        'payment_status',
        'paid_amount',
        'due_amount',
    ];

    protected $attributes = [
        'unit' => Product::UNIT_PIECES,
    ];

    // qty is DECIMAL so loose items (e.g. 2.5 kg) can be sold; cast so whole numbers stay 5, not "5.000".
    protected $casts = [
        'qty' => 'float',
    ];

    public function dokan()
    {
        return $this->belongsTo(Dokan::class, 'dokan_id');
    }

    public function customer()
    {
        return $this->belongsTo(Coustomer::class, 'customer_id');
    }

    /** Staff member who recorded this sale (null for sales made before this was tracked). */
    public function seller()
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** Set when this sale was recorded by delivering a customer order. */
    public function customerOrder()
    {
        return $this->belongsTo(CustomerOrder::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    /** What the customer has paid so far. */
    public function getCollectedAttribute(): float
    {
        return match ($this->payment_status) {
            self::STATUS_CREDIT => 0.0,
            self::STATUS_PARTIALLY_PAID => min($this->total_amount, (float) $this->paid_amount),
            default => $this->total_amount,
        };
    }

    // qty is stored in PACKETS (or in kg/litre/... for loose units). rate & cost_rate are price PER PACKET / PER UNIT.
    // total_amount = (packets * rate_per_packet) - discount
    public function getTotalAmountAttribute(): float
    {
        $amount = ($this->qty * $this->rate) - $this->discount;
        return max(0, round($amount, 2));
    }

    // profit = revenue - cost
    public function getProfitAttribute(): float
    {
        $revenue = ($this->qty * $this->rate) - $this->discount;
        $cost    = $this->qty * $this->cost_rate;
        return round($revenue - $cost, 2);
    }

    /**
     * Per-unit amount the customer got below the list price (customer-group or special price).
     * 0 for sales recorded before list prices were stored, and when the rate is at/above list.
     */
    public function getPriceDiscountPerUnitAttribute(): float
    {
        if ($this->list_rate === null) {
            return 0.0;
        }

        $diff = round((float) $this->list_rate - (float) $this->rate, 2);

        return $diff > 0 ? $diff : 0.0;
    }

    /** Line total of that price discount. Shown on invoices; already included in `rate`. */
    public function getPriceDiscountAttribute(): float
    {
        return round($this->qty * $this->price_discount_per_unit, 2);
    }

    /** Rate to print on the invoice: the list price when a price discount is shown separately. */
    public function getDisplayRateAttribute(): float
    {
        return $this->price_discount_per_unit > 0 ? (float) $this->list_rate : (float) $this->rate;
    }

    // Pieces equivalent (for display). Loose units have no pieces, so this is the quantity itself.
    public function getTotalPiecesAttribute(): float
    {
        return Product::unitIsLoose($this->unit) ? $this->qty : $this->qty * $this->packet_size;
    }
}
