<?php

namespace App\Rules;

use App\Models\Product;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Pieces must be whole numbers; loose units (kg, litre, ...) allow up to 3 decimals.
 * Pair it with 'numeric' and a 'min' rule.
 */
class QuantityForUnit implements ValidationRule
{
    public function __construct(private ?string $unit)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || Product::isValidQuantityFor($this->unit, $value)) {
            return;
        }

        $fail(Product::unitIsLoose($this->unit)
            ? 'Use at most 3 decimal places (e.g. 2.125).'
            : 'Must be a whole number for products counted in pieces.');
    }
}
