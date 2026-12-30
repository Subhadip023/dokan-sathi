<?php

namespace App\Services;

use App\Models\Coustomer;
use App\Models\CoustomerGroup;
use App\Models\Dokan;
use App\Models\Product;
use App\Models\Sale;
use App\Support\PaidBy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records one sale invoice (one Sale row per item) and takes the stock out.
 *
 * Used by the sale screen and by delivering a customer order, so pricing, discount labels,
 * paid/due splitting and stock rules are identical in both places.
 */
class SaleRecorder
{
    public function __construct(private SalePaymentLedger $ledger)
    {
    }

    /**
     * @param  array<int, array{product_id:int|string, qty:int|float|string, rate?:mixed, discount?:mixed}>  $items
     * @param  string  $paymentStatus  full_paid | partially_paid | credit
     * @param  array{amount: float, paid_by: ?string, paid_on: string}|null  $advance  the part of the payment received earlier
     * @param  string  $errorPrefix  validation keys become "{$errorPrefix}.{index}.qty" etc.
     * @return Collection<int, Sale>
     */
    public function record(
        Dokan $dokan,
        array $items,
        string $saleDate,
        ?int $customerId,
        string $paymentStatus = Sale::STATUS_FULL_PAID,
        float $paidAmount = 0,
        float $orderDiscount = 0,
        ?int $customerOrderId = null,
        string $errorPrefix = 'items',
        ?int $soldBy = null,
        ?string $paidBy = PaidBy::CASH,
        ?array $advance = null,
    ): Collection {
        // Staff member credited with the sale (commission). An employee is credited with their
        // own sales; NULL means the owner's sale (counts towards the owner's commission).
        $soldBy ??= auth()->user()?->isEmployee() ? auth()->id() : null;

        return DB::transaction(function () use ($dokan, $items, $saleDate, $customerId, $paymentStatus, $paidAmount, $orderDiscount, $customerOrderId, $errorPrefix, $soldBy, $paidBy, $advance) {
            $items = array_values($items);
            $numItems = count($items);
            $extraDiscountPerItem = ($numItems > 0 && $orderDiscount > 0) ? $orderDiscount / $numItems : 0;

            $customer = $customerId
                ? Coustomer::with(['group', 'prices'])->where('dokan_id', $dokan->id)->find($customerId)
                : null;

            $totalOrderAmount = 0;
            $preparedItems = [];
            $requested = []; // product id => total qty in this invoice, for the stock check

            foreach ($items as $index => $item) {
                $product = Product::where('dokan_id', $dokan->id)->lockForUpdate()->findOrFail($item['product_id']);
                $this->assertSellable($product, "{$errorPrefix}.{$index}.product_id");
                $this->assertQuantityFitsUnit($product, $item['qty'], "{$errorPrefix}.{$index}.qty");

                $requested[$product->id] = ($requested[$product->id] ?? 0) + (float) $item['qty'];
                $this->assertInStock($product, $requested[$product->id], "{$errorPrefix}.{$index}.qty");

                // The customer's fixed price if they have one, else the normal selling price.
                $listRate = $customer?->listPriceFor($product) ?? (float) $product->selling_rate;

                // Custom selling rate per item; defaults to the list price.
                $rate = (isset($item['rate']) && is_numeric($item['rate']) && floatval($item['rate']) > 0)
                    ? floatval($item['rate'])
                    : $listRate;

                $totalItemDiscount = floatval($item['discount'] ?? 0) + $extraDiscountPerItem;
                $itemTotalAmount = max(0, ($item['qty'] * $rate) - $totalItemDiscount);
                $totalOrderAmount += $itemTotalAmount;
                $preparedItems[] = [
                    'product' => $product,
                    'qty' => $item['qty'],
                    'rate' => $rate,
                    'list_rate' => $listRate,
                    'discount' => round($totalItemDiscount, 2),
                    'item_total_amount' => $itemTotalAmount,
                ];
            }

            if ($paymentStatus === Sale::STATUS_FULL_PAID) {
                $orderPaid = $totalOrderAmount;
            } elseif ($paymentStatus === Sale::STATUS_CREDIT) {
                $orderPaid = 0;
            } else {
                $orderPaid = min($totalOrderAmount, max(0, $paidAmount));
            }

            $sales = collect();
            $advanceLeft = $advance['amount'] ?? 0;
            foreach ($preparedItems as $prep) {
                $product = $prep['product'];
                $itemAmount = $prep['item_total_amount'];

                if ($totalOrderAmount > 0) {
                    $itemPaid = round($orderPaid * ($itemAmount / $totalOrderAmount), 2);
                    $itemDue = round($itemAmount - $itemPaid, 2);
                } else {
                    $itemPaid = 0;
                    $itemDue = 0;
                }

                $sale = Sale::create([
                    'dokan_id' => $dokan->id,
                    'sale_date' => $saleDate,
                    'customer_id' => $customerId ?: null,
                    // Staff member credited with the sale; used for commission.
                    'sold_by' => $soldBy,
                    'customer_order_id' => $customerOrderId,
                    'product_id' => $product->id,
                    'qty' => $prep['qty'],
                    'unit' => $product->unit,
                    'packet_size' => $product->packet_size,
                    'rate' => $prep['rate'],
                    // For a fixed price this is that price, so the invoice shows only the final price
                    // and never reveals the normal one.
                    'list_rate' => $prep['list_rate'],
                    'price_discount_label' => $this->priceDiscountLabel($customer, $product, (float) $prep['rate'], $prep['list_rate']),
                    'cost_rate' => $product->cost_rate,
                    'discount' => $prep['discount'],
                    'payment_status' => $paymentStatus,
                    'paid_amount' => $itemPaid,
                    'due_amount' => $itemDue,
                ]);
                $sales->push($sale);

                // The advance keeps its own date and method; the rest was paid with the sale.
                $fromAdvance = round(min($advanceLeft, $sale->collected), 2);
                if ($fromAdvance > 0) {
                    $sale->payments()->create(['amount' => $fromAdvance, 'paid_by' => $advance['paid_by'], 'paid_on' => $advance['paid_on']]);
                    $advanceLeft -= $fromAdvance;
                }
                $this->ledger->settle($sale, $paidBy, $saleDate);

                $product->decrement('purchased_packets', $prep['qty']);
            }

            return $sales;
        });
    }

