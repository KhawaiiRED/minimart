<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Services\XlsxExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SalesTransactionController extends Controller
{
    public function index(Request $request)
    {
        [$from, $to, $preset] = $this->resolveRange($request);
        $payment = $request->string('payment', '')->toString();
        $search = $request->string('q', '')->toString();

        $query = Sale::with(['user:id,name', 'items'])
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->when($payment !== '', fn ($q) => $q->where('payment_method', $payment));

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $statsQuery = clone $query;
        $totalRevenue = (clone $statsQuery)->sum('total_amount');

        // Cost of Goods Sold (COGS) = cost price x qty sold.
        $totalCost = (float) \App\Models\SaleItem::query()
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->whereIn('sale_items.sale_id', (clone $query)->select('id'))
            ->selectRaw('COALESCE(SUM(sale_items.quantity * products.cost_price), 0) as cogs')
            ->value('cogs');
        // Net profit = total revenue - total cost (expenses were removed).
        $netProfit = (float) $totalRevenue - $totalCost;

        $sales = (clone $query)->latest()->paginate(20)->withQueryString();

        return view('admin.sales.index', compact(
            'sales', 'from', 'to', 'preset', 'payment', 'search',
            'totalRevenue', 'totalCost', 'netProfit'
        ));
    }

    /**
     * Full receipt payload for one invoice — powers the click-to-open
     * receipt modal on the sales ledger (items, prices, totals).
     */
    public function show(Sale $sale)
    {
        $sale->load(['user:id,name', 'items.product:id,name,unit']);

        return response()->json([
            'id' => $sale->id,
            'invoice' => $sale->invoice_number ?: ('#' . str_pad($sale->id, 5, '0', STR_PAD_LEFT)),
            'date' => $sale->created_at?->format('d/m/Y h:i a') ?? '—',
            'cashier' => $sale->user->name ?? 'Unknown',
            'payment_method' => ucfirst($sale->payment_method ?: 'cash'),
            'payment_status' => $sale->payment_status ?? 'paid',
            'subtotal' => (float) $sale->subtotal,
            'tax' => (float) $sale->tax,
            'discount' => (float) $sale->discount,
            'total' => (float) $sale->total_amount,
            'paid' => (float) $sale->paid_amount,
            'change' => (float) $sale->change_amount,
            'notes' => $sale->notes,
            'items' => $sale->items->map(fn ($i) => [
                'name' => $i->product->name ?? 'Deleted product',
                'unit' => $i->product?->unit,
                'qty' => $i->quantity,
                'unit_price' => (float) $i->unit_price,
                'subtotal' => (float) $i->subtotal,
            ])->values(),
        ]);
    }

    /**
     * Products Sales History — global listing of every product's sales
     * performance (qty sold, total sales, avg selling price) for the chosen
     * period. Only completed (non-cancelled/voided) sales are counted.
     */
    public function productsHistory(Request $request)
    {
        [$from, $to, $preset] = $this->resolveDateRange($request);

        $rows = \DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->whereNull('sales.deleted_at')
            ->whereNotIn('sales.payment_status', ['cancelled', 'voided', 'pending'])
            ->when($from, fn ($q) => $q->where('sales.created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('sales.created_at', '<=', $to))
            ->groupBy('sale_items.product_id', 'products.name', 'products.brand')
            ->selectRaw('sale_items.product_id as product_id, products.name as product_name, products.brand as brand,
                SUM(sale_items.quantity) as qty_sold, SUM(sale_items.subtotal) as total_sales')
            ->orderByDesc('total_sales')
            ->get();

        // Attach supplier(s): distinct stock-in suppliers for the product,
        // falling back to the product's own supplier if no stock-in batches.
        $productIds = $rows->pluck('product_id')->all();
        $supplierMap = \DB::table('stock_batches')
            ->join('suppliers', 'suppliers.id', '=', 'stock_batches.supplier_id')
            ->whereIn('stock_batches.product_id', $productIds)
            ->whereNotNull('stock_batches.supplier_id')
            ->select('stock_batches.product_id', 'suppliers.name')
            ->distinct()
            ->get()
            ->groupBy('product_id');

        $ownSupplier = \DB::table('products')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'products.supplier_id')
            ->whereIn('products.id', $productIds)
            ->select('products.id', 'suppliers.name as supplier_name')
            ->get()
            ->keyBy('id');

        $rows = $rows->map(function ($r) use ($supplierMap, $ownSupplier) {
            $names = $supplierMap->get($r->product_id, collect())->pluck('name')->unique()->values();
            if ($names->isEmpty()) {
                $own = $ownSupplier->get($r->product_id);
                if ($own && $own->supplier_name) {
                    $names = collect([$own->supplier_name]);
                }
            }
            $r->supplier = $names->count() ? $names->implode(', ') : null;
            return $r;
        });

        $totalQty = (int) $rows->sum('qty_sold');
        $totalSales = (float) $rows->sum('total_sales');
        $avgPrice = $totalQty > 0 ? $totalSales / $totalQty : 0;

        return view('admin.sales.products', compact(
            'rows', 'from', 'to', 'preset', 'totalQty', 'totalSales', 'avgPrice'
        ));
    }

    /**
     * Per-product daily sales history. Same-day sales are combined into a
     * single daily record (qty, selling price, total). Excludes cancelled/
     * voided transactions and stock-ins.
     */
    public function productSalesHistory(Request $request, \App\Models\Product $product)
    {
        [$from, $to, $preset] = $this->resolveDateRange($request);

        // Supplier filter: which supplier's stock was sold. Per-item supplier is
        // recorded on stock_movements (type='sale') -> reference_id=sale_id + product_id.
        $supplierId = $request->filled('supplier') ? $request->integer('supplier') : null;
        // Only list ACTIVE suppliers that actually appear on this page (sold this product),
        // not every supplier. "All suppliers" stays available in the view.
        $suppliers = \DB::table('suppliers')
            ->where('is_active', 1)
            ->whereIn('id', function ($q) use ($product) {
                $q->select('sm.supplier_id')->from('stock_movements as sm')
                    ->where('sm.type', 'sale')
                    ->where('sm.product_id', $product->id)
                    ->whereNotNull('sm.supplier_id');
            })
            ->orderBy('name')->get();

        $daily = \DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('stock_movements as sm', function ($j) {
                $j->on('sm.reference_id', '=', 'sales.id')
                  ->where('sm.type', '=', 'sale')
                  ->whereColumn('sm.product_id', 'sale_items.product_id');
            })
            ->leftJoin('suppliers', 'suppliers.id', '=', 'sm.supplier_id')
            ->where('sale_items.product_id', $product->id)
            ->whereNull('sales.deleted_at')
            ->whereNotIn('sales.payment_status', ['cancelled', 'voided', 'pending'])
            ->when($from, fn ($q) => $q->where('sales.created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('sales.created_at', '<=', $to))
            ->when($supplierId, fn ($q) => $q->whereExists(function ($sq) use ($product, $supplierId) {
                $sq->select(\DB::raw(1))->from('stock_movements')
                    ->whereColumn('stock_movements.reference_id', 'sales.id')
                    ->where('stock_movements.type', 'sale')
                    ->where('stock_movements.product_id', $product->id)
                    ->where('stock_movements.supplier_id', $supplierId);
            }))
            ->orderBy('sales.created_at')
            ->orderBy('sales.id')
            ->selectRaw('sales.created_at as sale_date,
                sales.id as sale_id,
                COALESCE(sales.invoice_number, CONCAT("#", sales.id)) as invoice,
                sale_items.quantity as qty_sold,
                sale_items.subtotal as total_sales,
                sale_items.subtotal / NULLIF(sale_items.quantity, 0) as avg_price,
                suppliers.name as supplier_name,
                (SELECT sb.unit_cost FROM stock_batches sb
                    WHERE sb.product_id = sale_items.product_id
                      AND sb.supplier_id = sm.supplier_id
                    ORDER BY sb.stock_in_date, sb.id LIMIT 1) as supplier_cost')
            ->get();

        $totalQty = (int) $daily->sum('qty_sold');
        $totalSales = (float) $daily->sum('total_sales');
        $avgPrice = $totalQty > 0 ? $totalSales / $totalQty : 0;
        // COGS uses the supplier's own batch unit cost for each sold item.
        $totalCost = (float) $daily->sum(fn ($d) => $d->qty_sold * (float) ($d->supplier_cost ?? 0));

        return view('admin.products.sales-history', compact(
            'product', 'daily', 'from', 'to', 'preset', 'totalQty', 'totalSales', 'avgPrice', 'suppliers', 'supplierId', 'totalCost'
        ));
    }

    /** @return array{0: ?Carbon, 1: ?Carbon, 2: string} */
    private function resolveDateRange(Request $request): array
    {
        // Specific single date takes precedence over from/to.
        if ($request->filled('date')) {
            $d = Carbon::parse($request->input('date'));
            $request->merge(['from' => $d->toDateString(), 'to' => $d->toDateString()]);
        }

        // Daily / Weekly / Monthly quick periods.
        $period = $request->string('period', '')->toString();
        if (in_array($period, ['daily', 'weekly', 'monthly'], true)) {
            if ($period === 'daily') {
                $request->merge(['from' => today()->toDateString(), 'to' => today()->toDateString()]);
            } elseif ($period === 'weekly') {
                $request->merge(['from' => now()->startOfWeek()->toDateString(), 'to' => now()->endOfWeek()->toDateString()]);
            } else {
                $request->merge(['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()]);
            }
        }

        [$from, $to, $preset] = $this->resolveRange($request);
        return [$from, $to, $preset];
    }
    public function export(Request $request, XlsxExporter $xlsx)
    {
        [$from, $to, $preset] = $this->resolveRange($request);
        $payment = $request->string('payment', '')->toString();
        $search = $request->string('q', '')->toString();

        $sales = Sale::with(['user:id,name', 'items'])
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->when($payment !== '', fn ($q) => $q->where('payment_method', $payment))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('created_at')
            ->get();

        $headers = ['Invoice #', 'Date & Time', 'Cashier', 'Items Sold', 'Subtotal (₱)', 'Discount (₱)', 'Total (₱)', 'Payment Method', 'Status'];

        $rows = $sales->map(fn (Sale $s) => [
            $s->invoice_number,
            $s->created_at?->format('Y-m-d h:i A') ?? '—',
            $s->user?->name ?? '—',
            ['v' => $s->items->sum('quantity'), 'type' => 'n'],
            ['v' => (float) $s->subtotal, 'type' => 'n'],
            ['v' => (float) $s->discount, 'type' => 'n'],
            ['v' => (float) $s->total_amount, 'type' => 'n'],
            ucfirst($s->payment_method),
            ucfirst($s->payment_status ?? 'paid'),
        ])->all();

        // Summary rows appended at the bottom
        $rows[] = [];
        $rows[] = ['', 'Summary'];
        $rows[] = ['', 'Transactions', ['v' => $sales->count(), 'type' => 'n']];
        $rows[] = ['', 'Total Revenue (₱)', ['v' => round((float) $sales->sum('total_amount'), 2), 'type' => 'n']];

        $rangeLabel = $this->rangeLabel($from, $to, $preset);
        $path = $xlsx->build('Sales Transactions', $headers, $rows);

        return response()->download($path, 'sales-transactions-' . now()->format('Ymd-His') . '.xlsx')
            ->deleteFileAfterSend(true);
    }

    /** @return array{0: ?Carbon, 1: ?Carbon, 2: string} */
    private function resolveRange(Request $request): array
    {
        $preset = $request->string('range', 'month')->toString();
        $tz = config('app.timezone');

        $from = null;
        $to = null;

        if ($request->filled('from') || $request->filled('to')) {
            $from = $request->filled('from') ? Carbon::parse($request->input('from'), $tz)->startOfDay() : null;
            $to = $request->filled('to') ? Carbon::parse($request->input('to'), $tz)->endOfDay() : null;
            return [$from, $to, 'custom'];
        }

        switch ($preset) {
            case 'today': $from = today()->copy(); break;
            case 'yesterday':
                $from = today()->subDay()->copy();
                $to = $from->copy()->endOfDay();
                break;
            case '7d': $from = today()->subDays(6); break;
            case '30d': $from = today()->subDays(29); break;
            case 'month': $from = now()->startOfMonth(); break;
            case 'year': $from = now()->startOfYear(); break;
            case 'all': default: $from = null; $preset = 'all'; break;
        }

        return [$from?->copy()->startOfDay(), $to?->copy(), $preset];
    }

    private function rangeLabel(?Carbon $from, ?Carbon $to, string $preset): string
    {
        if ($preset === 'custom' || ($from && $to)) {
            return trim(($from?->format('M j, Y') ?? 'Beginning') . ' – ' . ($to?->format('M j, Y') ?? 'Now'));
        }
        return match ($preset) {
            'today' => 'Today (' . today()->format('M j, Y') . ')',
            'yesterday' => 'Yesterday (' . today()->subDay()->format('M j, Y') . ')',
            '7d' => 'Last 7 days',
            '30d' => 'Last 30 days',
            'month' => now()->format('F Y'),
            'year' => now()->format('Y'),
            default => 'All time',
        };
    }
}
