<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MyMoneyEntry extends Model
{
    protected $fillable = ['external_id', 'entry_date', 'hash'];
}
