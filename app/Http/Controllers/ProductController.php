<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Models\Dokan;
use App\Models\ProductImage;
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

        $totalPackets = $allProducts->sum('purchased_packets');
        $totalPieces = $allProducts->sum(fn ($p) => $p->purchased_packets * $p->packet_size);
        $totalCostValuation = $isEmployee ? 0 : $allProducts->sum(fn ($p) => $p->purchased_packets * $p->cost_rate);
        $totalSellingValuation = $allProducts->sum(fn ($p) => $p->purchased_packets * $p->selling_rate);

        $products = Product::query()
            ->with('images')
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
            ->latest()
            ->paginate(15)
            ->withQueryString();

        if ($isEmployee) {
            $products->getCollection()->transform(function ($product) {
                unset($product->cost_rate);

                return $product;
            });
        }

        return Inertia::render('product/index', [
            'products' => $products,
            'packetSizes' => $packetSizes,
            'summary' => [
                'totalCount' => $allProducts->count(),
                'totalPackets' => $totalPackets,
                'totalPieces' => $totalPieces,
                'totalCostValuation' => $isEmployee ? null : round($totalCostValuation, 2),
                'totalSellingValuation' => round($totalSellingValuation, 2),
            ],
            'filters' => $request->only(['search', 'packet_size']),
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
            $product = Product::create($request->safe()->except('images'));
            $this->storeImages($product, $request->file('images', []));
        });

        return redirect()->route('products.index');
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
            $product->update($request->safe()->except(['images', 'remove_image_ids', 'cover_image_id']));

            // Scoped to this product, so ids belonging to other products are ignored.
            $product->images()->whereIn('id', $removeIds)->get()->each->delete();

            $this->storeImages($product, $newFiles);

            if ($coverId = $request->input('cover_image_id')) {
                $this->setCover($product, (int) $coverId);
            }
        });
    }

    public function syncQuantity(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:products,id',
            'purchased_packets' => 'required|integer|min:0',
        ]);

        $product = Product::findOrFail($request->id);
        $this->authorizeDokan($request, $product);

        $product->purchased_packets = $request->purchased_packets;
        $product->save();

        return redirect()->back()->with('success', 'Packets updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Product $product)
    {
        $this->authorizeDokan($request, $product);

        $product->delete();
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
            ->when($request->input('search'), function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            })
            ->with('images')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'description', 'packet_size', 'selling_rate', 'purchased_packets', 'reorder_level']);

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
            ->when($request->input('search'), function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            })
            ->with('images')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'description', 'packet_size', 'selling_rate', 'purchased_packets', 'reorder_level']);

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
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'description', 'packet_size', 'selling_rate']);

        $pdf = Pdf::loadView('pdf.price-list', [
            'dokan' => $dokan,
            'products' => $products,
        ]);

        $fileName = 'price-list-' . ($dokan->slug ?: 'store') . '.pdf';

        return $pdf->stream($fileName);
    }
}
