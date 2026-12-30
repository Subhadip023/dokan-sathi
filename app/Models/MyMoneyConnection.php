<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A shop's link to one business in the owner's MyMoney app. */
class MyMoneyConnection extends Model
{
    protected $fillable = [
        'dokan_id',
        'api_key',
        'api_secret',
        'business',
        'starts_on',
        'accounts',
        'cash_account_id',
        'bank_account_id',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = ['api_secret'];

    protected $casts = [
        'api_secret' => 'encrypted',
        'accounts' => 'array',
        'last_synced_at' => 'datetime',
    ];

    public function dokan()
    {
        return $this->belongsTo(Dokan::class);
    }

    public function entries()
    {
        return $this->hasMany(MyMoneyEntry::class);
    }

    public function isReady(): bool
    {
        return $this->cash_account_id && $this->bank_account_id;
    }
}
