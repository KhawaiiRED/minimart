<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class StockController extends Controller
{
    protected InventoryService $inventoryService;
    public function __construct(InventoryService $inventoryService) { $this->inventoryService = $inventoryService; }
    public function index()
    {
        $products = Product::with('category')->orderBy('name')->paginate(20);
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $referenceNumber = $this->generateReferenceNumber();
        $stockInDateDefault = now()->format('Y-m-d\\TH:i');
        return view('admin.stocks.index', compact('products', 'suppliers', 'referenceNumber', 'stockInDateDefault'));
    }
    public function create()
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->get();
        $referenceNumber = $this->generateReferenceNumber();
        $stockInDateDefault = now()->format('Y-m-d\\TH:i');
        // Auto-detect: the supplier of the most recent Stock-In for each product.
        $lastSuppliers = \App\Models\StockMovement::whereIn('product_id', $products->pluck('id'))
            ->where('reference_type', 'stock_in')
            ->orderBy('created_at', 'desc')
            ->get()
            ->unique('product_id')
            ->pluck('supplier_id', 'product_id')
            ->toArray();
        return view('admin.stocks.create', compact('products', 'suppliers', 'referenceNumber', 'stockInDateDefault', 'lastSuppliers'));
    }
    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'type' => 'required|in:in,out',
            'quantity' => 'required|integer|min:1',
            'input_unit' => 'nullable|string|max:30',
            'units_per_package' => 'nullable|integer|min:1',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'unit_cost' => 'nullable|numeric|min:0',
            'stock_in_date' => 'nullable|date',
            'reference_number' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);

        // Supplier + Stock-In date + Reference number are required for Stock In.
        $product = Product::findOrFail($data['product_id']);

        if ($data['type'] === 'in') {
            $request->validate([
                'supplier_id' => 'required|exists:suppliers,id',
                'stock_in_date' => 'required|date',
            ]);
            if (empty($data['reference_number'])) {
                $data['reference_number'] = $this->generateReferenceNumber();
            }
            // Remember packaging unit + conversion on the product for future stock-ins.
            $inputUnit = $data['input_unit'] ?? 'pcs';
            if ($inputUnit === 'package') {
                $inputUnit = $product->packaging_unit ?: 'box';
            }
            $conversion = (int) ($data['units_per_package'] ?? ($product->units_per_package ?: 1));
            if ($inputUnit !== 'pcs' && $conversion > 1) {
                if (empty($product->packaging_unit)) {
                    $product->packaging_unit = $inputUnit;
                }
                $product->units_per_package = $conversion;
                $product->save();
            }
            $data['input_unit'] = $inputUnit;
            $data['units_per_package'] = $conversion;
        } else {
            $data['supplier_id'] = null;
            $data['unit_cost'] = 0;
            $data['stock_in_date'] = null;
            $data['reference_number'] = null;
            $data['input_unit'] = 'pcs';
            $data['units_per_package'] = 1;
        }

        try {
            if ($data['type'] === 'in') {
                $this->inventoryService->addStock(
                    $product,
                    $data['quantity'],
                    $data['notes'] ?? null,
                    auth()->id(),
                    $data['supplier_id'],
                    (float) ($data['unit_cost'] ?? 0),
                    0,
                    isset($data['stock_in_date']) ? \Carbon\Carbon::parse($data['stock_in_date']) : now(),
                    $data['reference_number'],
                    (int) $data['quantity'],
                    $data['input_unit'] ?? 'pcs'
                );
            } else {
                $this->inventoryService->removeStock($product, $data['quantity'], $data['notes'], auth()->id());
            }
            return redirect()->route('admin.stocks.index')->with('success', 'Stock adjusted');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }

    /** Set a product's selling price from the /admin/stocks page. */
    public function updateSellingPrice(Request $request, Product $product)
    {
        $request->validate(['selling_price' => 'required|numeric|min:0']);
        $product->update(['selling_price' => $request->input('selling_price')]);
        return back()->with('success', 'Selling price updated');
    }

    /** Set a product's minimum stock (reorder level) from the /admin/stocks page. */
    public function updateMinStock(Request $request, Product $product)
    {
        $request->validate(['minimum_stock' => 'required|integer|min:0']);
        $product->update(['minimum_stock' => $request->input('minimum_stock')]);
        return back()->with('success', 'Min stock updated');
    }

    public function history(\Illuminate\Http\Request $request)    {
        $movementsQuery = \App\Models\StockMovement::with(['product', 'supplier', 'user'])
            ->when($request->filled('product'), fn ($q) => $q->where('product_id', $request->integer('product')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->filled('supplier'), fn ($q) => $q->where('supplier_id', $request->integer('supplier')))
            ->orderByDesc('stock_in_date')
            ->orderByDesc('created_at');

        $movements = $movementsQuery->paginate(30)->withQueryString();
        $filterProduct = $request->filled('product') ? \App\Models\Product::find($request->integer('product')) : null;
        $suppliers = \App\Models\Supplier::where('is_active', true)->orderBy('name')->get();

        // Per-supplier stock for this product (FIFO batches): total received + remaining.
        $supplierStock = [];
        if ($filterProduct) {
            $supplierStock = \Illuminate\Support\Facades\DB::table('stock_batches')
                ->leftJoin('suppliers', 'suppliers.id', '=', 'stock_batches.supplier_id')
                ->where('stock_batches.product_id', $filterProduct->id)
                ->whereNotNull('stock_batches.supplier_id')
                ->groupBy('stock_batches.supplier_id', 'suppliers.name', 'stock_batches.unit_cost')
                ->selectRaw("stock_batches.supplier_id as supplier_id, COALESCE(suppliers.name, 'Unknown') as supplier_name,
                    stock_batches.unit_cost as unit_cost,
                    SUM(stock_batches.quantity) as total_in, SUM(stock_batches.remaining) as remaining")
                ->orderByDesc('remaining')
                ->get();
        }

        $products = \App\Models\Product::orderBy('name')->get();
        $referenceNumber = $this->generateReferenceNumber();
        $stockInDateDefault = now()->format('Y-m-d\TH:i');

        // Total value of ALL stocks (not affected by filters): Σ remaining × unit cost across FIFO batches.
        $totalStockValue = (float) \Illuminate\Support\Facades\DB::table('stock_batches')
            ->selectRaw('COALESCE(SUM(remaining * unit_cost), 0) as v')->value('v');
        // Also expose total current stock count for context.
        $totalCurrentStock = (int) \App\Models\Product::sum('current_stock');

        return view('admin.stocks.history', compact('movements', 'filterProduct', 'suppliers', 'supplierStock', 'products', 'referenceNumber', 'stockInDateDefault', 'totalStockValue', 'totalCurrentStock'));
    }

    private function generateReferenceNumber(): string
    {
        $year = now()->format('Y');
        $prefix = 'SI-' . $year . '-';
        $last = \App\Models\StockMovement::where('reference_number', 'like', $prefix . '%')
            ->orderByDesc('reference_number')
            ->value('reference_number');
        $next = 1;
        if ($last && preg_match('/SI-\d{4}-(\d+)/', $last, $m)) {
            $next = (int) $m[1] + 1;
        }
        return $prefix . str_pad($next, 5, '0', STR_PAD_LEFT);
    }
}
