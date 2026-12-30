<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OverheadCost extends Model
{
    use HasFactory;

    protected $fillable = [
        'dokan_id',
        'cost_date',
        'description',
        'amount',
        'paid_by',
    ];

    protected $casts = [
        'cost_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    /**
     * A staff payment's overhead entry can be edited on the Overheads page;
     * keep the payment's amount and date in step so the pay statement stays correct.
     */
    protected static function booted(): void
    {
        static::updated(function (OverheadCost $cost) {
            if ($cost->wasChanged(['amount', 'cost_date'])) {
                StaffPayment::where('overhead_cost_id', $cost->id)->update([
                    'amount' => $cost->amount,
                    'payment_date' => $cost->cost_date,
                ]);
            }
        });
    }

    /**
     * Get the dokan that owns the overhead cost.
     */
    public function dokan(): BelongsTo
    {
        return $this->belongsTo(Dokan::class);
    }
}
