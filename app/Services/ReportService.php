<?php
namespace App\Services;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
class ReportService
{
    public function salesChart(int $days = 7)
    {
        $dates = collect();
        for ($i = $days - 1; $i >= 0; $i--) {
            $dates->push(now()->subDays($i)->toDateString());
        }
        $sales = Sale::select(DB::raw('DATE(created_at) as date'), DB::raw('SUM(total_amount) as total'))
            ->where('created_at', '>=', now()->subDays($days))
            ->groupBy('date')
            ->pluck('total', 'date');
        return $dates->map(function ($date) use ($sales) {
            return (object)['date' => $date, 'total' => $sales->get($date, 0)];
        });
    }
    public function bestSellingProducts(int $limit = 10)
    {
        return SaleItem::select('product_id', DB::raw('SUM(quantity) as total_quantity'), DB::raw('SUM(subtotal) as total_revenue'))
            ->with('product')
            ->groupBy('product_id')
            ->orderBy('total_quantity', 'desc')
            ->limit($limit)
            ->get();
    }

    /** Active products with the least sales over the given window — slowest movers first. */
    public function slowMovingProducts(int $days = 30, int $limit = 50)
    {
        return Product::with('category')
            ->where('is_active', true)
            ->leftJoin('sale_items', 'sale_items.product_id', '=', 'products.id')
            ->leftJoin('sales', function ($join) {
                $join->on('sales.id', '=', 'sale_items.sale_id')
                    ->where('sales.created_at', '>=', now()->subDays(60));
            })
            ->groupBy('products.id')
            ->select('products.*')
            ->selectRaw('COALESCE(SUM(CASE WHEN sales.created_at >= ? THEN sale_items.quantity ELSE 0 END), 0) as recent_sales', [now()->subDays($days)])
            ->orderBy('recent_sales')
            ->orderBy('products.name')
            ->limit($limit)
            ->get();
    }
    public function exportSalesCSV($sales)
    {
        $output = fopen('php://temp', 'r+');
        fputcsv($output, ['Invoice', 'Cashier', 'Items', 'Subtotal', 'Tax', 'Total', 'Payment', 'Date']);
        foreach ($sales as $sale) {
            fputcsv($output, [
                $sale->invoice_number, $sale->user->name,
                $sale->items->sum('quantity'), $sale->subtotal,
                $sale->tax, $sale->total_amount,
                $sale->payment_method, $sale->created_at->format('Y-m-d H:i'),
            ]);
        }
        rewind($output);
        return stream_get_contents($output);
    }
    public function dailySales(string $date)
    {
        return Sale::with(['user', 'items'])
            ->whereDate('created_at', $date)
            ->latest()
            ->get();
    }

    public function monthlySales(?int $year = null, ?int $month = null)
    {
        $year = $year ?? now()->year;
        $month = $month ?? now()->month;
        return Sale::with(['user', 'items'])
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->latest()
            ->get();
    }

    public function yearlySales(?int $year = null)
    {
        $year = $year ?? now()->year;
        return Sale::with(['user', 'items'])
            ->whereYear('created_at', $year)
            ->latest()
            ->get();
    }

    public function exportInventoryCSV($products)
    {
        $output = fopen('php://temp', 'r+');
        fputcsv($output, ['Product', 'Barcode', 'Category', 'Stock', 'Cost', 'Selling', 'Value']);
        foreach ($products as $p) {
            fputcsv($output, [
                $p->name, $p->barcode ?? $p->sku, $p->category->name ?? 'N/A',
                $p->current_stock, $p->cost_price, $p->selling_price,
                $p->current_stock * $p->cost_price,
            ]);
        }
        rewind($output);
        return stream_get_contents($output);
    }
}
