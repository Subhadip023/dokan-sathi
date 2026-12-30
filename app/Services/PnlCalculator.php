<?php

namespace App\Services;

use App\Models\OverheadCost;
use App\Models\Sale;
use App\Models\StockAdjustment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * All Profit & Loss maths lives here so the on-screen report, the PDF,
 * the month-by-month table and the period comparison can never disagree.
 */
class PnlCalculator
{
    /** Stock adjustment types that are a loss. `shop_use` is excluded: it is booked as an overhead cost instead. */
    public const LOSS_TYPES = ['damage', 'expired', 'lost'];

    public function sales(int $dokanId, string $start, string $end): Collection
    {
        return Sale::with('product')
            ->where('dokan_id', $dokanId)
            ->whereBetween('sale_date', [$start, $end])
            ->get();
    }

    public function overheads(int $dokanId, string $start, string $end): Collection
    {
        return OverheadCost::where('dokan_id', $dokanId)
            ->whereBetween('cost_date', [$start, $end])
            ->orderBy('cost_date')
            ->get();
    }

    public function stockLosses(int $dokanId, string $start, string $end): Collection
    {
        return StockAdjustment::with('product')
            ->where('dokan_id', $dokanId)
            ->whereIn('type', self::LOSS_TYPES)
            ->whereBetween('adjustment_date', [$start, $end])
            ->get();
    }

    /** Amount of a sale the customer has actually paid. Same rule as the sales and customer screens. */
    public static function collected(Sale $sale): float
    {
        return match ($sale->payment_status) {
            'credit' => 0.0,
            'partially_paid' => min((float) $sale->paid_amount, $sale->total_amount),
            default => $sale->total_amount,
        };
    }

    /**
     * Headline P&L figures for a set of rows already filtered to one period.
     */
    public function summarize(Collection $sales, Collection $overheads, Collection $losses): array
    {
        $revenue = $sales->sum(fn (Sale $s) => $s->total_amount);
        $cogs = $sales->sum(fn (Sale $s) => $s->qty * $s->cost_rate);
        $gross = $revenue - $cogs;
        $overhead = (float) $overheads->sum('amount');
        $loss = (float) $losses->sum('total_cost');
        $net = $gross - $overhead - $loss;

        $collected = $sales->sum(fn (Sale $s) => self::collected($s));
        $due = max(0, $revenue - $collected);

        return [
            'totalRevenue' => round($revenue, 2),
            'totalCogs' => round($cogs, 2),
            'grossProfit' => round($gross, 2),
            'grossMargin' => $this->percent($gross, $revenue),
            'totalOverhead' => round($overhead, 2),
            'damagedStockLoss' => round($loss, 2),
            'netProfit' => round($net, 2),
            'netMargin' => $this->percent($net, $revenue),
            'collected' => round($collected, 2),
            'due' => round($due, 2),
            'collectedPercent' => $this->percent($collected, $revenue),
            // What is left of the profit if none of the outstanding dues are ever paid.
            'cashNetProfit' => round($net - $due, 2),
        ];
    }

    public function summaryFor(int $dokanId, string $start, string $end): array
    {
        return $this->summarize(
            $this->sales($dokanId, $start, $end),
            $this->overheads($dokanId, $start, $end),
            $this->stockLosses($dokanId, $start, $end),
        );
    }

    /**
     * The period of equal length immediately before [start, end].
     * A whole calendar month is compared with the whole previous month, not just the same number of days.
     *
     * @return array{0: string, 1: string}
     */
    public function previousPeriod(string $start, string $end): array
    {
        $s = Carbon::parse($start)->startOfDay();
        $e = Carbon::parse($end)->startOfDay();

        if ($s->isSameDay($s->copy()->startOfMonth()) && $e->isSameDay($e->copy()->endOfMonth())) {
            $months = ($e->year - $s->year) * 12 + ($e->month - $s->month) + 1;
            $prevStart = $s->copy()->subMonthsNoOverflow($months);

            return [$prevStart->toDateString(), $s->copy()->subDay()->toDateString()];
        }

        $days = $s->diffInDays($e) + 1;

        return [$s->copy()->subDays($days)->toDateString(), $s->copy()->subDay()->toDateString()];
    }

