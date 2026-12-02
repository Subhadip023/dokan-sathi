<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffPayment extends Model
{
    public const TYPE_SALARY = 'salary';
    public const TYPE_COMMISSION = 'commission';
    public const TYPE_ADVANCE = 'advance';
    public const TYPE_BONUS = 'bonus';

    public const TYPES = [self::TYPE_SALARY, self::TYPE_COMMISSION, self::TYPE_ADVANCE, self::TYPE_BONUS];

    protected $fillable = [
        'dokan_id',
        'user_id',
        'type',
        'period',
        'payment_date',
        'amount',
        'note',
        'overhead_cost_id',
    ];

    protected $casts = [
        'payment_date' => 'date:Y-m-d',
        'amount' => 'float',
    ];

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            self::TYPE_SALARY => 'Salary',
            self::TYPE_COMMISSION => 'Commission',
            self::TYPE_ADVANCE => 'Advance',
            self::TYPE_BONUS => 'Bonus',
            default => ucfirst($type),
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dokan(): BelongsTo
    {
        return $this->belongsTo(Dokan::class);
    }

    public function overheadCost(): BelongsTo
    {
        return $this->belongsTo(OverheadCost::class);
    }
}
