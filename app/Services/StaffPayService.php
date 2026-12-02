<?php

namespace App\Services;

use App\Models\Dokan;
use App\Models\OverheadCost;
use App\Models\Sale;
use App\Models\StaffPayment;
use App\Models\User;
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

    /**
     * Earned / paid / balance for one person in one month.
     * Salary and commission only count from the person's "Pay from" month.
     */
    private function monthFigures(User $u, string $month, Collection $sales, Collection $payments): array
    {
        $active = ! $u->pay_start_month || $month >= $u->pay_start_month;

        $revenue = $sales->sum(fn (Sale $s) => $s->total_amount);
        $profit = $sales->sum(fn (Sale $s) => $s->profit);
        $base = match ($u->commission_type) {
            User::COMMISSION_PROFIT => max(0, $profit),
            User::COMMISSION_SALES => max(0, $revenue),
            default => 0,
        };
        $commissionDue = $active ? round($base * ((float) $u->commission_rate) / 100, 2) : 0.0;

        // Daily wage depends on days worked, which the app doesn't track: entered when paying.
        $salaryDue = ($active && $u->salary_type === User::SALARY_MONTHLY) ? round((float) $u->salary_amount, 2) : null;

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
        $staff = $this->staffOf($dokan);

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

        $rows = $staff->map(function (User $u) use ($dokan, $month, $allSales, $allPayments, $sellerOf, $monthOf) {
            $mySales = $allSales->filter(fn (Sale $s) => (int) $sellerOf($s) === (int) $u->id);
            $myPayments = $allPayments->where('user_id', $u->id);
            $salesByMonth = $mySales->groupBy(fn (Sale $s) => $monthOf($s->sale_date));
            $paymentsByMonth = $myPayments->groupBy('period');

            $now = $this->monthFigures($u, $month, $salesByMonth->get($month, collect()), $paymentsByMonth->get($month, collect()));

            // Unpaid balance from earlier months (from "Pay from" onwards), carried forward.
            $previous = 0.0;
            if ($u->pay_start_month && $u->pay_start_month < $month) {
                for ($m = Carbon::createFromFormat('Y-m-d', $u->pay_start_month.'-01'); $m->format('Y-m') < $month; $m->addMonthNoOverflow()) {
                    $k = $m->format('Y-m');
                    $previous += $this->monthFigures($u, $k, $salesByMonth->get($k, collect()), $paymentsByMonth->get($k, collect()))['balance'];
                }
            }
            // Payments recorded against months before "Pay from" still reduce what is owed.
            if ($u->pay_start_month) {
                $previous -= (float) $myPayments
                    ->filter(fn ($p) => $p->period < $u->pay_start_month && $p->type !== StaffPayment::TYPE_BONUS)
                    ->sum('amount');
            }
            $previous = round($previous, 2);

            $mine = $salesByMonth->get($month, collect());

            return [
                'id' => $u->id,
                'name' => $u->name,
                'phone' => $u->phone,
                'is_owner' => (int) $u->id === (int) $dokan->owner_id,
                'salary_type' => $u->salary_type ?? User::SALARY_NONE,
                'salary_amount' => (float) $u->salary_amount,
                'commission_type' => $u->commission_type ?? User::COMMISSION_NONE,
                'commission_rate' => (float) $u->commission_rate,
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
            // Hide the owner unless they have pay set up or were paid this month.
            ->filter(fn ($r) => ! $r['is_owner'] || $r['salary_type'] !== 'none' || $r['commission_type'] !== 'none' || $r['total_paid'] > 0)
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
