<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportController extends Controller
{
    protected ReportService $reportService;

    public function __construct(ReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    public function sales(Request $request)
    {
        $period = $request->get('period', 'daily');
        $date = $request->get('date', today()->format('Y-m-d'));

        $data = match ($period) {
            'daily' => $this->reportService->dailySales($date),
            'monthly' => $this->reportService->monthlySales($request->get('year'), $request->get('month')),
            'yearly' => $this->reportService->yearlySales($request->get('year')),
            default => $this->reportService->dailySales($date),
        };

        return view('manager.reports.sales', compact('data', 'period', 'date'));
    }

    public function inventory()
    {
        $products = Product::with(['category', 'supplier'])
            ->orderBy('name')
            ->get();
        return view('manager.reports.inventory', compact('products'));
    }

    public function forecast(Request $request)
    {
        $products = Product::where('is_active', true)->orderBy('name')->get();
        $selectedProduct = $products->firstWhere('id', (int) $request->input('product_id'));
        $horizon = max(7, min(90, (int) $request->input('horizon', 30)));

        $results = collect();
        $analysis = null;
        $history = collect();

        if ($selectedProduct) {
            $forecast = app(\App\Services\ForecastService::class)->generateForecast($selectedProduct, $horizon);
            $results = $forecast->results->sortBy('forecast_date')->values();

            $history = SaleItem::selectRaw('DATE(sales.created_at) as date, SUM(sale_items.quantity) as total')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sale_items.product_id', $selectedProduct->id)
                ->where('sales.created_at', '>=', now()->subDays(90))
                ->groupBy('date')->orderBy('date')->pluck('total', 'date');

            $totalFc = (float) $results->sum('predicted_sales');
            $n = max(1, $results->count());
            $avgDaily = $totalFc / $n;

            $chunk = max(1, (int) ceil($n / 3));
            $firstThird = (float) $results->take($chunk)->avg('predicted_sales');
            $lastThird = (float) $results->slice(-$chunk)->avg('predicted_sales');
            $momentum = $firstThird > 0 ? ($lastThird - $firstThird) / $firstThird : ($lastThird > 0 ? 1 : 0);

            $last30 = (float) $history->filter(fn ($v, $k) => $k >= now()->subDays(30)->toDateString())->sum();
            $prev30 = (float) $history->filter(fn ($v, $k) => $k >= now()->subDays(60)->toDateString() && $k < now()->subDays(30)->toDateString())->sum();
            $growth = $prev30 > 0 ? ($last30 - $prev30) / $prev30 : ($last30 > 0 ? 1 : 0);

            $clamp = fn ($v) => max(-1, min(1, $v));
            $recentAvg = $last30 / 30;
            $demandRatio = $recentAvg > 0 ? $avgDaily / $recentAvg : ($avgDaily > 0 ? 1.5 : 1.0);
            $demandScore = max(0, min(2, $demandRatio)) / 2 * 100;
            $momentumScore = ($clamp($momentum) + 1) / 2 * 100;
            $trendScore = ($clamp($growth) + 1) / 2 * 100;
            $score = round(0.4 * $demandScore + 0.3 * $momentumScore + 0.3 * $trendScore);

            $outlookKey = ($momentum + $growth) / 2;
            $outlook = $outlookKey >= 0.1 ? 'Rising' : ($outlookKey <= -0.1 ? 'Declining' : 'Stable');
            $verdict = $outlook === 'Rising'
                ? 'Yes — strong future demand, good to sell and stock'
                : ($outlook === 'Declining' ? 'Caution — demand is fading, avoid overstocking' : 'OK — steady demand, safe to keep selling');

            $analysis = compact('totalFc', 'avgDaily', 'momentum', 'growth', 'score', 'outlook', 'verdict');
        }

        return view('manager.reports.forecast', compact('products', 'selectedProduct', 'horizon', 'results', 'analysis', 'history'));
    }

    public function lowStock()
    {
        $products = Product::whereColumn('current_stock', '<=', 'minimum_stock')
            ->with(['category', 'supplier'])
            ->orderBy('current_stock')
            ->get();
        return view('manager.reports.low-stock', compact('products'));
    }

    public function bestSelling()
    {
        $products = $this->reportService->bestSellingProducts();
        return view('manager.reports.best-selling', compact('products'));
    }

    public function slowMoving()
    {
        $products = $this->reportService->slowMovingProducts();
        return view('manager.reports.slow-moving', compact('products'));
    }

    public function export(Request $request, string $type, \App\Services\XlsxExporter $xlsx)
    {
        $title = ucfirst($type) . ' Report';

        if ($type === 'inventory') {
            $products = Product::with('category')->orderBy('name')->get();
            $headers = ['Name', 'Barcode', 'Category', 'Stock', 'Min Stock', 'Cost Price', 'Selling Price'];
            $rows = $products->map(fn (Product $p) => [
                $p->name,
                $p->barcode ?? $p->sku,
                $p->category->name ?? 'N/A',
                ['v' => (int) $p->current_stock, 'type' => 'n'],
                ['v' => (int) $p->minimum_stock, 'type' => 'n'],
                ['v' => (float) $p->cost_price, 'type' => 'n'],
                ['v' => (float) $p->selling_price, 'type' => 'n'],
            ])->all();
        } elseif ($type === 'sales') {
            $period = $request->get('period');
            $date = $request->get('date');
            $sales = Sale::with('items.product', 'user')
                ->when($period === 'daily' && $date, fn ($q) => $q->whereDate('created_at', $date))
                ->when($period === 'monthly' && $date, fn ($q) => $q->whereMonth('created_at', Carbon::parse($date)->month)->whereYear('created_at', Carbon::parse($date)->year))
                ->orderBy('created_at')
                ->get();
            $headers = ['Invoice', 'Cashier', 'Items', 'Total (₱)', 'Payment', 'Date'];
            $rows = $sales->map(fn (Sale $s) => [
                $s->invoice_number,
                $s->user->name ?? 'N/A',
                ['v' => (int) $s->items->sum('quantity'), 'type' => 'n'],
                ['v' => (float) $s->total_amount, 'type' => 'n'],
                ucfirst($s->payment_method),
                $s->created_at?->format('Y-m-d h:i A') ?? '—',
            ])->all();
            $rows[] = [];
            $rows[] = ['', 'Summary'];
            $rows[] = ['', 'Transactions', ['v' => $sales->count(), 'type' => 'n']];
            $rows[] = ['', 'Total Revenue (₱)', ['v' => round((float) $sales->sum('total_amount'), 2), 'type' => 'n']];
            $title = 'Sales Report';
        } elseif ($type === 'low-stock') {
            $products = Product::whereColumn('current_stock', '<=', 'minimum_stock')->orderBy('current_stock')->get();
            $headers = ['Name', 'Barcode', 'Current Stock', 'Min Stock', 'Status'];
            $rows = $products->map(fn (Product $p) => [
                $p->name,
                $p->barcode ?? $p->sku,
                ['v' => (int) $p->current_stock, 'type' => 'n'],
                ['v' => (int) $p->minimum_stock, 'type' => 'n'],
                $p->current_stock <= 0 ? 'Out of Stock' : 'Low Stock',
            ])->all();
            $title = 'Low Stock Report';
        } elseif ($type === 'forecast') {
            $selectedProduct = Product::find((int) $request->get('product_id'));
            if (!$selectedProduct) {
                return redirect()->route('manager.reports.forecast')->with('error', 'Select a product first');
            }
            $horizon = max(7, min(90, (int) $request->get('horizon', 30)));
            $forecast = app(\App\Services\ForecastService::class)->generateForecast($selectedProduct, $horizon);
            $results = $forecast->results->sortBy('forecast_date')->values();
            $headers = ['Date', 'Forecast Units', 'Low Est.', 'High Est.'];
            $rows = $results->map(fn ($r) => [
                $r->forecast_date->format('M d, Y'),
                ['v' => (int) $r->predicted_sales, 'type' => 'n'],
                $r->lower_bound !== null ? ['v' => (int) $r->lower_bound, 'type' => 'n'] : '—',
                $r->upper_bound !== null ? ['v' => (int) $r->upper_bound, 'type' => 'n'] : '—',
            ])->all();
            $total = (float) $results->sum('predicted_sales');
            $rows[] = [];
            $rows[] = ['', 'Summary'];
            $rows[] = ['', 'Product', $selectedProduct->name];
            $rows[] = ['', 'Horizon (days)', ['v' => $horizon, 'type' => 'n']];
            $rows[] = ['', 'Total projected units', ['v' => (int) $total, 'type' => 'n']];
            $rows[] = ['', 'Avg daily units', ['v' => round($total / max(1, $results->count()), 1), 'type' => 'n']];
            $rows[] = ['', 'Projected revenue (₱)', ['v' => round($total * (float) $selectedProduct->selling_price, 2), 'type' => 'n']];
            $title = 'Forecast Report - ' . $selectedProduct->name;
        } else {
            return redirect()->back()->with('error', 'Unknown report type');
        }

        $path = $xlsx->build($title, $headers, $rows);

        return response()->download($path, str_replace(' ', '-', strtolower($title)) . '-' . now()->format('Ymd-His') . '.xlsx')
            ->deleteFileAfterSend(true);
    }
}