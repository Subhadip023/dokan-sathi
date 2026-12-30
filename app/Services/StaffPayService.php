<?php

namespace App\Services;

use App\Models\Dokan;
use App\Models\OverheadCost;
use App\Models\Sale;
use App\Models\StaffPayment;
use App\Models\StaffPayRate;
use App\Models\User;
use App\Support\PaidBy;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monthly salary & commission statement, and recording payments.
 *
 * Every payment also creates an overhead cost, so the P&L includes staff cost
 * automatically. An advance is cash already paid for the month, so it is
 * deducted from that month's balance (no double counting when the rest is paid).
 */
class StaffPayService
{
    /** Staff of a dokan: its employees plus the owner. */
    public function staffOf(Dokan $dokan): Collection
    {
        return User::where('dokan_id', $dokan->id)
            ->orWhere('id', $dokan->owner_id)
            ->orderBy('role')
            ->orderBy('name')
            ->get();
    }

    /**
     * Who gets credit for a sale. NULL means the owner (a sale with no "Sold by" is the owner's sale).
     * - Employees are always credited themselves, whatever they send.
     * - The owner can credit any staff member (e.g. a helper who never logs in), or themselves (null).
     */
    public function resolveSeller(User $actor, Dokan $dokan, mixed $requested): ?int
    {
        if ($actor->isEmployee()) {
            return $actor->id;
        }
        if ($requested === null || $requested === '' || (int) $requested === (int) $dokan->owner_id) {
            return null; // the owner
        }

        $seller = User::find((int) $requested);
        if (! $seller || ! $this->belongsToDokan($seller, $dokan)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sold_by' => 'Choose a staff member of this store.']);
        }

        return $seller->id;
    }

    public function isOwnerOf(User $user, Dokan $dokan): bool
    {
        return (int) $user->id === (int) $dokan->owner_id;
    }

