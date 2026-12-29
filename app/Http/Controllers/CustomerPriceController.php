<?php

namespace App\Http\Controllers;

use App\Models\Coustomer;
use App\Models\CustomerPrice;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Fixed prices per customer. Owner only: the page shows cost prices. */
class CustomerPriceController extends Controller
{
    public function edit(Request $request, Coustomer $coustomer): Response
    {
        $this->authorizeOwner($request, $coustomer);

        return Inertia::render('coustomer/prices', [
            'customer' => $coustomer->load(['group', 'prices'])
                ->only(['id', 'name', 'shop_name', 'group', 'prices']),
            // Inactive products stay listed while they have a price, so it can still be removed.
            'products' => Product::where('dokan_id', $coustomer->dokan_id)
                ->where(fn ($q) => $q->where('is_active', true)
                    ->orWhereIn('id', $coustomer->prices->pluck('product_id')))
                ->orderBy('name')
                ->get(['id', 'product_family_id', 'name', 'variant_label', 'description', 'unit', 'packet_size', 'is_active', 'cost_rate', 'selling_rate']),
        ]);
    }

    /** Saves only the products sent; an empty price removes the fixed price. */
    public function update(Request $request, Coustomer $coustomer)
    {
        $this->authorizeOwner($request, $coustomer);

        $validated = $request->validate([
            'prices' => 'required|array',
            'prices.*.product_id' => [
                'required',
                'distinct',
                Rule::exists('products', 'id')->where('dokan_id', $coustomer->dokan_id),
            ],
            'prices.*.price' => 'nullable|numeric|min:0.01|max:99999999.99',
        ], [
            'prices.*.price.min' => 'A fixed price must be more than ₹0. Leave it empty to remove it.',
        ]);

        DB::transaction(function () use ($validated, $coustomer) {
            foreach ($validated['prices'] as $row) {
                if (($row['price'] ?? null) === null) {
                    $coustomer->prices()->where('product_id', $row['product_id'])->delete();
                } else {
                    CustomerPrice::updateOrCreate(
                        ['customer_id' => $coustomer->id, 'product_id' => $row['product_id']],
                        ['price' => $row['price']],
                    );
                }
            }
        });

        return redirect()->back()->with('success', "Fixed prices saved for {$coustomer->name}.");
    }

    private function authorizeOwner(Request $request, Coustomer $coustomer): void
    {
        abort_unless($request->user()->isOwner(), 403, 'Only the store owner can manage fixed prices.');
        abort_unless((int) $coustomer->dokan_id === (int) $request->user()->currentDokan()?->id, 403);
    }
}
