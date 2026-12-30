<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money received for one sale. A sale paid in parts has one row per part. */
class SalePayment extends Model
{
    protected $fillable = ['sale_id', 'amount', 'paid_by', 'paid_on'];

    protected $casts = ['amount' => 'float'];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
}
