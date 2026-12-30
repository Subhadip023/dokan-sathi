<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\StaffPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class StaffController extends Controller
{
    /**
     * Display a listing of staff members for the current Dokan.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user->isOwner()) {
            abort(403, 'Only store owners can manage store staff.');
        }

        $dokan = $user->currentDokan();
        if (!$dokan) {
            abort(404, 'No store found.');
        }

        $staff = User::where('dokan_id', $dokan->id)
            ->orWhere('id', $dokan->owner_id)
            ->orderBy('role', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        return Inertia::render('staff/index', [
            'staff' => $staff,
            'dokan' => $dokan,
            'currentMonth' => now()->format('Y-m'),
        ]);
    }

    /**
     * Store a newly created staff member in storage.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user->isOwner()) {
            abort(403, 'Only store owners can add staff members.');
        }

        $dokan = $user->currentDokan();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:8',
            'role' => ['required', 'integer', Rule::in([User::ROLE_ADMIN, User::ROLE_EMPLOYEE])],
        ] + $this->payRules());

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'dokan_id' => $dokan->id,
        ] + $this->payData($validated));

        return redirect()->back()->with('success', 'Staff member added successfully!');
    }

    /**
     * Update the specified staff member in storage.
     */
    public function update(Request $request, User $staff, StaffPayService $staffPay)
    {
        $user = $request->user();
        if (!$user->isOwner()) {
            abort(403, 'Only store owners can modify staff details.');
        }

        $dokan = $user->currentDokan();
        if ($staff->dokan_id !== $dokan->id && $staff->id !== $dokan->owner_id) {
            abort(403, 'Unauthorized staff modification.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($staff->id)],
            'phone' => 'nullable|string|max:20',
            'password' => 'nullable|string|min:8',
            'role' => ['required', 'integer', Rule::in([User::ROLE_ADMIN, User::ROLE_EMPLOYEE])],
        ] + $this->payRules());

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'role' => $validated['role'],
        ] + $this->payData($validated, $staff);

        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        // Only the store owner and partners (co-owner role) can earn on the whole shop's sales.
        $isPartner = $staffPay->isOwnerOf($staff, $dokan) || (int) $validated['role'] === User::ROLE_ADMIN;
        if (! $isPartner) {
            $updateData['commission_scope'] = User::SCOPE_OWN;
        } elseif (isset($validated['commission_scope'])) {
            $updateData['commission_scope'] = $validated['commission_scope'];
        }

        $staffPay->changePay($staff, $updateData, $validated['pay_change_month'] ?? now()->format('Y-m'));

        return redirect()->back()->with('success', 'Staff member updated successfully!');
    }

    /** Salary & commission settings; all optional so older forms keep working. */
    private function payRules(): array
    {
        return [
            'salary_type' => ['nullable', Rule::in(User::SALARY_TYPES)],
            'salary_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'commission_type' => ['nullable', Rule::in(User::COMMISSION_TYPES)],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'commission_scope' => ['nullable', Rule::in(User::COMMISSION_SCOPES)],
            'pay_start_month' => ['nullable', 'date_format:Y-m'],
            // Month a change of pay applies from; earlier months keep the old pay.
            'pay_change_month' => ['nullable', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
        ];
    }

    /**
     * Only the pay fields that were sent; an amount/rate is cleared when its type is "none".
     * "Pay from" defaults to this month the first time pay is set up.
     */
    private function payData(array $validated, ?User $existing = null): array
    {
        $data = [];
        if (! empty($validated['pay_start_month'])) {
            $data['pay_start_month'] = $validated['pay_start_month'];
        }
        if (array_key_exists('salary_type', $validated) && $validated['salary_type'] !== null) {
            $data['salary_type'] = $validated['salary_type'];
            $data['salary_amount'] = $validated['salary_type'] === User::SALARY_NONE ? 0 : (float) ($validated['salary_amount'] ?? 0);
        }
        if (array_key_exists('commission_type', $validated) && $validated['commission_type'] !== null) {
            $data['commission_type'] = $validated['commission_type'];
            $data['commission_rate'] = $validated['commission_type'] === User::COMMISSION_NONE ? 0 : (float) ($validated['commission_rate'] ?? 0);
        }

        $paySet = ($data['salary_type'] ?? $existing?->salary_type ?? User::SALARY_NONE) !== User::SALARY_NONE
            || ($data['commission_type'] ?? $existing?->commission_type ?? User::COMMISSION_NONE) !== User::COMMISSION_NONE;
        if ($paySet && empty($data['pay_start_month']) && empty($existing?->pay_start_month)) {
            $data['pay_start_month'] = now()->format('Y-m');
        }

        return $data;
    }

    /**
     * Remove the specified staff member from storage.
     */
    public function destroy(Request $request, User $staff)
    {
        $user = $request->user();
        if (!$user->isOwner()) {
            abort(403, 'Only store owners can remove staff members.');
        }

        $dokan = $user->currentDokan();

        if ($staff->id === $dokan->owner_id || $staff->id === $user->id) {
            return redirect()->back()->with('error', 'The primary store owner account cannot be deleted.');
        }

        if ($staff->dokan_id !== $dokan->id) {
            abort(403, 'Unauthorized action.');
        }

        $staff->delete();

        return redirect()->back()->with('success', 'Staff member removed successfully!');
    }
}
