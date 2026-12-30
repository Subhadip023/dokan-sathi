<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerOrderRequest;
use App\Models\Coustomer;
use App\Models\CustomerOrder;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleRecorder;
use App\Support\PaidBy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer orders (bookings). Booking never changes stock; delivering records a normal
 * sale invoice through SaleRecorder, so stock, prices, discounts and dues follow the
 * same rules as the sale screen.
 */
class CustomerOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $dokanId = $request->user()->currentDokan()?->id;
        $status = in_array($request->input('status'), ['pending', 'delivered', 'cancelled'], true)
            ? $request->input('status')
            : null;

        $orders = CustomerOrder::with(['customer:id,name,phone,shop_name', 'items.product:id,name,variant_label,unit'])
            ->where('dokan_id', $dokanId)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($request->input('search'), function ($q, $search) {
                $q->where(function ($q) use ($search) {
                    $q->where('order_number', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('shop_name', 'like', "%{$search}%"))
                        ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', "%{$search}%"));
                });
            })
            // Pending first, soonest delivery first.
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByRaw('delivery_date IS NULL')
            ->orderBy('delivery_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $orders->getCollection()->transform(fn (CustomerOrder $order) => [
            ...$order->only(['id', 'order_number', 'status', 'notes', 'advance_paid']),
            'order_date' => $order->order_date?->toDateString(),
            'delivery_date' => $order->delivery_date?->toDateString(),
            'delivered_at' => $order->delivered_at?->toDateTimeString(),
            'customer' => $order->customer,
            'total' => $order->total(),
            'balance' => max(0, round($order->total() - $order->advance_paid, 2)),
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'name' => $item->product?->name ?? 'Deleted product',
                'qty' => $item->qty,
                'unit' => $item->unit,
                'rate' => $item->rate,
                'discount' => $item->discount,
                'line_total' => $item->lineTotal(),
            ]),
            'sale_ids' => $order->status === CustomerOrder::STATUS_DELIVERED
                ? Sale::where('customer_order_id', $order->id)->pluck('id')
                : [],
        ]);

        $pending = CustomerOrder::with('items')->where('dokan_id', $dokanId)
            ->where('status', CustomerOrder::STATUS_PENDING)->get();

        return Inertia::render('customer-order/index', [
            'orders' => $orders,
            'summary' => [
                'pendingCount' => $pending->count(),
                'pendingValue' => round($pending->sum(fn ($o) => $o->total()), 2),
                'advanceHeld' => round($pending->sum('advance_paid'), 2),
                'overdueCount' => $pending->filter(fn ($o) => $o->delivery_date && $o->delivery_date->isPast() && ! $o->delivery_date->isToday())->count(),
            ],
            'filters' => ['search' => $request->input('search', ''), 'status' => $status ?? ''],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, CustomerOrder $customerOrder): Response
    {
        $this->authorizeDokan($request, $customerOrder);
        abort_unless($customerOrder->isPending(), 403, 'Only pending orders can be edited.');

        return $this->form($request, $customerOrder->load('items'));
    }

    public function store(CustomerOrderRequest $request)
    {
        $dokan = $request->user()->currentDokan();
        abort_unless($dokan, 404, 'No store found.');

        DB::transaction(function () use ($request, $dokan) {
            $order = CustomerOrder::create([
                'dokan_id' => $dokan->id,
                'order_number' => CustomerOrder::nextNumber($dokan->id),
                'added_by' => $request->user()->id,
                'edited_by' => $request->user()->id,
                ...$this->orderFields($request),
            ]);
            $this->saveItems($order, $request->validated('items'), []);
            $this->assertAdvanceWithinTotal($order);
        });

        return redirect()->route('customer-orders.index')->with('success', 'Customer order booked.');
    }

    public function update(CustomerOrderRequest $request, CustomerOrder $customerOrder)
    {
        $this->authorizeDokan($request, $customerOrder);
        abort_unless($customerOrder->isPending(), 403, 'Only pending orders can be edited.');

        DB::transaction(function () use ($request, $customerOrder) {
            // Products already booked on this order may stay even if deactivated since.
            $existingProductIds = $customerOrder->items()->pluck('product_id')->map(fn ($id) => (int) $id)->all();

            $customerOrder->update([...$this->orderFields($request), 'edited_by' => $request->user()->id]);
            $customerOrder->items()->delete();
            $this->saveItems($customerOrder, $request->validated('items'), $existingProductIds);
            $this->assertAdvanceWithinTotal($customerOrder->fresh('items'));
        });

        return redirect()->route('customer-orders.index')->with('success', 'Customer order updated.');
    }

    /**
     * Deliver: record the sale invoice (stock goes down) and mark the order delivered.
     * The advance counts as already paid; `paid_now` is what the customer pays on delivery.
     */
    public function deliver(Request $request, CustomerOrder $customerOrder, SaleRecorder $recorder)
    {
        $this->authorizeDokan($request, $customerOrder);
        if (! $customerOrder->isPending()) {
            throw ValidationException::withMessages(['order' => 'This order is already ' . $customerOrder->status . '.']);
        }

        $validated = $request->validate([
            'sale_date' => 'required|date',
            'paid_now' => 'nullable|numeric|min:0',
            'paid_by' => PaidBy::RULE,
        ]);

        $dokan = $request->user()->currentDokan();

        DB::transaction(function () use ($customerOrder, $validated, $recorder, $dokan) {
            // Lock the order so a double-click can't deliver it twice.
            $order = CustomerOrder::whereKey($customerOrder->id)->lockForUpdate()->with('items')->firstOrFail();
            if (! $order->isPending()) {
                throw ValidationException::withMessages(['order' => 'This order is already ' . $order->status . '.']);
            }

            $total = $order->total();
            $paid = round($order->advance_paid + (float) ($validated['paid_now'] ?? 0), 2);
            if ($paid > $total + 0.005) {
                throw ValidationException::withMessages([
                    'paid_now' => 'Advance plus payment (₹' . number_format($paid, 2) . ') is more than the order total (₹' . number_format($total, 2) . ').',
                ]);
            }

            $paymentStatus = match (true) {
                $paid >= $total - 0.005 => Sale::STATUS_FULL_PAID,
                $paid <= 0 => Sale::STATUS_CREDIT,
                default => Sale::STATUS_PARTIALLY_PAID,
            };

            $recorder->record(
                dokan: $dokan,
                items: $order->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'qty' => $item->qty,
                    'rate' => $item->rate,
                    'discount' => $item->discount,
                ])->all(),
                saleDate: $validated['sale_date'],
                customerId: $order->customer_id,
                paymentStatus: $paymentStatus,
                paidAmount: $paid,
                customerOrderId: $order->id,
                paidBy: $validated['paid_by'] ?? PaidBy::CASH,
                advance: ['amount' => $order->advance_paid, 'paid_by' => $order->advance_paid_by, 'paid_on' => $order->order_date->toDateString()],
            );

            $order->update(['status' => CustomerOrder::STATUS_DELIVERED, 'delivered_at' => now()]);
        });

        return redirect()->route('customer-orders.index')->with('success', 'Order delivered and sale invoice created.');
    }

    public function cancel(Request $request, CustomerOrder $customerOrder)
    {
        $this->authorizeDokan($request, $customerOrder);
        abort_unless($customerOrder->isPending(), 403, 'Only pending orders can be cancelled.');

        $customerOrder->update(['status' => CustomerOrder::STATUS_CANCELLED, 'edited_by' => $request->user()->id]);

        return redirect()->back()->with('success', 'Order cancelled.');
    }

    public function destroy(Request $request, CustomerOrder $customerOrder)
    {
        $this->authorizeDokan($request, $customerOrder);
        // A delivered order is part of the sales history; delete its invoice instead.
        abort_if($customerOrder->status === CustomerOrder::STATUS_DELIVERED, 403, 'Delivered orders can’t be deleted.');

        $customerOrder->delete();

        return redirect()->route('customer-orders.index')->with('success', 'Order deleted.');
    }

    private function form(Request $request, ?CustomerOrder $order): Response
    {
        $dokanId = $request->user()->currentDokan()?->id;
        $keepIds = $order ? $order->items->pluck('product_id') : collect();

        return Inertia::render('customer-order/form', [
            'order' => $order ? [
                ...$order->only(['id', 'order_number', 'customer_id', 'advance_paid', 'advance_paid_by', 'notes']),
                'order_date' => $order->order_date?->toDateString(),
                'delivery_date' => $order->delivery_date?->toDateString(),
                'items' => $order->items->map->only(['product_id', 'qty', 'rate', 'discount']),
            ] : null,
            'customers' => Coustomer::where('dokan_id', $dokanId)->with(['group', 'prices:id,customer_id,product_id,price'])
                ->get(['id', 'name', 'phone', 'shop_name', 'coustomer_group_id']),
            'products' => Product::where('dokan_id', $dokanId)
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keepIds))
                ->with('family:id,name')
                ->orderBy('name')
                ->get(['id', 'product_family_id', 'name', 'variant_label', 'unit', 'is_active', 'description', 'selling_rate', 'cost_rate', 'packet_size', 'purchased_packets']),
        ]);
    }

    private function orderFields(CustomerOrderRequest $request): array
    {
        return [
            'customer_id' => $request->validated('customer_id'),
            'order_date' => $request->validated('order_date'),
            'delivery_date' => $request->validated('delivery_date'),
            'advance_paid' => round((float) ($request->validated('advance_paid') ?? 0), 2),
            'advance_paid_by' => (float) $request->validated('advance_paid') > 0 ? ($request->validated('advance_paid_by') ?? PaidBy::CASH) : null,
            'notes' => $request->validated('notes'),
        ];
    }

    /** @param  int[]  $allowedInactiveIds */
    private function saveItems(CustomerOrder $order, array $items, array $allowedInactiveIds): void
    {
        $products = Product::where('dokan_id', $order->dokan_id)
            ->whereIn('id', collect($items)->pluck('product_id'))
            ->get()->keyBy('id');

        foreach (array_values($items) as $index => $item) {
            $product = $products[(int) $item['product_id']];

            if (! $product->is_active && ! in_array((int) $product->id, $allowedInactiveIds, true)) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => "{$product->name} is deactivated. Reactivate it to book it.",
                ]);
            }
            if (! Product::isValidQuantityFor($product->unit, $item['qty'])) {
                throw ValidationException::withMessages([
                    "items.{$index}.qty" => $product->isLoose()
                        ? "{$product->name}: use at most 3 decimal places."
                        : "{$product->name} is sold in pieces, so the quantity must be a whole number.",
                ]);
            }

            $order->items()->create([
                'product_id' => $product->id,
                'qty' => $item['qty'],
                'unit' => $product->unit,
                'rate' => $item['rate'],
                'discount' => $item['discount'] ?? 0,
            ]);
        }
    }

    private function assertAdvanceWithinTotal(CustomerOrder $order): void
    {
        $order->loadMissing('items');
        if ($order->advance_paid > $order->total() + 0.005) {
            throw ValidationException::withMessages([
                'advance_paid' => 'Advance can’t be more than the order total (₹' . number_format($order->total(), 2) . ').',
            ]);
        }
    }

    private function authorizeDokan(Request $request, CustomerOrder $order): void
    {
        abort_unless((int) $order->dokan_id === (int) $request->user()->currentDokan()?->id, 403);
    }
}
