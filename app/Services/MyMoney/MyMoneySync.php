<?php

namespace App\Services\MyMoney;

use App\Models\CustomerOrder;
use App\Models\MyMoneyConnection;
use App\Models\Order;
use App\Models\OverheadCost;
use App\Models\SalePayment;
use App\Models\StockAdjustment;
use App\Support\PaidBy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Makes MyMoney match this shop's records.
 *
 * It works out every entry MyMoney should have, compares that with what was sent, and sends only the
 * differences. So an edit, a deletion or a failed attempt needs no special handling: the next run
 * puts it right. Money goes one way only; nothing in this shop is ever changed by MyMoney.
 */
class MyMoneySync
{
    /** Kept under MyMoney's limit of 120 requests a minute. */
    private const MAX_PER_RUN = 100;

    public function run(MyMoneyConnection $connection): void
    {
        if (! $connection->isReady()) {
            return;
        }

        // One run at a time. A waiting run still goes ahead, because it may know of newer changes.
        Cache::lock("my-money-sync:{$connection->id}", 120)->block(20, fn () => $this->send($connection));
    }

    /** Number of changes MyMoney doesn't have yet. */
    public function waiting(MyMoneyConnection $connection): int
    {
        return $connection->isReady() ? $this->changes($connection)->count() : 0;
    }

    /** Payments from the start date on that can't be sent, because how they were paid isn't recorded. */
    public function unrecorded(MyMoneyConnection $connection): array
    {
        $period = $this->period($connection);

        return [
            'orders' => Order::where('dokan_id', $connection->dokan_id)->where('status', 'received')
                ->whereNull('paid_by')->whereBetween('order_date', $period)->count(),
            'overheads' => OverheadCost::where('dokan_id', $connection->dokan_id)->whereNull('paid_by')
                ->whereBetween('cost_date', $period)
                ->whereNotIn('id', StockAdjustment::whereNotNull('overhead_cost_id')->select('overhead_cost_id'))->count(),
        ];
    }

    private function send(MyMoneyConnection $connection): void
    {
        $client = new MyMoneyClient($connection->api_key, $connection->api_secret);
        $changes = $this->changes($connection);
        $error = null;

        foreach ($changes->take(self::MAX_PER_RUN) as $id => $entry) {
            try {
                if ($entry === null) {
                    $client->delete($id);
                    $connection->entries()->where('external_id', $id)->delete();

                    continue;
                }

                // Noted before sending: if this stops halfway, a later run still knows to correct it.
                $row = $connection->entries()->firstOrCreate(['external_id' => $id], ['entry_date' => $entry['transaction_date']]);
                $client->put($id, $entry);
                $row->update(['entry_date' => $entry['transaction_date'], 'hash' => $this->hash($entry)]);
            } catch (MyMoneyException $e) {
                $error ??= $e->stop ? $e->getMessage() : ($entry['label'] ?? $id).': '.$e->getMessage();
                if ($e->stop) {
                    break;
                }
            }
        }

        if ($error === null && $changes->count() > self::MAX_PER_RUN) {
            $error = ($changes->count() - self::MAX_PER_RUN).' more entries are waiting. Send again in a minute.';
        }

        $connection->update([
            'last_error' => $error === null ? null : mb_substr($error, 0, 500),
            'last_synced_at' => $error === null ? now() : $connection->last_synced_at,
        ]);
    }

    /** @return Collection<string, array|null> entries to send by id; null means remove it */
    private function changes(MyMoneyConnection $connection): Collection
    {
        $entries = $this->entries($connection);
        $sent = $connection->entries()->get()->keyBy('external_id');

        $removed = $sent
            // Before the start date MyMoney accepts nothing, so what it already has there stays.
            ->filter(fn ($row, $id) => ! $entries->has($id) && substr($row->entry_date, 0, 10) >= $this->startsOn($connection))
            ->map(fn () => null);

        return $entries->reject(fn ($entry, $id) => $sent->get($id)?->hash === $this->hash($entry))->union($removed);
    }

    /** @return Collection<string, array> everything MyMoney should have, by id */
    private function entries(MyMoneyConnection $connection): Collection
    {
        $period = $this->period($connection);
        $dokanId = $connection->dokan_id;
        $entry = fn (string $type, float $amount, string $label, string $date, string $paidBy, string $category) => [
            'type' => $type,
            'amount' => round($amount, 2),
            'label' => mb_substr($label, 0, 255),
            'transaction_date' => substr($date, 0, 10),
            'account_id' => $paidBy === PaidBy::CASH ? $connection->cash_account_id : $connection->bank_account_id,
            'category' => $category,
        ];

        $received = SalePayment::whereHas('sale', fn ($q) => $q->where('dokan_id', $dokanId))
            ->whereNotNull('paid_by')->whereBetween('paid_on', $period)->get()->toBase()
            ->map(fn ($p) => ['date' => $p->paid_on, 'paid_by' => $p->paid_by, 'amount' => $p->amount])
            // An advance counts when it is received. On delivery it becomes a payment of the sale, with
            // the same date and method; cancelling the order returns it to the customer.
            ->concat(CustomerOrder::where('dokan_id', $dokanId)->where('status', CustomerOrder::STATUS_PENDING)
                ->where('advance_paid', '>', 0)->whereNotNull('advance_paid_by')->whereBetween('order_date', $period)->get()->toBase()
                ->map(fn ($o) => ['date' => $o->order_date->toDateString(), 'paid_by' => $o->advance_paid_by, 'amount' => $o->advance_paid]))
            ->groupBy(fn ($p) => 'sales-'.substr($p['date'], 0, 10).'-'.$p['paid_by'])
            ->map(fn ($day) => $entry(
                'income', $day->sum('amount'), $day[0]['paid_by'] === PaidBy::CASH ? 'Sales in cash' : 'Sales by bank or UPI',
                $day[0]['date'], $day[0]['paid_by'], 'Sales',
            ));

        $orders = Order::with('supplier')->where('dokan_id', $dokanId)->where('status', '!=', 'cancelled')
            ->whereNotNull('paid_by')->whereBetween('paid_on', $period)->get()->toBase()
            ->mapWithKeys(fn ($o) => ["order-{$o->id}" => $entry(
                'expense', (float) $o->total_amount, trim("Stock {$o->order_number} {$o->supplier?->name}"), $o->paid_on, $o->paid_by, 'Stock',
            )]);

        $overheads = OverheadCost::where('dokan_id', $dokanId)
            ->whereNotNull('paid_by')->whereBetween('cost_date', $period)->get()->toBase()
            ->mapWithKeys(fn ($c) => ["overhead-{$c->id}" => $entry(
                'expense', (float) $c->amount, $c->description, $c->cost_date->toDateString(), $c->paid_by, 'Overheads',
            )]);

        return $received->union($orders)->union($overheads)->filter(fn ($e) => $e['amount'] > 0)->sortBy('transaction_date');
    }

    private function hash(array $entry): string
    {
        return sha1(json_encode($entry));
    }

    private function startsOn(MyMoneyConnection $connection): string
    {
        return substr($connection->starts_on, 0, 10);
    }

    /** From the start date to today; an entry dated later is sent when its day comes. */
    private function period(MyMoneyConnection $connection): array
    {
        return [$this->startsOn($connection), now(config('app.shop_timezone'))->toDateString()];
    }
}
