<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class POSController extends Controller
{
    protected InventoryService $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    public function index()
    {
        $products = Product::where('is_active', true)
            ->where('current_stock', '>', 0)
            ->orderBy('name')
            ->get();
        $categories = \App\Models\Category::where('is_active', true)->orderBy('name')->get();

        return view('cashier.pos.index', compact('products', 'categories'));
    }

    public function searchProduct(Request $request)
    {
        $query = $request->get('q');
        $products = Product::where('is_active', true)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                  ->orWhere('barcode', 'like', "%{$query}%")
                  ->orWhere('sku', 'like', "%{$query}%");
            })
            ->where('current_stock', '>', 0)
            ->with('category')
            ->take(20)
            ->get();

        return response()->json($products);
    }

    public function addItem(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        $product = Product::findOrFail($validated['product_id']);

        if ($product->current_stock < $validated['quantity']) {
            return response()->json(['error' => 'Insufficient stock.'], 422);
        }

        $cart = session()->get('cart', []);
        $productId = $product->id;

        if (isset($cart[$productId])) {
            $newQty = $cart[$productId]['quantity'] + $validated['quantity'];
            if ($newQty > $product->current_stock) {
                return response()->json(['error' => 'Insufficient stock.'], 422);
            }
            $cart[$productId]['quantity'] = $newQty;
            $cart[$productId]['subtotal'] = $newQty * $product->selling_price;
        } else {
            $cart[$productId] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'price' => $product->selling_price,
                'quantity' => $validated['quantity'],
                'subtotal' => $validated['quantity'] * $product->selling_price,
                'stock' => $product->current_stock,
            ];
        }

        session()->put('cart', $cart);

        return response()->json([
            'cart' => array_values($cart),
            'total' => $this->calculateTotal($cart),
        ]);
    }

    public function removeItem(Request $request)
    {
        $validated = $request->validate(['product_id' => 'required|exists:products,id']);
        $cart = session()->get('cart', []);
        unset($cart[$validated['product_id']]);
        session()->put('cart', $cart);

        return response()->json([
            'cart' => array_values($cart),
            'total' => $this->calculateTotal($cart),
        ]);
    }

    public function applyDiscount(Request $request)
    {
        $validated = $request->validate([
            'discount' => 'required|numeric|min:0',
            'type' => 'required|in:percentage,fixed',
        ]);

        session()->put('discount', $validated);

        return response()->json(['discount' => $validated]);
    }

    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'payment_method' => 'required|string|in:cash',
            'paid_amount' => 'required|numeric|min:0',
        ]);

        $cart = $validated['items'];

        try {
            $sale = DB::transaction(function () use ($cart, $validated) {
                $subtotal = 0;
                foreach ($cart as $item) {
                    $subtotal += $item['price'] * $item['quantity'];
                }
                // No tax on POS — total is just the subtotal.
                $tax = 0;
                $total = round($subtotal, 2);

                if ($validated['paid_amount'] < $total) {
                    throw new \Exception('Insufficient payment. Total is ₱' . number_format($total, 2) . ', but received ₱' . number_format($validated['paid_amount'], 2) . '.');
                }

                $sale = Sale::create([
                    'invoice_number' => 'INV-' . now()->format('Ymd') . '-' . strtoupper(substr(uniqid(), -6)),
                    'user_id' => auth()->id(),
                    'subtotal' => $subtotal,
                    'tax' => $tax,
                    'discount' => 0,
                    'total_amount' => $total,
                    'paid_amount' => $validated['paid_amount'],
                    'change_amount' => round($validated['paid_amount'] - $total, 2),
                    'payment_method' => $validated['payment_method'],
                    'payment_status' => $validated['paid_amount'] >= $total ? 'paid' : 'partial',
                ]);

                $items = [];
                foreach ($cart as $item) {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $item['product_id'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['price'],
                        'subtotal' => $item['price'] * $item['quantity'],
                    ]);

                    $product = Product::find($item['product_id']);
                    $this->inventoryService->updateProductStockOnSale($product, $item['quantity'], auth()->id(), $sale->id);

                    $items[] = [
                        'name' => $product->name,
                        'price' => (float) $item['price'],
                        'quantity' => $item['quantity'],
                        'subtotal' => $item['price'] * $item['quantity'],
                    ];
                }

                $sale->items_data = $items;
                return $sale;
            });

            return response()->json([
                'success' => true,
                'sale_id' => $sale->id,
                'invoice' => $sale->invoice_number,
                'items' => $sale->items_data,
                'subtotal' => (float) $sale->subtotal,
                'tax' => (float) $sale->tax,
                'total' => (float) $sale->total_amount,
                'paid_amount' => (float) $sale->paid_amount,
                'change' => (float) $sale->change_amount,
                'payment_method' => $sale->payment_method,
                'cashier' => auth()->user()->name,
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Checkout failed: ' . $e->getMessage()], 500);
        }
    }

    public function receipt(Sale $sale)
    {
        $sale->load(['items.product', 'user']);
        return view('cashier.pos.receipt', compact('sale'));
    }

    public function todaySales()
    {
        $sales = Sale::with('items.product')
            ->whereDate('created_at', today())
            ->latest()
            ->get();
        return view('cashier.sales.today', compact('sales'));
    }

    private function calculateTotal(array $cart): float
    {
        return array_sum(array_column($cart, 'subtotal'));
    }
}