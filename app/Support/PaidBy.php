<?php

namespace App\Support;

/** How money was paid. NULL in the database means not recorded, or no money was paid. */
final class PaidBy
{
    public const CASH = 'cash';
    public const BANK = 'bank'; // bank transfer or UPI

    public const RULE = 'nullable|in:cash,bank';
}