    /** Server-side check: hiding inactive products in the UI doesn't stop an open tab or old link. */
    public function assertSellable(Product $product, string $field): void
    {
        if (! $product->is_active) {
            throw ValidationException::withMessages([
                $field => "{$product->name} is deactivated and can't be sold. Reactivate it on the Products page first.",
            ]);
        }
    }

    /** Whole numbers for pieces, up to 3 decimals for loose units (kg, litre, ...). */
    public function assertQuantityFitsUnit(Product $product, $qty, string $field): void
    {
        if (! Product::isValidQuantityFor($product->unit, $qty)) {
            throw ValidationException::withMessages([
                $field => $product->isLoose()
                    ? "{$product->name}: use at most 3 decimal places."
                    : "{$product->name} is sold in pieces, so the quantity must be a whole number.",
            ]);
        }
    }

    /**
     * Stock can't go below zero (the column is unsigned, so the database would reject it
     * with a server error). Say so plainly instead.
     */
    public function assertInStock(Product $product, float $qty, string $field): void
    {
        $available = (float) $product->purchased_packets;
        if ($qty > $available + 0.0005) {
            $have = $product->isLoose()
                ? round($available, 3) . " {$product->unit}"
                : round($available, 3) . ' packet(s)';

            throw ValidationException::withMessages([
                $field => "Not enough stock for {$product->name}: only {$have} available.",
            ]);
        }
    }

    /**
     * Name the reason a rate is below the list price, for the invoice. The customer's group
     * when the rate matches its price, otherwise a manual special price. Cost-plus groups
     * aren't described by formula so the invoice never reveals cost price.
     */
    public function priceDiscountLabel(?Coustomer $customer, Product $product, float $rate, float $listRate): ?string
    {
        if ($rate >= $listRate - 0.005) {
            return null;
        }

        $group = $customer?->group;
        // The group's price doesn't apply to a product with a fixed price.
        $hasFixedPrice = (bool) $customer?->prices->contains('product_id', $product->id);
        if ($group && $group->is_active && ! $hasFixedPrice) {
            $groupRate = $group->calculateSellingPrice((float) $product->cost_rate, (float) $product->selling_rate);
            if (abs($groupRate - $rate) < 0.01) {
                $value = rtrim(rtrim(number_format((float) $group->discount_value, 2, '.', ''), '0'), '.');

                return match ($group->discount_type) {
                    CoustomerGroup::TYPE_PERCENTAGE => "{$group->name} discount ({$value}%)",
                    CoustomerGroup::TYPE_FIXED => "{$group->name} discount (₹{$value} off)",
                    default => "{$group->name} discount",
                };
            }
        }

        return 'Special price discount';
    }
}
