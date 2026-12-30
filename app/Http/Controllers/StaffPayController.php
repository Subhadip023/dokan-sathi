<?php

namespace App\Http\Controllers;

use App\Models\StaffPayment;
use App\Models\User;
use App\Services\StaffPayService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Salary & commission: monthly statement per staff member and recording payments.
 * Owners only.
 */
class StaffPayController extends Controller
{
    public function __construct(private StaffPayService $pay)
    {
    }

    private function ownerDokan(Request $request)
    {
        $user = $request->user();
        if (! $user->isOwner()) {
            abort(403, 'Only store owners can manage staff pay.');
        }

        return $user->currentDokan() ?? abort(404, 'No store found.');
    }

    public function index(Request $request)
    {
        $dokan = $this->ownerDokan($request);

        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $validated['month'] ?? Carbon::now()->format('Y-m');

        return Inertia::render('staff/pay', [
            'statement' => $this->pay->statement($dokan, $month),
            'paymentTypes' => collect(StaffPayment::TYPES)->map(fn ($t) => ['value' => $t, 'label' => StaffPayment::typeLabel($t)]),
        ]);
    }

    public function store(Request $request)
    {
        $dokan = $this->ownerDokan($request);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', Rule::in(StaffPayment::TYPES)],
            'period' => ['required', 'date_format:Y-m'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:150'],
            'paid_by' => \App\Support\PaidBy::RULE,
        ]);

        $staff = User::findOrFail($data['user_id']);
        if (! $this->pay->belongsToDokan($staff, $dokan)) {
            abort(403, 'This person is not staff of your store.');
        }

        $payment = $this->pay->pay($dokan, $staff, $data);

        return redirect()->back()->with('success', StaffPayment::typeLabel($payment->type).' of ₹'.number_format($payment->amount, 2).' paid to '.$staff->name.' and added to overheads.');
    }

    public function destroy(Request $request, StaffPayment $staffPayment)
    {
        $dokan = $this->ownerDokan($request);
        if ((int) $staffPayment->dokan_id !== (int) $dokan->id) {
            abort(403, 'Unauthorized action.');
        }

        $this->pay->deletePayment($staffPayment);

        return redirect()->back()->with('success', 'Payment deleted and removed from overheads.');
    }
}
