<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCoustomerRequest;
use App\Http\Requests\UpdateCoustomerRequest;
use App\Models\Coustomer;
use App\Models\CoustomerGroup;
use App\Models\CustomerPrice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CoustomerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isEmployee = $user->isEmployee();
        $dokan = $user->currentDokan();
        $dokanId = $dokan?->id;

        $coustomers = Coustomer::with(['addedBy:id,name', 'editedBy:id,name', 'group', 'sales'])
            ->where('dokan_id', $dokanId)
            ->when($request->input('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('shop_name', 'like', "%{$search}%");
                });
            })
            ->withCount('prices')
            ->oldest()
            ->paginate(15)
            ->withQueryString();

        $coustomers->getCollection()->transform(function ($customer) use ($isEmployee) {
            $sales = $customer->sales;
            $customer->total_sales_amount = round($sales->sum(fn($s) => $s->total_amount), 2);
            $customer->total_due_amount = round($sales->sum(fn($s) => ($s->payment_status === 'full_paid') ? 0 : (($s->payment_status === 'credit') ? $s->total_amount : ($s->due_amount ?? 0))), 2);
            $customer->total_profit = $isEmployee ? null : round($sales->sum(fn($s) => $s->profit), 2);
            unset($customer->sales);
            return $customer;
        });

        $groups = CoustomerGroup::where('dokan_id', $dokanId)->orderBy('name')->get();

        // Cost can rise after a price was fixed. Owner only: it reveals cost.
        $belowCost = $isEmployee ? [] : CustomerPrice::query()
            ->join('products', 'products.id', '=', 'customer_prices.product_id')
            ->join('coustomers', 'coustomers.id', '=', 'customer_prices.customer_id')
            ->where('coustomers.dokan_id', $dokanId)
            ->where('products.is_active', true)
            ->whereColumn('customer_prices.price', '<', 'products.cost_rate')
            ->orderBy('coustomers.name')
            ->get(['customer_prices.id', 'customer_id', 'coustomers.name as customer_name', 'products.name as product_name', 'price', 'products.cost_rate']);

        return Inertia::render('coustomer/index', [
            'belowCost' => $belowCost,
            'coustomers' => $coustomers,
            'groups' => $groups,
            'filters' => $request->only(['search']),
        ]);
    }

    /**
     * Contact-details page opened from the billing screen. The customer may be watching, so it
     * shows no profit, dues, group or prices (those stay on the Customers page).
     */
    public function create(): Response
    {
        return Inertia::render('coustomer/form', ['customer' => null]);
    }

    public function edit(Request $request, Coustomer $coustomer): Response
    {
        abort_unless((int) $coustomer->dokan_id === (int) $request->user()->currentDokan()?->id, 403);

        return Inertia::render('coustomer/form', [
            'customer' => $coustomer->only(['id', 'name', 'shop_name', 'phone', 'email']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCoustomerRequest $request)
    {
        $data = $request->validated();
        $data['added_by'] = $request->user()->id;
        $data['edited_by'] = $request->user()->id;

        $coustomer = Coustomer::create($data);

        return $this->redirectAfterSave($request, $coustomer)->with('success', 'Customer added successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCoustomerRequest $request, Coustomer $coustomer)
    {
        $dokan = $request->user()->currentDokan();
        if (!$dokan || $coustomer->dokan_id !== $dokan->id) {
            abort(403);
        }

        $data = $request->validated();
        $data['edited_by'] = $request->user()->id;

        $coustomer->update($data);

        return $this->redirectAfterSave($request, $coustomer)->with('success', 'Customer updated successfully.');
    }

    /** The contact-details page stays put; it must not land on the Customers page, which shows profit. */
    private function redirectAfterSave(Request $request, Coustomer $coustomer)
    {
        return $request->boolean('from_bill')
            ? redirect()->route('coustomers.edit', $coustomer)
            : redirect()->route('coustomers.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Coustomer $coustomer)
    {
        $dokan = $request->user()->currentDokan();
        if (!$dokan || $coustomer->dokan_id !== $dokan->id) {
            abort(403);
        }

        $coustomer->delete();

        return redirect()->route('coustomers.index')->with('success', 'Customer deleted successfully.');
    }
}
