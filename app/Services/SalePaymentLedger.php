<?php

namespace App\Services;

use App\Models\Sale;

/** Keeps a sale's payments equal to what the sale has collected. */
class SalePaymentLedger
{
    /**
     * Call after a sale's status or amounts change. More collected adds a payment; less collected
     * takes it off the latest payments first, because lowering a paid amount corrects a mistake.
     */
    public function settle(Sale $sale, ?string $paidBy, string $paidOn): void
    {
        $payments = $sale->payments()->orderBy('paid_on')->orderBy('id')->get();
        $difference = round($sale->collected - $payments->sum('amount'), 2);

        if ($difference > 0) {
            $sale->payments()->create(['amount' => $difference, 'paid_by' => $paidBy, 'paid_on' => $paidOn]);
        }

        while ($difference < 0 && $payment = $payments->pop()) {
            if ($payment->amount > -$difference) {
                $payment->update(['amount' => round($payment->amount + $difference, 2)]);
                break;
            }
            $difference = round($difference + $payment->amount, 2);
            $payment->delete();
        }
    }
}