    /**
     * Percentage change from previous to current for each headline figure.
     * null when there is nothing to compare against (previous was zero).
     */
    public function changes(array $current, array $previous): array
    {
        $keys = ['totalRevenue', 'totalCogs', 'grossProfit', 'totalOverhead', 'damagedStockLoss', 'netProfit', 'collected', 'due'];
        $out = [];

        foreach ($keys as $key) {
            $prev = (float) $previous[$key];
            $curr = (float) $current[$key];
            // abs() so a loss shrinking from -1000 to -500 shows as an improvement (+50%).
            $out[$key] = $prev == 0.0 ? null : round((($curr - $prev) / abs($prev)) * 100, 1);
        }

        return $out;
    }

    /**
     * Twelve calendar months ending with the month of $end, oldest first.
     */
    public function monthly(int $dokanId, string $end): array
    {
        $last = Carbon::parse($end)->startOfMonth();
        $first = $last->copy()->subMonthsNoOverflow(11);
        $rangeStart = $first->toDateString();
        $rangeEnd = $last->copy()->endOfMonth()->toDateString();

        $key = fn ($date) => Carbon::parse($date)->format('Y-m');
        $sales = $this->sales($dokanId, $rangeStart, $rangeEnd)->groupBy(fn ($s) => $key($s->sale_date));
        $overheads = $this->overheads($dokanId, $rangeStart, $rangeEnd)->groupBy(fn ($o) => $key($o->cost_date));
        $losses = $this->stockLosses($dokanId, $rangeStart, $rangeEnd)->groupBy(fn ($l) => $key($l->adjustment_date));

        $months = [];
        for ($m = $first->copy(); $m->lte($last); $m->addMonthNoOverflow()) {
            $k = $m->format('Y-m');
            $months[] = [
                'month' => $k,
                'label' => $m->format('M Y'),
                'start_date' => $m->copy()->startOfMonth()->toDateString(),
                'end_date' => $m->copy()->endOfMonth()->toDateString(),
            ] + $this->summarize(
                $sales->get($k, collect()),
                $overheads->get($k, collect()),
                $losses->get($k, collect()),
            );
        }

        return $months;
    }

    /** Per-product profitability, most profitable first. */
    public function productPerformance(Collection $sales): Collection
    {
        return $sales->groupBy('product_id')->map(function ($group) {
            $first = $group->first();
            $packetSize = (int) ($first->packet_size ?? ($first->product ? $first->product->packet_size : 1));
            if ($packetSize <= 0) {
                $packetSize = 1;
            }
            $packetsSold = $group->sum('qty');
            $revenue = $group->sum(fn ($s) => $s->total_amount);
            $cost = $group->sum(fn ($s) => $s->qty * $s->cost_rate);
            $profit = $revenue - $cost;
            $description = $first->product ? $first->product->description : null;

            return [
                'product_name' => $first->product ? $first->product->name : 'Unknown Product',
                'size' => $first->product?->variant_label,
                'product_description' => $description,
                'description' => $description,
                'packet_size' => $packetSize,
                'unit' => $first->unit ?? 'pcs',
                'packets_sold' => $packetsSold,
                'total_pieces' => $packetsSold * $packetSize,
                'revenue' => round($revenue, 2),
                'cost' => round($cost, 2),
                'profit' => round($profit, 2),
                'margin' => $this->percent($profit, $revenue),
            ];
        })->sortByDesc('profit')->values();
    }

    private function percent(float $part, float $whole): float
    {
        return $whole > 0 ? round(($part / $whole) * 100, 2) : 0;
    }
}
