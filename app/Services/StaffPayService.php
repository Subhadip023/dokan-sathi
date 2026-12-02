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
     * @param  string  $month  "Y-m"
     */
    public function statement(Dokan $dokan, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // A sale with no "Sold by" is the owner's own sale.
        $sales = Sale::where('dokan_id', $dokan->id)
            ->whereBetween('sale_date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->groupBy(fn (Sale $s) => $s->sold_by ?? $dokan->owner_id);

        $payments = StaffPayment::with('user:id,name')
            ->where('dokan_id', $dokan->id)
            ->where('period', $month)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();
        $paymentsByUser = $payments->groupBy('user_id');

        $rows = $this->staffOf($dokan)->map(function (User $u) use ($sales, $paymentsByUser, $dokan) {
            $mine = $sales->get($u->id, collect());
            $revenue = $mine->sum(fn (Sale $s) => $s->total_amount);
            $profit = $mine->sum(fn (Sale $s) => $s->profit);

            $base = match ($u->commission_type) {
                User::COMMISSION_PROFIT => max(0, $profit),
                User::COMMISSION_SALES => max(0, $revenue),
                default => 0,
            };
            $commissionDue = round($base * ((float) $u->commission_rate) / 100, 2);

            // Daily wage depends on days worked, which the app doesn't track: entered when paying.
            $salaryDue = $u->salary_type === User::SALARY_MONTHLY ? round((float) $u->salary_amount, 2) : null;

            $paid = $paymentsByUser->get($u->id, collect());
            $sum = fn (string $type) => round((float) $paid->where('type', $type)->sum('amount'), 2);
            $salaryPaid = $sum(StaffPayment::TYPE_SALARY);
            $commissionPaid = $sum(StaffPayment::TYPE_COMMISSION);
            $advance = $sum(StaffPayment::TYPE_ADVANCE);
            $bonus = $sum(StaffPayment::TYPE_BONUS);

            $salaryLeft = $salaryDue === null ? 0 : $salaryDue - $salaryPaid;

            // What this person costs the shop this month: salary earned + commission + bonus.
            // An advance is part of the salary, not extra. Daily wage: what was paid is what was earned.
            $salaryEarned = $salaryDue ?? $salaryPaid;
            $totalCost = round($salaryEarned + $commissionDue + $bonus, 2);
            $balance = round($salaryLeft + ($commissionDue - $commissionPaid) - $advance, 2);

            return [
                'id' => $u->id,
                'name' => $u->name,
                'phone' => $u->phone,
                'is_owner' => (int) $u->id === (int) $dokan->owner_id,
                'salary_type' => $u->salary_type ?? User::SALARY_NONE,
                'salary_amount' => (float) $u->salary_amount,
                'commission_type' => $u->commission_type ?? User::COMMISSION_NONE,
                'commission_rate' => (float) $u->commission_rate,
                'sales_count' => $mine->count(),
                'sales_revenue' => round($revenue, 2),
                'sales_profit' => round($profit, 2),
                'salary_due' => $salaryDue,
                'commission_due' => $commissionDue,
                'salary_paid' => $salaryPaid,
                'commission_paid' => $commissionPaid,
                'advance' => $advance,
                'bonus' => $bonus,
                'total_paid' => round($salaryPaid + $commissionPaid + $advance + $bonus, 2),
                'salary_earned' => round($salaryEarned, 2),
                'total_cost' => $totalCost,
                'balance' => $balance,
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
