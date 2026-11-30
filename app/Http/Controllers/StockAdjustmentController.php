<?php

namespace App\Http\Controllers;

use App\Models\StockAdjustment;
use App\Models\Product;
use App\Models\OverheadCost;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class StockAdjustmentController extends Controller
{
    /**
     * Display a listing of the stock adjustments / damage and shop use logs.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $dokan = $user->currentDokan();
        if (!$dokan) {
            abort(404, 'No store found.');
        }

        $dokanId = $dokan->id;
        $isEmployee = $user->isEmployee();

        $query = StockAdjustment::with(['product', 'user'])
            ->where('dokan_id', $dokanId);

        // Filter by Type
        if ($type = $request->input('type')) {
            if ($type !== 'all') {
                $query->where('type', $type);
            }
        }

        // Filter by Specific Product
        if ($productId = $request->input('product_id')) {
            $query->where('product_id', $productId);
        }

        // Filter by Date Period
        $period = $request->input('period', 'all');
        $filterDateRange = null;

        if ($period === 'today') {
            $today = Carbon::today()->toDateString();
            $query->where('adjustment_date', $today);
            $filterDateRange = Carbon::today()->format('d M Y');
        } elseif ($period === 'this_week') {
            $wStart = Carbon::now()->startOfWeek()->toDateString();
            $wEnd = Carbon::now()->endOfWeek()->toDateString();
            $query->whereBetween('adjustment_date', [$wStart, $wEnd]);
            $filterDateRange = Carbon::parse($wStart)->format('d M') . ' - ' . Carbon::parse($wEnd)->format('d M Y');
        } elseif ($period === 'this_month') {
            $mStart = Carbon::now()->startOfMonth()->toDateString();
            $mEnd = Carbon::now()->endOfMonth()->toDateString();
            $query->whereBetween('adjustment_date', [$mStart, $mEnd]);
            $filterDateRange = Carbon::parse($mStart)->format('d M') . ' - ' . Carbon::parse($mEnd)->format('d M Y');
        } elseif ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('adjustment_date', [$request->input('start_date'), $request->input('end_date')]);
            $filterDateRange = Carbon::parse($request->input('start_date'))->format('d M Y') . ' - ' . Carbon::parse($request->input('end_date'))->format('d M Y');
        }

        // Filter by Search (Product name or Note)
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('product', function ($pq) use ($search) {
                    $pq->where('name', 'like', "%{$search}%");
                })->orWhere('note', 'like', "%{$search}%");
            });
        }

        $adjustments = $query->latest('adjustment_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        // Calculate Overview Summary
        $allAdjustments = StockAdjustment::where('dokan_id', $dokanId)->get();
        $totalDamageLoss = $allAdjustments->whereIn('type', ['damage', 'expired', 'lost'])->sum('total_cost');
        $totalShopUseCost = $allAdjustments->where('type', 'shop_use')->sum('total_cost');
        // Packet counts only; kg/litre amounts can't be added to packets (their cost is still in the ₹ totals).
        $countedAdjustments = $allAdjustments->where('unit', Product::UNIT_PIECES);
        $totalRestockedPackets = $countedAdjustments->where('type', 'return_restock')->sum('quantity');
        $totalAdjustedPackets = $countedAdjustments->whereIn('type', ['damage', 'expired', 'shop_use', 'lost'])->sum('quantity');

        if ($isEmployee) {
            $adjustments->getCollection()->transform(function ($item) {
                unset($item->cost_rate, $item->total_cost);
                return $item;
            });
        }

        $products = Product::where('dokan_id', $dokanId)
            ->with('family:id,name')
            ->orderBy('name', 'asc')
            ->get(['id', 'product_family_id', 'name', 'variant_label', 'unit', 'is_active', 'description', 'purchased_packets', 'packet_size', 'cost_rate', 'selling_rate']);

        return Inertia::render('stock-adjustment/index', [
            'adjustments' => $adjustments,
            'products' => $products,
            'summary' => [
                'totalRecords' => $allAdjustments->count(),
                'totalDamageLoss' => $isEmployee ? null : round($totalDamageLoss, 2),
                'totalShopUseCost' => $isEmployee ? null : round($totalShopUseCost, 2),
                'totalRestockedPackets' => round((float) $totalRestockedPackets, 3),
                'totalAdjustedPackets' => round((float) $totalAdjustedPackets, 3),
            ],
            'filters' => array_merge($request->only(['search', 'type', 'product_id', 'period', 'start_date', 'end_date']), [
                'period' => $period,
                'type' => $request->input('type', 'all'),
                'dateRange' => $filterDateRange,
            ]),
        ]);
    }

    /**
     * Store a newly created stock adjustment / damage / shop use record.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $dokan = $user->currentDokan();
        if (!$dokan) {
            abort(404, 'No store found.');
        }

        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:damage,expired,shop_use,lost,return_restock',
            // Whole-number vs decimal is checked against the product's unit below.
            'quantity' => 'required|numeric|min:0.001',
            'adjustment_date' => 'required|date',
            'note' => 'nullable|string|max:1000',
            'create_overhead_expense' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($validated, $user, $dokan) {
            $product = Product::where('dokan_id', $dokan->id)
                ->lockForUpdate()
                ->findOrFail($validated['product_id']);

            if (! Product::isValidQuantityFor($product->unit, $validated['quantity'])) {
                throw ValidationException::withMessages([
                    'quantity' => $product->isLoose()
                        ? 'Use at most 3 decimal places.'
                        : 'This product is counted in pieces, so the quantity must be a whole number.',
                ]);
            }

            $quantity = (float) $validated['quantity'];
            $unitLabel = $product->isLoose()
                ? $product->unit
                : ($quantity > 1 ? 'pkts' : 'pkt');
            $costRate = (float) $product->cost_rate;
            $sellingRate = (float) $product->selling_rate;
            $packetSize = (int) $product->packet_size;
            $totalCost = round($costRate * $quantity, 2);

            $overheadCostId = null;

            // If shop_use and user requested overhead expense creation
            if ($validated['type'] === 'shop_use' && !empty($validated['create_overhead_expense'])) {
                $overheadDescription = 'Shop Use: ' . $product->name . ' (' . $quantity . ' ' . $unitLabel . ')';
                if (!empty($validated['note'])) {
                    $overheadDescription .= ' - ' . $validated['note'];
                }

                $overhead = OverheadCost::create([
                    'dokan_id' => $dokan->id,
                    'cost_date' => $validated['adjustment_date'],
                    'description' => $overheadDescription,
                    'amount' => $totalCost,
                ]);

                $overheadCostId = $overhead->id;
            }

            // Adjust stock
            if (in_array($validated['type'], ['damage', 'expired', 'shop_use', 'lost'])) {
                $product->decrement('purchased_packets', $quantity);
            } elseif ($validated['type'] === 'return_restock') {
                $product->increment('purchased_packets', $quantity);
            }

            // Create Stock Adjustment record
            StockAdjustment::create([
                'dokan_id' => $dokan->id,
                'product_id' => $product->id,
                'user_id' => $user->id,
                'type' => $validated['type'],
                'quantity' => $quantity,
                'unit' => $product->unit,
                'packet_size' => $packetSize,
                'cost_rate' => $costRate,
                'selling_rate' => $sellingRate,
                'total_cost' => $totalCost,
                'adjustment_date' => $validated['adjustment_date'],
                'note' => $validated['note'] ?? null,
                'overhead_cost_id' => $overheadCostId,
            ]);
        });

        $typeLabel = StockAdjustment::getTypeLabel($validated['type']);
        return redirect()->back()->with('success', "{$typeLabel} note logged successfully.");
    }

    /**
     * Remove the specified stock adjustment and revert product stock.
     */
    public function destroy(Request $request, StockAdjustment $stockAdjustment)
    {
        $dokan = $request->user()->currentDokan();
        if (!$dokan || $stockAdjustment->dokan_id !== $dokan->id) {
            abort(403);
        }

        DB::transaction(function () use ($stockAdjustment, $dokan) {
            $product = Product::where('dokan_id', $dokan->id)
                ->lockForUpdate()
                ->find($stockAdjustment->product_id);

            if ($product) {
                // Revert stock adjustment
                if (in_array($stockAdjustment->type, ['damage', 'expired', 'shop_use', 'lost'])) {
                    $product->increment('purchased_packets', $stockAdjustment->quantity);
                } elseif ($stockAdjustment->type === 'return_restock') {
                    $product->decrement('purchased_packets', $stockAdjustment->quantity);
                }
            }

            // Delete associated overhead cost if existed
            if ($stockAdjustment->overhead_cost_id) {
                OverheadCost::where('id', $stockAdjustment->overhead_cost_id)
                    ->where('dokan_id', $dokan->id)
                    ->delete();
            }

            $stockAdjustment->delete();
        });

        return redirect()->back()->with('success', 'Adjustment entry reverted successfully.');
    }
}
