<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkStoreProductRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Models\Dokan;
use App\Models\ProductFamily;
use App\Models\ProductImage;
use App\Rules\QuantityForUnit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $dokan = $user->currentDokan();
        $isEmployee = $user->isEmployee();

        $allProducts = Product::where('dokan_id', $dokan?->id)->get();
        $packetSizes = Product::where('dokan_id', $dokan?->id)
            ->whereNotNull('packet_size')
            ->distinct()
            ->orderBy('packet_size', 'asc')
            ->pluck('packet_size');

        // Packet/piece totals only make sense for counted products; loose stock is totalled per unit.
        [$looseProducts, $countedProducts] = $allProducts->partition(fn ($p) => $p->isLoose());
        $totalPackets = $countedProducts->sum('purchased_packets');
        $totalPieces = $countedProducts->sum(fn ($p) => $p->purchased_packets * $p->packet_size);
        $looseStock = $looseProducts->groupBy('unit')
            ->map(fn ($group) => round($group->sum('purchased_packets'), 3));
        $totalCostValuation = $isEmployee ? 0 : $allProducts->sum(fn ($p) => $p->purchased_packets * $p->cost_rate);
        $totalSellingValuation = $allProducts->sum(fn ($p) => $p->purchased_packets * $p->selling_rate);

        // Default to active products; inactive ones are one filter away.
        $status = in_array($request->input('status'), ['active', 'inactive', 'all'], true)
            ? $request->input('status')
            : 'active';

        $products = Product::query()
            ->with(['images', 'family' => fn ($q) => $q->withCount('products')])
            ->where('dokan_id', $dokan?->id)
            ->when($request->input('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($request->input('packet_size'), function ($query, $packetSize) {
                $query->where('packet_size', $packetSize);
            })
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        Product::attachFamilyFallbackImages($products->getCollection());

        if ($isEmployee) {
            $products->getCollection()->transform(function ($product) {
                unset($product->cost_rate);

                return $product;
            });
        }

        return Inertia::render('product/index', [
            'products' => $products,
            'packetSizes' => $packetSizes,
            'families' => ProductFamily::where('dokan_id', $dokan?->id)->orderBy('name')->get(['id', 'name']),
            'units' => Product::UNITS,
            'summary' => [
                'totalCount' => $allProducts->count(),
                'activeCount' => $allProducts->where('is_active', true)->count(),
                'inactiveCount' => $allProducts->where('is_active', false)->count(),
                'totalPackets' => $totalPackets,
                'totalPieces' => $totalPieces,
                'looseStock' => $looseStock,
                'totalCostValuation' => $isEmployee ? null : round($totalCostValuation, 2),
                'totalSellingValuation' => round($totalSellingValuation, 2),
            ],
            'filters' => [...$request->only(['search', 'packet_size']), 'status' => $status],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request)
    {
        DB::transaction(function () use ($request) {
            $dokanId = (int) $request->validated('dokan_id');
            $familyId = ProductFamily::resolveId($dokanId, $request->validated('family_name'));

            $product = Product::create([
                ...$request->safe()->except(['images', 'family_name', 'source_product_id', 'source_variant_label']),
                'variant_label' => $this->cleanLabel($request->validated('variant_label')),
                'product_family_id' => $familyId,
            ]);

            // "Add another size" from a product that wasn't in a family yet: put it in this family too.
            if ($familyId && $sourceId = $request->validated('source_product_id')) {
                $source = Product::where('dokan_id', $dokanId)->find($sourceId);
                if ($source && in_array($source->product_family_id, [null, $familyId], false)) {
                    $source->update([
                        'product_family_id' => $familyId,
                        'variant_label' => $source->variant_label
                            ?: $this->cleanLabel($request->validated('source_variant_label')),
                    ]);
                }
            }

            $this->storeImages($product, $request->file('images', []));
            ProductFamily::pruneEmpty($dokanId);
        });

        return redirect()->route('products.index');
    }

    /**
     * Create several sizes of one product family at once (e.g. an envelope in 1-6 inch).
     */
    public function bulkStore(BulkStoreProductRequest $request)
    {
        $validated = $request->validated();

        $count = DB::transaction(function () use ($request, $validated) {
            $dokanId = (int) $validated['dokan_id'];
            $family = ProductFamily::findOrFail(ProductFamily::resolveId($dokanId, $validated['family_name']));

            $first = null;
            foreach ($validated['sizes'] as $size) {
                $label = trim($size['variant_label']);
                $product = Product::create([
                    'dokan_id' => $dokanId,
                    'product_family_id' => $family->id,
                    // Full name keeps invoices and sales history unambiguous.
                    'name' => $family->name . ' ' . $label,
                    'variant_label' => $label,
                    'description' => $validated['description'] ?? null,
                    'reorder_level' => $validated['reorder_level'],
                    'packet_size' => $size['packet_size'],
                    'cost_rate' => $size['cost_rate'],
                    'selling_rate' => $size['selling_rate'],
                    'purchased_packets' => $size['purchased_packets'],
                ]);
                $first ??= $product;
            }

            $this->storeImages($first, $request->file('images', []));

            return count($validated['sizes']);
        });

        return redirect()->route('products.index')->with('success', "{$count} sizes added.");
    }

    /**
     * Put existing products into one family (e.g. "Envelope 1 inch" ... "Envelope 6 inch").
     * Only the family and size label change; names, stock, prices and sales history stay as they are.
     */
    public function group(Request $request)
    {
        $validated = $request->validate([
            'family_name' => 'required|string|max:200',
            'items' => 'required|array|min:1|max:100',
            'items.*.id' => 'required|integer|distinct',
            'items.*.variant_label' => 'nullable|string|max:50',
        ], [
            'items.required' => 'Select at least one product.',
        ]);

        $dokanId = (int) $request->user()->currentDokan()?->id;
        $ids = collect($validated['items'])->pluck('id')->map(fn ($id) => (int) $id);

        $products = Product::where('dokan_id', $dokanId)->whereIn('id', $ids)->get()->keyBy('id');
        abort_unless($products->count() === $ids->count(), 403);

        DB::transaction(function () use ($validated, $dokanId, $products) {
            $familyId = ProductFamily::resolveId($dokanId, $validated['family_name']);

            foreach ($validated['items'] as $item) {
                $products[(int) $item['id']]->update([
                    'product_family_id' => $familyId,
                    'variant_label' => $this->cleanLabel($item['variant_label'] ?? null),
                ]);
            }

            ProductFamily::pruneEmpty($dokanId);
        });

        return redirect()->back()->with('success', count($validated['items']) . ' products grouped.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Product $product)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Product $product)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProductRequest $request, Product $product)
    {
        $this->authorizeDokan($request, $product);

        $removeIds = collect($request->input('remove_image_ids', []))->map(fn ($id) => (int) $id);
        $newFiles = $request->file('images', []);

        $remaining = $product->images()->whereNotIn('id', $removeIds)->count();
        if ($remaining + count($newFiles) > ProductImage::MAX_PER_PRODUCT) {
            throw ValidationException::withMessages([
                'images' => 'A product can have at most ' . ProductImage::MAX_PER_PRODUCT . ' images. Remove some first.',
            ]);
        }

        DB::transaction(function () use ($request, $product, $removeIds, $newFiles) {
            $product->update([
                ...$request->safe()->except(['images', 'remove_image_ids', 'cover_image_id', 'family_name']),
                'variant_label' => $this->cleanLabel($request->validated('variant_label')),
                'product_family_id' => ProductFamily::resolveId((int) $product->dokan_id, $request->validated('family_name')),
            ]);

            // Scoped to this product, so ids belonging to other products are ignored.
            $product->images()->whereIn('id', $removeIds)->get()->each->delete();

            $this->storeImages($product, $newFiles);

            if ($coverId = $request->input('cover_image_id')) {
                $this->setCover($product, (int) $coverId);
            }

            ProductFamily::pruneEmpty((int) $product->dokan_id);
        });
    }

    public function syncQuantity(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:products,id',
            'purchased_packets' => 'required|numeric|min:0',
        ]);

        $product = Product::findOrFail($request->id);
        $this->authorizeDokan($request, $product);

        $request->validate([
            'purchased_packets' => [new QuantityForUnit($product->unit)],
        ]);

        $product->purchased_packets = $request->purchased_packets;
        $product->save();

        return redirect()->back()->with('success', 'Stock updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Product $product)
    {
        $this->authorizeDokan($request, $product);

        // Deleting a product with history would break invoices or change past P&L.
        // Delete is only for mistakes; anything that was traded gets deactivated instead.
        if ($product->hasStockHistory()) {
            return redirect()->back()->withErrors([
                'product' => "\"{$product->name}\" has sales, orders or stock adjustments, so it can't be deleted. Deactivate it instead.",
            ]);
        }

        $product->delete();
        ProductFamily::pruneEmpty((int) $product->dokan_id);

        return redirect()->back()->with('success', 'Product deleted.');
    }

    /**
     * Deactivate or reactivate a product. Inactive products are hidden from sales, purchase
     * orders, the price list and low-stock alerts, but stay in all history and reports.
     */
    public function setActive(Request $request, Product $product)
    {
        $this->authorizeDokan($request, $product);
        abort_unless($request->user()->isOwner(), 403, 'Only the store owner can activate or deactivate products.');

        $validated = $request->validate(['is_active' => 'required|boolean']);
        $product->update(['is_active' => (bool) $validated['is_active']]);

        if ($product->is_active) {
            return redirect()->back()->with('success', "\"{$product->name}\" is active again.");
        }

        $message = "\"{$product->name}\" deactivated.";
        if ($product->purchased_packets > 0) {
            $stock = $product->isLoose()
                ? "{$product->purchased_packets} {$product->unit}"
                : "{$product->purchased_packets} packet(s)";
            $message .= " {$stock} still in stock and counted in inventory value.";
        }

        return redirect()->back()->with('success', $message);
    }

    private function cleanLabel(?string $label): ?string
    {
        $label = trim((string) $label);

        return $label === '' ? null : $label;
    }

    private function authorizeDokan(Request $request, Product $product): void
    {
        abort_unless((int) $product->dokan_id === (int) $request->user()->currentDokan()?->id, 403);
    }

    /**
     * @param  UploadedFile[]  $files
     */
    private function storeImages(Product $product, array $files): void
    {
        $nextOrder = ((int) $product->images()->max('sort_order')) + ($product->images()->exists() ? 1 : 0);

        foreach ($files as $file) {
            $product->images()->create([
                'path' => $file->store("products/{$product->dokan_id}", 'public'),
                'sort_order' => $nextOrder++,
            ]);
        }
    }

    private function setCover(Product $product, int $coverId): void
    {
        $images = $product->images()->get();
        if (! $images->contains(fn ($img) => (int) $img->id === $coverId)) {
            return;
        }

        $ordered = $images->sortBy(fn ($img) => (int) $img->id === $coverId ? -1 : (int) $img->sort_order)->values();
        foreach ($ordered as $i => $image) {
            if ((int) $image->sort_order !== $i) {
                $image->update(['sort_order' => $i]);
            }
        }
    }

    /**
     * Display a public/internal clean selling price catalog.
     */
    public function priceList(Request $request)
    {
        $user = $request->user();
        $dokan = $user->currentDokan();

        if ($dokan && $dokan->slug) {
            return redirect()->route('dokans.price-list', array_merge(['dokan' => $dokan->slug], $request->query()));
        }

        if ($dokan) {
            $dokan->load('owner');
        }

        $products = Product::query()
            ->where('dokan_id', $dokan?->id)
            ->active()
            ->when($request->input('search'), function ($query, $search) {
                // Grouped: an ungrouped orWhere would escape the dokan and active filters.
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->with(['images', 'family:id,name'])
            ->orderBy('name', 'asc')
            ->get(['id', 'product_family_id', 'name', 'variant_label', 'unit', 'description', 'packet_size', 'selling_rate', 'purchased_packets', 'reorder_level']);

        Product::attachFamilyFallbackImages($products);

        return Inertia::render('product/price-list', [
            'products' => $products,
            'dokan' => $dokan,
            'filters' => $request->only(['search']),
        ]);
    }

    /**
     * Display a public price catalog for a specific dokan slug.
     */
    public function publicPriceList(Request $request, Dokan $dokan)
    {
        $dokan->load('owner');

        $products = Product::query()
            ->where('dokan_id', $dokan->id)
            ->active()
            ->when($request->input('search'), function ($query, $search) {
                // Grouped: an ungrouped orWhere would escape the dokan and active filters.
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->with(['images', 'family:id,name'])
            ->orderBy('name', 'asc')
            ->get(['id', 'product_family_id', 'name', 'variant_label', 'unit', 'description', 'packet_size', 'selling_rate', 'purchased_packets', 'reorder_level']);

        Product::attachFamilyFallbackImages($products);

        return Inertia::render('product/price-list', [
            'products' => $products,
            'dokan' => $dokan,
            'filters' => $request->only(['search']),
        ]);
    }

    /**
     * Download public PDF price list catalog for a Dokan.
     */
    public function downloadPdf(Dokan $dokan)
    {
        $dokan->load('owner');

        $products = Product::query()
            ->where('dokan_id', $dokan->id)
            ->active()
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'unit', 'description', 'packet_size', 'selling_rate']);

        $pdf = Pdf::loadView('pdf.price-list', [
            'dokan' => $dokan,
            'products' => $products,
        ]);

        $fileName = 'price-list-' . ($dokan->slug ?: 'store') . '.pdf';

        return $pdf->stream($fileName);
    }
}
