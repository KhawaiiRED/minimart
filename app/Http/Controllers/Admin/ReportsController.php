<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\XlsxExporter;
use Illuminate\Http\Request;

class ReportsController extends Controller
{
    /** Inventory Report — logs only for what changes on inventory. */
    public function inventory(Request $request)
    {
        $supplierId = $request->filled('supplier') ? $request->integer('supplier') : null;
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        $logs = $this->inventoryLogs($supplierId, $from, $to);
        $suppliers = \App\Models\Supplier::where('is_active', true)->orderBy('name')->get();

        // Total stocks across all products (not sum of log rows — those repeat per product).
        $totalStocks = (int) \App\Models\Product::sum('current_stock');

        return view('admin.reports.inventory', compact('logs', 'suppliers', 'supplierId', 'from', 'to', 'totalStocks'));
    }

    /** Print view reuses the same logs page. */
    public function exportInventory(Request $request, XlsxExporter $xlsx)
    {
        $supplierId = $request->filled('supplier') ? $request->integer('supplier') : null;
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        $logs = $this->inventoryLogs($supplierId, $from, $to);
        $rows = $logs->map(fn ($l) => [
            $l['date'] ? $l['date']->format('Y-m-d H:i:s') : '',
            $l['reference'] ?? '',
            $l['product'],
            $l['supplier'] ?? '',
            $l['total_stock'] ?? '',
            $l['current_stock'] ?? '',
            $l['sold_stock'] ?? '',
        ])->all();

        $path = $xlsx->build('Inventory Report', [
            'Date', 'Reference Number', 'Product', 'Supplier', 'Total Stock', 'Current Stock', 'Sold Stock',
        ], $rows);

        return response()->download($path, 'inventory-report-' . now()->format('Ymd-His') . '.xlsx')->deleteFileAfterSend(true);
    }

    /** @return \Illuminate\Support\Collection */
    private function inventoryLogs(?int $supplierId, ?string $from, ?string $to)
    {
        // Sold stock PER SUPPLIER: supplier-scoped FIFO sale movements record
        // product_id + supplier_id + quantity on each sale, so summing these
        // gives units sold from that supplier's batches (not product-wide totals).
        $soldBySupplier = \Illuminate\Support\Facades\DB::table('stock_movements')
            ->where('type', 'sale')
            ->whereNotNull('supplier_id')
            ->groupBy('product_id', 'supplier_id')
            ->selectRaw('product_id, supplier_id, SUM(quantity) as sold')
            ->get()->keyBy(fn ($r) => $r->product_id . '-' . $r->supplier_id);

        // Current stock PER SUPPLIER = remaining units in that supplier's FIFO batches.
        $remainingBySupplier = \Illuminate\Support\Facades\DB::table('stock_batches')
            ->whereNotNull('supplier_id')
            ->groupBy('product_id', 'supplier_id')
            ->selectRaw('product_id, supplier_id, SUM(remaining) as remaining')
            ->get()->keyBy(fn ($r) => $r->product_id . '-' . $r->supplier_id);

        $productFields = function ($product, $supplierId) use ($soldBySupplier, $remainingBySupplier) {
            $key = $product && $supplierId ? $product->id . '-' . $supplierId : null;
            $sold = $key ? (int) ($soldBySupplier->get($key)->sold ?? 0) : 0;
            $remaining = $key ? (int) ($remainingBySupplier->get($key)->remaining ?? 0) : 0;
            return [
                'current_stock' => $remaining,
                'sold_stock' => $sold,
            ];
        };

        $movements = StockMovement::with(['product', 'supplier', 'user'])
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->whereNotNull('reference_number')
            ->where('reference_number', '!=', '')
            ->get()
            ->map(fn ($m) => [
                'date' => $m->stock_in_date ?? $m->created_at,
                'reference' => $m->reference_number,
                'product' => $m->product->name ?? 'Deleted product',
                'supplier' => $m->supplier->name ?? null,
                'total_stock' => $m->quantity,
                'qty' => $m->quantity,
                'unit_cost' => $m->unit_cost,
                'total_cost' => $m->total_cost,
                ...$productFields($m->product, $m->supplier_id),
                'type' => ucfirst($m->type),
                'notes' => $m->notes,
            ]);

        // Product-created entries removed: target is stock monitoring, not products.
        return $movements
            ->sortByDesc(fn ($r) => $r['date'] ? $r['date']->timestamp : 0)
            ->filter(function ($l) use ($from, $to) {
                if (!$from && !$to) return true;
                $d = $l['date'] ? $l['date']->format('Y-m-d') : null;
                if (!$d) return false;
                if ($from && $d < $from) return false;
                if ($to && $d > $to) return false;
                return true;
            })
            ->values();
    }

    /** Product Add/Edit/Delete history (audit log for products). */
    public function products(Request $request)
    {
        $event = $request->filled('event') ? $request->string('event')->toString() : null;
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        $logs = \App\Models\AuditLog::with('user')
            ->where('subject_type', 'product')
            ->when($event, fn ($q) => $q->where('event', $event))
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(50)->withQueryString();

        return view('admin.reports.products', compact('logs', 'event', 'from', 'to'));
    }

    /** Sales Report - logs only for sales. */
    public function sales(Request $request)
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        $sales = $this->salesQuery($from, $to)->paginate(50)->withQueryString();
        // Grand total across ALL filtered sales (not just the current page).
        $grandTotal = (float) $this->salesQuery($from, $to)->sum('total_amount');

        return view('admin.reports.sales', compact('sales', 'from', 'to', 'grandTotal'));
    }

    public function exportSales(Request $request, XlsxExporter $xlsx)
    {
        $from = $request->filled('from') ? $request->string('from')->toString() : null;
        $to = $request->filled('to') ? $request->string('to')->toString() : null;

        $query = $this->salesQuery($from, $to);
        $rows = $query->get()->map(fn ($s) => [
            $s->created_at->format('Y-m-d H:i:s'),
            $s->invoice_number ?: ('#' . $s->id),
            $s->user->name ?? '',
            $s->items->sum('quantity'),
            number_format($s->total_amount, 2, '.', ''),
        ])->all();

        // Grand Total footer row (filtered sales, numeric cell so Excel can re-sum).
        $grandTotal = (float) (clone $query)->sum('total_amount');
        $rows[] = [
            ['v' => 'Grand Total', 'type' => 'h'],
            '',
            '',
            '',
            ['v' => number_format($grandTotal, 2, '.', ''), 'type' => 'n'],
        ];

        $path = $xlsx->build('Sales Report', [
            'Date', 'Invoice', 'Cashier', 'Items', 'Total',
        ], $rows);

        return response()->download($path, 'sales-report-' . now()->format('Ymd-His') . '.xlsx')->deleteFileAfterSend(true);
    }

    private function salesQuery(?string $from, ?string $to)
    {
        return Sale::with(['user', 'items.product'])
            ->whereNull('deleted_at')
            ->when($from, fn ($q) => $q->whereDate('sales.created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('sales.created_at', '<=', $to))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