    /** Staff list for "Sold by" pickers; the owner is the empty option (NULL). */
    public function pickerOptions(Dokan $dokan): array
    {
        return $this->staffOf($dokan)
            ->reject(fn (User $u) => $this->isOwnerOf($u, $dokan))
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'earns_commission' => ($u->commission_type ?? User::COMMISSION_NONE) !== User::COMMISSION_NONE,
            ])->values()->all();
    }

    public function belongsToDokan(User $user, Dokan $dokan): bool
    {
        return (int) $user->dokan_id === (int) $dokan->id || (int) $user->id === (int) $dokan->owner_id;
    }

    /** Pay that applied to a person in a month. */
    private function rateFor(User $u, string $month): array
    {
        $rates = $u->payRates;
        // Months before the first row use the first row ("Pay from" decides if anything is owed).
        $source = $rates->where('from_month', '<=', $month)->last() ?? $rates->first() ?? $u;

        return $this->payOf($source);
    }

    private function payOf(User|StaffPayRate $source): array
    {
        return [
            'salary_type' => $source->salary_type ?? User::SALARY_NONE,
            'salary_amount' => (float) $source->salary_amount,
            'commission_type' => $source->commission_type ?? User::COMMISSION_NONE,
            'commission_rate' => (float) $source->commission_rate,
            'commission_scope' => $source->commission_scope ?? User::SCOPE_OWN,
        ];
    }

    /**
     * Set a person's pay from $fromMonth onwards. Earlier months keep the pay they had.
     * $attributes are the user fields to save, pay fields included.
     */
    public function changePay(User $u, array $attributes, string $fromMonth): void
    {
        DB::transaction(function () use ($u, $attributes, $fromMonth) {
            $u->load('payRates');
            $old = $this->payOf($u);
            $oldThen = $this->rateFor($u, $fromMonth);
            $hasLaterRates = $u->payRates->where('from_month', '>', $fromMonth)->isNotEmpty();

            $u->update($attributes);
            $new = $this->payOf($u);

            if ($new === $oldThen && ! $hasLaterRates) {
                return;
            }
            if ($u->payRates->isEmpty()) {
                if ($old['salary_type'] === User::SALARY_NONE && $old['commission_type'] === User::COMMISSION_NONE) {
                    return; // first time pay is set: there is no earlier pay to remember
                }
                $u->payRates()->create(['from_month' => $u->getOriginal('pay_start_month') ?? '2000-01'] + $old);
            }

            $u->payRates()->where('from_month', '>=', $fromMonth)->delete();
            $u->payRates()->create(['from_month' => $fromMonth] + $new);
            $u->unsetRelation('payRates');
        });
    }

    /**
     * Earned / paid / balance for one person in one month.
     * Salary and commission only count from the person's "Pay from" month.
     */
    private function monthFigures(User $u, string $month, Collection $sales, Collection $payments): array
    {
        $rate = $this->rateFor($u, $month);
        $active = ! $u->pay_start_month || $month >= $u->pay_start_month;

        $revenue = $sales->sum(fn (Sale $s) => $s->total_amount);
        $profit = $sales->sum(fn (Sale $s) => $s->profit);
        $base = match ($rate['commission_type']) {
            User::COMMISSION_PROFIT => max(0, $profit),
            User::COMMISSION_SALES => max(0, $revenue),
            default => 0,
        };
        $commissionDue = $active ? round($base * $rate['commission_rate'] / 100, 2) : 0.0;

        // Daily wage depends on days worked, which the app doesn't track: entered when paying.
        $salaryDue = ($active && $rate['salary_type'] === User::SALARY_MONTHLY) ? round($rate['salary_amount'], 2) : null;

        $sum = fn (string $type) => round((float) $payments->where('type', $type)->sum('amount'), 2);
        $salaryPaid = $sum(StaffPayment::TYPE_SALARY);
        $commissionPaid = $sum(StaffPayment::TYPE_COMMISSION);
        $advance = $sum(StaffPayment::TYPE_ADVANCE);
        $bonus = $sum(StaffPayment::TYPE_BONUS);

        // What this person costs the shop this month: salary earned + commission + bonus.
        // An advance is part of the salary, not extra. Daily wage: what was paid is what was earned.
        $salaryEarned = $salaryDue ?? $salaryPaid;
        $salaryLeft = $salaryDue === null ? 0 : $salaryDue - $salaryPaid;

        return [
            'revenue' => $revenue,
            'profit' => $profit,
            'salary_due' => $salaryDue,
            'commission_due' => $commissionDue,
            'salary_paid' => $salaryPaid,
            'commission_paid' => $commissionPaid,
            'advance' => $advance,
            'bonus' => $bonus,
            'salary_earned' => round($salaryEarned, 2),
            'total_cost' => round($salaryEarned + $commissionDue + $bonus, 2),
            // Bonus is paid as it's given, so it never leaves a balance.
            'balance' => round($salaryLeft + ($commissionDue - $commissionPaid) - $advance, 2),
        ];
    }

    /**
     * @param  string  $month  "Y-m"
     */
    public function statement(Dokan $dokan, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $staff = $this->staffOf($dokan)->load('payRates');

        // Earliest month any unpaid balance can come from.
        $firstMonth = $staff->pluck('pay_start_month')->filter()->min() ?? $month;
        $rangeStart = Carbon::createFromFormat('Y-m-d', min($firstMonth, $month).'-01')->startOfMonth();

        // A sale with no "Sold by" is the owner's own sale.
        $sellerOf = fn (Sale $s) => $s->sold_by ?? $dokan->owner_id;
        $monthOf = fn ($date) => Carbon::parse($date)->format('Y-m');

        $allSales = Sale::where('dokan_id', $dokan->id)
            ->whereBetween('sale_date', [$rangeStart->toDateString(), $end->toDateString()])
            ->get();
        $allPayments = StaffPayment::with('user:id,name')
            ->where('dokan_id', $dokan->id)
            ->where('period', '<=', $month)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        $payments = $allPayments->where('period', $month)->values();

        $shopSalesByMonth = $allSales->groupBy(fn (Sale $s) => $monthOf($s->sale_date));

        $rows = $staff->map(function (User $u) use ($dokan, $month, $shopSalesByMonth, $allPayments, $sellerOf) {
            // Sales the person's commission counts in a month: their own, or the whole shop's.
            $salesIn = function (string $m) use ($u, $shopSalesByMonth, $sellerOf) {
                $sales = $shopSalesByMonth->get($m, collect());

                return $this->rateFor($u, $m)['commission_scope'] === User::SCOPE_ALL
                    ? $sales
                    : $sales->filter(fn (Sale $s) => (int) $sellerOf($s) === (int) $u->id);
            };
            $myPayments = $allPayments->where('user_id', $u->id);
            $paymentsByMonth = $myPayments->groupBy('period');

            $now = $this->monthFigures($u, $month, $salesIn($month), $paymentsByMonth->get($month, collect()));

            // Unpaid balance from earlier months (from "Pay from" onwards), carried forward.
            $previous = 0.0;
            if ($u->pay_start_month && $u->pay_start_month < $month) {
                for ($m = Carbon::createFromFormat('Y-m-d', $u->pay_start_month.'-01'); $m->format('Y-m') < $month; $m->addMonthNoOverflow()) {
                    $k = $m->format('Y-m');
                    $previous += $this->monthFigures($u, $k, $salesIn($k), $paymentsByMonth->get($k, collect()))['balance'];
                }
            }
            // Payments recorded against months before "Pay from" still reduce what is owed.
            if ($u->pay_start_month) {
                $previous -= (float) $myPayments
                    ->filter(fn ($p) => $p->period < $u->pay_start_month && $p->type !== StaffPayment::TYPE_BONUS)
                    ->sum('amount');
            }
            $previous = round($previous, 2);

            $mine = $salesIn($month);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'phone' => $u->phone,
                'is_owner' => (int) $u->id === (int) $dokan->owner_id,
                ...$this->rateFor($u, $month),
                'pay_start_month' => $u->pay_start_month,
                'sales_count' => $mine->count(),
                'sales_revenue' => round($now['revenue'], 2),
                'sales_profit' => round($now['profit'], 2),
                'salary_due' => $now['salary_due'],
                'commission_due' => $now['commission_due'],
                'salary_paid' => $now['salary_paid'],
                'commission_paid' => $now['commission_paid'],
                'advance' => $now['advance'],
                'bonus' => $now['bonus'],
                'total_paid' => round($now['salary_paid'] + $now['commission_paid'] + $now['advance'] + $now['bonus'], 2),
                'salary_earned' => $now['salary_earned'],
                'total_cost' => $now['total_cost'],
                'month_balance' => $now['balance'],
                'previous_balance' => $previous,
                // What is still owed in total: this month plus anything unpaid from earlier months.
                'balance' => round($now['balance'] + $previous, 2),
            ];
        })
            // Hide the owner unless they have pay set up, were paid this month or are still owed.
            ->filter(fn ($r) => ! $r['is_owner'] || $r['salary_type'] !== 'none' || $r['commission_type'] !== 'none' || $r['total_paid'] > 0 || $r['balance'] != 0)
            ->values();

        return [
            'month' => $month,
            'label' => $start->format('F Y'),
            'rows' => $rows,
            'payments' => $payments->map(fn (StaffPayment $p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                'staff_name' => $p->user?->name ?? 'Removed staff',
                'type' => $p->type,
                'type_label' => StaffPayment::typeLabel($p->type),
                'payment_date' => $p->payment_date->toDateString(),
                'amount' => $p->amount,
                'note' => $p->note,
            ])->values(),
            'totals' => [
                'salary_due' => round($rows->sum(fn ($r) => $r['salary_due'] ?? 0), 2),
                'commission_due' => round($rows->sum('commission_due'), 2),
                'total_paid' => round($rows->sum('total_paid'), 2),
                'total_cost' => round($rows->sum('total_cost'), 2),
                'previous_balance' => round($rows->sum('previous_balance'), 2),
                'balance' => round($rows->sum('balance'), 2),
            ],
        ];
    }

    /** Record a payment and its matching overhead cost in one transaction. */
    public function pay(Dokan $dokan, User $staff, array $data): StaffPayment
    {
        return DB::transaction(function () use ($dokan, $staff, $data) {
            $periodLabel = Carbon::createFromFormat('Y-m-d', $data['period'].'-01')->format('M Y');
            $description = 'Staff '.strtolower(StaffPayment::typeLabel($data['type'])).': '.$staff->name.' ('.$periodLabel.')';
            if (! empty($data['note'])) {
                $description .= ' - '.$data['note'];
            }

            $overhead = OverheadCost::create([
                'dokan_id' => $dokan->id,
                'cost_date' => $data['payment_date'],
                'description' => mb_substr($description, 0, 255),
                'amount' => $data['amount'],
                'paid_by' => $data['paid_by'] ?? PaidBy::CASH,
            ]);

            return StaffPayment::create([
                'dokan_id' => $dokan->id,
                'user_id' => $staff->id,
                'type' => $data['type'],
                'period' => $data['period'],
                'payment_date' => $data['payment_date'],
                'amount' => $data['amount'],
                'note' => $data['note'] ?? null,
                'overhead_cost_id' => $overhead->id,
            ]);
        });
    }

    /** Delete a payment together with its overhead cost. */
    public function deletePayment(StaffPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            if ($payment->overhead_cost_id) {
                OverheadCost::whereKey($payment->overhead_cost_id)->delete(); // cascades to the payment
            }
            $payment->delete();
        });
    }
}
