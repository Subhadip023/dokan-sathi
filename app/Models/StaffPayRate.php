<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Salary & commission of one person from one month onwards, until their next row. */
class StaffPayRate extends Model
{
    protected $fillable = [
        'user_id', 'from_month', 'salary_type', 'salary_amount', 'commission_type', 'commission_rate', 'commission_scope',
    ];

    protected $casts = ['salary_amount' => 'float', 'commission_rate' => 'float'];
}
